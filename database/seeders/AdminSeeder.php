<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        // Never ship a known default password: take one from the environment or make one up.
        $password = env('ADMIN_PASSWORD') ?: Str::password(16, symbols: false);

        User::where('email', 'admin@desadigital.id')->delete();

        User::create([
            'name' => 'Admin Desa',
            'email' => 'admin@desadigital.id',
            'password' => Hash::make($password),
            'email_verified_at' => now(),
        ]);

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Admin password (save it now, it is not stored anywhere): {$password}");
        }
    }
}
