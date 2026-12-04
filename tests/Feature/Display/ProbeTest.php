<?php

namespace Tests\Feature\Display;

use App\Http\Controllers\Display\ProbeController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_page_is_available_without_logging_in(): void
    {
        $this->get(route('display.probe'))
            ->assertOk()
            ->assertSee('Display Compatibility Check')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->assertGuest();
    }

    public function test_probe_page_is_never_cached(): void
    {
        $cacheControl = $this->get(route('display.probe'))->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', (string) $cacheControl);
    }

    public function test_first_visit_sets_a_long_lived_http_only_cookie(): void
    {
        $response = $this->get(route('display.probe'));

        $response->assertSee('NEW');
        $response->assertCookie(ProbeController::COOKIE);

        $cookie = $response->getCookie(ProbeController::COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertGreaterThan(now()->addDays(399)->getTimestamp(), $cookie->getExpiresTime());
    }

    public function test_returning_visit_reports_the_cookie_was_kept(): void
    {
        $firstSeen = now()->subDays(3)->startOfMinute();

        $this->withCookie(ProbeController::COOKIE, (string) $firstSeen->getTimestamp())
            ->get(route('display.probe'))
            ->assertSee('KEPT')
            ->assertSee($firstSeen->format('M j, Y g:i A'));
    }

    public function test_a_tampered_cookie_is_treated_as_new(): void
    {
        $this->withCookie(ProbeController::COOKIE, '<script>alert(1)</script>')
            ->get(route('display.probe'))
            ->assertSee('NEW')
            ->assertDontSee('<script>alert(1)</script>', escape: false);
    }

    public function test_probe_page_exposes_no_application_data(): void
    {
        User::factory()->admin()->create(['name' => 'Secret Admin Name', 'email' => 'secret-admin@example.com']);

        $this->get(route('display.probe'))
            ->assertDontSee('Secret Admin Name')
            ->assertDontSee('secret-admin@example.com')
            ->assertDontSee('dashboard');
    }
}
