<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_not_available(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_self_service_password_reset_is_not_available(): void
    {
        $this->get('/forgot-password')->assertNotFound();
        $this->post('/forgot-password', ['email' => 'someone@example.com'])->assertNotFound();
    }

    public function test_unused_authentication_features_have_no_routes(): void
    {
        foreach (['register', 'password.request', 'password.reset', 'verification.notice', 'two-factor.login', 'passkey.login', 'profile.destroy'] as $name) {
            $this->assertFalse(Route::has($name), "Route [{$name}] should not exist.");
        }
    }

    public function test_a_user_deactivated_during_their_session_is_signed_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->update(['is_active' => false]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertGuest();
    }

    public function test_user_roles_are_stored_as_enums(): void
    {
        $admin = User::factory()->admin()->create();
        $editor = User::factory()->create();

        $this->assertSame(UserRole::Admin, $admin->refresh()->role);
        $this->assertTrue($admin->isAdmin());
        $this->assertSame(UserRole::Editor, $editor->refresh()->role);
        $this->assertFalse($editor->isAdmin());
    }

    public function test_user_payload_shared_with_the_browser_hides_secrets(): void
    {
        $user = User::factory()->create();

        $shared = $user->toArray();

        $this->assertArrayNotHasKey('password', $shared);
        $this->assertArrayNotHasKey('remember_token', $shared);
    }
}
