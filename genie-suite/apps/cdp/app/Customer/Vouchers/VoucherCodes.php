<?php

namespace App\Customer\Vouchers;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Referrals\Referrals;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Tenancy\CurrentTenant;
use Generator;

/**
 * A promo Voucher's codes (CDP prototype v1.1 `voucher-builder.html` Promo Code, `add-voucher-codes.html`, `voucher.html`
 * Codes tab; ADR-050). The builder's first batch is made as the Voucher goes live (`firstBatch`): its one shared code,
 * or its count of unique codes; before its first copy, a save that changes its Promo Code makes the batch again
 * (`remakeFirstBatch`), and after, its terms are fixed (D9). Staff add a batch of unique codes per place they share it
 * (`addBatch`). A unique code is a prefix, six characters from an alphabet without look-alikes and a suffix, no dash;
 * every code is in capitals and unique in the Tenant forever, across every Voucher, ended ones too, and no unique code is
 * any Voucher's shared code. Codes are made in the request, a thousand to a statement: 100,000 take seconds.
 */
final readonly class VoucherCodes
{
    /** v1.1's alphabet: no I, O, 0 or 1, which read alike. 32 characters, so each random byte's low five bits pick one. */
    public const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** The random characters of a unique code, between its prefix and suffix. */
    public const int RANDOM_LENGTH = 6;

    /** The most codes in a batch (v1.1). */
    public const int MAX_CODES = 100000;

    /** Where staff share a batch (Add Voucher Codes' Where it will be shared). */
    public const array PLACES = ['instagram', 'facebook', 'tiktok', 'influencer', 'posters', 'other'];

    /** A shared code: 4 to 16 letters or numbers, once normalised. */
    public const string SHARED_CODE = '/^[A-Z0-9]{4,16}$/';

    /** A prefix or a suffix: up to 6 letters or numbers, once normalised. */
    public const string AFFIX = '/^[A-Z0-9]{0,6}$/';

    /** What the builder's first batch is made from: a change to any remakes it (`remakeFirstBatch`). */
    public const array CODE_TERMS = ['distribution', 'promo_kind', 'promo_code', 'promo_count', 'promo_prefix', 'promo_suffix'];

    private const int CHUNK = 1000;

    public function __construct(private CurrentTenant $tenant) {}

    /**
     * A code as staff or a Member typed it: in capitals, spaces and dashes dropped, as referral codes are.
     */
    public static function normalise(string $code): string
    {
        return Referrals::normalise($code);
    }

    /**
     * The Voucher that already has this code, by name: one of its codes, or its shared code (a draft's too), other than
     * `$except`'s own. Null when the code is free.
     */
    public function takenBy(string $code, ?int $except = null): ?string
    {
        $code = self::normalise($code);
        $owner = VoucherCode::query()->where('code', $code)->when($except !== null, fn ($query) => $query->where('voucher_id', '<>', $except))->value('voucher_id')
            ?? Voucher::query()->where('promo_code', $code)->when($except !== null, fn ($query) => $query->whereKeyNot($except))->value('id');

        if ($owner === null) {
            return null;
        }

        $name = (string) Voucher::query()->whereKey($owner)->value('name');

        return $name === '' ? __('Untitled draft') : $name;
    }

    /**
     * The builder's first batch, from the Voucher's Promo Code, as it goes live: its shared code's one row, or its count
     * of unique codes. Null for a Voucher not collected by promo code. The caller holds the transaction.
     */
    public function firstBatch(Voucher $voucher, int $userId): ?VoucherCodeBatch
    {
        if (! $voucher->isPromo() || $voucher->isDraft() || $voucher->promo_kind === null) {
            return null;
        }

        $shared = $voucher->promo_kind === PromoKind::Shared;
        $batch = VoucherCodeBatch::query()->create([
            'voucher_id' => $voucher->id,
            'kind' => $voucher->promo_kind,
            'place' => null,
            'prefix' => $shared ? null : self::affix($voucher->promo_prefix),
            'suffix' => $shared ? null : self::affix($voucher->promo_suffix),
            'codes' => $shared ? 1 : (int) $voucher->promo_count,
            'created_by' => $userId,
            'created_at' => now(),
        ]);

        if ($shared) {
            VoucherCode::query()->create(['batch_id' => $batch->id, 'voucher_id' => $voucher->id, 'code' => (string) $voucher->promo_code]);
        } else {
            $this->generate($batch);
        }

        return $batch;
    }

    /**
     * After a save of a live promo Voucher not yet collected (its terms not fixed): the first batch made again when what
     * its codes are made from changed (`CODE_TERMS`), else left. The caller holds the transaction, the Voucher just
     * updated.
     */
    public function remakeFirstBatch(Voucher $voucher, int $userId): void
    {
        if ($voucher->isIssued() || ! $voucher->isPromo() || ! $voucher->wasChanged(self::CODE_TERMS)) {
            return;
        }

        VoucherCodeBatch::query()->where('voucher_id', $voucher->id)->whereNull('place')->delete();
        $this->firstBatch($voucher, $userId);
    }

    /**
     * Add Voucher Codes (v1.1 `add-voucher-codes.html`): a batch of unique single-use codes for a place staff share the
     * Voucher, with a prefix and no suffix, whatever the Voucher's own codes are.
     */
    public function addBatch(Voucher $voucher, string $place, int $count, ?string $prefix, int $userId): VoucherCodeBatch
    {
        return CustomerDatabase::transaction(function () use ($voucher, $place, $count, $prefix, $userId): VoucherCodeBatch {
            $batch = VoucherCodeBatch::query()->create([
                'voucher_id' => $voucher->id,
                'kind' => PromoKind::Unique,
                'place' => $place,
                'prefix' => self::affix($prefix),
                'suffix' => null,
                'codes' => $count,
                'created_by' => $userId,
                'created_at' => now(),
            ]);
            $this->generate($batch);

            return $batch;
        });
    }

    /**
     * The Codes tab (v1.1 `voucher.html` Code Batches): each batch, the newest first, with a code of its own for "e.g.",
     * and its copies used (test copies left out) and those uses on the Member's first order (New Members). Members
     * collect a batch's codes into copies under its Offer Issue (`code-batch:{id}`, CollectPromoCode).
     *
     * @return list<array{id: int, kind: string, place: string|null, prefix: string|null, suffix: string|null, codes: int, example: string|null, first: bool, used: int, newMembers: int, createdAt: string}>
     */
    public function rows(Voucher $voucher): array
    {
        $batches = VoucherCodeBatch::query()->where('voucher_id', $voucher->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        if ($batches->isEmpty()) {
            return [];
        }

        $examples = VoucherCode::query()->whereIn('batch_id', $batches->modelKeys())
            ->selectRaw('distinct on (batch_id) batch_id, code')->orderBy('batch_id')->orderBy('id')
            ->toBase()->pluck('code', 'batch_id');
        $uses = $this->uses($voucher, $batches->map(fn (VoucherCodeBatch $batch): string => $batch->issueKey())->all());
        $first = $batches->whereNull('place')->sortBy('id')->first()?->id;

        return $batches->map(fn (VoucherCodeBatch $batch): array => [
            'id' => $batch->id,
            'kind' => $batch->kind->value,
            'place' => $batch->place,
            'prefix' => $batch->prefix,
            'suffix' => $batch->suffix,
            'codes' => $batch->codes,
            'example' => $examples[$batch->id] ?? null,
            'first' => $batch->id === $first,
            'used' => (int) ($uses[$batch->issueKey()]['used'] ?? 0),
            'newMembers' => (int) ($uses[$batch->issueKey()]['new'] ?? 0),
            'createdAt' => $batch->created_at->toIso8601String(),
        ])->values()->all();
    }

    /**
     * The Voucher's uses on a Member's first order through its codes (Profile's New Members), from every batch.
     */
    public function newMembers(Voucher $voucher): int
    {
        $keys = VoucherCodeBatch::query()->where('voucher_id', $voucher->id)->pluck('id')->map(fn ($id): string => 'code-batch:'.$id)->all();

        return (int) collect($this->uses($voucher, $keys))->sum('new');
    }

    /**
     * A batch's codes for its download: each code, whether it was collected and on which Malaysian day. No Member data.
     *
     * @return Generator<int, array{0: string, 1: string, 2: string}>
     */
    public function lines(VoucherCodeBatch $batch): Generator
    {
        foreach (VoucherCode::query()->where('batch_id', $batch->id)->orderBy('id')->lazyById(self::CHUNK) as $code) {
            yield [
                $code->code,
                $code->collected_at === null ? __('No') : __('Yes'),
                $code->collected_at === null ? '' : BusinessDay::on($code->collected_at)->toDateString(),
            ];
        }
    }

    /**
     * Used copies under these Offer Issues, by issue key, and those used on the Member's first order.
     *
     * @param  list<string>  $issueKeys
     * @return array<string, array{used: int, new: int}>
     */
    private function uses(Voucher $voucher, array $issueKeys): array
    {
        if ($issueKeys === []) {
            return [];
        }

        return MemberVoucher::query()
            ->join('offer_issues', 'offer_issues.id', '=', 'member_vouchers.offer_issue_id')
            ->join('reservations', 'reservations.member_voucher_id', '=', 'member_vouchers.id')
            ->join('pos_orders', fn ($join) => $join->on('pos_orders.tenant_id', '=', 'reservations.tenant_id')->on('pos_orders.pos_order_id', '=', 'reservations.pos_order_id'))
            ->where('member_vouchers.voucher_id', $voucher->id)
            ->where('member_vouchers.test', false)
            ->where('member_vouchers.status', MemberVoucherStatus::Used)
            ->whereIn('offer_issues.issue_key', $issueKeys)
            ->whereIn('reservations.kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])
            ->where('reservations.status', ReservationStatus::Confirmed)
            ->whereNull('reservations.returned_at')
            ->whereNull('pos_orders.voided_at')
            ->groupBy('offer_issues.issue_key')
            ->selectRaw('offer_issues.issue_key, count(*) as used, count(*) filter (where not '.VoucherPerformance::RETURNING.') as new')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->issue_key => ['used' => (int) $row->used, 'new' => (int) $row->new]])
            ->all();
    }

    /**
     * Fills a unique batch to its count: random codes a thousand at a time, any already in the Tenant (or a Voucher's
     * shared code) skipped, until it has them all.
     */
    private function generate(VoucherCodeBatch $batch): void
    {
        $tenant = $this->tenant->id();
        $left = $batch->codes;

        while ($left > 0) {
            $codes = array_values(array_unique(array_map(fn (): string => $batch->prefix.self::random().$batch->suffix, range(1, min($left, self::CHUNK)))));
            $left -= CustomerDatabase::connection()->affectingStatement(<<<'SQL'
                insert into voucher_codes (tenant_id, batch_id, voucher_id, code)
                select ?, ?, ?, code from unnest(?::text[]) as code
                where not exists (select 1 from vouchers where vouchers.tenant_id = ? and vouchers.promo_code = code)
                on conflict (tenant_id, code) do nothing
                SQL, [$tenant, $batch->id, $batch->voucher_id, '{'.implode(',', $codes).'}', $tenant]);
        }
    }

    /**
     * Six characters from the alphabet: each random byte's low five bits, as 256 is a multiple of 32.
     */
    private static function random(): string
    {
        $code = '';

        foreach (str_split(random_bytes(self::RANDOM_LENGTH)) as $byte) {
            $code .= self::ALPHABET[ord($byte) & 31];
        }

        return $code;
    }

    /**
     * A prefix or suffix as kept: in capitals, null for none.
     */
    private static function affix(?string $affix): ?string
    {
        $affix = self::normalise((string) $affix);

        return $affix === '' ? null : $affix;
    }
}
