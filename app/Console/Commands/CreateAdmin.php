<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the first administrator on a fresh installation (or a replacement
 * administrator if everyone is locked out). Prompts interactively so the
 * password never appears in shell history.
 */
#[Signature('ops:create-admin')]
#[Description('Create an administrator account')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $name = (string) $this->ask('Full name');
        $username = Str::lower(trim((string) $this->ask('Username (used to log in)')));
        $email = Str::lower(trim((string) $this->ask('Email (optional, press Enter to skip)', '')));
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'username' => $username,
            'email' => $email === '' ? null : $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'regex:'.User::USERNAME_PATTERN, Rule::unique(User::class)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'username' => $username,
            'email' => $email === '' ? null : $email,
            'role' => UserRole::Admin,
            'is_active' => true,
            'password' => $password,
        ]);

        $this->info("Administrator \"{$username}\" created.");

        return self::SUCCESS;
    }
}
