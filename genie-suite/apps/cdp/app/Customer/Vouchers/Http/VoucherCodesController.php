<?php

namespace App\Customer\Vouchers\Http;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherCodeBatch;
use App\Customer\Vouchers\VoucherCodes;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A promo Voucher's code batches (ADR-050): Add Voucher Codes (CDP prototype v1.1 `add-voucher-codes.html`), a batch of
 * unique single-use codes for a place staff share it, and a batch's download, the codes to hand out (the builder's
 * "Download the full list", `voucher-builder.html`). Only while the Voucher runs: an ended one takes no more codes.
 */
final class VoucherCodesController
{
    public function create(Request $request, Voucher $voucher): Response|RedirectResponse
    {
        if (($refused = self::refused($voucher)) !== null) {
            return to_route('vouchers.show', $voucher)->withErrors(['status' => $refused]);
        }

        return Inertia::render('Vouchers/Codes/Create', [
            'voucher' => ['id' => $voucher->id, 'name' => $voucher->name],
            'places' => VoucherCodes::PLACES,
            // v1.1's `PX`: the Voucher's own prefix, else the Tenant's initials.
            'prefix' => $voucher->promo_prefix ?? self::initials((string) self::user($request)->tenant?->name),
        ]);
    }

    public function store(Request $request, Voucher $voucher, VoucherCodes $codes, ChangeLog $log): RedirectResponse
    {
        if (($refused = self::refused($voucher)) !== null) {
            return to_route('vouchers.show', $voucher)->withErrors(['status' => $refused]);
        }

        $request->merge(['prefix' => VoucherCodes::normalise((string) $request->input('prefix'))]);
        $input = $request->validate([
            'place' => ['required', Rule::in(VoucherCodes::PLACES)],
            'count' => ['required', 'integer', 'min:1', 'max:'.VoucherCodes::MAX_CODES],
            'prefix' => ['nullable', 'string', 'regex:'.VoucherCodes::AFFIX],
        ], [
            'place.*' => __('Choose where it will be shared.'),
            'count.required' => __('Enter how many codes to create.'),
            'count.*' => __('Enter a whole number from 1 to 100,000.'),
            'prefix.*' => __('Use letters or numbers only, up to 6.'),
        ]);

        $user = self::user($request);
        $count = (int) $input['count'];
        $batch = $codes->addBatch($voucher, $input['place'], $count, $input['prefix'] ?? null, $user->id);
        $log->record($user->id, ChangeArea::Vouchers, 'voucher.codes_add', ['voucher', $voucher->id, $voucher->name], [
            'place' => [null, $batch->place],
            'codes' => [null, $batch->codes],
            'prefix' => [null, $batch->prefix],
        ]);

        return to_route('vouchers.show', ['voucher' => $voucher, 'tab' => 'codes'])
            ->with('status', trans_choice(':count code created; the new batch is at the top of Code Batches.|:count codes created; the new batch is at the top of Code Batches.', $count, ['count' => number_format($count)]));
    }

    /**
     * A batch's codes as CSV: each code, whether a Member collected it, and on which day. No Member data, so nothing
     * logged.
     */
    public function download(Voucher $voucher, VoucherCodeBatch $batch, VoucherCodes $codes): StreamedResponse
    {
        abort_unless($batch->voucher_id === $voucher->id, 404);

        $name = Str::slug($voucher->name ?: 'voucher').'-'.Str::slug($batch->place ?? 'first-batch').'-'.$batch->id.'-codes.csv';

        return response()->streamDownload(function () use ($codes, $batch): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [__('Code'), __('Collected'), __('Collected On')], escape: '');

            foreach ($codes->lines($batch) as $line) {
                fputcsv($out, $line, escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Why the Voucher takes no new batch: a draft, not collected by promo code, or ended (or past its last day).
     */
    private static function refused(Voucher $voucher): ?string
    {
        return match (true) {
            $voucher->isDraft() => __('A draft has no codes yet: create the voucher first.'),
            ! $voucher->isPromo() => __('Members do not collect this voucher with a promo code.'),
            $voucher->isEnded() || $voucher->terms()->expiredAt(now()) => __('This voucher has ended, so it takes no new codes.'),
            default => null,
        };
    }

    /**
     * A name's initials as a prefix, e.g. "HH" for Hungry House: up to 6 letters or numbers.
     */
    private static function initials(string $name): ?string
    {
        $initials = collect(preg_split('/\s+/', trim($name)) ?: [])
            ->map(fn (string $word): string => VoucherCodes::normalise(mb_substr(preg_replace('/[^A-Za-z0-9]/', '', $word) ?? '', 0, 1)))
            ->implode('');

        return $initials === '' ? null : substr($initials, 0, 6);
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
