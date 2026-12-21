<?php

namespace Database\Seeders;

use App\Models\DataSource;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class DashboardSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();

        $tenant = Tenant::factory()->create([
            'tenant_name' => 'Madam Kwan\'s',
        ]);
        $dataSource = DataSource::create([
            'tenant_id' => $tenant->id,
            'source_system' => 'eios',
            'source_type' => 'database',
            'status' => 'active',
        ]);
        $tenant = Tenant::factory()->create([
            'tenant_name' => 'Space Burger',
        ]);
        $dataSource = DataSource::create([
            'tenant_id' => $tenant->id,
            'source_system' => 'eios',
            'source_type' => 'database',
            'status' => 'active',
        ]);
        $tenant = Tenant::factory()->create([
            'tenant_name' => 'Hungry House',
        ]);
        $dataSource = DataSource::create([
            'tenant_id' => $tenant->id,
            'source_system' => 'eios_hh',
            'source_type' => 'database',
            'status' => 'active',
        ]);
        $tenant = Tenant::factory()->create([
            'tenant_name' => 'Hungry House',
        ]);
        $dataSource = DataSource::create([
            'tenant_id' => $tenant->id,
            'source_system' => 'csv',
            'source_type' => 'csv',
            'status' => 'active',
        ]);

        Schema::enableForeignKeyConstraints();
    }
}
