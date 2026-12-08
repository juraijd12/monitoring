<?php

namespace Tests\Feature\Admin;

use App\Models\BoardTemplate;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Support\BoardContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every administrative endpoint, with the HTTP method and a payload that
     * would be valid for an administrator.
     *
     * @return array<string, array{string, string}>
     */
    public static function adminEndpoints(): array
    {
        return [
            'locations index' => ['GET', 'admin.locations.index'],
            'locations create' => ['GET', 'admin.locations.create'],
            'locations store' => ['POST', 'admin.locations.store'],
            'locations edit' => ['GET', 'admin.locations.edit'],
            'locations update' => ['PUT', 'admin.locations.update'],
            'locations destroy' => ['DELETE', 'admin.locations.destroy'],
            'location pin store' => ['POST', 'admin.locations.pin.store'],
            'location pin destroy' => ['DELETE', 'admin.locations.pin.destroy'],
            'users index' => ['GET', 'admin.users.index'],
            'users create' => ['GET', 'admin.users.create'],
            'users store' => ['POST', 'admin.users.store'],
            'users edit' => ['GET', 'admin.users.edit'],
            'users update' => ['PUT', 'admin.users.update'],
            'categories index' => ['GET', 'admin.categories.index'],
            'categories create' => ['GET', 'admin.categories.create'],
            'categories store' => ['POST', 'admin.categories.store'],
            'categories edit' => ['GET', 'admin.categories.edit'],
            'categories update' => ['PUT', 'admin.categories.update'],
            'categories destroy' => ['DELETE', 'admin.categories.destroy'],
            'templates store' => ['POST', 'admin.templates.store'],
            'templates destroy' => ['DELETE', 'admin.templates.destroy'],
        ];
    }

    #[DataProvider('adminEndpoints')]
    public function test_editors_are_forbidden_from_every_admin_endpoint(string $method, string $routeName): void
    {
        $editor = User::factory()->create();
        $location = Location::factory()->create(['name' => 'Original']);
        $category = Category::factory()->create(['name' => 'Original Category']);

        $this->actingAs($editor)
            ->json($method, $this->urlFor($routeName, $location, $category, $editor), $this->payloadFor($routeName))
            ->assertForbidden();

        // Nothing was changed.
        $this->assertSame('Original', $location->refresh()->name);
        $this->assertSame('Original Category', $category->refresh()->name);
        $this->assertFalse($editor->refresh()->isAdmin());
        $this->assertDatabaseCount('locations', 1);
        $this->assertDatabaseCount('users', 1);
    }

    #[DataProvider('adminEndpoints')]
    public function test_guests_are_sent_to_the_login_page(string $method, string $routeName): void
    {
        $location = Location::factory()->create();
        $category = Category::factory()->create();
        $user = User::factory()->create();

        $this->call($method, $this->urlFor($routeName, $location, $category, $user), $this->payloadFor($routeName))
            ->assertRedirect(route('login'));
    }

    public function test_every_admin_route_is_covered_by_the_access_tests(): void
    {
        $adminRoutes = collect(Route::getRoutes()->getRoutesByName())
            ->keys()
            ->filter(fn (string $name) => str_starts_with($name, 'admin.'))
            ->sort()
            ->values()
            ->all();

        $tested = collect(self::adminEndpoints())->map(fn (array $endpoint) => $endpoint[1])->sort()->values()->all();

        $this->assertSame($tested, $adminRoutes);
    }

    public function test_every_admin_route_requires_the_manage_system_gate(): void
    {
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (str_starts_with($name, 'admin.')) {
                $this->assertContains('can:manage-system', $route->gatherMiddleware(), "Route [{$name}] is missing the admin gate.");
            }
        }
    }

    public function test_administrators_can_open_every_admin_page(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();
        $category = Category::factory()->create();

        foreach (['admin.locations.index', 'admin.locations.create', 'admin.users.index', 'admin.users.create', 'admin.categories.index', 'admin.categories.create'] as $name) {
            $this->actingAs($admin)->get(route($name))->assertOk();
        }

        $this->actingAs($admin)->get(route('admin.locations.edit', $location))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.edit', $admin))->assertOk();
        $this->actingAs($admin)->get(route('admin.categories.edit', $category))->assertOk();
    }

    public function test_the_admin_menu_flag_is_only_shared_with_administrators(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manageSystem', true));

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manageSystem', false));
    }

    public function test_unknown_records_return_not_found_for_administrators(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.locations.edit', 999999))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.users.edit', 999999))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.categories.edit', 999999))->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.locations.destroy', 999999))->assertNotFound();
    }

    private function urlFor(string $routeName, Location $location, Category $category, User $user): string
    {
        return match (true) {
            str_starts_with($routeName, 'admin.locations.') && in_array($routeName, ['admin.locations.edit', 'admin.locations.update', 'admin.locations.destroy', 'admin.locations.pin.store', 'admin.locations.pin.destroy'], true) => route($routeName, $location),
            str_starts_with($routeName, 'admin.categories.') && in_array($routeName, ['admin.categories.edit', 'admin.categories.update', 'admin.categories.destroy'], true) => route($routeName, $category),
            in_array($routeName, ['admin.users.edit', 'admin.users.update'], true) => route($routeName, $user),
            $routeName === 'admin.templates.destroy' => route($routeName, BoardTemplate::factory()->create()),
            default => route($routeName),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadFor(string $routeName): array
    {
        return match (true) {
            str_starts_with($routeName, 'admin.locations.') => ['name' => 'Hijacked', 'sort_order' => 1, 'is_active' => true],
            str_starts_with($routeName, 'admin.categories.') => ['name' => 'Hijacked', 'color' => '#000000', 'sort_order' => 1, 'is_active' => true],
            str_starts_with($routeName, 'admin.templates.') => ['name' => 'Hijacked', 'content' => BoardContent::default()],
            str_starts_with($routeName, 'admin.users.') => [
                'name' => 'Hijacked',
                'username' => 'hijacked',
                'role' => 'admin',
                'is_active' => true,
                'password' => 'password-123',
                'password_confirmation' => 'password-123',
                'location_ids' => [],
            ],
            default => [],
        };
    }
}
