<?php

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The five line-level Voucher types (CDP prototype v1.1 `voucher-builder.html`'s Offer step; ADR-041 §1 as amended):
 * Buy 1 Free 1, Buy X Get Y, Free item, Member price and Bundle, each a `kind` of its own. The CDP works each out from
 * the app's order lines (their quantities and unit prices) and answers what comes off each line, so a hold keeps that
 * answer per line: a discount stacked after it takes from what is left of each line (B1). Each kind has exactly its own
 * columns, and none of a discount's; only a Free item has a minimum spend (v1.1's Minimum Subtotal). A draft may lack
 * them yet, as it may any term (ADR-041 §3).
 */
return new class extends Migration
{
    protected $connection = 'customer';

    private const string LINE_KINDS = "('buy_1_free_1', 'buy_x_get_y', 'free_item', 'member_price', 'bundle')";

    public function up(): void
    {
        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            // The deal's menu items: Buy 1 Free 1's item, Buy X Get Y's item to buy, Free item's and Member price's
            // item, each a list of one; a Bundle's 2 to 20 items.
            $table->jsonb('deal_item_ids')->nullable();
            // Buy X Get Y's item the Member gets.
            $table->string('get_item_id', 100)->nullable();
            // Buy X Get Y's quantities, 1 to 99 each.
            $table->unsignedSmallInteger('buy_qty')->nullable();
            $table->unsignedSmallInteger('get_qty')->nullable();
            // Buy X Get Y's discount on the items got, 1 to 99 percent; null when they are free.
            $table->unsignedSmallInteger('get_percent')->nullable();
            // In sen: Member price's price for its item, a Bundle's for its items.
            $table->unsignedInteger('deal_price')->nullable();
        });

        Schema::connection($this->connection)->table('reservations', function (Blueprint $table) {
            // What a Voucher hold takes off each of the order's lines, `[{line_id, discount}]` in sen, in the order's
            // line order; null when it is off the bill as a whole (or a cash or bonus points hold).
            $table->jsonb('lines')->nullable();
        });

        $lineKinds = self::LINE_KINDS;
        $db = DB::connection($this->connection);
        $db->statement('alter table vouchers drop constraint vouchers_kind');
        $db->statement("alter table vouchers add constraint vouchers_kind check (kind in ('discount', 'cash', 'bonus_points', 'buy_1_free_1', 'buy_x_get_y', 'free_item', 'member_price', 'bundle'))");
        $db->statement(
            "alter table vouchers add constraint vouchers_line_deals check (
                (kind in {$lineKinds} or (deal_item_ids is null and get_item_id is null and buy_qty is null and get_qty is null and get_percent is null and deal_price is null))
                and (kind not in {$lineKinds} or (discount_type is null and amount is null and percent is null and max_discount is null and points_multiplier is null and menu_item_ids is null))
                and (kind not in ('buy_1_free_1', 'buy_x_get_y', 'member_price', 'bundle') or min_spend = 0)
                and (deal_item_ids is null or jsonb_typeof(deal_item_ids) = 'array')
                and (kind not in ('buy_1_free_1', 'free_item') or (get_item_id is null and buy_qty is null and get_qty is null and get_percent is null and deal_price is null
                    and (deal_item_ids is null or jsonb_array_length(deal_item_ids) = 1)
                    and (status = 'draft' or deal_item_ids is not null)))
                and (kind <> 'member_price' or (get_item_id is null and buy_qty is null and get_qty is null and get_percent is null
                    and (deal_item_ids is null or jsonb_array_length(deal_item_ids) = 1) and (deal_price is null or deal_price > 0)
                    and (status = 'draft' or (deal_item_ids is not null and deal_price is not null))))
                and (kind <> 'bundle' or (get_item_id is null and buy_qty is null and get_qty is null and get_percent is null
                    and (deal_item_ids is null or jsonb_array_length(deal_item_ids) between (case when status = 'draft' then 1 else 2 end) and 20)
                    and (deal_price is null or deal_price > 0)
                    and (status = 'draft' or (deal_item_ids is not null and deal_price is not null))))
                and (kind <> 'buy_x_get_y' or (deal_price is null
                    and (deal_item_ids is null or jsonb_array_length(deal_item_ids) = 1)
                    and (buy_qty is null or buy_qty between 1 and 99) and (get_qty is null or get_qty between 1 and 99)
                    and (get_percent is null or get_percent between 1 and 99)
                    and (status = 'draft' or (deal_item_ids is not null and get_item_id is not null and buy_qty is not null and get_qty is not null))))
            )",
        );
    }

    /** What keeps a Voucher's row without cascading: a rollback cannot delete a line-level Voucher any of them holds. */
    private const array HELD_BY = ['member_vouchers', 'offer_issues', 'rewards', 'content_items', 'voucher_cap_alerts'];

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $this->refuseWhatCannotGo($db);
        $db->statement('alter table vouchers drop constraint vouchers_line_deals');
        // The line-level Vouchers no one has had go (their promo codes with them); none is issued or held (above).
        $db->statement('delete from vouchers where kind in '.self::LINE_KINDS);
        $db->statement('alter table vouchers drop constraint vouchers_kind');
        $db->statement("alter table vouchers add constraint vouchers_kind check (kind in ('discount', 'cash', 'bonus_points'))");

        Schema::connection($this->connection)->table('reservations', fn (Blueprint $table) => $table->dropColumn('lines'));
        Schema::connection($this->connection)->table('vouchers', fn (Blueprint $table) => $table->dropColumn(['deal_item_ids', 'get_item_id', 'buy_qty', 'get_qty', 'get_percent', 'deal_price']));
    }

    /**
     * Refuse the rollback, before it changes anything, while a line-level Voucher has been issued or another row holds
     * it: the old kinds cannot say what it is, and deleting it would fail half way on a foreign key.
     */
    private function refuseWhatCannotGo(ConnectionInterface $db): void
    {
        $kept = [];

        foreach ($db->select('select tenant_id, id, name, first_issued_at from vouchers where kind in '.self::LINE_KINDS.' order by tenant_id, id') as $voucher) {
            $by = array_values(array_filter(self::HELD_BY, fn (string $table): bool => $db->table($table)
                ->where('tenant_id', $voucher->tenant_id)->where('voucher_id', $voucher->id)->exists()));

            if ($voucher->first_issued_at !== null || $by !== []) {
                $kept[] = "Tenant {$voucher->tenant_id}'s Voucher {$voucher->id} ({$voucher->name}): "
                    .implode(', ', [...($voucher->first_issued_at !== null ? ['issued'] : []), ...($by !== [] ? ['held by '.implode(', ', $by)] : [])]);
            }
        }

        if ($kept !== []) {
            throw new RuntimeException("Cannot roll back the line-level Vouchers: these must be ended and removed first.\n".implode("\n", $kept));
        }
    }
};
