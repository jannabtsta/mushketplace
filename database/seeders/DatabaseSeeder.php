<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
    'first_name' => 'Test',
    'last_name' => 'User',
    'middle_name' => null,
    'email' => 'test@example.com',
    'password' => bcrypt('password'),
    'contact_no' => '09123456789',
    'address' => 'Test Address',
    'barangay' => 'Sample Barangay',
    'municipality' => 'Sample City',
    'province' => 'Sample Province',
    'birth_day' => '2000-01-01',
    'role' => 'admin',
    'email_verified_at' => now(),
        ]);
    }
}
