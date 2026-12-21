<?php

namespace App\Customer\Members\Imports\Http;

use App\Customer\Members\Imports\ImportKind;
use App\Customer\Members\Imports\ImportStatus;
use App\Customer\Members\Imports\MemberImport;
use App\Customer\Members\Imports\MemberImports;
use App\Customer\Members\Imports\PruneMemberImports;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import Members (CDP HITL 60): Import History, and New Import in two steps, Upload then Check & Import, as CDP
 * hi-fi v1.0's `import.html`. Admins only (`members.import`).
 */
final class MemberImportsController
{
    public function index(): Response
    {
        $imports = MemberImport::query()
            ->where('status', '<>', ImportStatus::Draft)
            ->with('user:id,name')
            ->latest('started_at')
            ->latest('id')
            ->get();

        return Inertia::render('Members/Imports/Index', [
            'imports' => $imports->map(fn (MemberImport $import): array => self::row($import))->all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Members/Imports/Create', ['kinds' => self::kinds(), 'draft' => null]);
    }

    public function store(UploadImportRequest $request, MemberImports $imports): RedirectResponse
    {
        $replaces = $request->integer('replaces') > 0 ? MemberImport::query()->find($request->integer('replaces')) : null;
        $import = $imports->upload($request->file('file'), ImportKind::from($request->string('kind')->value()), self::user($request), $replaces);

        return to_route('members.imports.edit', $import);
    }

    public function edit(MemberImport $import): Response|RedirectResponse
    {
        if ($import->status !== ImportStatus::Draft) {
            return to_route('members.imports.index');
        }

        return Inertia::render('Members/Imports/Create', [
            'kinds' => self::kinds(),
            'draft' => [
                'id' => $import->id,
                'kind' => $import->kind->value,
                'fileName' => $import->file_name,
                'rows' => $import->rows,
                'columns' => array_map(fn (string $header, int $index): array => ['header' => $header, 'sample' => $import->sample[$index] ?? ''], $import->header, array_keys($import->header)),
            ],
        ]);
    }

    public function update(StartImportRequest $request, MemberImport $import, MemberImports $imports): RedirectResponse
    {
        $imports->start($import, $request->kind(), $request->mapping(), $request->filled('expected_points') ? $request->integer('expected_points') : null);

        return to_route('members.imports.index')->with('status', trans_choice(
            '{1} :count row from :file is queued for import. The new import is at the top of Import History.|[2,*] :count rows from :file are queued for import. The new import is at the top of Import History.',
            $import->rows,
            ['count' => number_format($import->rows), 'file' => $import->file_name],
        ));
    }

    /** Remove, in Step 1: the draft goes, file and all. */
    public function destroy(MemberImport $import): RedirectResponse
    {
        if ($import->status === ImportStatus::Draft) {
            $import->delete();
        }

        return to_route('members.imports.create');
    }

    /** The rows held back, with their reasons, to fix and import again. */
    public function held(MemberImport $import, MemberImports $imports): StreamedResponse
    {
        abort_unless(PruneMemberImports::heldRowsKept($import), 404);

        $name = pathinfo($import->file_name, PATHINFO_FILENAME).'-held-back.csv';

        return response()->streamDownload(function () use ($imports, $import): void {
            $out = fopen('php://output', 'w');
            // Excel reads the file as UTF-8 with the mark.
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($imports->heldRows($import) as $row) {
                fputcsv($out, $row, escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(MemberImport $import): array
    {
        return [
            'id' => $import->id,
            'kind' => $import->kind->value,
            'fileName' => $import->file_name,
            'status' => $import->status->value,
            'startedAt' => ($import->started_at ?? $import->created_at)->toIso8601String(),
            'rows' => $import->rows,
            'taken' => $import->taken,
            'held' => $import->held,
            'createdMembers' => $import->created_members,
            'matchedMembers' => $import->matched_members,
            'unknownOutlets' => $import->unknown_outlets,
            'points' => $import->points,
            'expectedPoints' => $import->expected_points,
            'failure' => $import->failure,
            'by' => $import->user?->name,
            'heldFile' => PruneMemberImports::heldRowsKept($import) && ! $import->status->isRunning(),
        ];
    }

    /**
     * Each kind's fields, for the template and the mapping.
     *
     * @return list<array{kind: string, fields: list<string>, required: list<string>, oneOf: list<string>}>
     */
    private static function kinds(): array
    {
        return array_map(fn (ImportKind $kind): array => [
            'kind' => $kind->value,
            'fields' => $kind->fields(),
            'required' => $kind->required(),
            'oneOf' => $kind->oneOf(),
        ], ImportKind::cases());
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
