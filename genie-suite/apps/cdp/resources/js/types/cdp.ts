import type { SyncState } from '@genie/ui/lib/data-sync';
import type { VoucherType } from '@/vouchers';

export type SharedProps = {
    name: string;
    locale: string;
    auth: {
        user: { name: string; email: string } | null;
        tenantName: string | null;
        accountUrl: string;
    };
    flash: { status: string | null; error: string | null; toast: Toast | null };
    /** The Setup Guide's steps, for staff who may take them all; null for everyone else. */
    setup: SetupStepRow[] | null;
    /**
     * The data status pill (prototype v1.1 `.tb-ds`): when dbt last built the CDP's marts, the last Closed Day the figures
     * run to (`Y-m-d`), and the build queued or running. Null when the person may not open the CDP.
     */
    sync: (SyncState & { asOf: string | null }) | null;
    /** Whether the top bar offers Export here: a page listing Members' personal details needs Export Members (HITL 110). */
    mayExport: boolean;
    /** The days a page with a period opens at (`Period::DEFAULT_DAYS`): the Export popover's Default View. */
    defaultPeriodDays: number;
    /** What the sidebar offers. Not `can`, which a page's own props would replace. */
    nav: { loyalty: boolean; products: boolean; changeLog: boolean; segments: boolean; segmentLibrary: boolean; import: boolean; vouchers: boolean; campaigns: boolean; analytics: boolean; voucherAnalytics: boolean; referrals: boolean; allReferrals: boolean; content: boolean; fakePhone: boolean };
};

/**
 * Shown once. `undo`: the address its Undo posts to. Else `fakePhone` offers the dev-only Fake phone while the fake SMS
 * gateway stands in.
 */
/** `view`: a page the toast links to (v1.1 `{view, viewLabel}`), as Cancel Send's "All Campaigns". */
export type Toast = { id: string; message: string; description: string | null; fakePhone: boolean; undo: string | null; view?: { href: string; label: string } | null };

export type Channel = 'sms' | 'email' | 'whatsapp' | 'push';

/** How the midfi forms named a send's channels (slice 9c, D3), retired by K10: the Change Log still reads it in older rows. */
export type MessageChannel = 'sms' | 'push' | 'push_or_sms';

/** A push as it is sent, the brand filled in. */
export type PushShown = { title: string; body: string };

/** A phone staff list for tests (K2e), as staff read it, whether Send Test ticks it to begin with, whether a Member has it, and how many phones with the app that Member has. */
export type TestPhone = { id: number; name: string | null; phone: string; preselected: boolean; member: boolean; devices: number };

/** A phone a Member uses the app on (slice 9c). */
export type PushDeviceRow = { id: number; platform: 'android' | 'ios'; lastActiveAt: string; inactiveAt: string | null; inactiveReason: 'stale' | 'rejected' | 'signed_out' | null };
export type Gender = 'female' | 'male' | 'other';

/** A state or federal territory of Malaysia (MalaysianState). */
export type MalaysianState =
    | 'johor'
    | 'kedah'
    | 'kelantan'
    | 'melaka'
    | 'negeri_sembilan'
    | 'pahang'
    | 'penang'
    | 'perak'
    | 'perlis'
    | 'sabah'
    | 'sarawak'
    | 'selangor'
    | 'terengganu'
    | 'kuala_lumpur'
    | 'labuan'
    | 'putrajaya';

export type AddressLabel = 'home' | 'work' | 'other';

/** A delivery address a Member keeps in the app (HITL 11); their primary gives the profile's City and State. */
export type MemberAddress = {
    id: string;
    label: AddressLabel;
    line1: string;
    line2: string | null;
    postcode: string;
    city: string;
    state: MalaysianState;
    primary: boolean;
};
export type JoinSource = 'pos' | 'mini_program' | 'app' | 'staff' | 'import';
export type ProfileField = 'phone' | 'first_name' | 'last_name' | 'email' | 'birthday' | 'gender';

/** One page of a Laravel paginator, as Inertia receives it. */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** All Members' tabs (CDP hi-fi v1.0), each a count over every Member, live. */
/** `closed` counts the anonymised Members (HITL 10b), whom every other tab leaves out. */
export type MemberTabs = { members: number; active: number; lapsing: number; atRisk: number; dormant: number; reachable: number; new: number; closed: number };

/** All Members' Status: the Lifecycle Stage, or `anonymised` on the Closed tab (HITL 10b). */
export type MemberStatus = LifecycleStage | 'anonymised';

/** A row of All Members (slice 15, D8). Amounts are in sen; days are `Y-m-d` in Malaysia. */
export type MemberListRow = {
    /** The key in links and APIs; never shown (HITL 7). */
    id: string;
    /** The Member ID staff read and type: `CUS-000001`. */
    code: string;
    /** Null for an anonymised Member, whose personal data is removed (HITL 10b). */
    phone: string | null;
    name: string | null;
    email: string | null;
    stage: MemberStatus;
    lastVisit: string | null;
    visits: number;
    spent: number;
    tier: string | null;
    joinedThrough: JoinSource;
    joinedOutlet: string | null;
    joined: string;
    joinedAt: string;
    consent: Channel[];
    segments: { id: number; name: string }[];
    birthday: string | null;
    gender: Gender | null;
    /** Of their primary delivery address (HITL 11). */
    city: string | null;
    state: MalaysianState | null;
    averageSpend: number | null;
    points: number;
    usualGap: number | null;
    rhythm: Rhythm;
    /** From the warehouse, as of last night: null when it cannot be read. */
    favouriteOutlet: string | null;
    mainChannel: string | null;
    mainOrderType: string | null;
    mainDayPart: DayPart | null;
    mainPayment: OrderPaymentMethod | null;
    firstVisit: string | null;
    profileComplete: boolean;
    app: boolean;
    /** Marked Do Not Direct Market by staff (HITL 10a), while no channel is granted again. */
    dnd: boolean;
    /** The delivery addresses they keep in the app. */
    addresses: number;
    /** Friends who joined with their invite and earned its reward. */
    referrals: number;
    /** Their referrer's mobile (`+60…`), or the Member ID of an anonymised one; null when no member referred them. */
    referredBy: string | null;
};

/** A broadcast channel a Member can be reached on: by consent, push only with the Mobile App. */
export type ReachChannel = 'sms' | 'whatsapp' | 'push';

/** Who can be reached today (MemberReach::today): live Members, each counted once. */
export type MemberReachToday = {
    /** The broadcast channels, in the order a combination names them. */
    channels: ReachChannel[];
    members: number;
    reachable: number;
    /** Each combination of broadcast channels with Members on it; together they make the reachable. */
    combinations: { channels: ReachChannel[]; members: number }[];
    /** No channel granted, not Do Not Direct Market. */
    noConsent: number;
    doNotMarket: number;
    /** Consent only to channels the CDP does not broadcast on (email; push without the Mobile App). */
    otherChannels: number;
};

/** A broadcast channel in the Reachable drawer: its reach today, and its Campaign figures when the warehouse was read. */
export type ReachChannelRow = { channel: ReachChannel; reachable: number } & Partial<Omit<CampaignChannelRow, 'channel'>>;

/** The Reachable Members page's reading (ReachableMembers::read): each point's last day, Total Members beside it. */
export type ReachableReading = {
    series: { reachable: (number | null)[]; total: (number | null)[] };
    previous: (number | null)[] | null;
    now: number;
    before: number | null;
    breakdown: { channel: { key: ReachChannel; now: number; before: number | null }[] };
};

/** All Members' Reachable drawer (gaps W6 MB-2). */
export type ReachDrawerData = MemberReachToday & {
    today: string;
    push: boolean;
    performance: { unavailable: boolean; period: AnalyticsPeriod | null; channels: ReachChannelRow[] };
};

export type MemberPage = { rows: MemberListRow[]; page: number; lastPage: number; from: number; to: number; total: number };

export type MemberChoices = { tier: string[]; joinedOutlet: string[]; segments: { id: number; name: string }[] };

export type MemberListQuery = { q?: string; filter?: Record<string, string>; sort: string; per: number; page: number; /** A Campaign's ID: the Members its WhatsApp failed for (CP-27). */ whatsappFailed?: number };

export type MemberProfile = {
    /** The key in links and APIs; never shown (HITL 7). */
    id: string;
    /** The Member ID staff read and type: `CUS-000001`. */
    code: string;
    name: string | null;
    phone: string;
    first_name: string | null;
    last_name: string | null;
    email: string | null;
    birthday: string | null;
    gender: Gender | null;
};

export type CurrentConsent = { channel: Channel; granted: boolean | null; recordedAt: string | null };

/** How a Member's request to stop marketing reached staff (HITL 10a). */
export type ConsentRequestVia = 'outlet_call' | 'hq_crm';

/** A Member's Do Not Direct Market while it stands (HITL 10a): who recorded it, how the request came in, and when. */
export type DoNotMarket = { via: ConsentRequestVia; by: string | null; at: string };

/**
 * Where a Member stands, live from their rhythm (slice 15, D11, D12). Amounts are in sen; a Member who never visited
 * has no dates, quiet days or Usual Gap.
 */
export type MemberEngagement = {
    visits: number;
    spent: number;
    averageSpend: number | null;
    firstVisit: string | null;
    lastVisit: string | null;
    quietDays: number | null;
    usualGap: number | null;
    rhythm: Rhythm;
    stage: LifecycleStage;
};

/** What a Member prefers, from the warehouse as of `asOf`; all null when it could not be read or has no Visit of theirs. */
export type MemberPreferences = {
    asOf: string | null;
    favouriteOutlet: string | null;
    /** Of their Visits in the last 364 days, the share at the favourite outlet, 0 to 1. */
    favouriteOutletShare: number | null;
    mainChannel: string | null;
    mainOrderType: string | null;
    mainDayPart: string | null;
    /** The method that paid most of their Visits in the last 364 days. */
    mainPayment: OrderPaymentMethod | null;
};

/** One of a Member's orders on their profile (D14). */
export type MemberOrderRow = OrderRow & {
    /** What their Visits came to up to this one, oldest first; null for a voided order. */
    runningTotal: number | null;
    /** Its points' expiry day has come: what is left of them expired. */
    pointsExpired: boolean;
};

