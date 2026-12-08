<?php

namespace App\Http\Controllers\Display;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Category;
use App\Models\Location;
use App\Support\BoardContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * The TV side: pair once with a location's PIN, then show its published
 * board. A paired TV asks /display/version every 30 seconds and reloads
 * only when something was published, so the server does almost no work.
 *
 * The pairing cookie holds the location and the PIN it was paired with
 * (encrypted by Laravel). A new or removed PIN, or deactivating the
 * location, sends its TVs back to the pairing screen.
 */
class DisplayController extends Controller
{
    public const COOKIE = 'ops_display';

    /** Browsers cap cookie lifetimes at 400 days; refreshed on each page load. */
    private const COOKIE_MINUTES = 400 * 24 * 60;

    private const NO_CACHE = [
        'Cache-Control' => 'no-store, max-age=0',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function show(Request $request): Response
    {
        $location = $this->pairedLocation($request);

        if ($location === null) {
            return response()
                ->view('display.pair')
                ->withHeaders(self::NO_CACHE)
                ->withoutCookie(self::COOKIE);
        }

        $board = Board::query()->where('location_id', $location->id)->first(['published', 'published_at']);
        $content = $board?->published === null ? null : BoardContent::normalize($board->published);

        return response()
            ->view('display.board', [
                'location' => $location,
                'content' => $content,
                'colors' => $this->colorsFor($content),
                'version' => $this->versionOf($board),
                'now' => now(),
                'css' => (string) file_get_contents(resource_path('css/board-screen.css')),
            ])
            ->withHeaders(self::NO_CACHE)
            ->withCookie($this->pairingCookie($location));
    }

    public function pair(Request $request): RedirectResponse
    {
        $request->validate(['pin' => ['required', 'string']]);

        $pin = preg_replace('/\D/', '', $request->string('pin')->toString());

        $location = strlen($pin) === 6
            ? Location::query()->active()->where('display_pin', $pin)->first()
            : null;

        if ($location === null) {
            return back()->withErrors(['pin' => __("That PIN doesn't match any screen. Check it and try again.")]);
        }

        return redirect()->route('display.show')->withCookie($this->pairingCookie($location));
    }

    /**
     * What a paired TV polls. Plain text, no session, one small query.
     */
    public function version(Request $request): Response
    {
        $location = $this->pairedLocation($request);

        if ($location === null) {
            return response('', 401)->withHeaders(self::NO_CACHE);
        }

        $board = Board::query()->where('location_id', $location->id)->first(['published_at']);

        return response($this->versionOf($board), 200, ['Content-Type' => 'text/plain', ...self::NO_CACHE]);
    }

    private function pairedLocation(Request $request): ?Location
    {
        $raw = $request->cookie(self::COOKIE);
        $cookie = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($cookie) || ! is_int($cookie['location'] ?? null) || ! is_string($cookie['pin'] ?? null)) {
            return null;
        }

        return Location::query()
            ->active()
            ->whereKey($cookie['location'])
            ->where('display_pin', $cookie['pin'])
            ->first(['id', 'name', 'display_pin', 'board_theme']);
    }

    private function pairingCookie(Location $location): SymfonyCookie
    {
        return Cookie::make(
            name: self::COOKIE,
            value: (string) json_encode(['location' => $location->id, 'pin' => $location->display_pin]),
            minutes: self::COOKIE_MINUTES,
            httpOnly: true,
            sameSite: 'lax',
        );
    }

    /**
     * The categories marked on the board, in their display order, with the
     * cell tint precomputed (old TV browsers get plain rgba()).
     *
     * @param  array{marks: list<list<int|null>>}|null  $content
     * @return array<int, array{name: string, color: string, tint: string}>
     */
    private function colorsFor(?array $content): array
    {
        $ids = array_unique(array_filter(array_merge([], ...($content['marks'] ?? []))));

        if ($ids === []) {
            return [];
        }

        return Category::query()->ordered()->whereKey($ids)->get(['id', 'name', 'color'])
            ->mapWithKeys(fn (Category $category) => [$category->id => [
                'name' => $category->name,
                'color' => $category->color,
                'tint' => vsprintf('rgba(%d, %d, %d, 0.45)', sscanf($category->color, '#%02x%02x%02x') ?? [0, 0, 0]),
            ]])
            ->all();
    }

    private function versionOf(?Board $board): string
    {
        return (string) ($board?->published_at?->getTimestamp() ?? 0);
    }
}
