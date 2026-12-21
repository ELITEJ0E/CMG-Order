<?php

namespace App\Customer\Members\Imports;

use App\Customer\CustomerDatabase;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Import Members' staff actions (HITL 60): upload a file (a draft, its header and first row read for Check &
 * Import), start it with its columns mapped (and, for balances, the old system's total typed), or discard a draft.
 * One import of a Tenant runs at a time: a balances file needs the profiles imported before it.
 */
final class MemberImports
{
    /**
     * @throws ValidationException when the file has no header or no rows
     */
    public function upload(UploadedFile $upload, ImportKind $kind, User $by, ?MemberImport $replaces = null): MemberImport
    {
        $file = ImportFile::fromBytes((string) $upload->get());
        ['header' => $header, 'sample' => $sample, 'rows' => $rows] = $file->summary();

        if ($header === [] || $rows === 0) {
            throw ValidationException::withMessages(['file' => __('The file has no rows under its header.')]);
        }

        return CustomerDatabase::transaction(function () use ($replaces, $kind, $by, $upload, $file, $header, $sample, $rows): MemberImport {
            if ($replaces?->status === ImportStatus::Draft) {
                $replaces->delete();
            }

            return MemberImport::query()->create([
                'user_id' => $by->id,
                'kind' => $kind,
                'file_name' => mb_substr($upload->getClientOriginalName(), 0, 255),
                'status' => ImportStatus::Draft,
                'file' => $file->contents,
                'header' => $header,
                'sample' => $sample,
                'rows' => $rows,
            ]);
        });
    }

    /**
     * Starts a draft: its rows are read, checked and applied on the queue.
     *
     * @param  array<string, int>  $mapping  each field's column index
     *
     * @throws ValidationException when the mapping is incomplete, or another import is running
     */
    public function start(MemberImport $import, ImportKind $kind, array $mapping, ?int $expectedPoints): void
    {
        $missing = array_diff($kind->required(), array_keys($mapping));

        if ($missing !== []) {
            throw ValidationException::withMessages(['mapping' => __('Map a column to :fields.', ['fields' => implode(', ', $missing)])]);
        }

        if ($kind->oneOf() !== [] && array_intersect($kind->oneOf(), array_keys($mapping)) === []) {
            throw ValidationException::withMessages(['mapping' => __('Map a column to at least one of :fields: consent is never assumed.', ['fields' => implode(', ', $kind->oneOf())])]);
        }

        if ($kind === ImportKind::Balances && $expectedPoints === null) {
            throw ValidationException::withMessages(['expected_points' => __('Type the total points of the system the balances come from.')]);
        }

        CustomerDatabase::transaction(function () use ($import, $kind, $mapping, $expectedPoints): void {
            // One at a time per Tenant, decided under a lock so two starts cannot both pass.
            CustomerDatabase::lockFor("member-imports:{$import->tenant_id}");

            if (MemberImport::query()->whereIn('status', ImportStatus::running())->exists()) {
                throw ValidationException::withMessages(['mapping' => __('Another import is running. Start this one when it has finished.')]);
            }

            $import->refresh();

            if ($import->status !== ImportStatus::Draft) {
                throw ValidationException::withMessages(['mapping' => __('This import has already started.')]);
            }

            // The first row was shown only to map the columns: it is a Member's personal data, kept no longer (ADR-022).
            $import->forceFill([
                'sample' => [],
                'kind' => $kind,
                'mapping' => $mapping,
                'expected_points' => $kind === ImportKind::Balances ? $expectedPoints : null,
                'status' => ImportStatus::Queued,
                'started_at' => now(),
            ])->save();
        });

        dispatch(new RunMemberImport($import->tenant_id, $import->id));
    }

    /**
     * The rows held back, as a CSV to fix and import again: the file's own columns, then the row's line and why.
     *
     * @return iterable<int, list<string|int>>
     */
    public function heldRows(MemberImport $import): iterable
    {
        yield array_map(ImportFile::forSpreadsheet(...), [...$import->header, 'line', 'reason']);

        foreach ($import->rows()->where('status', ImportRowStatus::Held)->whereNotNull('cells')->lazyById(1000) as $row) {
            $cells = array_pad($row->cells ?? [], count($import->header), '');

            yield [...array_map(ImportFile::forSpreadsheet(...), $cells), $row->line, (string) $row->reason];
        }
    }
}