/** `sort`: the column it is sorted by, `-` before it for descending (`-date` by default), as `orders_sort` reads. */
export type MemberOrderPage = { rows: MemberOrderRow[]; page: number; lastPage: number; from: number; to: number; total: number; sort: string };

/** What a Member buys (slice 15, D13): `orders` are their orders not voided that kept their lines; shares are 0 to 1. */
export type MemberItems = {
    orders: number;
    top: { item: string; category: string | null; orders: number; share: number }[];
};

/** A Member's orders not voided in a month (`YYYY-MM`), the last twelve months oldest first. */
export type MemberMonth = { month: string; orders: number };

/** The Campaign Broadcast or Automation that issued an offer, or sent a message. */
export type Outreach = { kind: 'campaign' | 'automation'; name: string; href: string };

/** A copy of a Voucher in a Member's Wallet (slice 15, D3); `source` is the Offer Issue's. */
export type WalletCopy = {
    id: string;
    voucherId: number;
    voucher: string;
    status: 'held' | 'paused' | 'used' | 'expired';
    /** Null for a Direct to Wallet Voucher's copy that lasts until paused. */
    validUntil: string | null;
    issuedAt: string;
    usedAt: string | null;
    source: VoucherIssueSource | null;
    sourceName: string | null;
    outreach: (Outreach & { wentOutAt: string }) | null;
};

export type PointKind = 'earn' | 'redeem' | 'order_change' | 'expire' | 'adjust' | 'profile' | 'given_back' | 'opening' | 'referral';

/** One line of a Member's Points Ledger. `by` is the staff user, on an adjustment. */
export type PointEntry = {
    id: number;
    kind: PointKind;
    points: number;
    balanceAfter: number;
    posOrderId: string | null;
    note: string | null;
    by: string | null;
    /** On `profile`: the Campaign or Automation whose offer gave them. */
    offer: string | null;
    /** A redemption confirmed after its reservation had expired or been released. */
    late: boolean;
    recordedAt: string;
};

/** The Points panel on a Member's profile. Amounts are in sen. */
export type MemberPoints = {
    enabled: boolean;
    balance: number;
    held: number;
    available: number;
    tier: { code: string; name: string } | null;
    /** The programme's tiers, lowest first, for Change Tier (HITL 62); empty when loyalty is off. */
    tiers: { code: string; name: string }[];
    /** The tier the Member's qualifying points reach now (HITL 35): an order moves them up to it. */
    tierByPoints: string | null;
    /** Points per RM1 at their tier now, in millionths; null when loyalty is off. */
    earnRate: number | null;
    tierReviewOn: string | null;
    /** The qualifying points still to go to the next tier. */
    nextTier: { name: string; pointsToGo: number } | null;
    expiring: { points: number; on: string } | null;
    entries: { total: number; latest: PointEntry[] };
    /** The Points Ledger added up by what each entry was (slice 15, D15); signed, adding up to `balance`. */
    reconciliation: {
        earned: number;
        /** The orders that earned points: v1.1's "Earned on N Orders". */
        earnedOrders: number;
        bonuses: number;
        /** A referral's points (D5), less any taken back. */
        referrals: number;
        adjusted: number;
        /** The balance brought in from the system the Tenant used before (HITL 60). */
        opening: number;
        spentOnRewards: number;
        spentOnOrders: number;
        givenBack: number;
        takenBack: number;
        expired: number;
        balance: number;
    };
    /** Each staff adjustment, oldest first: its own line in the Points Ledger (v1.1). */
    adjustments: { id: number; points: number; by: string | null; note: string | null; recordedAt: string }[];
    /** How many months points last; null when they never expire. */
    expiryMonths: number | null;
    /** Adjust Points' reasons, in order (v1.1's list, `AdjustPointsRequest::REASONS`). */
    adjustReasons: string[];
    /** Where the points they hold can be spent as cash off a bill; empty when they cannot be now. */
    spendAsCashIn: LoyaltyChannel[];
    /** What they used their points and Vouchers on, newest first (v1.1 "Points and Vouchers Used"). */
    uses: { total: number; latest: PointsUse[] };
};

/**
 * One use of a Member's points or Vouchers: points off a bill as cash (`cashOff` in sen), points exchanged for a
 * Reward in the app, or a Voucher given to them used on an order (no points). `date` is the business day.
 */
export type PointsUse = {
    id: string;
    kind: 'cash' | 'reward' | 'voucher';
    what: string | null;
    cashOff: number | null;
    date: string;
    channel: string | null;
    points: number;
};

/**
 * A tier as it is stored: the threshold in qualifying points (HITL 35), the multiplier in basis points (12500 is 1.25×),
 * the Vouchers it gives by ID, on reaching it, in the birthday month and each month, and its perk (HITL 40).
 */
export type LoyaltyTier = {
    code: string;
    name: string;
    from_points: number;
    multiplier_bp: number;
    reward_up: number | null;
    reward_birthday: number | null;
    reward_monthly: number | null;
    perk: string | null;
};

/** A Voucher a tier may give (HITL 40), with why it can't be given now, if it can't. */
export type RewardVoucher = { id: number; name: string; problem: string | null };

/** Who Would Move (HITL 40): how many of today's Members would move into a tier being drafted, down from it, stay, or move past it. */
export type TierMoves = { up: number; down: number; stay: number; past: number };

/** How tiers are counted (HITL 35): the period, how often they're reviewed, how a Member moves down. */
export type TierPeriod = 'rolling_12' | 'calendar_year';
export type TierReview = 'monthly' | 'quarterly' | 'yearly';
export type TierMoveDown = 'one_tier' | 'qualified';

/** Where Members earn and spend points (HITL 37): the till's orders, the mini program's and the Mobile App's. */
export type LoyaltyChannel = 'pos' | 'mini_program' | 'app';

export type LoyaltySettings = {
    enabled: boolean;
    points_per_ringgit: string;
    /** Members earn points on spend (HITL 37); the programme can stay on while earning is off. */
    earn_on: boolean;
    /** The channels whose orders earn, in the order the settings show them. */
    earn_channels: LoyaltyChannel[];
    tiers: LoyaltyTier[];
    tier_period: TierPeriod;
    tier_review: TierReview;
    tier_move_down: TierMoveDown;
    /** What Members call one point and many (HITL 36): "point" and "points" until staff name them. */
    points_name_one: string;
    points_name_many: string;
    expiry_months: number | null;
    redemption_points: number;
    /** Sen per unit. */
    redemption_unit: number;
    minimum_units: number;
    /** Members may spend points as a cash discount, through the consumer API: never at the till. */
    points_to_cash: boolean;
    /** The most of an order's amount due points may pay, in percent, 1 to 100. */
    spend_max_share: number;
    /** Where points are spent as money off: the mini program and the Mobile App. */
    spend_channels: Exclude<LoyaltyChannel, 'pos'>[];
    /** Members may claim vouchers with points in the Mobile App (Rewards). */
    points_to_voucher: boolean;
};

export type ProgrammeSetting = keyof LoyaltySettings;

/** A saved version of the programme, and what it changed. */
/** A saved version: `startsOn` is the business day it starts on (HITL 39); one that waits may still be cancelled. */
export type ProgrammeVersion = { version: number; enabled: boolean; changed: ProgrammeSetting[]; by: string | null; at: string; startsOn: string; status: 'started' | 'waiting' | 'cancelled' };

/** The change saved to start on a later day, with the settings it changes from the rules in force. */
export type WaitingProgramme = { version: number; startsOn: string; programme: LoyaltySettings; changed: ProgrammeSetting[]; by: string | null; at: string };

/** A Segment in the list. `savedBy` is null when Genie saved it, for a Prebuilt Segment. */
/** When in the day a Visit was, in Malaysian time (slice 12, D14). */
export type DayPart = 'breakfast' | 'lunch' | 'tea' | 'dinner' | 'supper';

/** A Segment on Compare, with its latest run's figures (slice 12, D13). */
export type SegmentCompareRow = {
    id: number;
    name: string;
    prebuilt: boolean;
    /** The latest run's Members; null before the first run. */
    members: number | null;
    /** Of all the Tenant's Members; null when the warehouse couldn't be read. */
    share: number | null;
    /** The latest run's as-of date. */
    asOf: string | null;
    /** The latest run used an older version: the next run catches up. */
    olderVersion: boolean;
    /** Whether the latest run recorded Compare's figures; runs before slice 12c didn't. */
    figures: boolean;
    visitsPerMonth: number | null;
    /** In sen; null without a Visit. */
    spendPerVisit: number | null;
    /** In sen: what its Members spent in an average month of the 91 days. */
    salesPerMonth: number | null;
    mainDayPart: DayPart | null;
    /** The order channels with about a tenth of its Visits or more, most first; null before runs recorded them. */
    mainChannels: string[] | null;
};

/** All the Tenant's Members over the same 91 days: the value map's quadrant lines (D15). */
export type SegmentBaseline = { members: number; visitsPerMonth: number | null; spendPerVisit: number | null; salesPerMonth: number };

/** A Visit Cadence: a Rhythm's Members on the as-of date, every Member in one. */
export type SegmentCadence = {
    key: 'weekly' | 'fortnightly' | 'monthly' | 'occasional' | 'not_known_yet';
    members: number;
    /** In sen. */
    salesPerMonth: number;
    /** Its Prebuilt Segment, or the builder filled in; null without segments.build. */
    href: string | null;
};

/** A row of All Segments: the Segment, its latest version, the Campaigns that send to it and its latest run's figures. */
/** What a Prebuilt Segment is about (HITL 21); the Tenant's own have none. */
export type SegmentFamily = 'lifecycle' | 'value' | 'rhythm' | 'order_channel' | 'location' | 'loyalty' | 'data_quality';

export type SegmentRow = {
    id: number;
    name: string;
    description: string | null;
    prebuilt: boolean;
    family: SegmentFamily | null;
    archived: boolean;
    rules: SegmentRules;
    version: number;
    savedAt: string;
    savedBy: string | null;
    /** Campaigns with a send to it that was not cancelled, and the Automation whose trigger reaches its Members. */
    uses: number;
    /** Null before its first run, and once archived. */
    members: number | null;
    share: number | null;
    visitsPerMonth: number | null;
    /** In sen. */
    spendPerVisit: number | null;
    /** In sen: what its Members spent in an average month of the 91 days. */
    salesPerMonth: number | null;
    mainDayPart: DayPart | null;
    /** The order channels with about a tenth or more of its run's visits, most first; null before a run counted them. */
    mainChannels: string[] | null;
};

