<?php

namespace App\Customer\Members;

use App\Customer\Moments\StageRule;
use Carbon\CarbonImmutable;

/**
 * A column of All Members (slice 15, D8): what it shows in SQL, over `members` with the Member's `member_rhythms` and
 * `member_points` joined, and how it filters and sorts. Every filter and sort runs in one query in the Customer API's
 * database (D5), except the Segments, which are read from the CDP's own, and the columns only the warehouse holds,
 * which are read for the page's rows and neither filter nor sort.
 */
enum MemberColumn: string
{
    case Id = 'id';
    case Phone = 'phone';
    case Name = 'name';
    case Email = 'email';
    case Stage = 'stage';
    case LastVisit = 'lastVisit';
    case Visits = 'visits';
    case Spent = 'spent';
    case Tier = 'tier';
    case JoinedThrough = 'joinedThrough';
    case JoinedOutlet = 'joinedOutlet';
    case Joined = 'joined';
    case Consent = 'consent';
    case Segments = 'segments';
    case Birthday = 'birthday';
    case Gender = 'gender';
    case City = 'city';
    case State = 'state';
    case AverageSpend = 'averageSpend';
    case Points = 'points';
    case UsualGap = 'usualGap';
    case Rhythm = 'rhythm';
    case FavouriteOutlet = 'favouriteOutlet';
    case MainChannel = 'mainChannel';
    case MainOrderType = 'mainOrderType';
    case MainDayPart = 'mainDayPart';
    case MainPayment = 'mainPayment';
    case Addresses = 'addresses';
    case Referrals = 'referrals';
    case ReferredBy = 'referredBy';
    case FirstVisit = 'firstVisit';
    case ProfileComplete = 'profileComplete';
    case App = 'app';

    /**
     * CDP v1.1's columns, shown until a user picks their own (D8). Referrals is the Mobile App's, as referrals are: a
     * Tenant without it never sees it (CDP v1.1 gaps W6).
     */
    public const array DEFAULTS = [self::Id, self::Phone, self::Name, self::Stage, self::LastVisit, self::Referrals, self::Tier, self::Consent];

    /** The columns only the warehouse holds, read for the page's rows (D5). */
    public const array FROM_WAREHOUSE = [self::FavouriteOutlet, self::MainChannel, self::MainOrderType, self::MainDayPart, self::MainPayment];

    /** The columns of referrals, a Mobile App part (D5). */
    public const array REFERRALS = [self::Referrals, self::ReferredBy];

    /** The Status of an anonymised Member (HITL 10b): the Closed tab's. */
    public const string ANONYMISED = 'anonymised';

    public const string NAME_SQL = "(coalesce(members.first_name, '') || ' ' || coalesce(members.last_name, ''))";

    /** The Member's Rhythm: their Usual Gap in the Prebuilt Segments' bands, in whole days, as the rules compare it. */
    public const string RHYTHM_SQL = <<<'SQL'
        (case
            when member_rhythms.usual_gap_days is null then 'not_known_yet'
            when round(member_rhythms.usual_gap_days) <= 7 then 'weekly'
            when round(member_rhythms.usual_gap_days) <= 14 then 'fortnightly'
            when round(member_rhythms.usual_gap_days) <= 30 then 'monthly'
            else 'occasional'
        end)
        SQL;

    /** How many channels the Member consents to now. */
    public const string CONSENTS_SQL = '(select count(*) from member_current_consents as consents where consents.member_id = members.id and consents.granted)';

    /** A field of the Member's primary delivery address (HITL 11), the one City and State read. */
    private const string PRIMARY_ADDRESS_SQL = '(select member_addresses.%s from member_addresses where member_addresses.tenant_id = members.tenant_id and member_addresses.member_id = members.id and member_addresses.is_primary)';

    /**
     * Whether the Member's Do Not Direct Market stands (HITL 10a), as `DoNotDirectMarket::standing` reads it: no channel
     * granted, and their latest change a staff request.
     */
    public const string DND_SQL = <<<'SQL'
        (not exists (select from member_current_consents as consents where consents.member_id = members.id and consents.granted)
            and exists (
                select from member_consents as latest
                where latest.id = (
                    select consents.consent_id from member_current_consents as consents
                    where consents.member_id = members.id
                    order by consents.recorded_at desc, consents.consent_id desc
                    limit 1
                )
                and latest.source = 'staff_request' and latest.request_via is not null
            ))
        SQL;

    /** How many delivery addresses the Member keeps (HITL 11). */
    private const string ADDRESSES_SQL = '(select count(*) from member_addresses where member_addresses.tenant_id = members.tenant_id and member_addresses.member_id = members.id)';

    /** The Member's Successful referrals, as Referral Performance counts them: rewarded, and not taken back since. */
    private const string REFERRALS_SQL = "(select count(*) from referrals where referrals.tenant_id = members.tenant_id and referrals.referrer_id = members.id and referrals.status = 'rewarded')";

    /** The mobile number of the Member whose invite they joined with; an anonymised one's Member ID, as it has none. */
    private const string REFERRED_BY_SQL = '(select coalesce(referrers.phone, referrers.code) from referrals join members as referrers on referrers.id = referrals.referrer_id where referrals.tenant_id = members.tenant_id and referrals.member_id = members.id)';

