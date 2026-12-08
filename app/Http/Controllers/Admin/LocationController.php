<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LocationRequest;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrator management of locations. Access is restricted to
 * administrators by the route group's "can:manage-system" middleware.
 */
class LocationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/locations/Index', [
            'locations' => Location::query()
                ->ordered()
                ->withCount('users')
                ->get(['id', 'name', 'is_active', 'sort_order']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/locations/Form', [
            'location' => null,
            'editors' => [],
        ]);
    }

    public function store(LocationRequest $request): RedirectResponse
    {
        Location::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Location created.')]);

        return to_route('admin.locations.index');
    }

    public function edit(Location $location): Response
    {
        return Inertia::render('admin/locations/Form', [
            'location' => $location->only(['id', 'name', 'is_active', 'sort_order', 'display_pin', 'board_theme']),
            'displayUrl' => route('display.show'),
            'editors' => $location->users()
                ->orderBy('name')
                ->get(['users.id', 'users.name', 'users.is_active'])
                ->map(fn ($user) => $user->only(['id', 'name', 'is_active'])),
        ]);
    }

    public function update(LocationRequest $request, Location $location): RedirectResponse
    {
        $location->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Location updated.')]);

        return to_route('admin.locations.index');
    }

    /**
     * Creates or replaces the location's TV PIN. TVs paired with the old PIN
     * go back to the pairing screen on their next check.
     */
    public function regeneratePin(Location $location): RedirectResponse
    {
        $location->regenerateDisplayPin();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('New TV PIN created.')]);

        return back();
    }

    /**
     * Turns TV access off for the location and disconnects its TVs.
     */
    public function removePin(Location $location): RedirectResponse
    {
        $location->forceFill(['display_pin' => null])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('TV access turned off.')]);

        return back();
    }

    public function destroy(Location $location): RedirectResponse
    {
        if ($location->isInUse()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('This location is in use. Deactivate it instead to keep its history.'),
            ]);

            return back();
        }

        $location->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Location deleted.')]);

        return to_route('admin.locations.index');
    }
}