export type SegmentDetails = { id: number; name: string; description: string | null; prebuilt: boolean; archived: boolean };

export type SegmentVersionRow = { version: number; by: string | null; at: string };

/** A Segment's figures as at a day (Segment Performance's, for one Segment). Money in sen; all but Members null before slice 12c's runs. */
export type SegmentFigure = 'members' | 'visitsPerMonth' | 'spendPerVisit' | 'salesPerMonth' | 'roomToGrow';

export type SegmentFigures = Record<SegmentFigure, number | null>;

/** The Segment page's Segment Trend: each day of the period as at its latest run, the period before as long, and the tiles' two days. */
export type SegmentTrendData = {
    days: string[];
    series: Record<SegmentFigure, (number | null)[]>;
    previous: Record<SegmentFigure, (number | null)[]> | null;
    now: SegmentFigures | null;
    before: SegmentFigures | null;
    /** The Segment has never run and is not archived: its first run, queued as it was saved, is on its way. */
    firstRun: boolean;
};

/** Who matches, by tier or preferred order channel, with their Visits and what they paid over the last 91 days (sen). */
export type SegmentBreakdownRow = { key: string | null; members: number; visits: number; collected: number };

/** A Campaign Broadcast that sends, or sent, to the Segment. */
/** A send to the Segment: its Campaign, and its channels in the order each Member is tried (ADR-046), or null for an offer alone. */
/** A row of a Segment's Used In: a Campaign send to it, or the Automation whose trigger reaches its Members. */
export type SegmentUse =
    | {
          key: string;
          kind: 'campaign';
          /** The Campaign's. */
          id: number;
          name: string;
          status: BroadcastStatus;
          /** Its place among the Campaign's sends, as the Campaign's page names it. */
          send: { no: number | null; followUp: boolean };
          /** When it goes or went out. */
          at: string;
          messaged: number | null;
      }
    | {
          key: string;
          kind: 'automation';
          id: number;
          name: string;
          status: 'on' | 'off';
          send: null;
          /** The day it first sent, or was switched on; null for neither. */
          at: string | null;
          /** Members its runs have messaged. */
          messaged: number;
      };

export type FactKey =
    | 'last_visit'
    | 'first_visit'
    | 'visits'
    | 'spend'
    | 'average_spend'
    | 'visit_cadence'
    | 'usual_gap_days'
    | 'lifecycle_stage'
    | 'favourite_outlet'
    | 'main_channel'
    | 'main_order_type'
    | 'main_day_part'
    | 'visited_outlet'
    | 'top_outlet_share'
    | 'tier'
    | 'tier_reached'
    | 'points_balance'
    | 'points_earned'
    | 'points_redeemed'
    | 'points_expiring'
    | 'birthday_month'
    | 'joined'
    | 'joined_outlet'
    | 'consent'
    | 'profile_complete';

export type OperatorKey = 'within' | 'not_within' | 'never' | 'gte' | 'lte' | 'eq' | 'between' | 'in' | 'not_in' | 'unknown' | 'current_month' | 'granted' | 'not_granted' | 'yes' | 'no';

/** Whether a condition takes a number of days: never, when staff choose (none means ever), or always. */
export type FactWindow = 'none' | 'optional' | 'required';

export type CatalogueFact = { key: FactKey; operators: { key: OperatorKey; window: FactWindow }[]; maxDays: number; maxNumber: number };

/** One test of a fact. Amounts are in sen, the top outlet's share in percent. */
export type SegmentCondition = {
    fact: FactKey;
    operator: OperatorKey;
    value?: number | number[] | string[] | string;
    days?: number;
};

/** Every line must match; a group matches when any one of its conditions does. */
export type SegmentLine = SegmentCondition | { any: SegmentCondition[] };

export type SegmentRules = { all: SegmentLine[] };

export type LifecycleStage = 'never_visited' | 'active' | 'lapsing' | 'at_risk' | 'dormant';

/** The values the builder offers: those in the Tenant's facts, and the programme's tiers. */
export type SegmentChoices = {
    outlets: string[];
    channels: string[];
    orderTypes: string[];
    stages: LifecycleStage[];
    /** Every Day Part, in the day's order. */
    dayParts: string[];
    consentChannels: Channel[];
    tiers: { code: string; name: string }[];
};

/** The live panel. All null before the first refresh; `sample` is null for staff who see counts only. */
/** A Member in the builder's Matching Members list: who, and what the facts say of them. Spend in sen. */
export type SegmentSampleMember = {
    id: string;
    name: string | null;
    phone: string;
    lastVisitOn: string | null;
    stage: LifecycleStage | null;
    /** Over all time (the Segment page's Members). */
    visits: number;
    /** Over the 90 days to the as-of date (the builder's Visits (90d), HITL 23). */
    recentVisits: number;
    spend: number;
    /** Whether any channel reaches them. */
    reachable: boolean;
};

/**
 * A Member a search found outside the Segment: an anonymised account, or the index of the first rule line they fail
 * (null when the facts do not have them yet); when that line is one condition, it too, with their own value of it.
 */
export type SegmentOutsideMember = {
    id: string;
    name: string | null;
    phone: string;
    anonymised: boolean;
    line: number | null;
    condition: SegmentCondition | null;
    value: boolean | number | string | string[] | null;
};

export type SegmentPreview = {
    asOf: string | null;
    members: number | null;
    reachable: Record<Channel, number> | null;
    /** Members at least one channel reaches. */
    anyChannel: number | null;
    /** What the matching Members have paid over all time, on average, in sen (Average Lifetime Spend). */
    averageSpend: number | null;
    /** Null without members.view_personal; the matching Members a search found, when there is one. */
    sample: SegmentSampleMember[] | null;
    /** Only when a search found no matching Member. */
    outside: SegmentOutsideMember[] | null;
};

/** What the pages need to count a text the way the server does (slice 9, D12; K2c). */
export type SmsComposer = {
    brand: string;
    /** What every marketing SMS starts with: `RM0 {brand}: `, the brand filled in. */
    head: string;
    /** The opt-out link line each Member's SMS ends with, its code a sample (slice 9d). */
    optOut: string;
    perPart: number;
    /** The parts one SMS may run to, the opt-out link included. */
    maxParts: number;
};

/** A phone the fake SMS or WhatsApp gateway took messages for, newest first. */
export type FakePhoneConversation = {
    phone: string;
    messages: { id: string; text: string; at: string }[];
};

/** A phone the fake push gateway took pushes for, and the Member signed in on it now. */
export type FakePhoneDevice = {
    token: string;
    platform: 'android' | 'ios';
    member: string | null;
    rejected: boolean;
    pushes: { id: string; title: string; body: string; opens: string | null; at: string }[];
};

/** Vouchers (slice 7; ADR-041). Amounts are in sen; dates and times are Malaysian. Null lists mean any. */
export type DiscountType = 'amount' | 'percent';

/** The line-level kinds (v1.1's Buy 1 Free 1, Buy X Get Y, Free item, Member price, Bundle), worked out on the app's order lines. */
export type VoucherLineKind = 'buy_1_free_1' | 'buy_x_get_y' | 'free_item' | 'member_price' | 'bundle';

/**
 * A discount, off the bill (or menu items) before tax; cash, a payment method after tax (ADR-041); bonus points,
 * extra points on the order (or menu items) at the base rate (HITL 27); or a line-level kind (V13a).
 */
export type VoucherKind = 'discount' | 'cash' | 'bonus_points' | VoucherLineKind;

export type VoucherStatus = 'draft' | 'active' | 'paused' | 'ended';

/**
 * `fixed`: the Voucher's days. `days`: each copy for `days` days from its issue. `month_end`: each copy to the end of its issue month, or of the birthday's month for a birthday Automation's.
 * `until_paused`: a Direct to Wallet Voucher with no last day, from its first day until paused or ended (ADR-049).
 */
export type VoucherValidityMode = 'fixed' | 'days' | 'month_end' | 'until_paused';

export type VoucherOrderType = 'dine_in' | 'pickup' | 'delivery';

/** A time in the day a Voucher can be used: HH:MM, Malaysian, from `starts_at` until `ends_at` (not included; 24:00 is midnight). */
export type VoucherTimeWindow = { starts_at: string; ends_at: string };

export type VoucherTerms = {
    kind: VoucherKind;
    /** Null for a cash or a bonus points voucher. */
    discount_type: DiscountType | null;
    amount: number | null;
    percent: number | null;
    max_discount: number | null;
    min_spend: number;
    /** Null only on a Draft that has none yet (ADR-041 §3); `valid_until` also for Until Paused. */
    valid_from: string | null;
    valid_until: string | null;
    outlet_ids: string[] | null;
    order_types: VoucherOrderType[] | null;
    /** ISO days of the week, 1 for Monday. */
    days: number[] | null;
    /** Up to three times in the day on each of `days` (v1.1's Add Time), by start; null for all day. */
    times: VoucherTimeWindow[] | null;
    /** Not on the public holidays most states keep (v1.1's Not on Public Holidays). */
    not_on_public_holidays: boolean;
    /** A discount's or bonus points' menu items; null for the whole bill. */
    menu_item_ids: string[] | null;
    /** The most times one Member uses it in `uses_period` (HITL 31); null for no limit but the copies they hold. */
    uses_per_member: number | null;
    uses_period: VoucherUsesPeriod;
    /** Whether it can be used with other Vouchers on the same order. */
    stackable: boolean;
    /** Bonus points' multiplier in percent, 200 for ×2 points (HITL 27); null for the other kinds. */
    points_multiplier: number | null;
    /** Who can use it (v1.1's Who Can Use It): every Member, or the Members on `tier_codes` or in `segment_ids` now. */
    who_can_use: VoucherWhoCanUse;
    tier_codes: string[] | null;
    segment_ids: number[] | null;
    /** A line-level Voucher's items: one, or a Bundle's 2 to 20; null for the other kinds. */
    deal_item_ids: string[] | null;
    /** Buy X Get Y's item got. */
    get_item_id: string | null;
    /** Buy X Get Y's units bought and got. */
    buy_qty: number | null;
    get_qty: number | null;
    /** Buy X Get Y's percent off the units got; null when they are free. */
    get_percent: number | null;
    /** In sen, a Member price's or a Bundle's price. */
    deal_price: number | null;
};

