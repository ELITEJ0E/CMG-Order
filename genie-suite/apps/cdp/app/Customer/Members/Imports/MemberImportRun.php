<?php

namespace App\Customer\Members\Imports;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;

/**
 * Runs a started import one step at a time (HITL 60), each short enough for one job on the Customer API's queue:
 * read the file's rows a part at a time (queued), check them as a whole (checking), then apply them a batch at a time
 * (importing), then finish. Every step is called with the import locked, in the caller's transaction, and moves it on,
 * so a step run twice (a retried job) does its work once.
 *
 * - A row the reader cannot read is held back with its reason; so is a later row with a mobile an earlier one has.
 * - Balances: the file's total must be the one staff typed, or the import is refused and nothing is applied. Then a
 *   row for a phone that is no Member's, or a Member with an opening balance already, is held back.
 * - However it ends (done, refused or failed), the file and every row's cells but the held rows' are cleared
 *   (ADR-022, HITL 68), and the change log records it (HITL 64).
 */
final readonly class MemberImportRun
{
    /** Rows applied in one job: a few seconds' work, well inside the queue's 90 seconds. */
    public const int BATCH = 500;

    /** Rows read from the file in one job: 20 MB is some 200,000 rows, so about ten jobs. */
    public const int READ = 20_000;

    /** Rows written to member_import_rows in one insert. */
    private const int INSERT = 1000;

    public function __construct(
        private ImportRowReader $reader,
        private ImportProfile $profiles,
        private ImportBalance $balances,
        private ChangeLog $changes,
        private int $readRows = self::READ,
    ) {}

    /**
     * Does the import's next step.
     *
     * @return bool whether there is more to do
     */
    public function step(MemberImport $import): bool
    {
        match ($import->status) {
            ImportStatus::Queued => $this->read($import),
            ImportStatus::Checking => $this->check($import),
            ImportStatus::Importing => $this->apply($import),
            default => null,
        };

        $import->save();

        return $import->status->isRunning();
    }

    /**
     * Reads the next part of the file into rows, from where the last part ended; with the last part, the file goes.
     */
    private function read(MemberImport $import): void
    {
        $file = ImportFile::fromBytes((string) $import->file);
        // The header is the first row of the file, so only the first part skips it.
        $header = $import->read_offset === 0;
        $pending = [];
        $read = 0;

        foreach ($file->rowsFrom($import->read_offset, $import->cursor) as $line => [$cells, $next]) {
            if ($read === $this->readRows) {
                break;
            }

            $import->forceFill(['read_offset' => $next, 'cursor' => $line]);

            if ($header) {
                $header = false;

                continue;
            }

            $pending[] = $this->row($import, $line, $cells);
            $read++;

            if (count($pending) === self::INSERT) {
                MemberImportRow::query()->insert($pending);
                $pending = [];
            }
        }

        if ($pending !== []) {
            MemberImportRow::query()->insert($pending);
        }

        if ($read < $this->readRows) {
            $import->forceFill(['file' => null, 'cursor' => 0, 'status' => ImportStatus::Checking]);
        }
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, mixed>
     */
    private function row(MemberImport $import, int $line, array $cells): array
    {
        $row = ['tenant_id' => $import->tenant_id, 'member_import_id' => $import->id, 'line' => $line, 'cells' => json_encode($cells)];

        try {
            ['phone' => $phone, 'values' => $values] = $this->reader->read($import->kind, $cells, $import->mapping);

            return [...$row, 'phone' => $phone, 'fields' => json_encode($values), 'status' => ImportRowStatus::Valid->value, 'reason' => null];
        } catch (RowHeldBack $held) {
            return [...$row, 'phone' => null, 'fields' => null, 'status' => ImportRowStatus::Held->value, 'reason' => $held->getMessage()];
        }
    }

    private function check(MemberImport $import): void
    {
        $db = CustomerDatabase::connection();

        if ($import->kind === ImportKind::Balances) {
            // The file's total, of every row whose points can be read: a short file (a cut-off export, the wrong
            // sheet) is refused before any points move.
            $total = 0;
            $unread = 0;

            foreach (MemberImportRow::query()->where('member_import_id', $import->id)->lazyById(self::INSERT) as $row) {
                $points = ImportRowReader::points($row->cells ?? [], $import->mapping);
                $points === null ? $unread++ : $total += $points;
            }

            $import->points = $total;

            if ($total !== $import->expected_points) {
                $this->stop($import, ImportStatus::Refused, $unread === 0
                    ? __('The file\'s points add up to :total, not the :expected typed. Nothing was imported.', ['total' => number_format($total), 'expected' => number_format((int) $import->expected_points)])
                    : __('The file\'s points add up to :total, not the :expected typed, and :unread rows\' points can\'t be read. Nothing was imported.', ['total' => number_format($total), 'expected' => number_format((int) $import->expected_points), 'unread' => number_format($unread)]));

                return;
            }
        }

        // A mobile on more than one row: only the first is imported.
        $db->update(<<<'SQL'
            update member_import_rows as rows
            set status = 'held', fields = null, reason = ?
            from (
                select id, line, min(line) over (partition by phone) as first_line
                from member_import_rows
                where member_import_id = ? and status = 'valid'
            ) as lines
            where rows.id = lines.id and lines.line <> lines.first_line
            SQL, [__('The mobile is on an earlier row too: only that row is imported.'), $import->id]);

        if ($import->kind === ImportKind::Balances) {
            $db->update(<<<'SQL'
                update member_import_rows as rows
                set status = 'held', fields = null, reason = ?
                where member_import_id = ? and status = 'valid'
                    and not exists (select from members where members.tenant_id = rows.tenant_id and members.phone = rows.phone and members.deleted_at is null)
                SQL, [__('No Member has this mobile: import their profile first.'), $import->id]);

            $db->update(<<<'SQL'
                update member_import_rows as rows
                set status = 'held', fields = null, reason = ?
                from members
                where rows.member_import_id = ? and rows.status = 'valid'
                    and members.tenant_id = rows.tenant_id and members.phone = rows.phone and members.deleted_at is null
                    and exists (select from point_entries where point_entries.tenant_id = members.tenant_id and point_entries.member_id = members.id and point_entries.kind = 'opening')
                SQL, [__('This Member already has an opening balance.'), $import->id]);
        }

        $import->forceFill(['status' => ImportStatus::Importing, 'points' => 0, 'cursor' => 0]);
    }

    private function apply(MemberImport $import): void
    {
        $rows = MemberImportRow::query()
            ->where('member_import_id', $import->id)
            ->where('status', ImportRowStatus::Valid)
            ->where('line', '>', $import->cursor)
            ->orderBy('line')
            ->limit(self::BATCH)
            ->get();

        foreach ($rows as $row) {
            try {
                // A savepoint, so a row held back leaves nothing half done.
                CustomerDatabase::transaction(function () use ($import, $row): void {
                    if ($import->kind === ImportKind::Profiles) {
                        $applied = $this->profiles->apply($import, (string) $row->phone, $row->fields ?? []);
                        $applied['created'] ? $import->created_members++ : $import->matched_members++;

                        if ($applied['unknownOutlet']) {
                            $import->unknown_outlets++;
                        }
                    } else {
                        $import->points += $this->balances->apply($import, (string) $row->phone, $row->fields ?? []);
                    }

                    $row->forceFill(['status' => ImportRowStatus::Taken, 'fields' => null])->save();
                });
            } catch (RowHeldBack $held) {
                $row->forceFill(['status' => ImportRowStatus::Held, 'fields' => null, 'reason' => $held->getMessage()])->save();
            }

            $import->cursor = $row->line;
        }

        if ($rows->count() < self::BATCH) {
            $this->stop($import, ImportStatus::Done);
        }
    }

    /**
     * Ends the import, done, refused or failed (the caller holds it locked): the file, every row's mobile, and the cells
     * of every row not held back are cleared, as nothing needs them now (ADR-022); the held rows' cells stay 30 days,
     * to be downloaded and fixed (PruneMemberImports). The change log records it, whichever way it ended. Not for an
     * import already ended.
     */
    public function stop(MemberImport $import, ImportStatus $status, ?string $failure = null): void
    {
        MemberImportRow::query()->where('member_import_id', $import->id)->where('status', '<>', ImportRowStatus::Held)
            ->where(fn ($kept) => $kept->whereNotNull('cells')->orWhereNotNull('phone'))
            ->update(['cells' => null, 'fields' => null, 'phone' => null]);
        // A held row's file is made from its cells; its mobile was read only to run the import.
        MemberImportRow::query()->where('member_import_id', $import->id)->whereNotNull('phone')->update(['phone' => null]);
        $import->forceFill(['status' => $status, 'failure' => $failure, 'file' => null, 'finished_at' => now()]);
        $this->count($import);

        $this->changes->record($import->user_id, ChangeArea::Imports, "import.{$import->kind->value}", ['member_import', $import->id, $import->file_name], [
            'file' => [null, $import->file_name],
            'result' => [null, $status->value],
            'rows' => [null, $import->rows],
            'imported' => [null, $import->taken],
            'held_back' => [null, $import->held],
            ...$import->kind === ImportKind::Balances ? ['points' => [null, $import->points], 'expected_points' => [null, $import->expected_points]] : [],
        ]);
    }

    private function count(MemberImport $import): void
    {
        $counts = MemberImportRow::query()
            ->where('member_import_id', $import->id)
            ->groupBy('status')
            ->selectRaw('status, count(*) as rows')
            ->toBase()
            ->pluck('rows', 'status');

        $import->forceFill([
            'taken' => (int) ($counts[ImportRowStatus::Taken->value] ?? 0),
            'held' => (int) ($counts[ImportRowStatus::Held->value] ?? 0),
        ]);
    }
}
