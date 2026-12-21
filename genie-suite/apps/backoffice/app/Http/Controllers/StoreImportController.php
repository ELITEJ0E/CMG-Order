<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bulk store import/update via CSV.
 *
 * - Download a template with the expected columns + a sample row.
 * - Upload a filled template to upsert stores by `store_id` (create if new,
 *   update if the store_id already exists for the current business).
 * - Validation is per-row with row numbers; the whole import is transactional,
 *   so a single bad row aborts the entire batch (no partial applies).
 *
 * Note: nested service-type hours are NOT part of the CSV (they don't fit a flat
 * row). Set those per store in the store form. The CSV covers scalar fields.
 */
class StoreImportController extends Controller
{
    /** CSV columns, in order. */
    private const COLUMNS = [
        'store_id', 'code', 'name', 'address', 'phone_no', 'latitude', 'longitude',
        'tier', 'status', 'receive_order',
        'tax_1_applicable', 'tax_1', 'tax_2_applicable', 'tax_2', 'tax_3_applicable', 'tax_3',
    ];

    private function business(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    /**
     * Download a CSV template with headers + one example row.
     */
    public function template(Request $request): StreamedResponse
    {
        $this->business($request);

        $sample = [
            'ST-001', 'ST-001', 'Downtown Branch', '123 Main St', '+1 555 0100',
            '3.139003', '101.686852', '1', '1', '1',
            '1', '6', '0', '0', '0', '0',
        ];

        return response()->streamDownload(function () use ($sample) {
            $out = fopen('php://output', 'wb');
            fputcsv($out, self::COLUMNS, ',', '"', '\\');
            fputcsv($out, $sample, ',', '"', '\\');
            fclose($out);
        }, 'stores-template.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Process an uploaded CSV: validate every row, then upsert transactionally.
     */
    public function import(Request $request): RedirectResponse
    {
        $business = $this->business($request);

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:4096'],
        ]);

        $rows = $this->readCsv($request->file('file')->getRealPath());

        if ($rows === null) {
            return back()->withErrors(['file' => 'The CSV header does not match the template. Download a fresh template.']);
        }

        if ($rows === []) {
            return back()->withErrors(['file' => 'The file has no data rows.']);
        }

        // Validate all rows first; collect row-numbered errors.
        $errors = [];
        $prepared = [];
        $seenStoreIds = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2; // +1 for header, +1 for 1-based

            $data = $this->normalizeRow($row);
            $validator = Validator::make($data, $this->rowRules());

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $msg) {
                    $errors[] = "Row {$line}: {$msg}";
                }

                continue;
            }

            // Duplicate store_id within the same file.
            if (isset($seenStoreIds[$data['store_id']])) {
                $errors[] = "Row {$line}: duplicate store_id '{$data['store_id']}' in the file.";

                continue;
            }
            $seenStoreIds[$data['store_id']] = true;
            $prepared[] = $data;
        }

        if ($errors !== []) {
            return back()->withErrors(['import' => $errors]);
        }

        // All rows valid — upsert transactionally.
        [$created, $updated] = DB::transaction(function () use ($business, $request, $prepared) {
            $created = 0;
            $updated = 0;

            foreach ($prepared as $data) {
                // Currency is inherited from the business.
                $data['currency'] = $business->currency ?: 'MYR';

                $existing = $business->stores()->where('store_id', $data['store_id'])->first();

                if ($existing) {
                    $existing->update($data);
                    $updated++;
                } else {
                    $business->stores()->create($data + ['created_by' => $request->user()->id]);
                    $created++;
                }
            }

            return [$created, $updated];
        });

        return redirect()->route('portal.stores.index')
            ->with('status', "Import complete: {$created} created, {$updated} updated.");
    }

    /**
     * Read + header-check the CSV. Returns rows as assoc arrays keyed by column,
     * null if the header doesn't match.
     *
     * @return array<int, array<string, string>>|null
     */
    private function readCsv(string $path): ?array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if ($header === false) {
            fclose($handle);

            return null;
        }

        $header = array_map(static fn ($h) => strtolower(trim((string) $h)), $header);
        if ($header !== self::COLUMNS) {
            fclose($handle);

            return null;
        }

        $rows = [];
        while (($line = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            // Skip fully-empty lines.
            if (count(array_filter($line, static fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine(self::COLUMNS, array_pad(array_slice($line, 0, count(self::COLUMNS)), count(self::COLUMNS), ''));
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Normalize raw CSV strings into typed values for validation + upsert.
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $bool = static fn ($v) => in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes', 'y'], true);
        $num = static fn ($v) => trim((string) $v) === '' ? 0 : (float) $v;
        $nullable = static fn ($v) => trim((string) $v) === '' ? null : trim((string) $v);

        return [
            'store_id' => trim((string) $row['store_id']),
            'code' => trim((string) $row['code']),
            'name' => trim((string) $row['name']),
            'address' => $nullable($row['address']),
            'phone_no' => $nullable($row['phone_no']),
            'latitude' => $nullable($row['latitude']),
            'longitude' => $nullable($row['longitude']),
            'tier' => trim((string) $row['tier']) === '' ? null : (int) $row['tier'],
            'status' => $bool($row['status']),
            'receive_order' => $bool($row['receive_order']),
            'tax_1_applicable' => $bool($row['tax_1_applicable']),
            'tax_2_applicable' => $bool($row['tax_2_applicable']),
            'tax_3_applicable' => $bool($row['tax_3_applicable']),
            'tax_1' => $num($row['tax_1']),
            'tax_2' => $num($row['tax_2']),
            'tax_3' => $num($row['tax_3']),
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rowRules(): array
    {
        return [
            'store_id' => ['required', 'string', 'max:50'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone_no' => ['nullable', 'string', 'max:50'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'tier' => ['nullable', 'integer', 'min:0'],
            'tax_1' => ['numeric', 'min:0', 'max:100'],
            'tax_2' => ['numeric', 'min:0', 'max:100'],
            'tax_3' => ['numeric', 'min:0', 'max:100'],
        ];
    }
}