export type VoucherWhoCanUse = 'all' | 'tiers' | 'segments';

/** Who can use a Voucher, by name: its tiers' or Segments' in the order chosen; none for all Members. */
export type VoucherWhoCanUseNames = { kind: VoucherWhoCanUse; names: string[] };

/**
 * Who Can Use It's choices in the builder, each with its Members now (the hint "N members can use it today"): the
 * Tenant's Members, the programme's tiers, and the Segments (with their last run's Members; null before the first run).
 */
export type VoucherAudience = {
    members: number;
    tiers: { code: string; name: string; members: number }[];
    /** Each Segment's Members as of its last run, null before its first; one archived since the Voucher named it is marked. */
    segments: { id: number; name: string; members: number | null; archived: boolean }[];
};

/**
 * Eligible Items' and Outlets' choices: what the Tenant's orders carry, each by name, or by its ID until the POS sends
 * names; an item under its category when the order lines carried one. Null once the terms are fixed.
 */
export type VoucherChoices = {
    items: { id: string; name: string; category: string | null }[];
    outlets: { id: string; name: string }[];
};

/** The period a Voucher's uses per Member are counted in, in Malaysian time; a week runs Monday to Sunday. */
export type VoucherUsesPeriod = 'total' | 'day' | 'week' | 'month';

/** Copies issued and used, copies held on an order now, and the discount completed orders took (sen). */
export type VoucherCounts = { issued: number; used: number; held: number; discount: number };

/** Where a Voucher is in its life, worked out on the server (VoucherStage, HITL 104; prototype v1.1 `statusOf`). */
export type VoucherStageKey = 'draft' | 'ready' | 'scheduled' | 'running' | 'paused' | 'ended';

/** A Voucher's stage with its note: a Scheduled one's start (its first day, or its Campaign's first send). */
export type VoucherStageInfo = { key: VoucherStageKey; startsOn: string | null; campaign: string | null };

export type VoucherRow = {
    id: number;
    name: string;
    kind: VoucherKind;
    /**
     * `wallet`: Direct to Wallet, every eligible Member has it while it is active (ADR-049); `promo_code`: Members collect
     * it with a promo code (ADR-050).
     */
    distribution: 'catalogue' | 'wallet' | 'promo_code';
    status: VoucherStatus;
    stage: VoucherStageInfo;
    terms: VoucherTerms;
    validity: { mode: VoucherValidityMode; days: number | null };
    /** Null for no cap. Copies in total and per Member, and uses at one outlet in a day (HITL 31). */
    caps: { total: number | null; perMember: number | null; perOutletDaily: number | null };
    who: VoucherWhoCanUseNames;
    ended: boolean;
    expired: boolean;
    issuedAt: string | null;
    /** Whether only its name and caps change now: once issued, or a Direct to Wallet one once in Wallets (Voucher::termsFixed). */
    termsFixed: boolean;
    /** When staff ended it; null for one that has not ended, or ended only by its last day passing. */
    endedAt: string | null;
    counts: VoucherCounts;
};

/**
 * All Vouchers' row: how the Voucher is given (its issues' sources; `reward` also while a Reward in the shop offers it),
 * the Segments its issues went to, the points prices of the Rewards in the shop that offer it, and its figures in the
 * chosen dates (none before the first POS Order).
 */
export type VoucherListRow = VoucherRow & { givenThrough: VoucherIssueSource[]; segments: string[]; pointsPrices: number[]; figures: VoucherListFigures | null };

/**
 * A Voucher's figures in the chosen dates, as Voucher Performance counts them (prototype v1.1 `voucher-model.js` `FIG`):
 * sales and discount in sen; a share null with nothing to count it on; New Members, Won Back and Regulars null without
 * the Members' stages. Points Spent from the ledger; Outstanding as at the as-of day, whatever the dates.
 */
export type VoucherListFigures = {
    issued: number;
    used: number;
    useRate: number | null;
    discount: number;
    sales: number;
    roi: number | null;
    users: number;
    new: number | null;
    wonBack: number | null;
    regular: number | null;
    back30: number | null;
    back60: number | null;
    pointsSpent: number;
    /** Null for a Direct to Wallet Voucher, as is its Use Rate (ADR-049). */
    outstanding: number | null;
};

export type VoucherDetails = VoucherRow & { description: string | null; issuable: boolean; promo: VoucherPromo | null };

/** Shared: one code for all Members; Unique: single-use codes (ADR-050). */
export type VoucherPromoKind = 'shared' | 'unique';

/** Who Can Collect the Code (v1.1's builder): any Member, or only new or only existing ones. */
export type VoucherPromoWho = 'any' | 'new' | 'existing';

/**
 * A promo Voucher's Promo Code (v1.1 `voucher-builder.html`): its shared code, or its first batch's count of unique
 * codes with their prefix and suffix, and who can collect it. A draft's as typed, so any may be missing.
 */
export type VoucherPromo = {
    kind: VoucherPromoKind;
    code: string | null;
    count: number | null;
    prefix: string | null;
    suffix: string | null;
    who: VoucherPromoWho;
};

/** Where staff share a batch of codes (Add Voucher Codes' Where it will be shared). */
export type VoucherCodePlace = 'instagram' | 'facebook' | 'tiktok' | 'influencer' | 'posters' | 'other';

/**
 * A Code Batch (v1.1 `voucher.html` Codes tab), the newest first: the builder's first batch (`place` null, `first`), or
 * one Add Voucher Codes made for a place; a code of its own for "e.g."; its copies used and those on a Member's first
 * order (New Members).
 */
export type VoucherCodeBatchRow = {
    id: number;
    kind: VoucherPromoKind;
    place: VoucherCodePlace | null;
    prefix: string | null;
    suffix: string | null;
    codes: number;
    example: string | null;
    first: boolean;
    used: number;
    newMembers: number;
    createdAt: string;
};

/** The Voucher page's: how Members get it, each way once (the header's Distribution). */
export type VoucherPageDetails = VoucherDetails & { givenThrough: VoucherIssueSource[] };

/**
 * How a new Voucher reaches Members (v1.1's Distribution, step 5): saved to the catalogue, a Reward for points, Direct
 * to Wallet, or collected with a promo code.
 */
export type VoucherDistribution = 'catalogue' | 'points' | 'wallet' | 'promo_code';

/**
 * A Draft's builder choices that have no column (ADR-041 §3): how Members get it, and Redeem with Points' price,
 * redemptions per Member (null for Unlimited) and last day to redeem.
 */
export type VoucherDraftState = {
    distribution: VoucherDistribution | null;
    points: number | null;
    redemptions_per_member: number | null;
    redeem_until: string | null;
    /** When It Can Be Used left unfinished (times that overlap or end before they start), in place of the terms' days and times. */
    when: { days: number[]; times: VoucherTimeWindow[] } | null;
    /** Choose Outlets with none ticked yet, which the terms can't hold (no outlets is every outlet). */
    choose_outlets: boolean;
    /** Order Types with none ticked yet, which the terms can't hold (none is every type). */
    no_order_types: boolean;
    /** Promo Code as typed; null unless it is collected with one. */
    promo: VoucherPromo | null;
    /** A Buy X Get Y left At a Discount with no percent yet ('percent'), which its terms can't hold (no percent is Free); else null. */
    get_kind: 'percent' | null;
};

/** A Draft's page (v1.1 `voucher-draft.html`): when it was last saved, and whether Delete Draft can remove it (never issued, nothing names it). */
export type VoucherDraftDetails = VoucherDetails & { savedAt: string; deletable: boolean };

/** A Reward that offers a created Voucher for points, which Edit's Distribution shows and links to. */
export type VoucherRewardLink = { id: number; name: string; points: number; active: boolean };

/**
 * A Campaign launched with a Voucher, or an Automation that gives it (Campaigns Sending It, `voucher.html`): its state
 * (a Campaign's status; an Automation's on or off), a Campaign's timing, and the copies they issued and those used.
 */
export type VoucherCarrierRow = {
    kind: 'campaign' | 'automation';
    id: number;
    name: string;
    status: string;
    timing: string | null;
    repeat: string | null;
    issued: number;
    used: number;
};

/**
 * `segment` for slice 7's issues by staff; since slice 10 a Campaign or an Automation issues; `reward` for a Reward's
 * exchanges (slice 13d); `wallet` for a Direct to Wallet Voucher's copies, made as orders hold it (ADR-049);
 * `promo_code` for copies Members collect with a code (ADR-050).
 */
export type VoucherIssueSource = 'segment' | 'campaign' | 'automation' | 'reward' | 'test' | 'tier' | 'referral' | 'wallet' | 'promo_code';

/** A Test Phone Send to Test Members can put a Voucher in (HITL 63): only a Member's has a Wallet. */
/** A Test Phone in Send to Test Members: `preselected` ticks it to begin with, when a Member has it (HITL 73). */
export type VoucherTestPhone = { id: number; name: string | null; phone: string; member: boolean; preselected: boolean };

export type VoucherIssueRow = {
    id: number;
    source: VoucherIssueSource;
    sourceName: string;
    members: number;
    issued: number;
    alreadyHeld: number;
    /** An Automation run's Members left out once the cap was reached. */
    capped: number;
    /** Members left out as they had their per-Member limit. */
    atLimit: number;
    /** Members left out as they are not among those who can use it (its tiers or Segments). */
    notEligible: number;
    by: string | null;
    at: string;
};

/** A Voucher Trend figure (CDP hi-fi v1.0 `voucher.html`); money in sen, Voucher ROI as a ratio. */
export type VoucherFigure = 'used' | 'discount' | 'sales' | 'roi';

export type VoucherFigures = Record<VoucherFigure, number | null>;

/** A picked Voucher's Voucher Trend over the same days; null before its first issue. */
export type ComparedVoucher = { id: number; name: string; series: Record<VoucherFigure, (number | null)[]> };

/** A Breakdown row: an order channel or an outlet ID, its uses and the discount they took. */
export type VoucherBreakdownRow = { key: string; used: number; discount: number };

