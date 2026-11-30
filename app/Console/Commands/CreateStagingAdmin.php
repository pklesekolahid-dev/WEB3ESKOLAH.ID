<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateStagingAdmin extends Command
{
    protected $signature = 'staging:create-admin {email : Alamat email akun panel}';

    protected $description = 'Buat akun panel secara interaktif untuk lingkungan pengujian';

    public function handle(): int
    {
        $allowedEnvironments = ['local', 'testing', 'staging'];

        if (! in_array(config('app.env'), $allowedEnvironments, true) || ! app()->environment($allowedEnvironments)) {
            $this->error('Perintah ini hanya tersedia di local, testing, dan staging.');

            return self::FAILURE;
        }

        $email = Str::lower(trim($this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => 'required|email|max:255'])->fails()) {
            $this->error('Alamat email tidak valid.');

            return self::FAILURE;
        }

        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->error('Email sudah terdaftar.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nama'));

        if ($name === '' || Str::length($name) > 255) {
            $this->error('Nama harus berisi 1 sampai 255 karakter.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Kata sandi', false);

        if (Str::length($password) < 12 || strlen($password) > 72) {
            $this->error('Kata sandi harus memiliki minimal 12 karakter dan maksimal 72 byte.');

            return self::FAILURE;
        }

        if ($password !== $this->secret('Ulangi kata sandi', false)) {
            $this->error('Konfirmasi kata sandi tidak cocok.');

            return self::FAILURE;
        }

        try {
            User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->error('Email sudah terdaftar.');

            return self::FAILURE;
        }

        $this->info('Akun panel berhasil dibuat.');

        return self::SUCCESS;
    }
}
