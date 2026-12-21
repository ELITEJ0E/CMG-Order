<?php

namespace App\Customer\Messaging\Http;

use App\Campaigns\Http\BuilderChoices;
use App\Customer\Messaging\CannotAddTestPhone;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\MessagingSpend;
use App\Customer\Messaging\TestSends;
use App\Messaging\MessageChannel;
use App\Models\User;
use Genie\Auth\Access\Entitlement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Messaging Setup (CDP prototype v1.1 `msg-setup.js`, K4), for staff with `campaigns.manage`: its Messaging Rules tab
 * (the weekly limit and quiet hours every marketing message keeps to, on every channel, and the channel order each
 * Member is tried in, ADR-046), its Message Credits tab (this month's spend: there is no prepaid balance yet) and its
 * Test Phones tab (the phones Send Test goes to, K2e). The WhatsApp Templates tab is its own controller.
 */
final class MessagingSettingsController
{
    public function rules(MessagingSettings $settings): Response
    {
        return Inertia::render('Messaging/Rules', [
            'rules' => $settings->rules()->toArray(),
            'maxCapMessages' => MessagingRules::MAX_CAP_MESSAGES,
            'mobileApp' => Gate::allows(Entitlement::MobileApp->value),
            'orders' => ['reach' => self::values(MessageChannel::REACH), 'cost' => self::values(MessageChannel::COST)],
        ]);
    }

    /**
     * Each paid channel's rate shows beside what it bought (v1.1 "(RM 0.38 each)"); without the Mobile App there is no
     * push, so its row goes (v1.1 `PRODUCTS.broadcastShown`).
     */
    public function credits(MessagingSpend $spend): Response
    {
        $month = $spend->thisMonth();

        if (Gate::denies(Entitlement::MobileApp->value)) {
            $month['channels'] = array_values(array_filter($month['channels'], fn (array $row): bool => $row['channel'] !== MessageChannel::Push->value));
        }

        return Inertia::render('Messaging/Credits', ['spend' => $month, 'rates' => BuilderChoices::rates()]);
    }

    public function testPhones(TestSends $tests): Response
    {
        return Inertia::render('Messaging/TestPhones', [
            'testPhones' => $tests->phones(),
            'maxTestPhones' => TestSends::MAX_PHONES,
        ]);
    }

    public function addTestPhone(Request $request, TestSends $tests): RedirectResponse
    {
        $request->validate(['phone' => ['required', 'string', 'max:30'], 'name' => ['nullable', 'string', 'max:60']]);

        try {
            $tests->add($request->string('phone')->value(), $request->input('name'), $this->user($request)->id);
        } catch (CannotAddTestPhone $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        // The page toasts it, with an Undo that takes the phone off (W12).
        return back();
    }

    public function preselectTestPhone(Request $request, int $phone, TestSends $tests): RedirectResponse
    {
        $request->validate(['preselected' => ['required', 'boolean']]);
        $tests->preselect($phone, $request->boolean('preselected'), $this->user($request)->id);

        return back();
    }

    public function removeTestPhone(Request $request, int $phone, TestSends $tests): RedirectResponse
    {
        $tests->remove($phone, $this->user($request)->id);

        // The page toasts it, with an Undo that puts the same phone back (restoreTestPhone).
        return back();
    }

    /**
     * A removed phone's Undo (CP-46): the same phone back in its place, as it was.
     */
    public function restoreTestPhone(Request $request, int $phone, TestSends $tests): RedirectResponse
    {
        try {
            $tests->restore($phone, $this->user($request)->id);
        } catch (CannotAddTestPhone $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        return back();
    }

    /**
     * The Limits dialog and the Channel Order dialog each send every rule, as the page shows them. The limit is a
     * week's, as the prototype's: saving turns a Tenant's older cap over other days into a weekly one.
     */
    public function update(Request $request, MessagingSettings $settings): RedirectResponse
    {
        $request->validate([
            'quiet_from' => ['required', 'date_format:H:i'],
            'quiet_until' => ['required', 'date_format:H:i', 'different:quiet_from'],
            'cap_messages' => ['required', 'integer', 'min:1', 'max:'.MessagingRules::MAX_CAP_MESSAGES],
            'channel_order' => ['required', 'in:reach,cost'],
            // Only Undo sends it, to put back an older cap's own number of days (W12): a save is weekly.
            'cap_days' => ['sometimes', 'integer', 'min:1', 'max:'.MessagingRules::MAX_CAP_DAYS],
        ], [
            'quiet_until.different' => __('Quiet hours need a different start and end time.'),
            'cap_messages.min' => __('Enter a weekly limit of 1 or more messages.'),
            'cap_messages.required' => __('Enter a weekly limit of 1 or more messages.'),
        ]);

        $settings->save(new MessagingRules(
            $request->string('quiet_from')->value(),
            $request->string('quiet_until')->value(),
            $request->integer('cap_messages'),
            $request->integer('cap_days', MessagingRules::DEFAULT_CAP_DAYS),
            $request->input('channel_order') === 'cost' ? MessageChannel::COST : MessageChannel::REACH,
        ), $this->user($request)->id);

        // The page toasts it, with an Undo that saves the rules as they were (W12).
        return to_route('messaging.rules');
    }

    /**
     * @param  list<MessageChannel>  $channels
     * @return list<string>
     */
    private static function values(array $channels): array
    {
        return array_map(fn (MessageChannel $channel): string => $channel->value, $channels);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
