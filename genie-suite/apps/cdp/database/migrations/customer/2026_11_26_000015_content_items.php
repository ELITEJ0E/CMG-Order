<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Banners and Pop-ups (CDP hi-fi v1.0 `content.html`, `banner-editor.html`, `banner-model.js`; group D6): what Members
 * see when they open the Mobile App or the Mini Program. Everyone sees them: there is no targeting or scheduling.
 *
 * - a banner is on the Mobile App's homepage only, among the others in the order staff set (`position`);
 * - a pop-up shows when a Member opens the Mobile App, the Mini Program or both, one at a time on each: a partial
 *   unique index per platform keeps a second one from showing;
 * - the background is a colour, or an image on the content disk (`image_path`), which then shows instead;
 * - the button opens the menu, the membership page, the app's download page, or a Voucher: a Voucher only in the
 *   Mobile App, so only for one shown there alone.
 *
 * Not for the warehouse: the consumer API reads them live.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);
        $db = DB::connection($this->connection);

        $schema->create('content_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('kind', 10);
            $table->boolean('on_app');
            $table->boolean('on_mini');
            $table->string('message', 60);
            // #rrggbb; kept while an image shows instead, as the editor's Color tab keeps it.
            $table->char('colour', 7);
            // On the content disk, `content/{tenant}/{uuid}.{ext}`, with the file's own name and size.
            $table->string('image_path')->nullable();
            $table->string('image_name')->nullable();
            $table->unsignedSmallInteger('image_width')->nullable();
            $table->unsignedSmallInteger('image_height')->nullable();
            $table->string('button', 20);
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->boolean('shown');
            // The order among the Tenant's items of its kind: what Members see first is lowest.
            $table->unsignedInteger('position');
            $table->timestampsTz();

            $table->index(['tenant_id', 'kind', 'position']);
            $table->foreign(['tenant_id', 'voucher_id'])->references(['tenant_id', 'id'])->on('vouchers');
        });

        $db->statement("alter table content_items add constraint content_items_kind check (kind in ('banner', 'popup'))");
        $db->statement("alter table content_items add constraint content_items_button check (button in ('menu', 'membership', 'app_download', 'voucher'))");
        // Somewhere to show; a banner on the Mobile App alone.
        $db->statement("alter table content_items add constraint content_items_platforms check ((on_app or on_mini) and (kind = 'popup' or (on_app and not on_mini)))");
        // A Voucher for the button and only then, and only in the Mobile App alone.
        $db->statement("alter table content_items add constraint content_items_voucher check ((button = 'voucher') = (voucher_id is not null) and (button <> 'voucher' or (on_app and not on_mini)))");
        $db->statement("alter table content_items add constraint content_items_colour check (colour ~ '^#[0-9a-f]{6}$')");
        $db->statement('alter table content_items add constraint content_items_image check ((image_path is null) = (image_name is null))');
        // One pop-up shows on each platform at a time.
        $db->statement("create unique index content_items_one_popup_app on content_items (tenant_id) where kind = 'popup' and shown and on_app");
        $db->statement("create unique index content_items_one_popup_mini on content_items (tenant_id) where kind = 'popup' and shown and on_mini");
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('content_items');
    }
};
