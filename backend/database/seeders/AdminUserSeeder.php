<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local development admin only. In production, create the admin with a
 * dedicated command, never with a password that lives in the repository.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $password = env('ADMIN_SEED_PASSWORD');
        if (! $password) {
            $this->command?->warn('ADMIN_SEED_PASSWORD is empty: local admin not created.');

            return;
        }

        User::updateOrCreate(
            ['email' => 'admin@expat-inclusion.test'],
            [
                'name'              => 'Admin Expat Inclusion',
                'password'          => Hash::make($password),
                'role'              => 'admin',
                'email_verified_at' => now(),
            ]
        );
    }
}
