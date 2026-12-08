<?php

namespace App\Http\Controllers;

use App\Http\Requests\BoardRequest;
use App\Models\Board;
use App\Models\BoardTemplate;
use App\Models\Location;
use App\Support\BoardContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The whiteboard editor: one board per location, edited exactly as the TV
 * shows it. Saving keeps a draft; publishing is what the TVs display.
 */
class BoardController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $locations = $user->manageableLocations()->get(['id', 'name']);

        $location = $request->filled('location')
            ? $locations->firstWhere('id', $request->integer('location'))
            : $locations->first();

        // A location the user may not manage, or one that does not exist.
        abort_if($request->filled('location') && $location === null, 403);

        $board = $location !== null ? Board::forLocation($location) : null;

        return Inertia::render('Board', [
            'locations' => $locations->map(fn (Location $l) => ['id' => $l->id, 'name' => $l->name]),
            'location' => $location?->only(['id', 'name']),
            // MySQL reorders JSON keys; normalize so the page can compare drafts.
            'board' => $board === null ? null : [
                'draft' => BoardContent::normalize($board->draft),
                'published' => $board->published === null ? null : BoardContent::normalize($board->published),
                'published_at' => $board->published_at?->toIso8601String(),
            ],
            'templates' => $this->templates(),
            'canManageTemplates' => $user->isAdmin(),
        ]);
    }

    public function update(BoardRequest $request, Location $location): RedirectResponse
    {
        $this->board($location)->fill(['draft' => $request->content()])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft saved. The screen is unchanged.')]);

        return back();
    }

    public function publish(BoardRequest $request, Location $location): RedirectResponse
    {
        $content = $request->content();

        $this->board($location)->fill([
            'draft' => $content,
            'published' => $content,
            'published_at' => now(),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Published to :location.', ['location' => $location->name])]);

        return back();
    }

    private function board(Location $location): Board
    {
        return Board::forLocation($location);
    }

    /**
     * Built-in layouts first, then the ones administrators saved.
     *
     * @return list<array{key: string, id: int|null, name: string, content: array<string, mixed>}>
     */
    private function templates(): array
    {
        $builtIn = collect(BoardContent::builtInTemplates())
            ->map(fn (array $template, string $key) => ['key' => $key, 'id' => null, ...$template]);

        $saved = BoardTemplate::query()->orderBy('name')->get()
            ->map(fn (BoardTemplate $template) => [
                'key' => 'saved-'.$template->id,
                'id' => $template->id,
                'name' => $template->name,
                'content' => BoardContent::normalize($template->content),
            ]);

        return array_values($builtIn->values()->concat($saved)->all());
    }
}
