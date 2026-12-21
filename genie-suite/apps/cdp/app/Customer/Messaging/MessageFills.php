<?php

namespace App\Customer\Messaging;

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Members\Member;
use App\Customer\Orders\OrderNames;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\MemberVoucher;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\SmsEncoding;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\TemplateBlank;

/**
 * Each Member's values for a message's blanks (K2b; SMS since K2c), read as it goes out, a batch at a time, and only
 * from the sources its fills name. A Member without one gets the fill's fallback: Meta refuses an empty value, and an
 * SMS should not read "Hi ,". An SMS is English only (D15), so a value it cannot hold, such as a name in Chinese, gets
 * the fallback too.
 */
final readonly class MessageFills
{
    public function __construct(private OrderNames $names) {}

    /**
     * @param  array<string, Fill>  $fills  by blank
     * @param  int|null  $offerIssueId  the send's Offer Issue, whose Voucher the voucher blanks name
     * @param  list<Member>  $members
     * @param  bool  $english  whether the message can hold only English (an SMS)
     * @return array<string, array<string, string>> each Member's value for each blank, by Member ID
     */
    public function values(array $fills, ?int $offerIssueId, array $members, bool $english = false): array
    {
        if ($fills === []) {
            return [];
        }

        $memberIds = array_map(fn (Member $member): string => $member->id, $members);
        $own = $this->own(array_unique(array_map(fn (Fill $fill): FillSource => $fill->source, array_values($fills)), SORT_REGULAR), $memberIds, $offerIssueId);
        $values = [];

        foreach ($members as $member) {
            foreach ($fills as $blank => $fill) {
                $value = $fill->source === FillSource::FirstName ? $member->first_name : ($own[$fill->source->value][$member->id] ?? null);

                if ($english && $value !== null && SmsText::of($value)->encoding !== SmsEncoding::Ascii) {
                    $value = null;
                }

                $values[$member->id][$blank] = $fill->value($value);
            }
        }

        return $values;
    }

    /**
     * A text with each blank replaced by its value; a blank with none is left as it is.
     *
     * @param  array<string, string>  $values  by blank
     */
    public static function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback(TemplateBlank::PATTERN, fn (array $match): string => $values[$match[1]] ?? $match[0], $text);
    }

    /**
     * The Members' own values from each source but their name and fixed text.
     *
     * @param  array<int, FillSource>  $sources
     * @param  list<string>  $memberIds
     * @return array<string, array<string, string>> by source, then Member ID
     */
    private function own(array $sources, array $memberIds, ?int $offerIssueId): array
    {
        $own = [];

        foreach ($sources as $source) {
            $own[$source->value] = match ($source) {
                FillSource::PointsBalance => MemberPoints::query()->whereIn('member_id', $memberIds)->pluck('balance', 'member_id')
                    ->map(fn (int $balance): string => number_format($balance))->all(),
                FillSource::LastOutlet => $this->lastOutlets($memberIds),
                FillSource::VoucherName, FillSource::VoucherExpiry => $this->vouchers($memberIds, $offerIssueId, $source),
                FillSource::FirstName, FillSource::Text => [],
            };
        }

        return $own;
    }

    /**
     * Where each Member last ordered, by the outlet's name. No producer sends outlets' names yet (OrderNames), and an
     * outlet's ID means nothing to a Member, so until one does each gets the fallback.
     *
     * @param  list<string>  $memberIds
     * @return array<string, string>
     */
    private function lastOutlets(array $memberIds): array
    {
        $outlets = PosOrder::query()
            ->whereIn('member_id', $memberIds)
            ->whereNull('voided_at')
            ->selectRaw('distinct on (member_id) member_id, outlet_id')
            ->orderBy('member_id')
            ->orderByDesc('completed_at')
            ->toBase()
            ->pluck('outlet_id', 'member_id');
        $names = $this->names->of(array_values(array_unique($outlets->all())))['outlets'];

        return $outlets->map(fn (string $outlet): ?string => $names[$outlet] ?? null)->filter()->all();
    }

    /**
     * The Voucher the send's offer put in each Member's Wallet: its name, or the copy's last day.
     *
     * @param  list<string>  $memberIds
     * @return array<string, string>
     */
    private function vouchers(array $memberIds, ?int $offerIssueId, FillSource $source): array
    {
        if ($offerIssueId === null) {
            return [];
        }

        return MemberVoucher::query()
            ->where('offer_issue_id', $offerIssueId)
            ->whereIn('member_id', $memberIds)
            ->with('voucher')
            ->get()
            ->mapWithKeys(fn (MemberVoucher $copy): array => [
                $copy->member_id => $source === FillSource::VoucherName ? $copy->voucher->name : ($copy->expires_on?->format('j M') ?? ''),
            ])
            ->all();
    }
}