    /** Whether the app has a phone of the Member's it can still push to (slice 9c). */
    public const string APP_SQL = '(exists (select from push_devices where push_devices.member_id = members.id and push_devices.inactive_at is null))';

    /**
     * The column in SQL; null for those that are not in the Customer API's database.
     */
    public function sql(CarbonImmutable $today): ?string
    {
        return match ($this) {
            // What staff read and type: the Member's number as `CUS-000001` (HITL 7); the UUID is never shown.
            self::Id => 'members.code',
            self::Phone => 'members.phone',
            self::Name => self::NAME_SQL,
            self::Email => 'members.email',
            // An anonymised Member is on the Closed tab only (HITL 10b): the list reads them only when it asks for it.
            self::Stage => "(case when members.deleted_at is not null then '".self::ANONYMISED."' else ".StageRule::sql($today).' end)',
            self::LastVisit => 'member_rhythms.last_visit_on',
            self::Visits => 'coalesce(member_rhythms.visits, 0)',
            self::Spent => 'coalesce(member_rhythms.spent, 0)',
            self::Tier => 'member_points.tier',
            self::JoinedThrough => 'members.join_source',
            self::JoinedOutlet => 'members.joined_outlet_id',
            self::Joined => "(members.created_at at time zone 'Asia/Kuala_Lumpur')::date",
            self::Consent => self::CONSENTS_SQL,
            self::Birthday => 'members.birthday',
            self::Gender => 'members.gender',
            self::City => sprintf(self::PRIMARY_ADDRESS_SQL, 'city'),
            self::State => sprintf(self::PRIMARY_ADDRESS_SQL, 'state'),
            self::AverageSpend => 'round(member_rhythms.spent::numeric / nullif(member_rhythms.visits, 0))',
            self::Points => 'coalesce(member_points.balance, 0)',
            self::UsualGap => 'member_rhythms.usual_gap_days',
            self::Rhythm => self::RHYTHM_SQL,
            self::FirstVisit => 'member_rhythms.first_visit_on',
            self::ProfileComplete => 'members.profile_complete',
            self::App => self::APP_SQL,
            self::Addresses => self::ADDRESSES_SQL,
            self::Referrals => self::REFERRALS_SQL,
            self::ReferredBy => self::REFERRED_BY_SQL,
            self::Segments, self::FavouriteOutlet, self::MainChannel, self::MainOrderType, self::MainDayPart, self::MainPayment => null,
        };
    }

    /**
     * How the column filters; null when it does not.
     */
    public function filter(): ?MemberFilterKind
    {
        return match ($this) {
            self::Id, self::Name, self::Email, self::City => MemberFilterKind::Contains,
            self::Phone, self::ReferredBy => MemberFilterKind::Phone,
            self::Stage, self::Tier, self::JoinedThrough, self::JoinedOutlet, self::Gender, self::State, self::Rhythm, self::ProfileComplete, self::App => MemberFilterKind::OneOf,
            self::Consent => MemberFilterKind::Consent,
            self::Segments => MemberFilterKind::Segments,
            self::LastVisit, self::Joined, self::Birthday, self::FirstVisit => MemberFilterKind::Dates,
            self::Visits, self::Points, self::UsualGap, self::Addresses, self::Referrals => MemberFilterKind::Count,
            self::Spent, self::AverageSpend => MemberFilterKind::Money,
            self::FavouriteOutlet, self::MainChannel, self::MainOrderType, self::MainDayPart, self::MainPayment => null,
        };
    }

    /**
     * What it sorts on; empty when it does not sort (D8).
     *
     * @return list<string>
     */
    public function sortSql(CarbonImmutable $today): array
    {
        return match ($this) {
            // Calm to alarming, then Members who never visited, as the pages list the stages.
            self::Stage => ['(case '.$this->sql($today)." when 'active' then 1 when 'lapsing' then 2 when 'at_risk' then 3 when 'dormant' then 4 when 'never_visited' then 5 else 6 end)"],
            // Joined sorts by the moment, so Members who joined on one day keep their order.
            self::Joined => ['members.created_at'],
            // By number, not the code's text, so CUS-1000000 follows CUS-999999.
            self::Id => ['members.number'],
            self::Rhythm => ['member_rhythms.usual_gap_days'],
            // Who referred them filters by number, as the prototype's; it does not sort.
            self::Segments, self::FavouriteOutlet, self::MainChannel, self::MainOrderType, self::MainDayPart, self::MainPayment, self::ReferredBy => [],
            default => [(string) $this->sql($today)],
        };
    }

    public function sortable(): bool
    {
        return $this->sortSql(CarbonImmutable::now()) !== [];
    }

    /**
     * Whether it can be empty, and so sorts its empty cells last whichever way it sorts.
     */
    public function nullable(): bool
    {
        return in_array($this, [
            self::Email, self::LastVisit, self::Tier, self::JoinedOutlet, self::Birthday, self::Gender, self::City, self::State, self::AverageSpend,
            self::UsualGap, self::Rhythm, self::FirstVisit,
        ], true);
    }
}