/** A Voucher's Performance tab, live from the POS Orders that used it, over the period. */
export type VoucherPerformanceData = {
    /** Null on days before its first issue. */
    series: Record<VoucherFigure, (number | null)[]>;
    /** The period before, as long; null when it started after that period ended. */
    previous: Record<VoucherFigure, (number | null)[]> | null;
    now: VoucherFigures;
    before: VoucherFigures | null;
    /** Uses by who made them; null when the warehouse's stage history could not be read. */
    who: { new: number; wonBack: number; regular: number } | null;
    /** Its uses, by when the Member next ordered with no Voucher. */
    repeat: { within30: number; within60: number; notBack: number; tooSoon: number };
    breakdown: { channel: VoucherBreakdownRow[]; outlet: VoucherBreakdownRow[] };
};

/**
 * A Voucher's figures since its first issue. `redeemed`, for a Voucher Rewards give (v1.1's Claim with points): the
 * Rewards with their prices, the copies exchanged for points, and the points spent on them.
 */
export type VoucherProfile = {
    startedOn: string | null;
    issued: number;
    used: number;
    useRate: number | null;
    /** Null for a Direct to Wallet Voucher, as is its Use Rate (ADR-049). */
    outstanding: number | null;
    redeemed: { rewards: { id: number; name: string; points: number }[]; redemptions: number; pointsSpent: number } | null;
    /** A promo Voucher's uses on a Member's first order (v1.1's New Members); null for any other. */
    newMembers: number | null;
};

/**
 * How a Voucher is given: each Campaign, Automation, Reward or staff issue, by name; a Campaign's, Automation's or
 * Reward's ID, for its link, and a Reward's price.
 */
export type VoucherDistributionRow = { source: VoucherIssueSource; name: string | null; id: number | null; points: number | null };

/** The Tenant's Voucher settings (ADR-041). */
export type VoucherSettings = { with_promotions: boolean; points_on_cash_vouchers: boolean; alert_emails: string[] };

/** Rewards (slice 13d): a Voucher offered for points in the mobile app's reward shop. */
export type RewardTier = {
    code: string;
    /** Null when the loyalty programme no longer has the Tier: it matches no one (13e, D9). */
    name: string | null;
};

export type RewardRow = {
    id: number;
    name: string;
    points: number;
    active: boolean;
    /** Active, not past its last day, and its Voucher can still be issued. */
    onSale: boolean;
    /** How many times one Member can redeem it; null for no limit (HITL 45). */
    redemptionsPerMember: number | null;
    /** Its last day to redeem, YYYY-MM-DD in Malaysian time; null for its Voucher's last day. */
    redeemUntil: string | null;
    /** Null for every Member; otherwise the Tiers whose Members can exchange it (13e, D8). */
    tiers: RewardTier[] | null;
    voucher: {
        id: number;
        name: string;
        kind: VoucherKind;
        terms: VoucherTerms;
        validity: { mode: VoucherValidityMode; days: number | null };
        ended: boolean;
        expired: boolean;
        status: VoucherStatus;
        stage: VoucherStageKey;
        soldOut: boolean;
    };
    /** Copies exchanged and used, and the points spent on them: each exchange at the price it was made at. */
    counts: { exchanged: number; used: number; spent: number };
};

export type RewardDetails = RewardRow & { description: string | null };

/** A Tier of the loyalty programme now, which a Reward can be limited to. */
export type ProgrammeTierOption = { code: string; name: string };

export type OfferableVoucher = { id: number; name: string; description: string | null; terms: VoucherTerms };

/** A Campaign's or an Automation's offer (slice 13g, D23): a Voucher, or points for a complete profile. */
export type OfferKind = 'voucher' | 'profile';

/** An offer as pages show it. */
export type OfferShown = {
    kind: OfferKind;
    /** Its kind, null when the Voucher cannot be read. */
    /** `type`: its kind as staff name it (`voucherTypeOf`), for the links row's tip. */
    voucher: { id: number; name: string; kind: VoucherKind | null; type?: VoucherType | null } | null;
    points: number | null;
    /** How many days a profile offer is open, from the day it goes out. */
    days: number | null;
    /** A Voucher's copies left under its cap (ADR-041); absent for no cap. */
    copiesLeft?: number;
};

/** Campaigns (slice 10): since slice 10b a name and an optional offer, and the Broadcasts that carry it (D1). */
export type BroadcastStatus = 'scheduled' | 'sending' | 'sent' | 'cancelled' | 'failed';

/**
 * A Campaign's or an Automation's results (slice 11): money in sen, from orders that used a Voucher copy it issued,
 * as of the last Closed Day. Points are valued at the programme's redemption rate now (slice 13g, D19).
 */
export type CampaignResult = {
    /** Null for none, or an Automation's runs with different offers. */
    offer: OfferKind | null;
    vouchers_issued: number;
    orders: number;
    sales: number;
    voucher_discount: number;
    /** What the Members' cash Vouchers paid for. */
    cash_voucher_paid: number;
    messaging_cost: number;
    members_reached: number;
    already_complete: number;
    /** A profile offer's Members who earned its points, and their share of those it reached. */
    completed: number;
    completion_rate: number | null;
    points_given: number;
    /** What the profile points are worth. */
    points_cost: number;
    /** The Voucher discount, the points and the messaging cost. */
    cost: number;
    cost_per_completion: number | null;
    /** Overall ROI (HITL 93): (sales before the discount − cost) ÷ cost; null without a cost, or for a profile offer. */
    roi: number | null;
};

/** An Automation's trigger (K8a): one Automation each per Tenant. */
export type AutomationTrigger = 'welcome' | 'profile_completed' | 'first_order' | 'birthday' | 'points_expiring' | 'near_tier' | 'tier_up' | 'lapsed';

/** When it goes out after its trigger, with `timingValue` in days or near tier's %. */
export type AutomationTiming = 'right_away' | 'days_after' | 'days_before' | 'on_the_day' | 'month_start' | 'within';

/** The Tenant's Messaging Rules (D10): quiet hours as HH:MM, Malaysian, and the frequency cap. */
export type MessagingRules = { quiet_from: string; quiet_until: string; cap_messages: number; cap_days: number; channel_order: ('whatsapp' | 'sms' | 'push')[] };

/** This month's messaging spend on one channel (Message Credits, K4): sen, as billed, and at this pace by the month's end. */
export type ChannelSpend = { channel: 'whatsapp' | 'sms' | 'push'; messages: number; parts: number | null; sen: number; pace: number };

/** A Member's Usual Gap in the Prebuilt Segments' bands (slice 12, D9). */
export type Rhythm = 'weekly' | 'fortnightly' | 'monthly' | 'occasional' | 'not_known_yet';

/** The days a customer analytics page reports on (slice 12, D7, D12). */
/** A Voucher Performance figure over every Voucher, point by point for the cards' spark lines and Compare with. */
export type VoucherOverviewFigure = 'issued' | 'useRate' | 'used' | 'discount' | 'sales' | 'roi';

/** Every Voucher's figures in a period: the uses' and the copies issued in it, with the share of those used by now. */
export type VoucherOverviewTotals = { used: number; discount: number; sales: number; roi: number | null; issued: number; useRate: number | null };

/** Uses by who made them. */
export type VoucherWho = { new: number; wonBack: number; regular: number };

/** A Voucher issued or used in the chosen dates, with its own figures, by the same rules as its page. */
export type VoucherOverviewRow = VoucherOverviewTotals & {
    id: number;
    name: string;
    kind: VoucherKind;
    status: VoucherStatus;
    /** Members who used it. */
    users: number;
    who: VoucherWho | null;
    /** Its uses whose Member's next order could be judged. */
    judged: number;
    /** Of those uses, the share followed by an order with no voucher within 30 and within 60 days. */
    back30: number | null;
    back60: number | null;
};

/** Voucher Performance (CDP hi-fi v1.0 `voucher-performance.html`, HITL 3 group A). */
export type VoucherOverview = {
    series: Record<VoucherOverviewFigure, (number | null)[]>;
    now: VoucherOverviewTotals;
    before: VoucherOverviewTotals | null;
    /** Null when the warehouse's stage history could not be read. */
    who: VoucherWho | null;
    repeat: { within30: number; within60: number; notBack: number; tooSoon: number };
    /** The most used first. */
    vouchers: VoucherOverviewRow[];
};

/** A Voucher Performance figure with a page of its own (`vouchers-used.html` and the rest). */
export type VoucherMeasure = 'used' | 'discount' | 'sales' | 'roi';

/** What a part of the uses came to: its uses, their discount, their orders' sales, and the sales of those that took a discount (what Voucher ROI counts). */
export type VoucherParts = { used: number; discount: number; sales: number; discountedSales: number };

/** A part of the uses (a Voucher, order channel, outlet or way of giving) in the chosen dates and the period before. */
export type VoucherPartRow = { key: string; now: VoucherParts; before: VoucherParts | null };

/** A Voucher Performance figure's page (HITL 3 group A, A1b): every figure day by day in both periods, and the parts. */
export type VoucherMeasureReading = {
    series: Record<VoucherOverviewFigure, (number | null)[]>;
    /** The period before, day N under day N; null with no comparison. */
    previous: Record<VoucherOverviewFigure, (number | null)[]> | null;
    now: VoucherOverviewTotals;
    before: VoucherOverviewTotals | null;
    /** The most used now first. `voucher` by Voucher ID, `outlet` by outlet ID, `source` by how the copy was given. */
    breakdown: Record<'voucher' | 'channel' | 'outlet' | 'source', VoucherPartRow[]>;
};

/**
 * Campaign Performance's sums over some sends and the figures made from them (K9): money in sen; a rate or an ROI null
 * where it has nothing to be over.
 */
export type CampaignTotals = {
    sends: number;
    messaged: number;
    /** Members messaged by what asks for an order: not an Announcement, not a profile offer. */
    asked: number;
    ordered: number;
    optOuts: number;
    rate: number | null;
    sales: number;
    /** The Voucher discount, with what cash vouchers paid. */
    discount: number;
    messaging: number;
    /** Points given, at their cash value. */
    points: number;
    cost: number;
    roi: number | null;
    messagingRoi: number | null;
    voucherRoi: number | null;
};

/** The figures a Campaign Performance trend line can draw. */
export type CampaignFigure = 'messaged' | 'ordered' | 'optOuts' | 'rate' | 'sales' | 'cost' | 'roi' | 'messagingRoi' | 'voucherRoi';

