<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@example.com')],
            [
                'company_id' => null,
                'name' => env('ADMIN_NAME', 'Platform Administrator'),
                'password' => env('ADMIN_PASSWORD', 'ChangeMe123!'),
                'role' => 'super_admin',
                'status' => 'active',
            ]
        );
    }
}
