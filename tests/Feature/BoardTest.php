<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Support\BoardContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BoardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, marks: list<list<int|null>>, notice: string}
     */
    private function content(string $title = 'Trucks'): array
    {
        return [
            'title' => $title,
            'columns' => ['Day', 'Truck 12'],
            'rows' => [['Monday', 'Cement to Site 1'], ['Tuesday', '']],
            'marks' => [[null, null], [null, null]],
            'notice' => 'Safety meeting Friday',
        ];
    }

    private function editorFor(Location ...$locations): User
    {
        $editor = User::factory()->create();
        $editor->locations()->attach(collect($locations)->pluck('id'));

        return $editor;
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->put(route('boards.update', Location::factory()->create()), ['content' => $this->content()])
            ->assertRedirect(route('login'));
    }

    public function test_a_new_board_starts_from_the_default_template_without_saving(): void
    {
        $admin = User::factory()->admin()->create();
        $first = Location::factory()->create(['sort_order' => 1]);
        Location::factory()->create(['sort_order' => 2]);
        Location::factory()->inactive()->create();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Board')
                ->has('locations', 2)
                ->where('location.id', $first->id)
                ->where('board.draft', BoardContent::default())
                ->where('board.published', null)
                ->has('templates', count(BoardContent::builtInTemplates()))
                ->where('canManageTemplates', true));

        $this->assertDatabaseCount('boards', 0);
    }

    public function test_saving_a_draft_does_not_change_the_screen(): void
    {
        $location = Location::factory()->create();
        $editor = $this->editorFor($location);

        $this->actingAs($editor)
            ->put(route('boards.update', $location), ['content' => $this->content()])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $board = Board::query()->sole();
        $this->assertEquals($this->content(), $board->draft);
        $this->assertNull($board->published);
        $this->assertNull($board->published_at);
    }

    public function test_publishing_puts_the_board_on_screen(): void
    {
        $location = Location::factory()->create();
        $editor = $this->editorFor($location);

        $this->actingAs($editor)->post(route('boards.publish', $location), ['content' => $this->content('First')]);
        $this->actingAs($editor)->put(route('boards.update', $location), ['content' => $this->content('Second')]);

        $board = Board::query()->sole();
        $this->assertSame('Second', $board->draft['title']);
        $this->assertSame('First', $board->published['title'] ?? null);
        $this->assertNotNull($board->published_at);

        $this->actingAs($editor)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('board.draft.title', 'Second')
                ->where('board.published.title', 'First')
                ->where('canManageTemplates', false));
    }

    public function test_empty_cells_are_stored_as_empty_strings(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();

        $this->actingAs($admin)->put(route('boards.update', $location), ['content' => [
            'title' => '',
            'columns' => ['', 'B'],
            'rows' => [['', '']],
            'notice' => '',
        ]])->assertSessionHasNoErrors();

        $this->assertEquals(
            ['title' => '', 'columns' => ['', 'B'], 'rows' => [['', '']], 'marks' => [[null, null]], 'notice' => ''],
            Board::query()->sole()->draft,
        );
    }

    public function test_a_notice_only_board_is_valid(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();
        $notice = BoardContent::builtInTemplates()['notice']['content'];

        $this->actingAs($admin)
            ->post(route('boards.publish', $location), ['content' => $notice])
            ->assertSessionHasNoErrors();

        $this->assertEquals($notice, Board::query()->sole()->published);
    }

    public function test_editors_only_reach_their_assigned_active_locations(): void
    {
        $assigned = Location::factory()->create();
        $inactive = Location::factory()->inactive()->create();
        $other = Location::factory()->create();
        $editor = $this->editorFor($assigned, $inactive);

        $this->actingAs($editor)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('locations', 1)
                ->where('location.id', $assigned->id));

        foreach ([$other, $inactive] as $location) {
            $this->actingAs($editor)->get(route('dashboard', ['location' => $location->id]))->assertForbidden();
            $this->actingAs($editor)->put(route('boards.update', $location), ['content' => $this->content()])->assertForbidden();
            $this->actingAs($editor)->post(route('boards.publish', $location), ['content' => $this->content()])->assertForbidden();
        }

        $this->actingAs($editor)->get(route('dashboard', ['location' => 999999]))->assertForbidden();
        $this->assertDatabaseCount('boards', 0);
    }

    public function test_inactive_locations_are_locked_for_administrators_too(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->inactive()->create();

        $this->actingAs($admin)->post(route('boards.publish', $location), ['content' => $this->content()])->assertForbidden();
        $this->assertDatabaseCount('boards', 0);
    }

    public function test_inactive_users_are_signed_out(): void
    {
        $location = Location::factory()->create();
        $user = User::factory()->admin()->inactive()->create();

        $this->actingAs($user)
            ->post(route('boards.publish', $location), ['content' => $this->content()])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseCount('boards', 0);
    }

    public function test_editor_without_locations_sees_an_empty_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('location', null)->where('board', null));
    }

    public function test_content_validation(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();

        $invalid = [
            'missing content' => [null, 'content'],
            'row with wrong cell count' => [[...$this->content(), 'rows' => [['Monday']]], 'content.rows.0'],
            'too many columns' => [[...$this->content(), 'columns' => array_fill(0, 13, 'x'), 'rows' => []], 'content.columns'],
            'too many rows' => [[...$this->content(), 'rows' => array_fill(0, 32, ['a', 'b'])], 'content.rows'],
            'cell too long' => [[...$this->content(), 'rows' => [['Monday', str_repeat('x', 201)]]], 'content.rows.0.1'],
            'title too long' => [[...$this->content(), 'title' => str_repeat('x', 151)], 'content.title'],
            'unknown key' => [[...$this->content(), 'script' => 'x'], 'content'],
        ];

        foreach ($invalid as $case => [$content, $errorKey]) {
            $this->actingAs($admin)
                ->post(route('boards.publish', $location), ['content' => $content])
                ->assertSessionHasErrors($errorKey, errorBag: 'default');
        }

        $this->assertDatabaseCount('boards', 0);
    }

    public function test_cell_colors_keep_known_categories_and_drop_unknown_ones(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();
        $category = Category::factory()->create();

        $this->actingAs($admin)->put(route('boards.update', $location), ['content' => [
            ...$this->content(),
            'marks' => [[null, $category->id], [999999, null]],
        ]])->assertSessionHasNoErrors();

        $this->assertSame([[null, $category->id], [null, null]], Board::query()->sole()->draft['marks']);
    }

    public function test_cell_colors_must_match_the_table_shape(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();

        $this->actingAs($admin)
            ->put(route('boards.update', $location), ['content' => [...$this->content(), 'marks' => [[null, null]]]])
            ->assertSessionHasErrors('content.marks');

        $this->actingAs($admin)
            ->put(route('boards.update', $location), ['content' => [...$this->content(), 'marks' => [[null], [null, 'red']]]])
            ->assertSessionHasErrors(['content.marks.0', 'content.marks.1.1']);
    }

    public function test_boards_saved_before_cell_colors_existed_still_load(): void
    {
        $old = ['title' => 'Old', 'columns' => ['A', 'B'], 'rows' => [['1', '2']], 'notice' => ''];

        $this->assertSame([[null, null]], BoardContent::normalize($old)['marks']);
    }

    public function test_deleting_a_location_removes_its_board(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::factory()->create();
        Board::forLocation($location)->save();

        $this->actingAs($admin)->delete(route('admin.locations.destroy', $location));

        $this->assertDatabaseCount('locations', 0);
        $this->assertDatabaseCount('boards', 0);
    }
}
