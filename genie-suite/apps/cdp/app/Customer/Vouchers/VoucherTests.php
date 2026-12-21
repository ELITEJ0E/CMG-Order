<?php

namespace App\Customer\Vouchers;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Messaging\TestPhone;
use App\Customer\Messaging\TooManyTests;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\OfferIssue;
use App\Customer\Offers\OfferKind;
use App\Models\User;
use Illuminate\Cache\RateLimiter;

/**
 * Send to Test Members (CDP hi-fi v1.0 `voucher.html` `sendTestMembers()`, HITL 63): staff put a copy of the Voucher
 * in the Wallets of the Members who have the Test Phones they tick (K2e; test accounts before, slice 9c, D16), to try it
 * at the counter or in the app. Each copy is marked as a test: its uses count in no Voucher figure and it takes
 * nothing from the caps (`Voucher::copies`); the order it is used on is a real POS order and counts in sales. A test
 * does not fix the Voucher's terms either (D9), so it can still be changed before it goes out, and it does not start
 * it: a Ready or Scheduled Voucher stays so (VoucherStage). Staff can test a Voucher before launch (CDP prototype
 * v1.1's Ready to Issue, HITL 73 and 105), but not a draft, which is not finished (ADR-041 §3). It is recorded as its own Offer Issue, with who sent it,
 * which the Voucher's Issues tab lists, and in the Change Log (HITL 64).
 */
final readonly class VoucherTests
{
    /** Test sends per staff user an hour, as for messages (TestSends::PER_HOUR). */
    public const int PER_HOUR = 5;

    public function __construct(private RateLimiter $limiter, private ChangeLog $log) {}

    /**
     * @param  list<int>  $phoneIds  the Test Phones ticked
     * @return int the copies put in Wallets
     *
     * @throws CannotIssueVoucher when the Voucher is paused, ended or past its last day, or no Member's Test Phone was ticked
     * @throws TooManyTests
     */
    public function send(Voucher $voucher, array $phoneIds, User $by): int
    {
        $key = 'voucher-test:'.$by->id;

        if ($this->limiter->tooManyAttempts($key, self::PER_HOUR)) {
            throw new TooManyTests($this->limiter->availableIn($key));
        }

        $sent = CustomerDatabase::transaction(function () use ($voucher, $phoneIds, $by): int {
            $voucher = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);

            // Before launch too (HITL 105): an active Voucher that is Ready, Scheduled or Running, its test copies usable
            // from today (Voucher::testCopyDays). A draft is not finished, so there is nothing to test (ADR-041 §3).
            if (! $voucher->isTestable()) {
                throw new CannotIssueVoucher(match (true) {
                    $voucher->isDraft() => __('That Voucher is still a draft: create it to test it.'),
                    $voucher->isEnded() => __('That Voucher has ended.'),
                    $voucher->status === VoucherStatus::Paused => __('That Voucher is paused: resume it to test it.'),
                    default => __('That Voucher has expired.'),
                });
            }

            // Only a Member has a Wallet: a phone no Member has gets nothing.
            $phones = TestPhone::query()->whereKey($phoneIds)->pluck('phone')->all();
            $members = $phones === [] ? [] : Member::query()->whereIn('phone', $phones)->orderBy('phone')->pluck('id')->all();

            if ($members === []) {
                throw new CannotIssueVoucher(__('Tick at least one test phone a Member has.'));
            }

            $source = IssueSource::test($by->id);
            $now = now();
            [$validFrom, $expiresOn] = $voucher->testCopyDays($now);
            $issue = OfferIssue::query()->create([
                'offer' => OfferKind::Voucher,
                'voucher_id' => $voucher->id,
                'source' => $source->kind,
                'source_name' => $source->name,
                'issue_key' => $source->key,
                'issued_by' => $by->id,
                'members' => count($members),
                'issued' => count($members),
                'already_held' => 0,
                'issued_at' => $now,
            ]);

            foreach ($members as $memberId) {
                MemberVoucher::query()->create([
                    'voucher_id' => $voucher->id,
                    'member_id' => $memberId,
                    'offer_issue_id' => $issue->id,
                    'status' => MemberVoucherStatus::Unused,
                    'issued_at' => $now,
                    'valid_from' => $validFrom->toDateString(),
                    'expires_on' => $expiresOn?->toDateString(),
                    'test' => true,
                ]);
            }

            $this->log->record($by->id, ChangeArea::Vouchers, 'voucher.test', ['voucher', $voucher->id, $voucher->name], [
                'accounts' => [null, count($members)],
            ]);

            return count($members);
        });

        $this->limiter->hit($key, 3600);

        return $sent;
    }
}