/** A Campaign (`c12`) or an Automation (`a3`) in Campaign Performance. */
export type CampaignOutreachRow = { key: string; name: string; automation: boolean; href: string; sales: number; cost: number; roi: number | null };

export type CampaignChannelRow = CampaignTotals & { channel: 'whatsapp' | 'sms' | 'push'; sent: number };

export type CampaignOverview = {
    now: CampaignTotals;
    /** Null when the period before sent nothing, or the first order cuts it. */
    before: CampaignTotals | null;
    /** Each figure as a running total to the end of each point; null before the first point with anything. */
    spark: Record<CampaignFigure, (number | null)[]>;
    outreach: CampaignOutreachRow[];
    /** Messaging cost by Campaign channel, the Automations' as one. */
    messaging: { whatsapp: number; sms: number; push: number; automations: number };
    channels: CampaignChannelRow[];
};

export type CampaignMeasure = 'members-messaged' | 'response-rate' | 'attributable-sales' | 'total-cost' | 'overall-roi';

/**
 * A breakdown's tab: `channel` (Broadcast Channels: whatsapp, sms, push, `offer` for what a Campaign brought in and
 * cost with no message, `automations`), `outreach` (Campaigns), `type` (once, repeating, automation), `goal`, `segment`
 * (`s12`, `none`, or an Automation's `t:<trigger>`) and `cost` (messaging, discount, points).
 */
export type CampaignPart = 'channel' | 'outreach' | 'type' | 'goal' | 'segment' | 'cost';

export type CampaignPartRow = { key: string; name?: string; href?: string; now: CampaignTotals; before: CampaignTotals | null };

export type CampaignMeasureReading = {
    now: CampaignTotals;
    before: CampaignTotals | null;
    series: Record<CampaignFigure, (number | null)[]>;
    previous: Record<CampaignFigure, (number | null)[]> | null;
    /** Response Rate's Average of All: the last 364 days' rate. */
    average: number | null;
    breakdown: Partial<Record<CampaignPart, CampaignPartRow[]>>;
};

/** Compare campaigns' list: a Campaign that has sent, with the days it ran, or an Automation that has run. */
export type CampaignPick = { key: string; name: string; automation: boolean; from: string | null; until: string | null };

export type ComparedCampaign = { key: string; name: string; series: Record<CampaignFigure, (number | null)[]> };

export type AnalyticsPeriod = {
    days: number;
    /** The day every preset ends by (the as-of date), which tells a preset from dates picked. */
    today: string;
    start: string;
    end: string;
    cut: boolean;
    /** The Tenant's first order's day: nothing before it has data. */
    firstDay: string;
    dayBefore: string | null;
    /** The compare range that flows compare with; null when it starts before the first order. */
    previous: { start: string; end: string } | null;
    /** What the period is compared with (W16b): the mode, Match By and the compare dates, whether or not they have data. */
    compare: { mode: 'previous' | 'year' | 'custom'; align: 'weekday' | 'date'; start: string; end: string };
    /** The URL's short form of the period (`period`, `compare`, `align`), each only where it differs from the default. */
    query: Record<string, string>;
    /** How much of the period each point of a trend or spark line covers (HITL 54, the Dashboard's rule). */
    interval: TrendInterval;
    /** Each point's first and last day; a reading's series has a value for each, the period before's point by point. */
    points: { start: string; end: string }[];
};

export type TrendInterval = 'day' | 'week' | 'month' | 'year';

/** What every customer analytics page reads first: nothing more before the first build or the Tenant's first order. */
export type AnalyticsBase = { unavailable: boolean; asOf: string | null; firstOrderOn: string | null; period: AnalyticsPeriod | null };

/** Where *Save as Segment* goes: the Segment with the same rules, or the builder filled in (slice 12, D10). */
export type BucketLink = { href: string; existing: boolean };

export type LifecycleStageRow = {
    key: LifecycleStage;
    members: number;
    share: number | null;
    /** On the day before the period; null when the first order cuts it. */
    previous: number | null;
    /** At the end of each day of the period. */
    trend: number[];
};

/** Member Trends' flows in the period, and in the one before it (null when the first order cuts it). */
export type LifecycleTrends = {
    newMembers: { now: number; was: number | null; series: number[] };
    /** Of the Members who joined in the 30 days before the dates, the share with a second order within 30 days of joining; null when none joined. */
    /** `series`: the rate at each point of the trend, null where none joined (v1.1's spark). */
    secondOrderRate: { now: number | null; was: number | null; joined: number; series: (number | null)[] };
    /** App Users (HITL 14): the Unique Members who also used the Mobile App in the dates; null without the Mobile App. */
    funnel: { orders: number; memberOrders: number; members: number; appUsers: number | null };
};

export type JoinCohort = { month: string; members: number; months: ({ visited: number; share: number } | null)[] };

export type RecencyDistribution = {
    /** Days quiet, or multiples of the stage gap; the last bin has no end. */
    bins: { from: number; to: number | null }[];
    stages: Record<'active' | 'lapsing' | 'at_risk' | 'dormant', number[]>;
    neverVisited: number;
};

/** The programme's terms the Loyalty page judges points by (slice 12, D16). Amounts in sen. */
export type LoyaltyTerms = { pointsToCash: boolean; redemptionPoints: number; redemptionUnit: number; minimumPoints: number };

/** A figure of Loyalty Performance's points: issued, used, expired, outstanding, liability (sen). */
export type LoyaltyFigure = 'issued' | 'used' | 'expired' | 'outstanding' | 'liability';

/**
 * Loyalty Performance's points: a value a day across the period; the flows' totals with the staff's adjustments and the
 * outstanding the day before (`opening`); the flows in the period before (null when cut); the stocks on the day before
 * the period (null when cut). Liability in sen.
 */
export type LoyaltyPoints = {
    series: Record<LoyaltyFigure, number[]>;
    now: { issued: number; used: number; expired: number; adjusted: number; opening: number; outstanding: number; liability: number };
    /** The period before, point N under point N; null when the first order cuts it. */
    previous: Record<LoyaltyFigure, number[]> | null;
    was: { issued: number; used: number; expired: number } | null;
    before: { outstanding: number; liability: number } | null;
};

/** A tier on the as-of date: its Members, what they spent in the period (sen), the points they hold. */
export type LoyaltyTierRow = { key: string; label: string; multiplierBp: number | null; members: number; sales: number; points: number };

/**
 * A tier's page (HITL 3 group C, C1): the tier and its rules. `fromPoints` in qualifying points over `period` (HITL 35);
 * its place in the ladder is `position` (1 for the entry tier) of `count` (HITL 76).
 */
export type LoyaltyTierPage = { code: string; name: string; entry: boolean; position: number; count: number; fromPoints: number; period: TierPeriod; earnRate: number };

/** A tier's share of the programme on the as-of date: its Members, their sales in the period (sen), their points. */
export type LoyaltyTierProfile = { members: number; allMembers: number; sales: number; allSales: number; points: number; allPoints: number; liability: number };

/**
 * A Loyalty Performance figure's page (CDP v1.1 gaps W10): its five points, Redemption Rate (used over issued, 0 to 1)
 * and Redeeming Members (distinct Members who spent points).
 */
export type LoyaltyMeasure = LoyaltyFigure | 'rate' | 'redeeming';

/** A part's figure in the chosen dates and in the period before (null when the first order cuts it). */
export type LoyaltyMeasurePart = { key: string; now: number; was: number | null };

/**
 * A tier's points on a figure's page: flows in the period and the period before, stocks at the period's end and the
 * day before it (liability in sen).
 */
export type LoyaltyMeasureTier = {
    key: string;
    label: string;
    now: { issued: number; used: number; expired: number; redeeming: number; outstanding: number; liability: number };
    was: { issued: number; used: number; expired: number; redeeming: number } | null;
    before: { outstanding: number; liability: number } | null;
};

/**
 * A figure page's reading: Loyalty Performance's points with Redemption Rate (null where nothing was issued) and, on
 * its own page, Redeeming Members; and the figure's breakdowns: by Order Channel ('' for points not on an order), by
 * Reward Type (`cash`, `voucher`; Mobile App only), by tier.
 */
export type LoyaltyMeasureReading = {
    series: Record<LoyaltyFigure, number[]> & { rate: (number | null)[]; redeeming?: number[] };
    now: LoyaltyPoints['now'] & { rate: number | null; redeeming?: number };
    previous: (Record<LoyaltyFigure, number[]> & { rate: (number | null)[]; redeeming?: number[] }) | null;
    was: { issued: number; used: number; expired: number; rate: number | null; redeeming?: number } | null;
    before: { outstanding: number; liability: number } | null;
    breakdown: { channel?: LoyaltyMeasurePart[]; reward?: LoyaltyMeasurePart[]; tier: LoyaltyMeasureTier[] };
};

/** A use of points as cash off a bill: the Member (name and phone only with personal data), its day, channel, points. */
export type CashUse = { id: number; code: string; name: string | null; phone: string | null; href: string | null; date: string; channel: string | null; points: number };

/**
 * Points Used's Cash Uses drawer: the points taken off bills in the chosen dates, their worth (sen) at the programme's
 * rate, the uses, the points by Order Channel (the most first), where points cannot be spent so, and the latest uses.
 */
export type CashUsesData = {
    period: { start: string; end: string } | null;
    redemption: { points: number; unit: number };
    /** The order channels where Members cannot spend points as cash: POS always, and any Loyalty Rules leave out. */
    notOffered: LoyaltyChannel[];
    cash: { points: number; discount: number; uses: number; channels: { key: string; points: number }[] };
    latest: CashUse[];
};

/** A visited stage, a band of the Recency Distribution. */
export type RecencyBandStage = Exclude<LifecycleStage, 'never_visited'>;

/**
 * Recency's band drawer (CDP v1.1 gaps W20, `GET /lifecycle/recency/bands/{stage}`): the band's Members on the period's
 * last day, their days quiet, their line beside All Members (the four bands) point by point, where they were the day
 * before the dates (null stage: No order yet) and where those then are now (both null with no day before), their tier
 * on the last day (null: no programme or no tiers) and usual Order Channel (null key: no Visit in the year to the latest
 * build), each list most first; and the ways out by permission.
 */
