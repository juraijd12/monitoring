<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_the_initial_categories_are_installed_by_the_migration(): void
    {
        $this->assertSame(
            ['Driving / Vehicle Schedule', 'Deliveries', 'Site Activities', 'General Announcements'],
            Category::query()->ordered()->pluck('name')->all(),
        );
        $this->assertSame(4, Category::query()->active()->count());
    }

    public function test_index_lists_categories_in_display_order(): void
    {
        Category::factory()->create(['name' => 'Aaa First', 'sort_order' => 1]);

        $this->actingAs($this->admin)
            ->get(route('admin.categories.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/Index')
                ->has('categories', 5)
                ->where('categories.0.name', 'Aaa First')
                ->has('categories.0.color'),
            );
    }

    public function test_admin_can_create_a_category(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.categories.store'), ['name' => 'Inspections', 'color' => '#DC2626', 'sort_order' => 50, 'is_active' => true])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHasNoErrors();

        // Colors are normalised to lowercase.
        $this->assertDatabaseHas('categories', ['name' => 'Inspections', 'color' => '#dc2626', 'sort_order' => 50]);
    }

    public function test_admin_can_update_and_deactivate_a_category(): void
    {
        $category = Category::factory()->create(['name' => 'Inspections']);

        $this->actingAs($this->admin)
            ->put(route('admin.categories.update', $category), ['name' => 'Safety Inspections', 'color' => '#111111', 'sort_order' => 3, 'is_active' => false])
            ->assertRedirect(route('admin.categories.index'));

        $category->refresh();
        $this->assertSame('Safety Inspections', $category->name);
        $this->assertSame('#111111', $category->color);
        $this->assertFalse($category->is_active);
        $this->assertModelExists($category);
    }

    public function test_an_unused_category_can_be_deleted(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->admin)
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertModelMissing($category);
    }

    public function test_category_validation(): void
    {
        $cases = [
            'name' => ['name' => '', 'color' => '#000000', 'sort_order' => 0, 'is_active' => true],
            'name ' => ['name' => 'Deliveries', 'color' => '#000000', 'sort_order' => 0, 'is_active' => true],
            'color' => ['name' => 'New', 'color' => 'red', 'sort_order' => 0, 'is_active' => true],
            'color ' => ['name' => 'New', 'color' => '#12345', 'sort_order' => 0, 'is_active' => true],
            'color  ' => ['name' => 'New', 'color' => '#12345g', 'sort_order' => 0, 'is_active' => true],
            'color   ' => ['name' => 'New', 'color' => 'url(javascript:alert(1))', 'sort_order' => 0, 'is_active' => true],
            'sort_order' => ['name' => 'New', 'color' => '#000000', 'sort_order' => 10000, 'is_active' => true],
            'is_active' => ['name' => 'New', 'color' => '#000000', 'sort_order' => 0],
        ];

        foreach ($cases as $field => $payload) {
            $this->actingAs($this->admin)
                ->post(route('admin.categories.store'), $payload)
                ->assertSessionHasErrors(trim($field));
        }

        $this->assertSame(4, Category::query()->count());
    }
}
