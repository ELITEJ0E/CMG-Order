<?php

namespace App\Customer\Referrals;

use App\Analytics\Period;
use App\Customer\BusinessDay;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Members\MemberColumn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * All Referrals' view of the referrals (CDP prototype v1.1 `all-referrals.html`; D5), read from its URL: the Status tab,
 * a search on either Member, the period's days the friend joined in (LR-23), the sort on any column, First Order Value
 * highest first by default (LR-24), and the page.
 *
 * The tabs are the prototype's: Both rewarded; In progress (waiting for a first order); Blocked or expired (blocked
 * by a check, rewards taken back, or no first order in the days allowed).
 */
final readonly class ReferralListQuery
{
    public const int PER_PAGE = 25;

    public const array TABS = ['rewarded', 'progress', 'closed'];

    /** The columns it sorts on, and the way each sorts first. */
    public const array SORTS = ['referrer' => 'asc', 'member' => 'asc', 'status' => 'asc', 'joined' => 'desc', 'firstOrderOn' => 'desc', 'firstOrderAmount' => 'desc'];

    public const string DEFAULT_SORT = 'firstOrderAmount';

    private function __construct(
        public ?string $tab,
        public string $search,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public string $sort,
        public bool $descending,
        public int $page,
    ) {}

    /**
     * The list in the period's days, or every day while there is none (before the Tenant's first POS Order).
     *
     * @param  array<string, mixed>  $query
     */
    public static function from(array $query, ?Period $period): self
    {
        $tab = $query['tab'] ?? null;
        $sort = is_string($query['sort'] ?? null) && array_key_exists($query['sort'], self::SORTS) ? $query['sort'] : self::DEFAULT_SORT;
        $dir = $query['dir'] ?? null;

        return new self(
            tab: in_array($tab, self::TABS, true) ? $tab : null,
            search: is_string($query['q'] ?? null) ? mb_substr(trim($query['q']), 0, 100) : '',
            from: $period?->start(),
            to: $period?->end,
            sort: $sort,
            descending: in_array($dir, ['asc', 'desc'], true) ? $dir === 'desc' : self::SORTS[$sort] === 'desc',
            page: max(1, (int) (is_numeric($query['page'] ?? null) ? $query['page'] : 1)),
        );
    }

    /**
     * The referrals under every filter but the tab's, which each tab counts within.
     *
     * @return Builder<Referral>
     */
    public function filtered(): Builder
    {
        $referrals = Referral::query();

        if ($this->search !== '') {
            // Either Member: their Member ID, name or mobile number, an anonymised one too by their Member ID; or the
            // referral code the friend joined with.
            $like = '%'.addcslashes($this->search, '%_\\').'%';
            $name = MemberColumn::NAME_SQL;
            $members = Member::withTrashed()->where(function (Builder $query) use ($like, $name): void {
                $query->whereRaw("members.code ilike ? escape '\\'", [$like])->orWhereRaw("{$name} ilike ? escape '\\'", [$like]);
                $digits = (string) preg_replace('/\D/', '', $this->search);

                if ($digits !== '') {
                    $query->orWhere('members.phone', 'like', '%'.(strlen($digits) >= 3 ? MalaysianPhone::normalize($this->search) : $digits).'%');
                }
            })->select('members.id');

            $referrals->where(fn (Builder $either) => $either->whereIn('referrer_id', $members)->orWhereIn('member_id', clone $members)
                ->orWhere('referrals.code', Referrals::normalise($this->search)));
        }

        if ($this->from !== null) {
            $referrals->where('joined_on', '>=', $this->from->toDateString());
        }

        if ($this->to !== null) {
            $referrals->where('joined_on', '<=', $this->to->toDateString());
        }

        return $referrals;
    }

    /**
     * @return Builder<Referral>
     */
    public function rows(): Builder
    {
        $referrals = $this->filtered();

        if ($this->tab !== null) {
            self::inTab($referrals, $this->tab);
        }

        $direction = $this->descending ? 'desc' : 'asc';
        $name = fn (string $column): string => '(select lower(coalesce(nullif(trim('.MemberColumn::NAME_SQL."), ''), members.code)) from members where members.id = referrals.{$column})";
        $today = BusinessDay::today()->toDateString();

        // A referral with no first order yet goes last whichever way; ties go newest first.
        match ($this->sort) {
            'referrer' => $referrals->orderByRaw("{$name('referrer_id')} {$direction}"),
            'member' => $referrals->orderByRaw("{$name('member_id')} {$direction}"),
            // The tabs' order: Both rewarded, In progress, Blocked or expired.
            'status' => $referrals->orderByRaw("case when status = ? then 0 when status = ? and (expires_on is null or expires_on >= ?) then 1 else 2 end {$direction}", [ReferralStatus::Rewarded->value, ReferralStatus::Pending->value, $today]),
            'joined' => $referrals->orderBy('joined_on', $direction),
            'firstOrderOn' => $referrals->orderByRaw("qualified_on {$direction} nulls last"),
            default => $referrals->orderByRaw("first_order_amount {$direction} nulls last"),
        };

        return $referrals->orderBy('joined_on', 'desc')->orderBy('id', 'desc');
    }

    /**
     * @param  Builder<Referral>  $referrals
     */
    public static function inTab(Builder $referrals, string $tab): void
    {
        $today = BusinessDay::today()->toDateString();
        $open = fn (Builder $query) => $query->whereNull('expires_on')->orWhere('expires_on', '>=', $today);

        match ($tab) {
            'rewarded' => $referrals->where('status', ReferralStatus::Rewarded),
            'progress' => $referrals->where('status', ReferralStatus::Pending)->where($open),
            default => $referrals->where(fn (Builder $closed) => $closed
                ->whereIn('status', [ReferralStatus::Blocked, ReferralStatus::TakenBack])
                ->orWhere(fn (Builder $expired) => $expired->where('status', ReferralStatus::Pending)->where('expires_on', '<', $today))),
        };
    }

    /**
     * @return array{tab: string|null, q: string, sort: string, dir: 'asc'|'desc', page: int}
     */
    public function toArray(): array
    {
        return [
            'tab' => $this->tab,
            'q' => $this->search,
            'sort' => $this->sort,
            'dir' => $this->descending ? 'desc' : 'asc',
            'page' => $this->page,
        ];
    }
}
