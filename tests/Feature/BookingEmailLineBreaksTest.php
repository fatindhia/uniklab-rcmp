<?php

namespace Tests\Feature;

use App\Mail\BookingStatusUpdated;
use App\Mail\NewBookingTicket;
use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Multi-line text typed by staff (an admin's remark, a CSL procedure) must
 * keep its line breaks in Outlook, which ignores white-space:pre-line.
 */
class BookingEmailLineBreaksTest extends TestCase
{
    use RefreshDatabase;

    /** See MicrosoftSsoLoginTest: lab 9's data migration needs FKs off on an empty DB. */
    protected function beforeRefreshingDatabase(): void
    {
        Schema::disableForeignKeyConstraints();
    }

    protected function afterRefreshingDatabase(): void
    {
        Schema::enableForeignKeyConstraints();
    }

    private function booking(array $attributes): Booking
    {
        return (new Booking)->forceFill($attributes + [
            'ref' => 'BK-900',
            // Never saved, so the creating hook doesn't run; the "View your
            // ticket" link needs one.
            'access_token' => 'test-ticket-token',
            'lab_type' => 'csl',
            'booking_date_from' => '2026-12-14',
            'booking_date_to' => '2026-12-14',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'applicant_name' => 'Aina',
            'applicant_role' => 'Lecturer',
            'purpose' => 'Teaching',
            'csl_discipline' => 'Medical',
        ]);
    }

    public function test_an_admin_remark_keeps_its_lines_and_stays_escaped(): void
    {
        $booking = $this->booking(['admin_remark' => "Approved.\r\nPlease bring your own <b>gloves</b>."]);

        $html = (new BookingStatusUpdated($booking, 'approved'))->render();

        $this->assertStringContainsString('Approved.<br>', $html);
        $this->assertStringContainsString('Please bring your own &lt;b&gt;gloves&lt;/b&gt;.', $html);
        $this->assertStringNotContainsString('pre-line', $html);
    }

    public function test_a_csl_procedure_keeps_its_lines(): void
    {
        $booking = $this->booking(['csl_procedure' => "IV cannulation\nSuturing"]);

        $html = (new NewBookingTicket($booking))->render();

        $this->assertStringContainsString('IV cannulation<br>', $html);
        $this->assertStringContainsString('Suturing', $html);
        $this->assertStringNotContainsString('pre-line', $html);
    }
}
