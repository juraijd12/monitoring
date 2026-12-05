<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Zed Admin', 'username' => 'boss']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Juan Dela Cruz',
            'username' => 'jdelacruz',
            'email' => 'juan@example.com',
            'role' => 'editor',
            'is_active' => true,
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
            'location_ids' => [],
        ], $overrides);
    }

    // --- Listing -------------------------------------------------------------

    public function test_index_lists_users_with_locations_and_no_secrets(): void
    {
        $location = Location::factory()->create(['name' => 'Warehouse']);
        $editor = User::factory()->create(['name' => 'Ana']);
        $editor->locations()->attach($location);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/Index')
                ->has('users', 2)
                ->has('users.0', fn (Assert $user) => $user
                    ->where('name', 'Ana')
                    ->where('role', 'editor')
                    ->where('locations.0.name', 'Warehouse')
                    ->hasAll(['id', 'username', 'email', 'is_active', 'last_login_at'])
                    ->missing('password')
                    ->missing('remember_token'),
                ),
            );
    }

    // --- Creating ------------------------------------------------------------

    public function test_admin_can_create_an_editor_with_assigned_locations(): void
    {
        [$a, $b] = Location::factory()->count(2)->create();

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload([
                'username' => '  JDelaCruz ',
                'email' => 'Juan@Example.com',
                'location_ids' => [$a->id, $b->id],
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('username', 'jdelacruz')->firstOrFail();
        $this->assertSame('juan@example.com', $user->email);
        $this->assertSame(UserRole::Editor, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $user->locations()->pluck('locations.id')->all());
    }

    public function test_created_passwords_are_hashed_and_work_for_login(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->payload());

        $user = User::query()->where('username', 'jdelacruz')->firstOrFail();
        $this->assertNotSame('secret-pass-123', $user->getAttributes()['password']);
        $this->assertTrue(Hash::check('secret-pass-123', $user->password));

        $this->post(route('logout'));
        $this->post(route('login.store'), ['login' => 'jdelacruz', 'password' => 'secret-pass-123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_usernames_may_contain_dots_dashes_and_underscores(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['username' => 'Juan.Dela-Cruz_2']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(User::query()->where('username', 'juan.dela-cruz_2')->exists());
    }

    public function test_email_is_optional(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['email' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(User::query()->where('username', 'jdelacruz')->value('email'));
    }

    public function test_admins_are_created_without_location_assignments(): void
    {
        $location = Location::factory()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['role' => 'admin', 'location_ids' => [$location->id]]))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('username', 'jdelacruz')->firstOrFail();
        $this->assertTrue($user->isAdmin());
        $this->assertSame(0, $user->locations()->count());
    }

    public function test_user_validation(): void
    {
        User::factory()->create(['username' => 'taken', 'email' => 'taken@example.com']);
        $location = Location::factory()->create();

        $cases = [
            'name' => ['name' => ''],
            'username' => ['username' => ''],
            'username ' => ['username' => 'Taken'],
            'username  ' => ['username' => 'has spaces'],
            'username   ' => ['username' => str_repeat('a', 51)],
            'email' => ['email' => 'not-an-email'],
            'email ' => ['email' => 'TAKEN@example.com'],
            'role' => ['role' => 'superuser'],
            'is_active' => ['is_active' => 'perhaps'],
            'password' => ['password' => '', 'password_confirmation' => ''],
            'password ' => ['password_confirmation' => 'different-123'],
            'password  ' => ['password' => 'short', 'password_confirmation' => 'short'],
            'location_ids' => ['location_ids' => 'all'],
            'location_ids.0' => ['location_ids' => [999999]],
            'location_ids.1' => ['location_ids' => [$location->id, $location->id]],
        ];

        foreach ($cases as $field => $overrides) {
            $this->actingAs($this->admin)
                ->post(route('admin.users.store'), $this->payload($overrides))
                ->assertSessionHasErrors(trim($field));
        }

        $this->assertSame(2, User::query()->count());
    }

    public function test_unexpected_fields_are_not_mass_assigned(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->payload([
            'id' => 4242,
            'last_login_at' => '2020-01-01 00:00:00',
            'remember_token' => 'planted-token',
        ]));

        $user = User::query()->where('username', 'jdelacruz')->firstOrFail();
        $this->assertNotSame(4242, $user->id);
        $this->assertNull($user->last_login_at);
        $this->assertNotSame('planted-token', $user->remember_token);
    }

    // --- Location assignment ---------------------------------------------------

    public function test_inactive_locations_are_excluded_from_assignment_options(): void
    {
        Location::factory()->create(['name' => 'Open Site']);
        Location::factory()->inactive()->create(['name' => 'Closed Site']);

        $this->actingAs($this->admin)
            ->get(route('admin.users.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/Form')
                ->has('locations', 1)
                ->where('locations.0.name', 'Open Site'),
            );
    }

    public function test_inactive_locations_cannot_be_assigned(): void
    {
        $closed = Location::factory()->inactive()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['location_ids' => [$closed->id]]))
            ->assertSessionHasErrors('location_ids');

        $this->assertNull(User::query()->where('username', 'jdelacruz')->first());

        $editor = User::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->payload([
                'username' => $editor->username,
                'password' => '',
                'password_confirmation' => '',
                'location_ids' => [$closed->id],
            ]))
            ->assertSessionHasErrors('location_ids');

        $this->assertSame(0, $editor->locations()->count());
    }

    public function test_assignments_can_be_added_and_removed(): void
    {
        [$a, $b, $c] = Location::factory()->count(3)->create();
        $editor = User::factory()->create();
        $editor->locations()->attach([$a->id, $b->id]);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['location_ids' => [$b->id, $c->id]]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$b->id, $c->id], $editor->locations()->pluck('locations.id')->all());

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['location_ids' => []]))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $editor->locations()->count());
        $this->assertModelExists($a);
    }

    public function test_multiple_editors_can_share_a_location(): void
    {
        $location = Location::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();

        foreach ([$first, $second] as $editor) {
            $this->actingAs($this->admin)
                ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['location_ids' => [$location->id]]))
                ->assertSessionHasNoErrors();
        }

        $this->assertEqualsCanonicalizing([$first->id, $second->id], $location->users()->pluck('users.id')->all());
    }

    public function test_existing_assignments_to_a_since_deactivated_location_are_kept(): void
    {
        $open = Location::factory()->create(['name' => 'Open']);
        $closed = Location::factory()->create(['name' => 'Closed']);
        $editor = User::factory()->create();
        $editor->locations()->attach([$open->id, $closed->id]);
        $closed->update(['is_active' => false]);

        // The edit form still offers the inactive location the editor holds.
        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $editor))
            ->assertInertia(fn (Assert $page) => $page
                ->has('locations', 2)
                ->where('user.location_ids', [$closed->id, $open->id])
                ->missing('user.password'),
            );

        // Saving the form unchanged keeps both assignments.
        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['location_ids' => [$open->id, $closed->id]]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$open->id, $closed->id], $editor->locations()->pluck('locations.id')->all());
    }

    public function test_promoting_an_editor_to_admin_clears_assignments(): void
    {
        $location = Location::factory()->create();
        $editor = User::factory()->create();
        $editor->locations()->attach($location);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['role' => 'admin', 'location_ids' => [$location->id]]))
            ->assertSessionHasNoErrors();

        $this->assertTrue($editor->refresh()->isAdmin());
        $this->assertSame(0, $editor->locations()->count());
    }

    // --- Editing, deactivation and passwords -------------------------------------

    public function test_admin_can_edit_user_details(): void
    {
        $editor = User::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, [
                'name' => 'New Name',
                'username' => 'newname',
                'email' => 'new@example.com',
            ]))
            ->assertRedirect(route('admin.users.index'));

        $editor->refresh();
        $this->assertSame('New Name', $editor->name);
        $this->assertSame('newname', $editor->username);
        $this->assertSame('new@example.com', $editor->email);
    }

    public function test_leaving_the_password_blank_keeps_the_current_password(): void
    {
        $editor = User::factory()->create();
        $hash = $editor->password;

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor))
            ->assertSessionHasNoErrors();

        $this->assertSame($hash, $editor->refresh()->password);
    }

    public function test_resetting_a_password_signs_the_user_out_everywhere(): void
    {
        config(['session.driver' => 'database']);
        $editor = User::factory()->create();
        $this->seedSession($editor);
        $token = $editor->remember_token;

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, [
                'password' => 'brand-new-pass-1',
                'password_confirmation' => 'brand-new-pass-1',
            ]))
            ->assertSessionHasNoErrors();

        $editor->refresh();
        $this->assertTrue(Hash::check('brand-new-pass-1', $editor->password));
        $this->assertNotSame($token, $editor->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $editor->id)->count());
    }

    public function test_deactivated_users_cannot_log_in_and_keep_their_history(): void
    {
        config(['session.driver' => 'database']);
        $location = Location::factory()->create();
        $editor = User::factory()->create(['username' => 'leaving']);
        $editor->locations()->attach($location);
        $this->seedSession($editor);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['is_active' => false, 'location_ids' => [$location->id]]))
            ->assertSessionHasNoErrors();

        // The account and its assignments are preserved, sessions are gone.
        $this->assertModelExists($editor);
        $this->assertFalse($editor->refresh()->is_active);
        $this->assertTrue($editor->locations()->whereKey($location->id)->exists());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $editor->id)->count());

        $this->post(route('logout'));
        $this->post(route('login.store'), ['login' => 'leaving', 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_a_deactivated_user_can_be_reactivated(): void
    {
        $editor = User::factory()->inactive()->create(['username' => 'returning']);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['is_active' => true]))
            ->assertSessionHasNoErrors();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['login' => 'returning', 'password' => 'password']);
        $this->assertAuthenticatedAs($editor);
    }

    // --- Protecting administrator access -------------------------------------------

    public function test_admins_cannot_demote_or_deactivate_themselves(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->admin), $this->editPayload($this->admin, ['role' => 'editor']))
            ->assertSessionHasErrors('role');

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->admin), $this->editPayload($this->admin, ['is_active' => false]))
            ->assertSessionHasErrors('role');

        $this->assertTrue($this->admin->refresh()->isAdmin());
        $this->assertTrue($this->admin->is_active);
    }

    public function test_admins_can_update_their_own_details(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->admin), $this->editPayload($this->admin, ['name' => 'Chief']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Chief', $this->admin->refresh()->name);
    }

    public function test_another_admin_can_be_demoted_while_an_active_admin_remains(): void
    {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $other), $this->editPayload($other, ['role' => 'editor']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($other->refresh()->isAdmin());
    }

    public function test_editors_cannot_grant_themselves_admin_through_any_endpoint(): void
    {
        $editor = User::factory()->create();

        $this->actingAs($editor)
            ->put(route('admin.users.update', $editor), $this->editPayload($editor, ['role' => 'admin']))
            ->assertForbidden();

        $this->actingAs($editor)
            ->patch(route('profile.update'), ['name' => 'Me', 'role' => 'admin', 'is_active' => true]);

        $this->assertFalse($editor->refresh()->isAdmin());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function editPayload(User $user, array $overrides = []): array
    {
        return array_merge([
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role->value,
            'is_active' => $user->is_active,
            'password' => '',
            'password_confirmation' => '',
            'location_ids' => $user->locations()->pluck('locations.id')->all(),
        ], $overrides);
    }

    private function seedSession(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => 'session-'.$user->id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}
