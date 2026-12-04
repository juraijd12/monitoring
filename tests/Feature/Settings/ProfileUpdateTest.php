<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    }

    public function test_name_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'New Name'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('New Name', $user->refresh()->name);
    }

    public function test_users_can_not_change_their_own_role_username_email_or_status(): void
    {
        $user = User::factory()->create(['username' => 'editor1', 'email' => 'editor1@example.com']);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Editor One',
            'role' => 'admin',
            'username' => 'boss',
            'email' => 'boss@example.com',
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(UserRole::Editor, $user->role);
        $this->assertSame('editor1', $user->username);
        $this->assertSame('editor1@example.com', $user->email);
    }

    public function test_name_is_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), ['name' => ''])
            ->assertSessionHasErrors('name');
    }
}
