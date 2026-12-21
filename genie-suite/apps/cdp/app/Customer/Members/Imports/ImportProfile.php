<?php

namespace App\Customer\Members\Imports;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Members\AuditAction;
use App\Customer\Members\Channel;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\JoinSource;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Customer\Orders\KnownOutlets;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Applies one profiles row (HITL 60). The mobile is the identity: a Member who has it is matched, never duplicated,
 * and gains only what they have empty, since what the CDP holds came from them or from staff since the export. A new
 * Member joins through Import, with no Moment, message or profile offer, and an unverified phone; at the outlet the
 * file's join_outlet names, when the CDP knows it (the user's answer, HITL 60), else at none. A Member on file gains
 * the outlet only when they too joined through Import and have none: one who joined at a till, in the app or the mini
 * program joined there, which the old system's word does not change.
 *
 * Consent is per channel, each from its own column. A row is kept with the file's consent_date as when it was given,
 * so it becomes the Member's consent only when it is newer than what they have (rows are only ever added: the older
 * one stays as history). Without a consent_date it is dated the import's start, and so it is recorded only on a
 * channel the Member has no consent on, as it cannot be shown to be newer.
 */
final class ImportProfile
{
    /** The fields a row fills when the Member has them empty. */
    private const array FIELDS = ['first_name', 'email', 'birthday', 'legacy_member_id'];

    /** @var array<string, string|null>|null the Tenant's outlets, read once for the rows this applies */
    private ?array $outlets = null;

    public function __construct(private readonly KnownOutlets $known) {}

    /**
     * @param  array<string, mixed>  $values  as ImportRowReader read them
     * @return array{created: bool, unknownOutlet: bool} whether the Member was created, and whether the row named an
     *                                                   outlet the CDP doesn't know (its Member is at none)
     */
    public function apply(MemberImport $import, string $phone, array $values): array
    {
        $given = (string) ($values['join_outlet'] ?? '');
        $outlet = $given === '' ? null : KnownOutlets::match($given, $this->outlets ??= $this->known->all());

        try {
            // A savepoint: a sign-up at a till may take the phone between the lookup and the insert.
            $created = CustomerDatabase::transaction(fn (): bool => $this->applyTo(Member::query()->where('phone', $phone)->first(), $import, $phone, $values, $outlet));
        } catch (UniqueConstraintViolationException) {
            $created = $this->applyTo(Member::query()->where('phone', $phone)->firstOrFail(), $import, $phone, $values, $outlet);
        }

        return ['created' => $created, 'unknownOutlet' => $given !== '' && $outlet === null];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function applyTo(?Member $member, MemberImport $import, string $phone, array $values, ?string $outlet): bool
    {
        $created = $member === null;
        $member ??= (new Member)->forceFill(['phone' => $phone, 'join_source' => JoinSource::Import, 'joined_outlet_id' => null]);
        $filled = [];

        if ($outlet !== null && $member->join_source === JoinSource::Import && blank($member->joined_outlet_id)) {
            $member->forceFill(['joined_outlet_id' => $outlet]);
            $filled[] = 'joined_outlet_id';
        }

        foreach (self::FIELDS as $field) {
            if ($values[$field] !== null && blank($member->getAttribute($field))) {
                $member->forceFill([$field => $values[$field]]);
                $filled[] = $field;
            }
        }

        if ($created || $filled !== []) {
            // `updated_at` moves, so the warehouse's next load takes the Member.
            $member->save();
            MemberAudit::query()->create([
                'member_id' => $member->id,
                'user_id' => $import->user_id,
                'action' => AuditAction::Imported,
                'changes' => ['fields' => $created ? ['phone', ...$filled] : $filled, 'member_import_id' => $import->id],
                'recorded_at' => now(),
            ]);
        }

        $this->consent($member, $created, $import, $values);

        return $created;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function consent(Member $member, bool $created, MemberImport $import, array $values): void
    {
        $given = $values['consent_date'] !== null ? CarbonImmutable::parse($values['consent_date'], BusinessDay::TIMEZONE)->utc() : null;
        $existing = $created ? collect() : MemberConsent::query()->where('member_id', $member->id)->get();

        foreach ($values['consent'] as $channel => $granted) {
            $onChannel = $existing->where('channel', Channel::from($channel));

            if ($given === null && $onChannel->isNotEmpty()) {
                continue;
            }

            $at = $given ?? $import->started_at;

            // The same file, or the same row in a later one, records it once.
            if ($onChannel->contains(fn (MemberConsent $row): bool => $row->source === ConsentSource::Import && $row->granted === $granted && $row->recorded_at->equalTo($at))) {
                continue;
            }

            MemberConsent::query()->create([
                'member_id' => $member->id,
                'channel' => $channel,
                'granted' => $granted,
                'source' => ConsentSource::Import,
                'member_import_id' => $import->id,
                'user_id' => $import->user_id,
                'note' => $values['consent_source'],
                'recorded_at' => $at,
            ]);
        }
    }
}
