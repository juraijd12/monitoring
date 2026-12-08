<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BoardTemplate;
use App\Support\BoardContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Administrators save the current board layout as a reusable template, or
 * delete one. Templates are picked from the board editor.
 */
class BoardTemplateController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim($request->string('name')->toString())]);

        $columns = $request->input('content.columns');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:board_templates,name'],
            ...BoardContent::rules('content', is_array($columns) ? count($columns) : 0),
        ]);

        BoardTemplate::query()->create([
            'name' => $validated['name'],
            'content' => BoardContent::normalize((array) $validated['content']),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Template saved.')]);

        return back();
    }

    public function destroy(BoardTemplate $template): RedirectResponse
    {
        $template->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Template deleted.')]);

        return back();
    }
}
