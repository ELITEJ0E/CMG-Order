<?php

namespace App\Customer\Changes\Http;

use App\Changes\CdpRecordNames;
use App\Customer\BusinessDay;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Changes\ChangeLogQuery;
use App\Customer\Content\ContentItem;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Vouchers\Voucher;
use App\Models\User;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Change Log (CDP hi-fi v1.0 `changelog.html`, HITL 64): who changed what in the CDP's settings and offers, and
 * when, latest first, a page at a time. Read-only, for staff who configure loyalty (Admins and Marketers). Each row
 * carries its fields' values before and after as the log keeps them; the page words them.
 */
final class ChangeLogController
{
    public function index(Request $request): Response
    {
        $query = ChangeLogQuery::from($request->query(), mobileApp: Gate::allows(Entitlement::MobileApp->value));
        $total = $query->rows()->count();
        $lastPage = max(1, (int) ceil($total / ChangeLogQuery::PER_PAGE));
        $page = min($query->page, $lastPage);
        $entries = $query->rows()->forPage($page, ChangeLogQuery::PER_PAGE)->get();

        // Staff are in the CDP's own database: everyone who has made a change the log lists, for Who's filter and the
        // rows' names.
        $staffIds = $query->visible()->distinct()->pluck('user_id')->all();
        $staff = User::query()->whereIn('id', $staffIds)->orderBy('name')->pluck('name', 'id');

        return Inertia::render('Changes/Index', [
            'tabs' => $this->tabs($query),
            'list' => [
                'rows' => $entries->map(fn (ChangeLogEntry $entry): array => [
                    'id' => $entry->id,
                    'when' => $entry->recorded_at->toIso8601String(),
                    'area' => $entry->area->value,
                    'action' => $entry->action,
                    'subject' => $entry->subject_type === null ? null : [
                        'type' => $entry->subject_type,
                        'id' => $entry->subject_id,
                        'name' => $entry->subject_name,
                    ],
                    'details' => $this->details($entry),
                    'appliesFrom' => ($entry->applies_from ?? BusinessDay::on($entry->recorded_at))->toDateString(),
                    'by' => $staff[$entry->user_id] ?? null,
                    'href' => $this->href($entry),
                ])->all(),
                'page' => [
                    'page' => $page,
                    'lastPage' => $lastPage,
                    'from' => $total === 0 ? 0 : ($page - 1) * ChangeLogQuery::PER_PAGE + 1,
                    'to' => min($total, $page * ChangeLogQuery::PER_PAGE),
                    'total' => $total,
                ],
            ],
            'names' => $this->names($entries),
            'staff' => $staff->map(fn (string $name, int $id): array => ['value' => (string) $id, 'label' => $name])->values()->all(),
            'query' => [...$query->toArray(), 'page' => $page],
        ]);
    }

    /**
     * All, then each area that has a change, in the areas' order, with how many the other filters leave in it.
     *
     * @return list<array{key: string, count: int}>
     */
    private function tabs(ChangeLogQuery $query): array
    {
        $logged = $query->visible()->distinct()->pluck('area')->map(fn (ChangeArea $area): string => $area->value)->all();
        $counts = $query->filtered()->toBase()->selectRaw('area, count(*) as n')->groupBy('area')->pluck('n', 'area');

        $tabs = [['key' => 'all', 'count' => (int) $counts->sum()]];

        foreach (ChangeArea::cases() as $area) {
            if (in_array($area->value, $logged, true)) {
                $tabs[] = ['key' => $area->value, 'count' => (int) ($counts[$area->value] ?? 0)];
            }
        }

        return $tabs;
    }

