<?php

namespace Tests\Feature\Admin;

use App\Models\BoardTemplate;
use App\Models\User;
use App\Support\BoardContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BoardTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_a_layout_as_a_template_and_editors_can_use_it(): void
    {
        $admin = User::factory()->admin()->create();
        $content = BoardContent::builtInTemplates()['daily-schedule']['content'];

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), ['name' => '  Yard plan ', 'content' => $content])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $template = BoardTemplate::query()->sole();
        $this->assertSame('Yard plan', $template->name);
        $this->assertEquals($content, $template->content);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('templates', count(BoardContent::builtInTemplates()) + 1)
                ->where('templates.'.count(BoardContent::builtInTemplates()).'.name', 'Yard plan'));
    }

    public function test_template_names_are_required_and_unique(): void
    {
        $admin = User::factory()->admin()->create();
        BoardTemplate::factory()->create(['name' => 'Yard plan']);

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), ['name' => 'Yard plan', 'content' => BoardContent::default()])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), ['name' => ' ', 'content' => BoardContent::default()])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), ['name' => 'Broken', 'content' => [...BoardContent::default(), 'rows' => [['only one']]]])
            ->assertSessionHasErrors('content.rows.0');

        $this->assertDatabaseCount('board_templates', 1);
    }

    public function test_admin_can_delete_a_template(): void
    {
        $template = BoardTemplate::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('admin.templates.destroy', $template))
            ->assertRedirect();

        $this->assertDatabaseCount('board_templates', 0);
    }

    public function test_editors_cannot_manage_templates(): void
    {
        $editor = User::factory()->create();
        $template = BoardTemplate::factory()->create();

        $this->actingAs($editor)
            ->post(route('admin.templates.store'), ['name' => 'Mine', 'content' => BoardContent::default()])
            ->assertForbidden();
        $this->actingAs($editor)->delete(route('admin.templates.destroy', $template))->assertForbidden();

        $this->assertDatabaseCount('board_templates', 1);
    }
}
