<?php

namespace App\Home;

use App\Automations\Automation;
use App\Campaigns\Campaign;
use App\Customer\Vouchers\HomeVouchers;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Support\Facades\Gate;

/**
 * Home's Jump Back In (CDP hi-fi `home.html`, `shell.js`; HITL 3 group A, A5): the Campaigns, Automations, Vouchers
 * and Segments a person opened last in the current Tenant, newest first. Kept on the server, so a person finds them on any browser
 * (HITL 3). Each is named as it is now; one deleted, or one the person may no longer open, is left out.
 */
final readonly class RecentRecords
{
    /** How many a person's are kept: enough that five remain when some can no longer be opened. */
    public const int KEPT = 20;

    /** How many Jump Back In shows. */
    public const int SHOWN = 5;

    public function __construct(private CurrentTenant $tenant, private HomeVouchers $vouchers) {}

    /**
     * Records that the person opened the record now: it moves to the top of their list, and the oldest past KEPT go.
     */
    public function opened(int $userId, RecordType $type, int $recordId): void
    {
        RecentRecord::query()->upsert(
            [['tenant_id' => $this->tenant->id(), 'user_id' => $userId, 'type' => $type->value, 'record_id' => $recordId, 'opened_at' => now()]],
            ['tenant_id', 'user_id', 'type', 'record_id'],
            ['opened_at'],
        );

        $kept = RecentRecord::query()->where('user_id', $userId)->orderByDesc('opened_at')->orderByDesc('id')->limit(self::KEPT)->pluck('id');
        RecentRecord::query()->where('user_id', $userId)->whereKeyNot($kept)->delete();
    }

    /**
     * The person's last SHOWN records they may still open, newest first. `draft` marks a draft Voucher, an unfinished save.
     *
     * @return list<array{type: string, id: int, name: string, href: string, openedAt: string, draft: bool}>
     */
    public function of(int $userId): array
    {
        $rows = RecentRecord::query()->where('user_id', $userId)->orderByDesc('opened_at')->orderByDesc('id')->get();
        $ids = fn (RecordType $type): array => $rows->where('type', $type)->pluck('record_id')->all();

        $found = [
            RecordType::Campaign->value => Campaign::query()->whereKey($ids(RecordType::Campaign))->pluck('name', 'id')
                ->map(fn (string $name): array => ['name' => $name, 'draft' => false])->all(),
            RecordType::Automation->value => Automation::query()->whereKey($ids(RecordType::Automation))->pluck('name', 'id')
                ->map(fn (string $name): array => ['name' => $name, 'draft' => false])->all(),
            RecordType::Voucher->value => Gate::allows(Entitlement::MobileApp->value) ? $this->vouchers->named($ids(RecordType::Voucher)) : [],
            RecordType::Segment->value => Gate::allows(Permission::BuildSegments->value)
                ? Segment::query()->whereKey($ids(RecordType::Segment))->pluck('name', 'id')->map(fn (string $name): array => ['name' => $name, 'draft' => false])->all()
                : [],
        ];

        return $rows
            ->filter(fn (RecentRecord $row): bool => isset($found[$row->type->value][$row->record_id]))
            ->take(self::SHOWN)
            ->map(fn (RecentRecord $row): array => [
                'type' => $row->type->value,
                'id' => $row->record_id,
                ...$found[$row->type->value][$row->record_id],
                'href' => "/{$row->type->value}s/{$row->record_id}",
                'openedAt' => $row->opened_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
