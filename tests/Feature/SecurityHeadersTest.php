<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A page with no database behind it, so the test doesn't depend on
        // seeded labs or settings.
        Route::get('/_test/security-headers', fn () => 'ok');
    }

    public function test_every_response_carries_the_hardening_headers(): void
    {
        $this->get('/_test/security-headers')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy')
            ->assertHeader('Content-Security-Policy')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_error_pages_carry_them_too(): void
    {
        $this->get('/_test/no-such-page')
            ->assertNotFound()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_the_policy_allows_the_fonts_and_the_microsoft_sign_in_redirect(): void
    {
        config(['sso.authority' => 'https://login.microsoftonline.com']);

        $csp = $this->get('/_test/security-headers')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString('https://fonts.googleapis.com', $csp);
        $this->assertStringContainsString('https://fonts.gstatic.com', $csp);
        $this->assertStringContainsString("form-action 'self' https://login.microsoftonline.com", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    public function test_report_only_mode_sends_the_policy_without_enforcing_it(): void
    {
        config(['security.csp' => 'report-only']);

        $this->get('/_test/security-headers')
            ->assertHeader('Content-Security-Policy-Report-Only')
            ->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_csp_can_be_switched_off(): void
    {
        config(['security.csp' => 'off']);

        $this->get('/_test/security-headers')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_hsts_is_sent_over_https_only(): void
    {
        $this->get('/_test/security-headers')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->get('https://localhost/_test/security-headers')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_hsts_can_be_switched_off(): void
    {
        config(['security.hsts_max_age' => 0]);

        $this->get('https://localhost/_test/security-headers')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_a_header_the_controller_set_itself_is_kept(): void
    {
        Route::get('/_test/framed', fn () => response('ok')->header('X-Frame-Options', 'DENY'));

        $this->get('/_test/framed')->assertHeader('X-Frame-Options', 'DENY');
    }
}
