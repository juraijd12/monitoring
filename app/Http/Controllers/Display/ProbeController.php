<?php

namespace App\Http\Controllers\Display;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;

/**
 * Hardware evaluation page for candidate TVs and streaming devices.
 *
 * Reports what the device's browser supports and whether a long-lived,
 * HttpOnly cookie (the mechanism that will hold a paired display's token)
 * survives reloads and power cycles. It exposes no application data.
 */
class ProbeController extends Controller
{
    public const COOKIE = 'ops_probe_first_seen';

    /** Browsers cap cookie lifetimes at 400 days. */
    private const COOKIE_MINUTES = 400 * 24 * 60;

    public function __invoke(Request $request): Response
    {
        $firstSeen = $request->cookie(self::COOKIE);
        $firstSeen = is_string($firstSeen) && ctype_digit($firstSeen) ? (int) $firstSeen : null;

        $response = response()->view('display.probe', [
            'serverNow' => now(),
            'cookieFirstSeen' => $firstSeen !== null ? now()->setTimestamp($firstSeen) : null,
        ]);

        // Set once, then refresh the expiry on every visit (rolling lifetime).
        $response->withCookie(Cookie::make(
            name: self::COOKIE,
            value: (string) ($firstSeen ?? now()->getTimestamp()),
            minutes: self::COOKIE_MINUTES,
            httpOnly: true,
            sameSite: 'lax',
        ));

        return $response->withHeaders([
            'Cache-Control' => 'no-store, max-age=0',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
