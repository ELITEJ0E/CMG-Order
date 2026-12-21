<?php

use App\Messaging\OptOutLink;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Each Member's code for the opt-out link in every marketing SMS (slice 9d, D2, ADR-037): 10 random alphanumeric
     * characters, unique across every Tenant, since the link names none. Filled for every Member already there,
     * deleted ones included; the model sets it for each new one. Not granted to `cdp_loader`, so it never reaches the
     * warehouse.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->char('opt_out_code', OptOutLink::CODE_LENGTH)->nullable()->unique();
        });

        while (true) {
            $ids = DB::connection($this->connection)->table('members')->whereNull('opt_out_code')->limit(1000)->pluck('id')->all();

            if ($ids === []) {
                break;
            }

            $values = implode(', ', array_fill(0, count($ids), '(?::uuid, ?)'));
            $bindings = array_merge(...array_map(fn (string $id): array => [$id, OptOutLink::newCode()], $ids));

            try {
                // In a savepoint, so a clash undoes this batch only and the migration's transaction goes on.
                DB::connection($this->connection)->transaction(fn () => DB::connection($this->connection)->update(
                    "update members set opt_out_code = v.code from (values {$values}) as v(id, code) where members.id = v.id",
                    $bindings,
                ));
            } catch (UniqueConstraintViolationException) {
                // Two codes alike, about one chance in 10^12 a batch: this batch is drawn again.
                continue;
            }
        }

        DB::connection($this->connection)->statement('alter table members alter column opt_out_code set not null');
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('opt_out_code');
        });
    }
};