    /**
     * The names now of the records a change names by its ID (a Campaign's Voucher, a tier's rewards, a referral's
     * rewards, a Broadcast's Segment and SMS template, a Voucher's Segments), and of the programme's tiers, which a Reward's tiers and the
     * referral rules' lowest tier name by code.
     *
     * @param  Collection<int, ChangeLogEntry>  $entries
     * @return array{vouchers: array<string, string>, segments: array<string, string>, smsTemplates: array<string, string>, whatsappTemplates: array<string, string>, tiers: array<string, string>}
     */
    private function names(Collection $entries): array
    {
        $ids = fn (string $field): array => $entries->flatMap(fn (ChangeLogEntry $entry): array => collect($entry->details)
            ->where('field', $field)
            ->flatMap(fn (array $detail): array => [$detail['before'], $detail['after']])
            ->filter(fn (mixed $id): bool => is_int($id) || (is_string($id) && ctype_digit($id)))
            ->all())->unique()->values()->all();
        $cdp = app(CdpRecordNames::class);
        // A Campaign's Voucher, and the tiers' rewards (HITL 40).
        $rewards = $entries->flatMap(fn (ChangeLogEntry $entry): array => collect($entry->details)
            ->where('field', 'tiers')
            ->flatMap(fn (array $detail): array => [...(is_array($detail['before']) ? $detail['before'] : []), ...(is_array($detail['after']) ? $detail['after'] : [])])
            ->flatMap(fn (mixed $tier): array => is_array($tier) ? [$tier['reward_up'] ?? null, $tier['reward_birthday'] ?? null, $tier['reward_monthly'] ?? null] : [])
            ->filter(fn (mixed $id): bool => is_int($id))
            ->all());
        // A referral reward's Voucher (D5).
        $referrals = $entries->flatMap(fn (ChangeLogEntry $entry): array => collect($entry->details)
            ->whereIn('field', ['referrer_reward', 'member_reward'])
            ->flatMap(fn (array $detail): array => [$detail['before']['voucher_id'] ?? null, $detail['after']['voucher_id'] ?? null])
            ->filter(fn (mixed $id): bool => is_int($id))
            ->all());
        $vouchers = collect($ids('voucher_id'))->concat($rewards)->concat($referrals)->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
        // A Broadcast's Segment, and the Segments who can use a Voucher (voucher builder V3).
        $segments = collect($ids('segment_id'))->concat($entries->flatMap(fn (ChangeLogEntry $entry): array => collect($entry->details)
            ->where('field', 'segment_ids')
            ->flatMap(fn (array $detail): array => [...(is_array($detail['before']) ? $detail['before'] : []), ...(is_array($detail['after']) ? $detail['after'] : [])])
            ->filter(fn (mixed $id): bool => is_int($id))
            ->all()))->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();

        return [
            'vouchers' => $vouchers === [] ? [] : Voucher::query()->whereKey($vouchers)->pluck('name', 'id')
                ->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all(),
            // Segments and templates are the CDP's own records (ADR-025); SMS templates (retired, K10) only name old rows.
            'segments' => $segments === [] ? [] : $cdp->segments($segments),
            'smsTemplates' => $ids('sms_template_id') === [] ? [] : $cdp->smsTemplates($ids('sms_template_id')),
            'whatsappTemplates' => $ids('whatsapp_template_id') === [] ? [] : $cdp->whatsappTemplates($ids('whatsapp_template_id')),
            'tiers' => collect(app(ProgrammeTerms::class)->current()['tiers'])->mapWithKeys(fn (array $tier): array => [$tier['code'] => $tier['name']])->all(),
        ];
    }

    /**
     * The change's fields before and after. A points adjustment's reason (and Change Tier's, logged as one) is free
     * text that may name the Member or their number, so only staff who see Members' personal data read it.
     *
     * @return list<array{field: string, before: mixed, after: mixed}>
     */
    private function details(ChangeLogEntry $entry): array
    {
        if ($entry->action !== 'points.adjust' || Gate::allows(Permission::ViewMemberPersonalData->value)) {
            return $entry->details;
        }

        return array_values(array_filter($entry->details, fn (array $detail): bool => $detail['field'] !== 'reason'));
    }

    /**
     * Open the record: its page, for staff who may open it; none for a record without one.
     */
    private function href(ChangeLogEntry $entry): ?string
    {
        $id = $entry->subject_id;
        $can = fn (Permission|Entitlement ...$rights): bool => collect($rights)->every(fn (Permission|Entitlement $right): bool => Gate::allows($right->value));

        // A test account (before K2e) was a Member, but was added and removed on Messaging's page, as a Test Phone is.
        if (str_starts_with($entry->action, 'test_account.') || $entry->subject_type === 'test_phone') {
            return $can(Permission::ManageCampaigns) ? '/messaging/test-phones' : null;
        }

        return match ($entry->subject_type) {
            'member' => $can(Permission::ViewMemberPersonalData) ? "/members/{$id}" : null,
            'member_import' => Gate::allows('importMembers') ? '/members/imports' : null,
            'voucher' => $can(Entitlement::MobileApp) ? "/vouchers/{$id}" : null,
            'voucher_settings' => $can(Entitlement::MobileApp, Permission::ManageVouchersAndRewards) ? '/vouchers/settings' : null,
            'reward' => $can(Entitlement::MobileApp, Permission::ManageVouchersAndRewards) ? "/rewards/{$id}" : null,
            'segment' => $can(Permission::BuildSegments) ? "/segments/{$id}" : null,
            'campaign' => "/campaigns/{$id}",
            'automation' => "/automations/{$id}",
            'whatsapp_template' => $can(Permission::ManageCampaigns) ? "/messaging/templates/{$id}" : null,
            'messaging_settings' => $can(Permission::ManageCampaigns) ? '/messaging/rules' : null,
            'loyalty_programme' => '/loyalty',
            'referral_rules' => $can(Entitlement::MobileApp) ? '/referrals/rules' : null,
            // A banner or pop-up opens in its editor while it is there (D6).
            'banner', 'popup' => $can(Permission::ManageCampaigns) && ContentItem::query()->whereKey($id)->exists() ? "/content/{$id}/edit" : null,
            default => null,
        };
    }
}
