<?php

namespace App\Customer\Members\Http;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\Http\PointsPanel;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Members\AnonymiseMember;
use App\Customer\Members\Channel;
use App\Customer\Members\ConsentRequestVia;
use App\Customer\Members\DoNotDirectMarket;
use App\Customer\Members\ExportMember;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAddress;
use App\Customer\Members\MemberColumn;
use App\Customer\Members\MemberConsent;
use App\Customer\Members\MemberList;
use App\Customer\Members\MemberListQuery;
use App\Customer\Members\MemberRecord;
use App\Customer\Orders\OrderNames;
use App\Customer\Orders\RecordOrderSort;
use App\Customer\Push\PushDevice;
use App\Customer\Referrals\Http\ReferralsPanel;
use App\Models\User;
use App\Segments\SegmentMembers;
use App\Tenancy\CurrentTenant;
use App\Warehouse\FactsAsOf;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * All Members (slice 15), the profile, edit, export and deletion. Members join at Genie POS, in the mini program or the
 * app, or are added by staff (AddMemberController, HITL 61) or imported (HITL 60).
 * Staff without `members.view_personal` see counts only (slice 4's D1).
 */
final class MembersController
{
    /** The longest way back to All Members a profile keeps: the list's filters, sort and page as a query string. */
    private const BACK_MAX = 2000;

    public function index(Request $request, MemberList $list, OrderNames $names): Response
    {
        $viewPersonal = Gate::allows(Permission::ViewMemberPersonalData->value);
        // Push is the mobile app's (slice 9c): a Tenant without it is never asked.
        $push = Gate::allows(Entitlement::MobileApp->value);
        $query = MemberListQuery::from($request->query());
        $page = $viewPersonal ? $list->page($query, $list->count($query), $push) : null;
        $choices = $viewPersonal ? $list->choices() : null;

        return Inertia::render('Members/Index', [
            'tabs' => $list->tabs($push),
            'reachable' => MemberList::reachableChannels($push),
            'newSince' => MemberList::newSince(BusinessDay::today()),
            'today' => BusinessDay::today()->toDateString(),
            'list' => $page,
            'tooManyInSegments' => $viewPersonal && $list->tooManyInSegments($query),
            'choices' => $choices,
            'names' => $names->of(array_values(array_unique(array_filter([
                ...$choices['joinedOutlet'] ?? [],
                ...array_column($page['rows'] ?? [], 'favouriteOutlet'),
            ])))),
            'query' => [...$query->toQuery(), 'page' => $query->page],
            // View N Failed Members (CP-27): the Campaign the list is narrowed to, its name null when the Tenant has none.
            'failedCampaign' => $query->whatsappFailed === null ? null : ['id' => $query->whatsappFailed, 'name' => $list->failedCampaign($query)['name'] ?? null],
            // Referrals is the Mobile App's (D5), so a Tenant without it starts without it.
            'defaultColumns' => array_values(array_map(
                fn (MemberColumn $column): string => $column->value,
                array_filter(MemberColumn::DEFAULTS, fn (MemberColumn $column): bool => $push || ! in_array($column, MemberColumn::REFERRALS, true)),
            )),
            'sortable' => array_values(array_map(fn (MemberColumn $column): string => $column->value, array_filter(MemberColumn::cases(), fn (MemberColumn $column): bool => $column->sortable()))),
            'maxSegmentMembers' => SegmentMembers::MAX_MEMBERS,
            'segmentsAsOf' => self::segmentsAsOf(),
            'tiers' => self::tiers(),
            'push' => $push,
            'can' => [
                'viewPersonal' => $viewPersonal,
                'export' => Gate::allows(Permission::ExportMembers->value),
                'buildSegments' => Gate::allows(Permission::BuildSegments->value),
                // Add Member (HITL 61): adding one is editing one's personal data.
                'addMember' => $viewPersonal && Gate::allows(Permission::EditMembers->value),
            ],
        ]);
    }

    /**
     * All Members as a CSV (D2): the filtered rows, in their sort, in the columns shown, personal data included. Each
     * export is logged: who, when, the filters and sort, the columns and the row count.
     */
    public function exportList(Request $request, MemberList $list): StreamedResponse
    {
        $query = MemberListQuery::from($request->query());
        $push = Gate::allows(Entitlement::MobileApp->value);
        $columns = MemberListExport::columns($request->query('columns'), $push);

        CustomerDatabase::connection()->table('member_list_exports')->insert([
            'tenant_id' => app(CurrentTenant::class)->id(),
            'user_id' => $this->user($request)->id,
            'query' => json_encode($query->toQuery()),
            'columns' => json_encode(array_map(fn (MemberColumn $column): string => $column->value, $columns)),
            'rows' => $list->count($query),
            'exported_at' => now(),
        ]);

        $tiers = self::tiers();

        return response()->streamDownload(function () use ($list, $query, $columns, $push, $tiers): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, MemberListExport::headings($columns), escape: '');
            $list->each($query, $push, fn (array $row) => fputcsv($out, MemberListExport::line($row, $columns, $tiers), escape: ''));
            fclose($out);
        }, 'members-'.BusinessDay::today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A Member's profile (slice 15, D11, D12, D14): who they are, where they stand and what they prefer, their
     * Consent, points and every order. `back` is All Members' query string, so the way back keeps its filters (D4).
     */
    public function show(Request $request, Member $member, MemberRecord $record, OrderNames $names): Response
    {
        // An anonymised Member is their Member ID and orders only (HITL 10b): nothing else of theirs is shown.
        if ($member->trashed()) {
            $orders = $record->orders($member, max(1, (int) $request->query('orders', '1')), RecordOrderSort::from($request->query('orders_sort'), MemberRecord::ORDER_SORTS));

            return Inertia::render('Members/Anonymised', [
                'member' => [
                    'id' => $member->id,
                    'code' => $member->code,
                    'joinedAt' => $member->created_at->toIso8601String(),
                    'anonymisedAt' => $member->deleted_at?->toIso8601String(),
                ],
                'back' => '/members'.self::backQuery($request->query('back')),
                'asOf' => BusinessDay::today()->toDateString(),
                'orders' => $orders,
                'names' => $names->of(array_values(array_unique(array_filter(array_column($orders['rows'], 'outlet'))))),
            ]);
        }

        $member->load(['consents', 'pushDevices', 'addresses']);
        // Push is the mobile app's (slice 9c): a Tenant without it is never asked.
        $app = Gate::allows(Entitlement::MobileApp->value);
        $preferences = $record->preferences($member);
        $orders = $record->orders($member, max(1, (int) $request->query('orders', '1')), RecordOrderSort::from($request->query('orders_sort'), MemberRecord::ORDER_SORTS));
        $items = $record->items($member);

        return Inertia::render('Members/Show', [
            'member' => [
                ...$this->profile($member),
                'name' => $member->name,
                'joinSource' => $member->join_source->value,
                'joinedOutletId' => $member->joined_outlet_id,
                'joinedAt' => $member->created_at->toIso8601String(),
            ],
            'back' => '/members'.self::backQuery($request->query('back')),
            // The business day the profile is read on: its "as at" date.
            'asOf' => BusinessDay::today()->toDateString(),
            'engagement' => $record->engagement($member),
            'preferences' => $preferences,
            'orders' => $orders,
            'items' => $items,
            'months' => $record->months($member),
            'wallet' => $record->wallet($member),
            'names' => $names->of(
                array_values(array_unique(array_filter([
                    $member->joined_outlet_id,
                    $preferences['favouriteOutlet'],
                    ...array_column($orders['rows'], 'outlet'),
                ]))),
                array_values(array_unique(array_column($items['top'], 'item'))),
                array_values(array_unique(array_filter(array_column($items['top'], 'category')))),
            ),
            'consent' => collect(Channel::cases())->filter(fn (Channel $channel): bool => $app || $channel !== Channel::Push)->values()->map(function (Channel $channel) use ($member): array {
                $latest = $member->consents->first(fn (MemberConsent $consent): bool => $consent->channel === $channel);

                return ['channel' => $channel->value, 'granted' => $latest?->granted, 'recordedAt' => $latest?->recorded_at->toIso8601String()];
            })->all(),
            'devices' => $app ? $member->pushDevices->map(fn (PushDevice $device): array => [
                'id' => $device->id,
                'platform' => $device->platform->value,
                'lastActiveAt' => $device->last_active_at->toIso8601String(),
                'inactiveAt' => $device->inactive_at?->toIso8601String(),
                'inactiveReason' => $device->inactive_reason?->value,
            ])->all() : null,
            // The delivery addresses they keep in the app (HITL 11), the primary first.
            'addresses' => $member->addresses->map(fn (MemberAddress $address): array => $address->toRecord())->all(),
            'doNotMarket' => DoNotDirectMarket::standing($member->consents),
            'notOnWhatsapp' => $record->notOnWhatsapp($member),
            'points' => PointsPanel::for($member->id),
            // Referrals (D5), a Mobile App product: who referred them, and the friends they referred.
            'referrals' => $app ? ReferralsPanel::for($member) : null,
            'can' => [
                'edit' => Gate::allows(Permission::EditMembers->value),
                'export' => Gate::allows(Permission::ExportMembers->value),
                'delete' => Gate::allows(Permission::DeleteMembers->value),
                'adjustPoints' => Gate::allows(Permission::AdjustPoints->value),
            ],
        ]);
    }

    public function doNotMarket(Request $request, Member $member, DoNotDirectMarket $doNotMarket): RedirectResponse
    {
        $via = ConsentRequestVia::from($request->validate(['via' => ['required', Rule::enum(ConsentRequestVia::class)]])['via']);

        $withdrawn = $doNotMarket->handle($member, $via, $this->user($request));

        return to_route('members.show', $member)->with('status', $withdrawn
            ? __('Marked Do Not Direct Market. No Campaign reaches them now.')
            : __('They had no consent to withdraw, so nothing changed.'));
    }

    public function allowMarketing(Request $request, Member $member, DoNotDirectMarket $doNotMarket): RedirectResponse
    {
        $given = $doNotMarket->lift($member, $this->user($request));

        return to_route('members.show', $member)->with('status', $given !== []
            ? __('Marketing allowed again for this member')
            : __('They are not marked Do Not Direct Market, so nothing changed.'));
    }

    public function export(Request $request, Member $member, ExportMember $export): JsonResponse
    {
        return response()->json(
            $export->handle($member, $this->user($request)),
            headers: ['Content-Disposition' => "attachment; filename=\"member-{$member->id}.json\""],
            options: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    public function anonymise(Request $request, Member $member, AnonymiseMember $anonymise): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:'.AnonymiseMember::REASON_MAX]])['reason'] ?? null;

        $anonymise->handle($member, $reason, $this->user($request));

        return to_route('members.show', $member)->with('status', __('Member anonymised. Their personal data is removed; Member ID :code is kept.', ['code' => $member->code]));
    }

    /**
     * All Members' query string to go back to, as the list put it in the profile's link: anything else goes back to
     * the list as it opens.
     */
    private static function backQuery(mixed $back): string
    {
        return is_string($back) && str_starts_with($back, '?') && strlen($back) <= self::BACK_MAX ? $back : '';
    }

    /**
     * The as-of date of the facts the Segments last ran on (D6). The page still opens when the warehouse cannot be
     * read: the date is then unknown.
     */
    private static function segmentsAsOf(): ?string
    {
        try {
            return FactsAsOf::latest()?->date->toDateString();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The programme's tiers by code, for their names.
     *
     * @return array<string, string>
     */
    private static function tiers(): array
    {
        return collect(app(ProgrammeTerms::class)->current()['tiers'])->mapWithKeys(fn (array $tier): array => [$tier['code'] => $tier['name']])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(Member $member): array
    {
        return [
            'id' => $member->id,
            'code' => $member->code,
            'phone' => MalaysianPhone::e164($member->phone),
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'email' => $member->email,
            'birthday' => $member->birthday?->toDateString(),
            'gender' => $member->gender?->value,
        ];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
