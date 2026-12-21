<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The catalogue: everything a device needs to sell with no network (plan C2). The menu, its modifiers, discounts
     * and reasons are the Tenant's; availability, the floor and the settings are each outlet's. As in B3b, every row
     * names its Tenant and its foreign keys include it, so no row can join two Tenants' records. Nothing here is
     * deleted: records are deactivated, as orders will point at them.
     */
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            // Raised by every write to what the outlet's devices get (App\Catalog\CatalogRevision), in the write's own
            // transaction: the cached catalogue is good while it matches.
            $table->bigInteger('catalog_revision')->default(0);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->string('code', 20);
            $table->string('name', 100);
            // The heading the category sits under on the menu rail ("Core menu", "Drinks & extras").
            $table->string('group', 50)->nullable();
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('category_id');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('subcategory', 50)->nullable();
            $table->string('description', 500)->nullable();
            // Sen, the same at every outlet (tier prices per outlet are a later slice).
            $table->integer('price');
            $table->string('size', 30)->nullable();
            // The kitchen station its tickets go to (Grill, Fryer, Beverage…).
            $table->string('station', 50)->nullable();
            // App\Domain\Menu\Daypart: all three or none; none is all day.
            $table->string('daypart_name', 50)->nullable();
            $table->char('daypart_starts', 5)->nullable();
            $table->char('daypart_ends', 5)->nullable();
            // App\Domain\Menu\ItemBadge; none for a core item.
            $table->string('badge', 20)->nullable();
            // A combo's contents, as the tile and the ticket list them.
            $table->jsonb('combo_contents')->nullable();
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
            $table->index('category_id');
            $table->foreign(['tenant_id', 'category_id'])->references(['tenant_id', 'id'])->on('categories');
        });

        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->string('code', 20);
            $table->string('name', 50);
            $table->string('full_name', 100);
            // Choices counted with their quantities.
            $table->smallInteger('min');
            $table->smallInteger('max');
            // The column the item popup puts it in, 1 to 4, left to right.
            $table->smallInteger('slot');
            // Offered on takeaway only (Packaging): hidden on dine-in.
            $table->boolean('takeaway_only')->default(false);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('modifier_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('modifier_group_id');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->integer('price');
            $table->boolean('is_default')->default(false);
            $table->boolean('takes_quantity')->default(false);
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['modifier_group_id', 'code']);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['modifier_group_id', 'id']);
            $table->foreign(['tenant_id', 'modifier_group_id'])->references(['tenant_id', 'id'])->on('modifier_groups');
        });

        Schema::create('item_modifier_groups', function (Blueprint $table) {
            $table->bigInteger('tenant_id');
            $table->uuid('item_id');
            $table->uuid('modifier_group_id');
            // Required for this item even when the group's min is 0.
            $table->boolean('required')->default(false);
            // The options chosen when the popup opens, [{option_id, quantity}] of the group's; null for the group's
            // own defaults (its options marked is_default).
            $table->jsonb('default_options')->nullable();
            $table->integer('sort')->default(0);

            $table->primary(['item_id', 'modifier_group_id']);
            $table->index('modifier_group_id');
            $table->foreign(['tenant_id', 'item_id'])->references(['tenant_id', 'id'])->on('items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'modifier_group_id'])->references(['tenant_id', 'id'])->on('modifier_groups');
        });

        Schema::create('item_availability', function (Blueprint $table) {
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('item_id');
            // App\Domain\Menu\Channel. No row is available.
            $table->string('channel', 20);
            $table->boolean('available');
            $table->timestampTz('updated_at');

            $table->primary(['outlet_id', 'item_id', 'channel']);
            $table->index('item_id');
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'item_id'])->references(['tenant_id', 'id'])->on('items');
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->string('name', 50);
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['outlet_id', 'name']);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['outlet_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
        });

        Schema::create('tables', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('area_id');
            // "T3", "B12": unique in the outlet, as staff call tables by it.
            $table->string('name', 20);
            $table->smallInteger('seats');
            // App\Domain\Table\TableShape; the position is its top left corner on the board (App\Domain\Table\FloorBoard).
            $table->string('shape', 10);
            $table->smallInteger('x');
            $table->smallInteger('y');
            $table->smallInteger('rotation')->default(0);
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['outlet_id', 'name']);
            $table->unique(['tenant_id', 'id']);
            $table->index('area_id');
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            // The area is the same outlet's.
            $table->foreign(['outlet_id', 'area_id'])->references(['outlet_id', 'id'])->on('areas');
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            // App\Domain\Order\DiscountLevel.
            $table->string('level', 10);
            // A percentage, with an optional cap in sen; or a flat amount in sen.
            $table->smallInteger('percent_bp')->nullable();
            $table->integer('amount')->nullable();
            $table->integer('cap')->nullable();
            // An item discount's category.
            $table->uuid('category_id')->nullable();
            // App\Domain\Staff\Permission a cashier needs a manager's PIN for, if any.
            $table->string('requires_permission', 40)->nullable();
            // App\Domain\Order\DiscountSchedule: ISO days of the week; null for every day.
            $table->jsonb('days')->nullable();
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'category_id'])->references(['tenant_id', 'id'])->on('categories');
        });

        // What App\Domain\Order\Discount can be: a rate or an amount, never both; a cap only on a rate; a category on
        // an item discount and only there.
        DB::statement(<<<'SQL'
            ALTER TABLE discounts ADD CONSTRAINT discounts_value_check CHECK (
                (percent_bp IS NULL) <> (amount IS NULL)
                AND (cap IS NULL OR percent_bp IS NOT NULL)
                AND ((level = 'item') = (category_id IS NOT NULL))
            )
            SQL);

        Schema::create('reasons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            // App\Domain\Reason\ReasonKind.
            $table->string('kind', 30);
            $table->string('text', 100);
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'kind', 'text']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('outlet_settings', function (Blueprint $table) {
            $table->uuid('outlet_id')->primary();
            $table->bigInteger('tenant_id');
            // App\Domain\Bill\Charges. The defaults are the prototype's (plan C4).
            $table->smallInteger('service_charge_bp')->default(1000);
            $table->boolean('service_charge_on_takeaway')->default(false);
            $table->smallInteger('tax_bp')->default(600);
            $table->boolean('tax_on_takeaway')->default(true);
            // Cash rounded to 5 sen (App\Domain\Money\CashRounding).
            $table->boolean('cash_rounding')->default(true);
            // What receipts and invoices print.
            $table->string('company_name', 100)->nullable();
            $table->string('sst_registration_no', 30)->nullable();
            $table->string('receipt_header', 500)->nullable();
            $table->string('receipt_footer', 500)->nullable();
            // App\Domain\Outlet\CustomerDisplayTheme.
            $table->string('customer_display_theme', 20)->default('beely');
            // Before an order's number ("T" of T-0421).
            $table->string('order_number_prefix', 4)->default('T');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_settings');
        Schema::dropIfExists('reasons');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('tables');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('item_availability');
        Schema::dropIfExists('item_modifier_groups');
        Schema::dropIfExists('modifier_options');
        Schema::dropIfExists('modifier_groups');
        Schema::dropIfExists('items');
        Schema::dropIfExists('categories');

        Schema::table('outlets', function (Blueprint $table) {
            $table->dropColumn('catalog_revision');
        });
    }
};
