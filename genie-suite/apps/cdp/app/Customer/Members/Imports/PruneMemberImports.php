<?php

namespace App\Customer\Members\Imports;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Keeps an imported file's personal data no longer than it is needed (ADR-022): a draft never started goes after a
 * day, file and all; an ended import keeps no file, first-row sample or row's mobile; and the rows held back by a
 * finished import lose their cells after 30 days, when the file of held rows can no longer be downloaded. The import's
 * counts stay in Import History.
 */
#[Signature('member-imports:prune')]
#[Description('Delete Member import drafts left for a day, and clear held rows 30 days after their import ended')]
final class PruneMemberImports extends Command
{
    public const int DRAFT_HOURS = 24;

    public const int HELD_DAYS = 30;

    public function handle(): int
    {
        $drafts = MemberImport::query()->withoutGlobalScope('tenant')
            ->where('status', ImportStatus::Draft)
            ->where('updated_at', '<', now()->subHours(self::DRAFT_HOURS))
            ->delete();

        // An ended import's file and rows' mobiles are cleared as it ends (MemberImportRun::stop), and a started one's
        // first-row sample as it starts (MemberImports::start); this catches any left behind.
        MemberImport::query()->withoutGlobalScope('tenant')
            ->whereNotIn('status', [ImportStatus::Draft, ...ImportStatus::running()])
            ->where(fn ($kept) => $kept->whereNotNull('file')->orWhereRaw("sample <> '[]'::jsonb"))
            ->update(['file' => null, 'sample' => '[]']);

        MemberImportRow::query()->withoutGlobalScope('tenant')
            ->whereNotNull('phone')
            ->whereIn('member_import_id', MemberImport::query()->withoutGlobalScope('tenant')->whereNotNull('finished_at')->select('id'))
            ->update(['phone' => null]);

        $cleared = MemberImportRow::query()->withoutGlobalScope('tenant')
            ->whereNotNull('cells')
            ->whereIn('member_import_id', MemberImport::query()->withoutGlobalScope('tenant')
                ->whereNotNull('finished_at')
                ->where('finished_at', '<', now()->subDays(self::HELD_DAYS))
                ->select('id'))
            ->update(['cells' => null]);

        $this->components->info("Deleted {$drafts} ".str('draft')->plural($drafts).", cleared {$cleared} held ".str('row')->plural($cleared).'.');

        return self::SUCCESS;
    }

    /**
     * Whether the import's held rows can still be downloaded.
     */
    public static function heldRowsKept(MemberImport $import): bool
    {
        return $import->held > 0 && ($import->finished_at === null || $import->finished_at->isAfter(now()->subDays(self::HELD_DAYS)));
    }
}
