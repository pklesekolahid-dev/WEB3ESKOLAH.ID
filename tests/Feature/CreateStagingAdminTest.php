<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreateStagingAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_panel_user_with_a_hashed_password(): void
    {
        $password = Str::random(24);

        $this->artisan('staging:create-admin', ['email' => ' ADMIN@EXAMPLE.TEST '])
            ->expectsQuestion('Nama', 'Admin Staging')
            ->expectsQuestion('Kata sandi', $password)
            ->expectsQuestion('Ulangi kata sandi', $password)
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.test')->sole();
        $this->assertSame('Admin Staging', $user->name);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertNotSame($password, $user->password);
    }

    public function test_it_refuses_an_existing_email_without_changing_the_account(): void
    {
        $existing = User::factory()->create(['email' => 'Admin@Example.test']);

        $this->artisan('staging:create-admin', ['email' => 'admin@example.test'])
            ->expectsOutput('Email sudah terdaftar.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($existing->password, $existing->fresh()->password);
    }

    public function test_it_refuses_production_even_when_the_cli_environment_is_staging(): void
    {
        config(['app.env' => 'production']);
        $this->app->instance('env', 'staging');

        $this->artisan('staging:create-admin', ['email' => 'admin@example.test'])
            ->expectsOutput('Perintah ini hanya tersedia di local, testing, dan staging.')
            ->assertFailed();

        $this->assertDatabaseEmpty('users');
    }

    public function test_it_refuses_a_password_confirmation_mismatch(): void
    {
        $this->artisan('staging:create-admin', ['email' => 'admin@example.test'])
            ->expectsQuestion('Nama', 'Admin Staging')
            ->expectsQuestion('Kata sandi', Str::random(24))
            ->expectsQuestion('Ulangi kata sandi', Str::random(24))
            ->expectsOutput('Konfirmasi kata sandi tidak cocok.')
            ->assertFailed();

        $this->assertDatabaseEmpty('users');
    }
}
