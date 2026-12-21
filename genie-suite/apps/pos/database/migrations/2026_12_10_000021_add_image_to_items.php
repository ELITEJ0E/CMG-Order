<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An item's photo: its path on the `catalog_images` disk (App\Catalog\ItemImages), named by its content; null for
     * none, where the till shows an icon.
     */
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('image', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
