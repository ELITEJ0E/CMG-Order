<?php

namespace App\Customer\Members\Imports;

/**
 * What a file of Import Members holds (HITL 60): Members' profiles with their consent, or their opening points
 * balances. Each kind has its fields, which staff map the file's columns to.
 */
enum ImportKind: string
{
    case Profiles = 'profiles';
    case Balances = 'balances';

    /** The consent columns, one per channel a file can give (HITL 60, the user): push is given only in the app. */
    public const array CONSENT_FIELDS = ['sms_consent' => 'sms', 'email_consent' => 'email', 'whatsapp_consent' => 'whatsapp'];

    /**
     * The fields, in the order of the template's columns.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Profiles => ['mobile', 'name', 'email', 'birthday', ...array_keys(self::CONSENT_FIELDS), 'consent_date', 'consent_source', 'legacy_member_id', 'join_outlet'],
            self::Balances => ['mobile', 'points_balance', 'points_expiry_date'],
        };
    }

    /**
     * The fields a column must be mapped to.
     *
     * @return list<string>
     */
    public function required(): array
    {
        return match ($this) {
            self::Profiles => ['mobile'],
            self::Balances => ['mobile', 'points_balance'],
        };
    }

    /**
     * Fields of which at least one must be mapped: a profile's consent comes only from a consent column, never
     * assumed (HITL 60), so a profiles file without one has nothing to say about it.
     *
     * @return list<string>
     */
    public function oneOf(): array
    {
        return match ($this) {
            self::Profiles => array_keys(self::CONSENT_FIELDS),
            self::Balances => [],
        };
    }
}