export type RecencyBandData = {
    period: { start: string; end: string; dayBefore: string | null } | null;
    stage: RecencyBandStage;
    members: number;
    /** Share of Base: of the four bands on the last day, as the band's row shows it; null with none. */
    share: number | null;
    days: { median: number; low: number; high: number } | null;
    trend: { band: number[]; all: number[] };
    cameFrom: { stage: RecencyBandStage | null; members: number }[] | null;
    wentTo: { stage: RecencyBandStage; members: number }[] | null;
    tiers: { key: string; members: number }[] | null;
    channels: { key: string | null; members: number }[];
    actions: { message: string | null; segment: BucketLink | null; members: string };
};

/** All Transactions (slice 12d): a POS Order as a row of the list. Money in sen. */
export type OrderStatus = 'completed' | 'voided' | 'refunded' | 'partly_refunded';

export type OrderRow = {
    id: number;
    order: string;
    date: string;
    completedAt: string;
    time: string;
    dayPart: string;
    outlet: string;
    channel: string;
    orderType: string;
    status: OrderStatus;
    /** How it was paid, each method once in the order paid; empty when the producer did not say. */
    payments: OrderPaymentMethod[];
    /** The key: links and filters only, never shown (HITL 7). */
    memberId: string | null;
    /** The Member ID staff read, `CUS-000001`. */
    memberCode: string | null;
    tier: string | null;
    items: number | null;
    gross: number;
    promotionDiscount: number;
    voucherDiscount: number;
    serviceCharge: number | null;
    tax: number | null;
    /** What was collected (the Grand Total). */
    total: number;
    refunded: number;
    /** What it came to after refunds, as Sales counts it: nothing for a voided order. */
    net: number;
    points: number;
    pointsSpent: number;
    pointsExpire: string | null;
    capturedOffline: boolean;
    currency: string;
};

export type OrderPage = { rows: OrderRow[]; page: number; lastPage: number; from: number; to: number; total: number };

/** All Orders' tabs: each what it would show under the search and the other filters; `total`, the period's orders before any of them. Voided ones count. */
export type OrderTabs = { total: number; all: number; member: number; walkIn: number };

export type OrderChoices = { outlet: string[]; channel: string[]; orderType: string[]; tier: string[] };

/** What the list was asked for, as its URL reads. */
export type OrderListQuery = { q?: string; filter?: Record<string, string>; sort: string; per: number; page: number };

/** The names of the IDs an order carries; empty until a producer sends them (D13). */
export type OrderNames = { outlets: Record<string, string>; items: Record<string, string>; categories: Record<string, string> };

export type OrderLine = {
    position: number;
    line_id: string;
    item_id: string;
    category_id: string | null;
    combo_id: string | null;
    qty: number;
    unit_price: number;
    promotion_discount: number;
    voucher_discount: number;
    net: number;
    refundedQty: number;
    refunded: number;
};

export type OrderRefund = {
    id: number;
    refundedAt: string;
    refundTotal: number;
    counted: number;
    lines: { line_id: string; qty: number; amount: number }[];
};

export type OrderOutreach = { kind: 'campaign' | 'automation'; name: string; href: string; wentOutAt: string };

export type OrderRecordMember =
    | { id: string; anonymised: true }
    | {
          id: string;
          anonymised: false;
          tier: string | null;
          stage: LifecycleStage | null;
          stageLabel: string | null;
          stageAsOf: string | null;
          orders: number;
          position: number | null;
          spent: number;
          average: number;
          firstOrderAt: string | null;
          lastOrderAt: string | null;
          /** Their usual gap between orders in days; null until they have a rhythm of their own. */
          usualGap: number | null;
          /** Days since their last order, as at today. */
          quietDays: number | null;
      };

/** App\Customer\Orders\PaymentMethod (POS contract v0.8). */
export type OrderPaymentMethod = 'cash' | 'ewallet' | 'card' | 'cash_voucher' | 'duitnow' | 'loyalty' | 'other';

export type OrderRecordProps = {
    order: OrderRow & { version: number; voidedAt: string | null };
    lines: OrderLine[];
    refunds: OrderRefund[];
    /** How the order was paid, as sent (POS contract v0.8); empty when the producer did not say. */
    payments: { position: number; method: OrderPaymentMethod; provider: string | null; amount: number }[];
    /** What its cash vouchers paid. */
    cashVoucherPaid: number;
    points: {
        earned: number;
        /** Millionths of a point per RM1. */
        earnRate: number | null;
        tier: string | null;
        expiresOn: string | null;
        spent: number;
        spends: { points: number; discount: number; late: boolean }[];
        entries: { id: number; kind: string; points: number; recordedAt: string }[];
    };
    vouchers: {
        used: {
            id: number;
            voucherId: number | null;
            voucher: string | null;
            /** A discount off the bill, a cash voucher that paid part of it (ADR-041), or bonus points (HITL 27). */
            kind: VoucherKind;
            discount: number;
            /** Bonus points' multiplier in percent; null for the other kinds. */
            pointsMultiplier: number | null;
            returned: boolean;
            source: string | null;
            sourceName: string | null;
            outreach: OrderOutreach | null;
        }[];
        credited: OrderOutreach | null;
    };
    member: OrderRecordMember | null;
    /** `sort` as `others_sort` reads (`-date` by default). */
    others: (OrderPage & { sort: string }) | null;
};

/** A Member Trends figure with a page of its own (HITL 3 group A, A2), by its page's name. */
export type MemberMeasure = 'members-total' | 'new-members' | 'active-members' | 'active-rate' | 'second-order-rate' | 'lapsing' | 'came-back' | 'went-quiet';

/** A line a Member Trends figure's page can draw: its own, or one Compare with sets beside it. */
export type MemberLine =
    | 'total'
    | 'new'
    | 'active'
    | 'lapsing'
    | 'activeRate'
    | 'cameBack'
    | 'wentQuiet'
    | 'cameBackRate'
    | 'wentQuietRate'
    | 'secondOrderRate'
    | 'cohort'
    | 'orderedAgain'
    | 'average';

/** A Member Trends figure's breakdown tab. */
export type MemberPart = 'tier' | 'stage' | 'joinSource' | 'outlet' | 'firstChannel' | 'channel' | 'rhythm' | 'movement' | 'from' | 'to';

/** A part's figure in the dates and in the ones it is compared with; a rate's with its weight, a bridge's move with its base. */
export type MemberPartRow = { key: string; now: number | null; before: number | null; weight?: number; base?: number };

export type MemberMeasureReading = {
    series: Partial<Record<MemberLine, (number | null)[]>>;
    /** The figure's own line over the period before, day N under day N. */
    previous: (number | null)[] | null;
    now: number | null;
    before: number | null;
    breakdown: Partial<Record<MemberPart, MemberPartRow[]>>;
};

/** The Acquisition Funnel's page (HITL 3 group A, A2): its steps now and in the period before, and Member Share of Orders by part; with the Mobile App App Use too (HITL 14). */
export type FunnelSteps = LifecycleTrends['funnel'];
export type FunnelPart = 'outlet' | 'channel';
/** The funnel group whose rate the page ranks: Member Share of Orders, or App Use. */
export type FunnelPick = 'orders' | 'people';
/** Where Members Slip (HITL 19): by part, its Members on the last day and those who stepped down from Active in the dates, now and in the period before. */
export type SlipCount = { members: number; slipping: number };
export type MemberSlips = Record<'outlet' | 'channel', { key: string; now: SlipCount; before: SlipCount | null }[]>;
export type FunnelReading = {
    steps: { now: FunnelSteps; before: FunnelSteps | null };
    breakdown: Record<FunnelPart, { key: string; now: { orders: number; memberOrders: number }; before: { orders: number; memberOrders: number } | null }[]>;
    /** Members and App Users by part, a Member once at each they ordered at; null without the Mobile App. */
    appUse: Record<FunnelPart, { key: string; now: { members: number; appUsers: number }; before: { members: number; appUsers: number } | null }[]> | null;
};

/** Orders and Gross Sales in some dates (ADR-039), the Members' own beside: Member Contribution's every figure comes from these. */
export type OrderSplit = { orders: number; memberOrders: number; sales: number; memberSales: number };
export type ContributionPart = 'channel' | 'orderType' | 'outlet' | 'tier';
export type ContributionPartRow = { key: string; now: OrderSplit; before: OrderSplit | null };
/** Member Contribution's figure pages, and Ordering Habits' Member Orders, which reads the same reading. */
export type ContributionMeasure = 'member-share' | 'member-sales' | 'guest-sales' | 'member-aov' | 'member-orders';

/**
 * A Setup Guide step (CDP hi-fi `shell.js` `CDP_SETUP`): done from the records or by hand (`ticked`, which can be
 * unmarked); `locked` while the step before it is not done.
 */
export type SetupStepRow = {
    key: 'import' | 'loyalty' | 'tiers' | 'messaging' | 'referral' | 'content' | 'voucher' | 'campaign';
    group: 'foundation' | 'channels' | 'launch';
    href: string;
    done: boolean;
    ticked: boolean;
    locked: boolean;
};

/** A shortcut Home offers: New Campaign, New Voucher, New Segment, Add Broadcast, Import Members (CDP hi-fi `home.html`). */
export type HomeShortcut = 'campaign' | 'voucher' | 'segment' | 'broadcast' | 'banner' | 'import';

/**
 * An event Home's Coming Up and the Calendar list (CDP hi-fi `calendar-kit.js`): a Campaign's scheduled send, a
 * Voucher over the days it runs, or a public holiday, national when `states` is empty. `until` is its last day.
 */
export type CalendarEvent = {
    kind: 'campaign' | 'voucher' | 'holiday';
    name: string;
    from: string;
    until: string;
    href: string | null;
    states: string[];
    /** A holiday whose date may still change (the moon sighting). */
    provisional: boolean;
};

/**
 * A record in Home's Jump Back In: one the person opened, named as it is now. `openedAt` is when they last opened it;
 * `draft` marks a draft Voucher, an unfinished save.
 */
export type RecentRecord = {
    type: 'campaign' | 'automation' | 'voucher' | 'segment';
    id: number;
    name: string;
    href: string;
    openedAt: string;
    draft: boolean;
};

