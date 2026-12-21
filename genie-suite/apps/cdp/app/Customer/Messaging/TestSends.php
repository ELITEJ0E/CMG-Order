<?php

namespace App\Customer\Messaging;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Push\PushDeliveries;
use App\Customer\Push\PushDevices;
use App\Customer\Push\PushLink;
use App\Customer\Whatsapp\WhatsappDeliveries;
use App\Messaging\Fill;
use App\Messaging\PushText;
use App\Messaging\SmsText;
use Illuminate\Cache\RateLimiter;

/**
 * The Tenant's Test Phones, and test sends to them (CDP prototype v1.1, K2e; test accounts before, slice 9c, D16): the
 * phones staff list, typically their own. A test goes to the phones ticked, and any typed for that test only, on each
 * channel the message has, now: consent and the Messaging Rules do not apply, and it counts in no results. Each blank
 * is filled with the Member's own value when a Member has the phone, else with its fallback.
 */
final readonly class TestSends
{
    /** Test sends per staff user an hour, whatever their channels (slice 9, D13). */
    public const int PER_HOUR = 5;

    /** Enough for each channel's phone and a colleague's. */
    public const int MAX_PHONES = 10;

    public function __construct(
        private SmsDeliveries $sms,
        private PushDeliveries $push,
        private WhatsappDeliveries $whatsapp,
        private PushDevices $devices,
        private MessageFills $fills,
        private RateLimiter $limiter,
        private ChangeLog $log,
    ) {}

    /**
     * The Test Phones, in the order added, each with whether a Member has it and how many phones with the app that
     * Member has signed in.
     *
     * @return list<array{id: int, name: string|null, phone: string, preselected: bool, member: bool, devices: int}>
     */
    public function phones(): array
    {
        $phones = TestPhone::query()->orderBy('id')->get();
        $members = $this->members($phones->pluck('phone')->all());
        $devices = $this->devices->counts(array_values(array_map(fn (Member $member): string => $member->id, $members)));

        return $phones->map(fn (TestPhone $phone): array => [
            'id' => $phone->id,
            'name' => $phone->name,
            'phone' => MalaysianPhone::display($phone->phone),
            'preselected' => $phone->preselected,
            'member' => isset($members[$phone->phone]),
            'devices' => isset($members[$phone->phone]) ? ($devices[$members[$phone->phone]->id] ?? 0) : 0,
        ])->values()->all();
    }

    /**
     * Lists a phone, ticked in Send Test to begin with.
     *
     * @throws CannotAddTestPhone
     */
    public function add(string $phone, ?string $name, int $userId): TestPhone
    {
        $normalised = MalaysianPhone::mobile($phone) ?? throw new CannotAddTestPhone(__('Enter a Malaysian mobile number, for example 12-345 6789.'));
        $name = $name === null || trim($name) === '' ? null : mb_substr(trim($name), 0, 60);

        return CustomerDatabase::transaction(function () use ($normalised, $name, $userId): TestPhone {
            // One at a time, so two staff adding at once cannot pass the limit.
            TestPhone::query()->lockForUpdate()->pluck('id');

            if (TestPhone::query()->where('phone', $normalised)->exists()) {
                throw new CannotAddTestPhone(__('That number is already on the list.'));
            }

            if (TestPhone::query()->count() >= self::MAX_PHONES) {
                throw new CannotAddTestPhone(__('You have :max test phones. Remove one first.', ['max' => self::MAX_PHONES]));
            }

            $phone = TestPhone::query()->create(['phone' => $normalised, 'name' => $name, 'preselected' => true, 'added_by' => $userId, 'created_at' => now()]);
            $this->log->record($userId, ChangeArea::Messaging, 'test_phone.add', self::subject($phone), ['test_phone' => [false, true]]);

            return $phone;
        });
    }

    /**
     * Takes the phone off the list. Nothing is logged when it was gone already.
     */
    public function remove(int $id, int $userId): void
    {
        CustomerDatabase::transaction(function () use ($id, $userId): void {
            $phone = TestPhone::query()->lockForUpdate()->find($id);

            if ($phone === null) {
                return;
            }

            $phone->delete();
            $this->log->record($userId, ChangeArea::Messaging, 'test_phone.remove', self::subject($phone), ['test_phone' => [true, false]]);
        });
    }

    /**
     * Puts a removed phone back as it was (its toast's Undo, CP-46): the same phone, in its place, with its name,
     * number and Preselected. Nothing happens when it is listed already.
     *
     * @throws CannotAddTestPhone
     */
    public function restore(int $id, int $userId): void
    {
        CustomerDatabase::transaction(function () use ($id, $userId): void {
            TestPhone::query()->lockForUpdate()->pluck('id');
            $phone = TestPhone::onlyTrashed()->find($id);

            if ($phone === null) {
                return;
            }

            if (TestPhone::query()->where('phone', $phone->phone)->exists()) {
                throw new CannotAddTestPhone(__('That number is already on the list.'));
            }

            if (TestPhone::query()->count() >= self::MAX_PHONES) {
                throw new CannotAddTestPhone(__('You have :max test phones. Remove one first.', ['max' => self::MAX_PHONES]));
            }

            $phone->restore();
            $this->log->record($userId, ChangeArea::Messaging, 'test_phone.add', self::subject($phone), ['test_phone' => [false, true]]);
        });
    }

    /**
     * Whether Send Test ticks the phone to begin with. Nothing is logged when nothing changes.
     */
    public function preselect(int $id, bool $preselected, int $userId): void
    {
        CustomerDatabase::transaction(function () use ($id, $preselected, $userId): void {
            $phone = TestPhone::query()->lockForUpdate()->find($id);

            if ($phone === null || $phone->preselected === $preselected) {
                return;
            }

            $phone->update(['preselected' => $preselected]);
            $this->log->record($userId, ChangeArea::Messaging, 'test_phone.preselect', self::subject($phone), ['preselected' => [! $preselected, $preselected]]);
        });
    }

    /**
     * Sends a test to each phone, on each channel the message has. A push reaches only a Member with the app.
     *
     * @param  list<int>|null  $phoneIds  the Test Phones ticked; null for those ticked to begin with
     * @param  list<string>  $once  phones typed for this test only
     * @return list<array{phone: string, channel: 'whatsapp'|'sms'|'push', sent: bool, reason: string|null}>
     *
     * @throws TooManyTests
     * @throws TestNotSent when there is no phone to send to
     */
    public function send(TestMessage $message, ?array $phoneIds, array $once, int $userId): array
    {
        $phones = $this->chosen($phoneIds, $once);
        $key = 'message-test:'.$userId;

        if ($this->limiter->tooManyAttempts($key, self::PER_HOUR)) {
            throw new TooManyTests($this->limiter->availableIn($key));
        }

        $this->limiter->hit($key, 3600);
        $members = $this->members(array_keys($phones));
        $results = [];

        foreach ($phones as $phone => $label) {
            $member = $members[$phone] ?? null;

            if ($message->whatsapp !== null) {
                $values = $this->values($message->whatsapp->fills, $member, false);
                $results[] = $this->attempt($label, 'whatsapp', fn () => $this->whatsapp->test((string) $phone, $message->whatsapp, $values, $userId));
            }

            if ($message->sms !== null) {
                $text = SmsText::of(MessageFills::fill($message->sms->text, $this->values($message->fills, $member, true)));
                $results[] = $this->attempt($label, 'sms', fn () => $this->sms->test((string) $phone, $text, $userId, $member?->opt_out_code));
            }

            if ($message->push !== null) {
                $values = $this->values($message->fills, $member, false);
                $push = new PushText(MessageFills::fill($message->push->title, $values), MessageFills::fill($message->push->body, $values));
                $results[] = $this->attempt($label, 'push', fn () => $member === null
                    ? throw new TestNotSent(__('No Member has this phone, so it has no app to push to.'))
                    : $this->push->test($member, $push, $message->link ?? PushLink::to(null), $userId));
            }
        }

        return $results;
    }

    /**
     * The phones a test goes to, by normalised number, each with how staff see it.
     *
     * @param  list<int>|null  $phoneIds
     * @param  list<string>  $once
     * @return array<string, string>
     *
     * @throws TestNotSent
     */
    private function chosen(?array $phoneIds, array $once): array
    {
        $listed = TestPhone::query()->orderBy('id')
            ->when($phoneIds === null, fn ($query) => $query->where('preselected', true), fn ($query) => $query->whereKey($phoneIds ?? []))
            ->get();
        $phones = $listed->mapWithKeys(fn (TestPhone $phone): array => [$phone->phone => $phone->label()])->all();

        foreach ($once as $typed) {
            $normalised = MalaysianPhone::mobile($typed) ?? throw new TestNotSent(__('Enter a Malaysian mobile number, for example 12-345 6789.'));
            $phones[$normalised] ??= MalaysianPhone::display($normalised);
        }

        if ($phones === []) {
            throw new TestNotSent(TestPhone::query()->exists() ? __('Tick at least one phone.') : __('Add a test phone in Messaging Setup first.'));
        }

        return $phones;
    }

    /**
     * The Tenant's Members who have these phones, by phone.
     *
     * @param  list<string>  $phones
     * @return array<string, Member>
     */
    private function members(array $phones): array
    {
        return $phones === [] ? [] : Member::query()->whereIn('phone', $phones)->get()->keyBy('phone')->all();
    }

    /**
     * The Member's values for the blanks, or each one's fallback for a phone no Member has.
     *
     * @param  array<string, Fill>  $fills
     * @return array<string, string>
     */
    private function values(array $fills, ?Member $member, bool $english): array
    {
        if ($member === null) {
            return array_map(fn (Fill $fill): string => $fill->value(null), $fills);
        }

        return $this->fills->values($fills, null, [$member], $english)[$member->id] ?? [];
    }

    /**
     * The phone as the Change Log names it: its name, or its last digits (HITL 64).
     *
     * @return array{0: string, 1: int, 2: string}
     */
    private static function subject(TestPhone $phone): array
    {
        return ['test_phone', $phone->id, $phone->name ?? MalaysianPhone::mask($phone->phone)];
    }

    /**
     * @param  'whatsapp'|'sms'|'push'  $channel
     * @return array{phone: string, channel: 'whatsapp'|'sms'|'push', sent: bool, reason: string|null}
     */
    private function attempt(string $phone, string $channel, callable $send): array
    {
        try {
            $send();

            return ['phone' => $phone, 'channel' => $channel, 'sent' => true, 'reason' => null];
        } catch (TestNotSent $exception) {
            return ['phone' => $phone, 'channel' => $channel, 'sent' => false, 'reason' => $exception->getMessage()];
        }
    }
}
