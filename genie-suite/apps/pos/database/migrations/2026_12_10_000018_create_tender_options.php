<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The defaults every Tenant starts with: this migration's own copy, since a migration must not change when
     * App\Catalog\DefaultTenderOptions does.
     */
    private const DEFAULTS = [
        ['visa', 'card', 'Visa'],
        ['mastercard', 'card', 'Mastercard'],
        ['mydebit', 'card', 'MyDebit'],
        ['amex', 'card', 'Amex'],
        ['tng_ewallet', 'ewallet', "Touch 'n Go eWallet"],
        ['grabpay', 'ewallet', 'GrabPay'],
        ['boost', 'ewallet', 'Boost'],
        ['shopeepay', 'ewallet', 'ShopeePay'],
        ['maybank_qr', 'ewallet', 'Maybank QR'],
    ];

    /**
     * Tender options (B4b): the card types and e-wallets the till offers as tiles when a card or e-wallet payment is
     * recorded, the Tenant's, set by the Back Office. An outlet may switch one off (a row in `tender_option_outlets`;
     * no row is offered). A payment keeps the option's code as `provider` and its name as sold as `provider_name`.
     *
     * Every Tenant with an outlet gets the defaults; payments and order documents from before keep their free text as
     * both the code and the name.
     */
    public function up(): void
    {
        Schema::create('tender_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            // Lowercase snake case, unique in the Tenant across both tenders; fixed once made, as payments store it.
            $table->string('code', 30);
            // card or ewallet (App\Domain\Payment\Tender::picksProvider()); fixed once made.
            $table->string('tender', 20);
            // A brand name, not translated.
            $table->string('name', 50);
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'tender', 'sort']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE tender_options ADD CONSTRAINT tender_options_tender_check CHECK (tender IN ('card', 'ewallet'))
            SQL);

        Schema::create('tender_option_outlets', function (Blueprint $table) {
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('tender_option_id');
            // False: switched off at the outlet. No row is offered.
            $table->boolean('offered');
            $table->timestampTz('updated_at');

            $table->primary(['outlet_id', 'tender_option_id']);
            $table->index('tender_option_id');
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'tender_option_id'])->references(['tenant_id', 'id'])->on('tender_options');
        });

        Schema::table('payments', function (Blueprint $table) {
            // The tender option's name as the till showed it; `provider` is its code.
            $table->string('provider_name', 50)->nullable();
        });

        $now = now();
        $rows = [];
        foreach (DB::table('outlets')->distinct()->orderBy('tenant_id')->pluck('tenant_id') as $tenantId) {
            foreach (self::DEFAULTS as $sort => [$code, $tender, $name]) {
                $rows[] = [
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'code' => $code,
                    'tender' => $tender,
                    'name' => $name,
                    'sort' => $sort,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('tender_options')->insertOrIgnore($chunk);
        }
        // Every outlet's catalogue now has them.
        DB::table('outlets')->increment('catalog_revision');

        // Payments from before kept free text ("VISA", "GrabPay"): it stays, as both the code and the name.
        DB::table('payments')->update(['provider_name' => DB::raw('provider')]);
        foreach (['orders' => "jsonb_array_length(document->'payments') > 0", 'changes' => "record_type = 'order' AND jsonb_array_length(document->'payments') > 0"] as $table => $where) {
            DB::statement(<<<SQL
                UPDATE {$table} SET document = jsonb_set(document, '{payments}', (
                    SELECT jsonb_agg(payment || jsonb_build_object('provider_name', payment->'provider') ORDER BY position)
                    FROM jsonb_array_elements(document->'payments') WITH ORDINALITY AS payments(payment, position)
                ))
                WHERE {$where}
                SQL);
        }
    }

    public function down(): void
    {
        foreach (['orders' => "jsonb_array_length(document->'payments') > 0", 'changes' => "record_type = 'order' AND jsonb_array_length(document->'payments') > 0"] as $table => $where) {
            DB::statement(<<<SQL
                UPDATE {$table} SET document = jsonb_set(document, '{payments}', (
                    SELECT jsonb_agg(payment - 'provider_name' ORDER BY position)
                    FROM jsonb_array_elements(document->'payments') WITH ORDINALITY AS payments(payment, position)
                ))
                WHERE {$where}
                SQL);
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('provider_name');
        });
        Schema::dropIfExists('tender_option_outlets');
        Schema::dropIfExists('tender_options');
        DB::table('outlets')->increment('catalog_revision');
    }
};
