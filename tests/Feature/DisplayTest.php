<?php

namespace Tests\Feature;

use App\Http\Controllers\Display\DisplayController;
use App\Models\Board;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Support\BoardContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DisplayTest extends TestCase
{
    use RefreshDatabase;

    private function locationWithPin(): Location
    {
        $location = Location::factory()->create(['name' => 'Warehouse']);
        $location->regenerateDisplayPin();

        return $location;
    }

    /** Acts as a TV that paired with the location's current PIN. */
    private function asTv(Location $location, ?string $pin = null): static
    {
        return $this->withCookie(DisplayController::COOKIE, (string) json_encode([
            'location' => $location->id,
            'pin' => $pin ?? $location->display_pin,
        ]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function publish(Location $location, array $overrides = []): Board
    {
        $board = Board::forLocation($location);
        $board->publish([...BoardContent::default(), ...$overrides], User::factory()->create());

        return $board;
    }

    public function test_an_unpaired_tv_sees_the_pin_screen(): void
    {
        $this->get(route('display.show'))
            ->assertOk()
            ->assertViewIs('display.pair')
            ->assertSee('Connect this screen');
    }

    public function test_a_tv_pairs_with_the_right_pin_only(): void
    {
        $location = $this->locationWithPin();
        $wrong = $location->display_pin === '000000' ? '111111' : '000000';

        $this->post(route('display.pair'), ['pin' => $wrong])
            ->assertSessionHasErrors('pin')
            ->assertCookieMissing(DisplayController::COOKIE);

        $this->post(route('display.pair'), ['pin' => ' '.$location->display_pin.' '])
            ->assertRedirect(route('display.show'))
            ->assertCookie(DisplayController::COOKIE);
    }

    public function test_an_inactive_location_cannot_be_paired(): void
    {
        $location = $this->locationWithPin();
        $location->update(['is_active' => false]);

        $this->post(route('display.pair'), ['pin' => $location->display_pin])
            ->assertSessionHasErrors('pin');
    }

    public function test_pin_guessing_is_rate_limited(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->post(route('display.pair'), ['pin' => '123456']);
        }

        $this->post(route('display.pair'), ['pin' => '123456'])->assertTooManyRequests();
    }

    public function test_a_paired_tv_shows_only_the_published_board(): void
    {
        $location = $this->locationWithPin();
        $board = $this->publish($location, ['title' => 'Published title', 'rows' => [['Monday', '<b>Cement</b>', '', '', '']]]);
        $board->update(['draft' => [...BoardContent::default(), 'title' => 'Draft title']]);

        $this->asTv($location)
            ->get(route('display.show'))
            ->assertOk()
            ->assertViewIs('display.board')
            ->assertSee('Published title')
            ->assertDontSee('Draft title')
            ->assertSee('&lt;b&gt;Cement&lt;/b&gt;', false)
            ->assertSee((string) $board->published_at?->getTimestamp());
    }

    public function test_a_paired_tv_with_nothing_published_shows_the_location_name(): void
    {
        $location = $this->locationWithPin();

        $this->asTv($location)
            ->get(route('display.show'))
            ->assertViewIs('display.board')
            ->assertSee('Warehouse');
    }

    public function test_the_version_check_tracks_publishing_without_a_session(): void
    {
        $location = $this->locationWithPin();

        $this->asTv($location)->get(route('display.version'))
            ->assertOk()
            ->assertSeeText('0')
            ->assertCookieMissing((string) config('session.cookie'));

        $board = $this->publish($location);

        $this->asTv($location)->get(route('display.version'))
            ->assertOk()
            ->assertSeeText((string) $board->published_at?->getTimestamp());
    }

    public function test_changing_the_pin_or_deactivating_disconnects_tvs(): void
    {
        $location = $this->locationWithPin();
        $oldPin = (string) $location->display_pin;

        $location->regenerateDisplayPin();
        $this->asTv($location, $oldPin)->get(route('display.version'))->assertUnauthorized();
        $this->asTv($location, $oldPin)->get(route('display.show'))->assertViewIs('display.pair');

        $this->asTv($location)->get(route('display.version'))->assertOk();

        $location->update(['is_active' => false]);
        $this->asTv($location)->get(route('display.version'))->assertUnauthorized();
    }

    public function test_an_unpaired_or_tampered_cookie_is_rejected(): void
    {
        $this->get(route('display.version'))->assertUnauthorized();

        $this->withCookie(DisplayController::COOKIE, 'not json')
            ->get(route('display.version'))
            ->assertUnauthorized();
    }

    public function test_every_screen_shows_the_company_logo_name_and_clock(): void
    {
        $location = $this->locationWithPin();

        $this->asTv($location)
            ->get(route('display.show'))
            ->assertSee('brand/aiyu-logo.png')
            ->assertSee('AIYU<span>BUILDERS</span>', false)
            ->assertSee('id="bs-time"', false);
    }

    public function test_colored_cells_and_their_legend_are_shown(): void
    {
        $location = $this->locationWithPin();
        $category = Category::factory()->create(['name' => 'Delayed', 'color' => '#dc2626']);
        $this->publish($location, ['marks' => [[null, $category->id, null, null, null], ...array_fill(0, 6, array_fill(0, 5, null))]]);

        $this->asTv($location)
            ->get(route('display.show'))
            ->assertSee('background: rgba(220, 38, 38, 0.45)', false)
            ->assertSee('Delayed');
    }

    public function test_the_board_is_white_unless_the_location_chooses_dark(): void
    {
        $location = $this->locationWithPin();

        $this->asTv($location)->get(route('display.show'))
            ->assertSee('class="bs-screen bs-light"', false);

        $location->update(['board_theme' => 'dark']);

        $this->asTv($location)->get(route('display.show'))
            ->assertSee('<div class="bs-screen">', false)
            ->assertSee('background: #0b0f14; overflow', false);
    }

    public function test_admin_chooses_the_board_look_per_location(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();
        $this->assertSame('light', $location->refresh()->board_theme);

        $payload = ['name' => $location->name, 'sort_order' => 0, 'is_active' => true];

        $this->actingAs($admin)
            ->put(route('admin.locations.update', $location), [...$payload, 'board_theme' => 'dark'])
            ->assertSessionHasNoErrors();
        $this->assertSame('dark', $location->refresh()->board_theme);

        $this->actingAs($admin)
            ->put(route('admin.locations.update', $location), [...$payload, 'board_theme' => 'neon'])
            ->assertSessionHasErrors('board_theme');
        $this->assertSame('dark', $location->refresh()->board_theme);

        $editor = User::factory()->create();
        $editor->locations()->attach($location);
        $this->actingAs($editor)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('location.board_theme', 'dark'));
    }

    public function test_admin_can_create_replace_and_remove_a_pin(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();

        $this->actingAs($admin)->post(route('admin.locations.pin.store', $location))->assertRedirect();
        $first = $location->refresh()->display_pin;
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $first);

        $this->actingAs($admin)->post(route('admin.locations.pin.store', $location));
        $this->assertNotSame($first, $location->refresh()->display_pin);

        $this->actingAs($admin)->delete(route('admin.locations.pin.destroy', $location))->assertRedirect();
        $this->assertNull($location->refresh()->display_pin);
    }

    public function test_editors_cannot_see_or_change_pins(): void
    {
        $editor = User::factory()->create();
        $location = Location::factory()->create();
        $editor->locations()->attach($location);

        $this->actingAs($editor)->post(route('admin.locations.pin.store', $location))->assertForbidden();
        $this->assertNull($location->refresh()->display_pin);
    }
}
