<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Location;
use App\Models\User;
use App\Support\BoardContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BoardHistoryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function content(string $title): array
    {
        return [...BoardContent::default(), 'title' => $title];
    }

    public function test_undo_puts_the_previous_version_back_and_can_be_undone_again(): void
    {
        $location = Location::factory()->create();
        $first = User::factory()->create(['name' => 'Ana']);
        $second = User::factory()->create(['name' => 'Ben']);
        $first->locations()->attach($location);
        $second->locations()->attach($location);

        $this->actingAs($first)->post(route('boards.publish', $location), ['content' => $this->content('Version A')]);
        $this->actingAs($second)->post(route('boards.publish', $location), ['content' => $this->content('Version B')]);

        $board = Board::query()->sole();
        $this->assertSame('Version B', $board->published['title'] ?? null);
        $this->assertSame('Version A', $board->previous_content['title'] ?? null);
        $this->assertSame($second->id, $board->published_by);
        $this->assertSame($first->id, $board->previous_published_by);

        $this->actingAs($second)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('board.published_by', 'Ben')
                ->where('board.previous.published_by', 'Ana'));

        $this->actingAs($second)->post(route('boards.restore', $location))->assertRedirect();

        $board->refresh();
        $this->assertSame('Version A', $board->published['title'] ?? null);
        $this->assertSame('Version A', $board->draft['title']);
        $this->assertSame('Version B', $board->previous_content['title'] ?? null);
        $this->assertSame($second->id, $board->published_by);

        // Undoing again swaps back.
        $this->actingAs($second)->post(route('boards.restore', $location));
        $this->assertSame('Version B', $board->refresh()->published['title'] ?? null);
    }

    public function test_undo_without_an_earlier_version_changes_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();

        $this->actingAs($admin)->post(route('boards.publish', $location), ['content' => $this->content('Only')]);
        $this->actingAs($admin)->post(route('boards.restore', $location))->assertRedirect();

        $this->assertSame('Only', Board::query()->sole()->published['title'] ?? null);
    }

    public function test_only_users_who_manage_the_location_can_undo(): void
    {
        $location = Location::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('boards.publish', $location), ['content' => $this->content('A')]);
        $this->actingAs($admin)->post(route('boards.publish', $location), ['content' => $this->content('B')]);

        $this->actingAs(User::factory()->create())->post(route('boards.restore', $location))->assertForbidden();

        $location->update(['is_active' => false]);
        $this->actingAs($admin)->post(route('boards.restore', $location))->assertForbidden();

        $this->assertSame('B', Board::query()->sole()->published['title'] ?? null);
    }
}
