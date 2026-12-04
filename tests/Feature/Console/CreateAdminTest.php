<?php

namespace Tests\Feature\Console;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_active_administrator(): void
    {
        $this->artisan('ops:create-admin')
            ->expectsQuestion('Full name', 'Maria Santos')
            ->expectsQuestion('Username (used to log in)', 'MSantos')
            ->expectsQuestion('Email (optional, press Enter to skip)', '')
            ->expectsQuestion('Password', 'a-strong-pass-123')
            ->expectsQuestion('Confirm password', 'a-strong-pass-123')
            ->assertSuccessful();

        $user = User::query()->where('username', 'msantos')->firstOrFail();
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->email);
        $this->assertTrue(Hash::check('a-strong-pass-123', $user->password));
    }

    public function test_it_rejects_a_duplicate_username(): void
    {
        User::factory()->create(['username' => 'msantos']);

        $this->artisan('ops:create-admin')
            ->expectsQuestion('Full name', 'Maria Santos')
            ->expectsQuestion('Username (used to log in)', 'msantos')
            ->expectsQuestion('Email (optional, press Enter to skip)', '')
            ->expectsQuestion('Password', 'a-strong-pass-123')
            ->expectsQuestion('Confirm password', 'a-strong-pass-123')
            ->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    public function test_it_rejects_mismatched_passwords(): void
    {
        $this->artisan('ops:create-admin')
            ->expectsQuestion('Full name', 'Maria Santos')
            ->expectsQuestion('Username (used to log in)', 'msantos')
            ->expectsQuestion('Email (optional, press Enter to skip)', '')
            ->expectsQuestion('Password', 'a-strong-pass-123')
            ->expectsQuestion('Confirm password', 'something-else')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
