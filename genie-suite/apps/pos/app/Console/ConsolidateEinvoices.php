<?php

namespace App\Console;

use App\Einvoice\ConsolidateSupplier;
use App\Models\Supplier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Hourly (routes/console.php): the general-public invoices due and, in the first days of a month, last month's
 * consolidated e-invoices (B14c), one ConsolidateSupplier per supplier with e-invoicing on. `--month=2026-11 --force`
 * builds a month outside its window and regardless of its business days, for operations after a missed window.
 */
#[Signature('pos:einvoice-consolidate {--supplier= : one supplier\'s ID} {--month= : the month to build, Y-m} {--force : build regardless of open business days}')]
#[Description('Issue the general-public e-invoices due and build last month\'s consolidated e-invoices')]
final class ConsolidateEinvoices extends Command
{
    public function handle(): int
    {
        $month = $this->option('month');
        if ($month !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', (string) $month) !== 1) {
            $this->error('The month is Y-m, e.g. 2026-11.');

            return self::INVALID;
        }
        if ($this->option('force') && $month === null) {
            $this->error('--force builds a given month: pass --month.');

            return self::INVALID;
        }
        if ($this->option('force')) {
            $this->warn("Building {$month} regardless of open business days and its window.");
        }

        $suppliers = Supplier::query()->withoutGlobalScope('tenant')->where('einvoicing', true)
            ->when($this->option('supplier') !== null, fn ($query) => $query->whereKey($this->option('supplier')))
            ->orderBy('id')
            ->pluck('id');
        foreach ($suppliers as $supplierId) {
            ConsolidateSupplier::dispatch($supplierId, $month === null ? null : (string) $month, (bool) $this->option('force'));
        }

        return self::SUCCESS;
    }
}