/** Member Contribution's figures without their breakdown, as Home reads them. */
export type ContributionFigures = Omit<ContributionReading, 'breakdown'>;

/** Member Contribution (HITL 3 group A, A3): each day in the period and the one before, both periods' totals, and the parts. */
export type ContributionReading = {
    /** One a point of the period (`period.points`). */
    series: OrderSplit[];
    /** The period before, point N under point N; null with no comparison. */
    previous: OrderSplit[] | null;
    now: OrderSplit;
    before: OrderSplit | null;
    /** A part with orders in either period; `tier` is the Members' only, by their tier on the as-of date. */
    breakdown: Record<ContributionPart, ContributionPartRow[]>;
};

/** Ordering Habits (HITL 3 group A, A4): a range's Member orders, the Members who placed them and those with two or more. */
export type HabitsMembers = { orders: number; members: number; repeat: number };

/** A pair of items: the first has more orders; `attach` is the share of its orders with the second. */
export type HabitsPair = { first: string; second: string; together: number; attach: number; lift: number };

export type HabitsReading = {
    /** At the outlets picked. */
    memberOrders: { now: number; before: number | null; series: number[]; previous: number[] | null };
    /** Brand-wide, each point's (`period.points`) and the period's. */
    members: { now: HabitsMembers; before: HabitsMembers | null; series: HabitsMembers[]; previous: HabitsMembers[] | null };
    /** The median gap in days between an order and the Member's order before (0 on the same day); null with none. Brand-wide. */
    cadence: { now: number | null; before: number | null; series: (number | null)[]; previous: (number | null)[] | null };
    /** Members' orders by weekday (1 Monday) and hour, at the outlets picked; the busiest cell and the quietest two hours' first. */
    heat: { cells: { weekday: number; hour: number; orders: number }[]; busiest: { weekday: number; hour: number } | null; quietest: number | null };
    together: { orders: number; items: { item: string; orders: number }[]; pairs: HabitsPair[]; addOns: Record<string, HabitsPair[]> };
    /** Members who ordered by the share of their orders a Voucher paid for; null without Vouchers (the Mobile App). */
    reliance: { never: number; sometimes: number; often: number; mostly: number } | null;
};

export type HabitsMeasure = 'orders-per-member' | 'visit-cadence' | 'repeat-rate';
export type HabitsLine = 'ordersPerMember' | 'memberOrders' | 'uniqueMembers' | 'repeatRate' | 'repeatMembers' | 'cadence';
export type HabitsPart = 'tier' | 'channel';
export type HabitsMeasureReading = {
    series: Partial<Record<HabitsLine, (number | null)[]>>;
    previous: (number | null)[] | null;
    now: number | null;
    before: number | null;
    breakdown: Record<HabitsPart, { key: string; now: number | null; before: number | null; weight: number }[]>;
};

/** An analytics page's Outlets filter: the outlets to pick from, A to Z, and those picked; null for all of them. */
export type OutletChoice = { options: { id: string; name: string }[]; picked: string[] | null };

/** Import Members (HITL 60): a file of Members' profiles and consent, or of their opening points balances. */
export type ImportKind = 'profiles' | 'balances';
export type ImportStatus = 'queued' | 'checking' | 'importing' | 'done' | 'refused' | 'failed';

/** A kind's Beely fields, those a file must map, and those it must map at least one of (the consent columns). */
export type ImportKindSpec = { kind: ImportKind; fields: string[]; required: string[]; oneOf: string[] };

/** A file uploaded in Step 1, waiting to be mapped and started: its columns, each with the first row's value. */
export type ImportDraft = { id: number; kind: ImportKind; fileName: string; rows: number; columns: { header: string; sample: string }[] };

/** One import in Import History. `heldFile`: the rows held back can still be downloaded (30 days). */
export type MemberImportRow = {
    id: number;
    kind: ImportKind;
    fileName: string;
    status: ImportStatus;
    startedAt: string;
    rows: number;
    taken: number;
    held: number;
    createdMembers: number;
    matchedMembers: number;
    /** Rows whose join_outlet named no outlet the CDP knows: their Member is at none (HITL 60). */
    unknownOutlets: number;
    points: number;
    expectedPoints: number | null;
    failure: string | null;
    by: string | null;
    heldFile: boolean;
};

/** The Change Log's areas (HITL 64), as the log keeps them. */
export type ChangeArea = 'vouchers' | 'rewards' | 'segments' | 'campaigns' | 'messaging' | 'loyalty' | 'points' | 'imports' | 'referrals' | 'content';

/** A field a change set, before and after, as the record holds them (sen, codes, dates); `changes.ts` words them. */
export type ChangeDetail = { field: string; before: unknown; after: unknown };

/** The names now of what Change Log rows name by ID or code, by it. */
export type ChangeNames = {
    vouchers: Record<string, string>;
    segments: Record<string, string>;
    smsTemplates: Record<string, string>;
    whatsappTemplates: Record<string, string>;
    tiers: Record<string, string>;
};

/** A row of the Change Log (HITL 64). */
export type ChangeRow = {
    id: number;
    /** When it was made, ISO. */
    when: string;
    area: ChangeArea;
    /** What was done, e.g. `voucher.pause`. */
    action: string;
    /** The record it was done to, and its name as it was. */
    subject: { type: string; id: string | null; name: string | null } | null;
    details: ChangeDetail[];
    /** The day the change takes effect: the day it was made, unless it waits for a later one. */
    appliesFrom: string;
    by: string | null;
    /** Its record's page, for staff who may open it. */
    href: string | null;
};

/*
| Referrals (D5)
*/

/** One side's reward in the rules: a Voucher or points. */
export interface ReferralRewardRule {
    kind: 'voucher' | 'points';
    voucher_id: number | null;
    points: number | null;
}

/** An Automation Loyalty Rules' Related Reward Pages opens (v1.1 Birthday Treat, Complete Your Profile); no id while none is set up. */
export interface RewardAutomation {
    id: number | null;
    name: string | null;
    voucherId: number | null;
    on: boolean;
    href: string;
}

/** Loyalty Rules' Related Reward Pages (v1.1 `loyalty-settings.html`), with the Mobile App. */
export interface LoyaltyRelated {
    referrals: { saved: boolean; enabled: boolean; referrerReward: ReferralRewardRule | null; memberReward: ReferralRewardRule | null; checks: string[] };
    birthday: RewardAutomation;
    profile: RewardAutomation;
}

/** The Tenant's referral rules, as saved and as the form sends them. */
export interface ReferralRulesData {
    enabled: boolean;
    min_tier: string | null;
    min_order: number;
    within_days: number | null;
    referrer_reward: ReferralRewardRule | null;
    member_reward: ReferralRewardRule | null;
    yearly_cap: number;
    checks: string[];
}

/** Where a referral is: waiting for a first order, past its days, blocked, rewarded, or its rewards taken back. */
export type ReferralState = 'waiting' | 'expired' | 'blocked' | 'rewarded' | 'taken_back';

export interface ReferralMember {
    id: string;
    code: string;
    /** Null once anonymised. */
    name: string | null;
    anonymised: boolean;
}

export interface ReferralSide {
    kind: 'voucher' | 'points' | null;
    voucherId: number | null;
    points: number | null;
    outcome: 'given' | 'capped' | 'not_given' | 'none' | null;
    note: string | null;
}

export interface ReferralRowData {
    id: number;
    referrer: ReferralMember;
    member: ReferralMember;
    joinedOn: string;
    expiresOn: string | null;
    state: ReferralState;
    blockedReason: 'same_phone' | 'same_device' | null;
    firstOrderOn: string | null;
    firstOrderAmount: number | null;
    minOrder: number;
    referrerReward: ReferralSide;
    memberReward: ReferralSide;
    takenBackAt: string | null;
}

/** The member page's Referrals tab: their code, invites, who referred them and the friends they referred. */
export interface ReferralsPanelData {
    code: string | null;
    invites: number;
    referredBy: ReferralRowData | null;
    friends: ReferralRowData[];
    total: number;
    /** The friends whose referral paid out (Rewarded). */
    successful: number;
    voucherNames: Record<string, string>;
    pointsName: { one: string; many: string };
}

/** A Referral Performance figure (D5). */
export type ReferralOverviewFigure = 'invites' | 'signedUp' | 'successful' | 'vouchersUsed' | 'sales';

export type ReferralOverviewTotals = Record<ReferralOverviewFigure, number>;

export type ReferralOverview = {
    now: ReferralOverviewTotals;
    before: ReferralOverviewTotals | null;
    series: Record<ReferralOverviewFigure, (number | null)[]>;
    /** The five referrers with the most successful referrals, then their friends' sales. */
    top: { key: string; name: string; successful: number; sales: number; href: string | null }[];
};

/** A Referral Performance figure's page reads these, and the two it may be set beside (D5's measure pages). */
export type ReferralMeasureFigure = ReferralOverviewFigure | 'issued' | 'discount';

export type ReferralMeasurePart = 'tier' | 'outlet' | 'channel';

export type ReferralMeasureReading = {
    series: Record<ReferralMeasureFigure, number[]>;
    /** The period before, point under point; null with no comparison. */
    previous: Record<ReferralMeasureFigure, number[]> | null;
    now: Record<ReferralMeasureFigure, number>;
    before: Record<ReferralMeasureFigure, number> | null;
    /** The figure's parts: `tier` by the referrer's tier code now ('' none yet), `outlet` by outlet ID, `channel` by order channel. */
    breakdown: Partial<Record<ReferralMeasurePart, { key: string; now: number; before: number | null }[]>>;
    /** The programme's tiers, in order. */
    tiers: { code: string; name: string }[];
};

/** Banners and Pop-ups (D6). */
export type ContentKind = 'banner' | 'popup';

/** Where one shows: the Mobile App, or the Mini Program in the phone's browser. */
export type ContentPlatform = 'app' | 'mini';

export type ContentButton = 'menu' | 'membership' | 'app_download' | 'voucher';

/** A banner or pop-up as the list, the preview and the editor read it. */
export type ContentItemData = {
    id: number;
    kind: ContentKind;
    platforms: ContentPlatform[];
    message: string;
    colour: string;
    image: { url: string; name: string; width: number; height: number } | null;
    button: ContentButton;
    voucher: { id: number; name: string; problem: string | null } | null;
    shown: boolean;
};
