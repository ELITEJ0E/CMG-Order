<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {

        User::factory()->create([
            'name' => 'Adrian',
            'email' => 'adrian@spaceburgers.my',
            'password' => Hash::make('genie123'),
            'tenant_id' => 1,
        ]);

        User::factory()->create([
            'name' => 'mock',
            'email' => 'mock@spaceburgers.my',
            'password' => Hash::make('genie123'),
            'tenant_id' => 2,
        ]);

        User::factory()->create([
            'name' => 'CEO',
            'email' => 'ceo@hungryhouse.com',
            'password' => Hash::make('genie123'),
            'tenant_id' => 3,
        ]);

        User::factory()->create([
            'name' => 'Mr Import',
            'email' => 'import@hungryhouse.com',
            'password' => Hash::make('genie123'),
            'tenant_id' => 4,
        ]);
    }
}
