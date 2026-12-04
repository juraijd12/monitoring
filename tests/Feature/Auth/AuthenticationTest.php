<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get(route('login'))->assertOk();
    }

    public function test_users_can_authenticate_with_their_username(): void
    {
        $user = User::factory()->create(['username' => 'jdelacruz']);

        $response = $this->post(route('login.store'), [
            'login' => 'jdelacruz',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_authenticate_with_their_email(): void
    {
        $user = User::factory()->create(['email' => 'juan@example.com']);

        $this->post(route('login.store'), [
            'login' => 'juan@example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_case_insensitive_and_ignores_surrounding_spaces(): void
    {
        $user = User::factory()->create(['username' => 'jdelacruz', 'email' => 'juan@example.com']);

        $this->post(route('login.store'), [
            'login' => '  JDelaCruz ',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_without_an_email_can_still_log_in(): void
    {
        $user = User::factory()->create(['username' => 'driver01', 'email' => null]);

        $this->post(route('login.store'), [
            'login' => 'driver01',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'login' => $user->username,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_unknown_users_can_not_authenticate(): void
    {
        $this->post(route('login.store'), [
            'login' => 'nobody',
            'password' => 'password',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_deactivated_users_can_not_authenticate(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), [
            'login' => $user->username,
            'password' => 'password',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_successful_login_records_the_last_login_time(): void
    {
        $user = User::factory()->create();
        $this->assertNull($user->last_login_at);

        $this->post(route('login.store'), [
            'login' => $user->username,
            'password' => 'password',
        ]);

        $this->assertNotNull($user->refresh()->last_login_at);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_users_are_rate_limited(): void
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->username, '127.0.0.1'])), amount: 5);

        $this->post(route('login.store'), [
            'login' => $user->username,
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }
}
