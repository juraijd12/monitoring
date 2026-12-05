<?php

namespace Tests\Feature\Admin;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocationManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_index_lists_all_locations_in_display_order_with_editor_counts(): void
    {
        Location::factory()->create(['name' => 'Warehouse', 'sort_order' => 20]);
        $first = Location::factory()->create(['name' => 'Dansullan', 'sort_order' => 10]);
        Location::factory()->inactive()->create(['name' => 'Old Site', 'sort_order' => 30]);
        User::factory()->create()->locations()->attach($first);

        $this->actingAs($this->admin)
            ->get(route('admin.locations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/locations/Index')
                ->has('locations', 3)
                ->where('locations.0.name', 'Dansullan')
                ->where('locations.0.users_count', 1)
                ->where('locations.1.name', 'Warehouse')
                ->where('locations.2.is_active', false),
            );
    }

    public function test_admin_can_create_a_location(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.locations.store'), ['name' => '  Project Site 3 ', 'sort_order' => 5, 'is_active' => true])
            ->assertRedirect(route('admin.locations.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('locations', ['name' => 'Project Site 3', 'sort_order' => 5, 'is_active' => true]);
    }

    public function test_admin_can_update_a_location(): void
    {
        $location = Location::factory()->create(['name' => 'Site A']);

        $this->actingAs($this->admin)
            ->put(route('admin.locations.update', $location), ['name' => 'Site B', 'sort_order' => 7, 'is_active' => true])
            ->assertRedirect(route('admin.locations.index'));

        $location->refresh();
        $this->assertSame('Site B', $location->name);
        $this->assertSame(7, $location->sort_order);
    }

    public function test_deactivating_a_location_preserves_the_record_and_its_assignments(): void
    {
        $location = Location::factory()->create();
        $editor = User::factory()->create();
        $editor->locations()->attach($location);

        $this->actingAs($this->admin)
            ->put(route('admin.locations.update', $location), ['name' => $location->name, 'sort_order' => 0, 'is_active' => false])
            ->assertRedirect(route('admin.locations.index'));

        $this->assertFalse($location->refresh()->is_active);
        $this->assertDatabaseHas('location_user', ['location_id' => $location->id, 'user_id' => $editor->id]);

        // Reactivating restores it with the assignment intact.
        $this->actingAs($this->admin)
            ->put(route('admin.locations.update', $location), ['name' => $location->name, 'sort_order' => 0, 'is_active' => true]);

        $this->assertTrue($location->refresh()->is_active);
        $this->assertTrue($editor->locations()->whereKey($location->id)->exists());
    }

    public function test_an_unused_location_can_be_deleted(): void
    {
        $location = Location::factory()->create();

        $this->actingAs($this->admin)
            ->delete(route('admin.locations.destroy', $location))
            ->assertRedirect(route('admin.locations.index'));

        $this->assertModelMissing($location);
    }

    public function test_a_location_in_use_cannot_be_deleted(): void
    {
        $location = Location::factory()->create();
        $editor = User::factory()->create();
        $editor->locations()->attach($location);

        $this->actingAs($this->admin)
            ->from(route('admin.locations.index'))
            ->delete(route('admin.locations.destroy', $location))
            ->assertRedirect(route('admin.locations.index'));

        $this->assertModelExists($location);
        $this->assertDatabaseHas('location_user', ['location_id' => $location->id, 'user_id' => $editor->id]);
    }

    public function test_edit_page_shows_assigned_editors_without_sensitive_fields(): void
    {
        $location = Location::factory()->create();
        $editor = User::factory()->create(['name' => 'Ana Reyes']);
        $editor->locations()->attach($location);

        $this->actingAs($this->admin)
            ->get(route('admin.locations.edit', $location))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/locations/Form')
                ->where('location.id', $location->id)
                ->has('editors', 1, fn (Assert $editorProp) => $editorProp
                    ->where('name', 'Ana Reyes')
                    ->has('id')
                    ->has('is_active')
                    ->missing('password')
                    ->missing('email'),
                ),
            );
    }

    public function test_location_validation(): void
    {
        Location::factory()->create(['name' => 'Warehouse']);

        $cases = [
            'name' => ['name' => '', 'sort_order' => 0, 'is_active' => true],
            'name ' => ['name' => 'Warehouse', 'sort_order' => 0, 'is_active' => true],
            'name  ' => ['name' => str_repeat('x', 101), 'sort_order' => 0, 'is_active' => true],
            'sort_order' => ['name' => 'New', 'sort_order' => -1, 'is_active' => true],
            'sort_order ' => ['name' => 'New', 'sort_order' => 'abc', 'is_active' => true],
            'is_active' => ['name' => 'New', 'sort_order' => 0, 'is_active' => 'maybe'],
        ];

        foreach ($cases as $field => $payload) {
            $this->actingAs($this->admin)
                ->post(route('admin.locations.store'), $payload)
                ->assertSessionHasErrors(trim($field));
        }

        $this->assertDatabaseCount('locations', 1);
    }

    public function test_renaming_a_location_to_its_own_name_is_allowed(): void
    {
        $location = Location::factory()->create(['name' => 'Warehouse']);

        $this->actingAs($this->admin)
            ->put(route('admin.locations.update', $location), ['name' => 'Warehouse', 'sort_order' => 3, 'is_active' => true])
            ->assertSessionHasNoErrors();
    }

    public function test_unexpected_fields_are_not_mass_assigned(): void
    {
        $this->actingAs($this->admin)->post(route('admin.locations.store'), [
            'name' => 'Site X',
            'sort_order' => 0,
            'is_active' => true,
            'id' => 4242,
            'created_at' => '2000-01-01 00:00:00',
        ]);

        $location = Location::query()->where('name', 'Site X')->firstOrFail();
        $this->assertNotSame(4242, $location->id);
        $this->assertNotSame('2000', $location->created_at?->format('Y'));
    }
}
