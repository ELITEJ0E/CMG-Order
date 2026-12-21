<?php

namespace App\Customer\Loyalty\Http;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\ChangeTier;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Staff adjust a Member's points, or change their tier, from their profile. Each records who did it and why, and is in
 * the Change Log (HITL 64).
 */
final class MemberPointsController
{
    public function store(AdjustPointsRequest $request, Member $member, PointsLedger $ledger, ChangeLog $log): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $points = $request->integer('points');
        $note = $request->string('note')->trim()->toString();

        CustomerDatabase::transaction(function () use ($member, $points, $note, $user, $ledger, $log): void {
            // The lock the ledger takes too, so the balance before is the one the adjustment starts from.
            $before = MemberPoints::lockFor($member->id)->balance;
            $ledger->adjust($member->id, $points, $user, $note);
            $after = MemberPoints::query()->where('member_id', $member->id)->value('balance');

            // The Member by their Member ID, never their phone; the same reason word as Change Tier's.
            $log->record($user->id, ChangeArea::Points, 'points.adjust', ['member', $member->id, $member->code], [
                'points' => [null, $points],
                'reason' => [null, $note],
                'balance' => [$before, (int) $after],
            ]);
        });

        return to_route('members.show', $member)->with('status', __('Points adjusted.'));
    }

    /**
     * Change Tier (HITL 62): `points.adjust`, as adjusting points is, since both are the support desk's corrections to
     * one Member's standing, with a reason.
     */
    public function tier(Request $request, Member $member, ChangeTier $change): RedirectResponse
    {
        $input = $request->validate(
            ['tier' => ['required', 'string', 'max:30'], 'note' => ['required', 'string', 'max:500']],
            ['tier.*' => __('Choose a tier from the list.'), 'note.*' => __('Say why, in at most 500 characters.')],
        );

        /** @var User $user */
        $user = $request->user();
        $changed = $change->handle($member, $input['tier'], $user, trim($input['note']));

        return to_route('members.show', $member)->with('status', __('Tier changed to :tier and logged.', ['tier' => ProgrammeVersion::current()->tier($changed->to_tier)?->name ?? $changed->to_tier]));
    }
}
