<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingStudent;
use App\Models\Lab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The public pages need no sign-in, so they must never hand one applicant's
 * details to someone else: not by counting refs (BK-001, BK-002, ...), not by
 * searching on an email or student ID alone, and not through the home page
 * calendar's page source.
 */
class BookingPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private Lab $lab;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        RateLimiter::clear('booking-lookup:127.0.0.1');

        $this->lab = Lab::create([
            'name' => 'Privacy Test Lab',
            'lab_type' => 'research',
            'location' => 'Block A',
            'capacity' => 10,
            'status' => 'active',
        ]);
    }

    /** See MicrosoftSsoLoginTest: lab 9's data migration needs FKs off on an empty DB. */
    protected function beforeRefreshingDatabase(): void
    {
        Schema::disableForeignKeyConstraints();
    }

    protected function afterRefreshingDatabase(): void
    {
        Schema::enableForeignKeyConstraints();
    }

    private function booking(array $attributes = []): Booking
    {
        $booking = (new Booking)->forceFill($attributes + [
            'ref' => 'BK-012',
            'applicant_name' => 'Nur Aisyah Binti Kamal',
            'applicant_id' => '52224123456',
            'applicant_email' => 'Aisyah@s.unikl.edu.my',
            'applicant_phone' => '0123456789',
            'applicant_department' => 'MBBS',
            'applicant_role' => 'Postgraduate',
            'applicant_group' => '',
            'lab_type' => 'research',
            'booking_date_from' => now()->addDays(3)->toDateString(),
            'booking_date_to' => now()->addDays(3)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'purpose' => 'Cell culture',
            'status' => 'pending',
            'csl_session_type' => '',
            'csl_discipline' => '',
            'csl_procedure' => '',
        ]);
        $booking->save();

        BookingRoom::create(['booking_id' => $booking->id, 'lab_id' => $this->lab->id, 'is_primary' => true]);
        BookingStudent::create([
            'booking_id' => $booking->id,
            'student_name' => 'Muhammad Hafiz',
            'student_id' => '52224999999',
            'student_year' => null,
            'sort_order' => 0,
        ]);

        return $booking;
    }

    // --- Ticket page ---------------------------------------------------

    public function test_every_booking_gets_its_own_random_ticket_token(): void
    {
        $first = $this->booking();
        $second = $this->booking(['ref' => 'BK-013']);

        $this->assertSame(40, strlen($first->access_token));
        $this->assertNotSame($first->access_token, $second->access_token);
        $this->assertArrayNotHasKey('access_token', $first->toArray());
    }

    public function test_the_ticket_opens_with_its_token(): void
    {
        $booking = $this->booking();

        $this->assertStringEndsWith('/bookings/'.$booking->access_token, route('bookings.show', $booking));

        $this->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee('Nur Aisyah Binti Kamal')
            ->assertSee('0123456789');
    }

    public function test_counting_refs_no_longer_opens_anyones_ticket(): void
    {
        $this->booking();

        // An old emailed link (or a guess) lands on Check Booking, which
        // still wants the email before showing anything.
        $this->get('/bookings/BK-012')
            ->assertRedirect(route('bookings.lookup', ['ref' => 'BK-012', 'moved' => 1]));

        $this->get(route('bookings.lookup', ['ref' => 'BK-012', 'moved' => 1]))
            ->assertOk()
            ->assertSee('Enter the email you booked with')
            ->assertDontSee('Nur Aisyah Binti Kamal')
            ->assertDontSee('Aisyah@s.unikl.edu.my');
    }

    public function test_a_wrong_token_is_a_plain_404(): void
    {
        $this->booking();

        $this->get('/bookings/'.str_repeat('x', 40))->assertNotFound();
    }

    // --- Check Booking ---------------------------------------------------

    public function test_ref_and_email_together_find_the_booking(): void
    {
        $booking = $this->booking();

        // Case and stray spaces in either field don't matter.
        $this->get(route('bookings.lookup', ['ref' => ' bk-012 ', 'email' => ' aisyah@S.UNIKL.edu.my ']))
            ->assertOk()
            ->assertSee('Nur Aisyah Binti Kamal')
            ->assertSee(route('bookings.show', $booking), false);
    }

    public function test_an_email_or_student_id_alone_lists_nothing(): void
    {
        $this->booking();

        foreach ([
            ['email' => 'aisyah@s.unikl.edu.my'],
            ['ref' => 'BK-012'],
            // The old single search box.
            ['q' => 'aisyah@s.unikl.edu.my'],
            ['q' => '52224123456'],
        ] as $query) {
            $this->get(route('bookings.lookup', $query))
                ->assertOk()
                ->assertDontSee('Nur Aisyah Binti Kamal');
        }
    }

    public function test_a_wrong_pair_reads_the_same_whether_or_not_the_ref_exists(): void
    {
        $this->booking();

        $existingRef = $this->get(route('bookings.lookup', ['ref' => 'BK-012', 'email' => 'someone@s.unikl.edu.my']));
        $missingRef = $this->get(route('bookings.lookup', ['ref' => 'BK-999', 'email' => 'someone@s.unikl.edu.my']));

        $existingRef->assertOk()->assertSee('No booking matches that reference and email.')->assertDontSee('Nur Aisyah Binti Kamal');
        $missingRef->assertOk()->assertSee('No booking matches that reference and email.');
    }

    public function test_repeated_wrong_pairs_pause_the_search(): void
    {
        config(['booking.lookup_failure_limit' => 3]);
        $this->booking();

        for ($i = 0; $i < 3; $i++) {
            $this->get(route('bookings.lookup', ['ref' => 'BK-012', 'email' => "guess{$i}@s.unikl.edu.my"]))
                ->assertSee('No booking matches');
        }

        // Even the right pair waits now, so guessing can't be told apart from it.
        $this->get(route('bookings.lookup', ['ref' => 'BK-012', 'email' => 'aisyah@s.unikl.edu.my']))
            ->assertOk()
            ->assertSee('Too many unsuccessful searches')
            ->assertDontSee('Nur Aisyah Binti Kamal');
    }

    public function test_successful_lookups_are_not_counted(): void
    {
        config(['booking.lookup_failure_limit' => 2]);
        $this->booking();

        for ($i = 0; $i < 5; $i++) {
            $this->get(route('bookings.lookup', ['ref' => 'BK-012', 'email' => 'aisyah@s.unikl.edu.my']))
                ->assertSee('Nur Aisyah Binti Kamal');
        }
    }

    // --- Home page calendar ----------------------------------------------

    public function test_the_public_calendar_shows_when_a_room_is_taken_but_not_by_whom(): void
    {
        $booking = $this->booking();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Cell culture')
            ->assertSee('Privacy Test Lab')
            ->assertDontSee('BK-012')
            ->assertDontSee('Nur Aisyah Binti Kamal')
            ->assertDontSee($booking->access_token);
    }

    // --- Booking form limits -----------------------------------------------

    private function validBookingForm(array $overrides = []): array
    {
        // A Tuesday at least a week out: a working day, never "today".
        $date = now()->addWeek()->next('Tuesday')->toDateString();

        return $overrides + [
            'type' => 'equipment',
            'applicant_name' => 'Nur Aisyah Binti Kamal',
            'applicant_id' => '52224123456',
            'applicant_email' => 'aisyah@s.unikl.edu.my',
            'applicant_phone' => '0123456789',
            'applicant_department' => 'MBBS',
            'applicant_role' => 'Postgraduate',
            'booking_date_from' => $date,
            'booking_date_to' => $date,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'purpose' => 'Cell culture',
            'lab_ids' => [$this->lab->id],
        ];
    }

    public function test_a_successful_booking_counts_toward_the_limits_and_a_failed_one_does_not(): void
    {
        Mail::fake();

        $this->post(route('booking.store'), $this->validBookingForm(['applicant_email' => 'not-unikl@example.com']))
            ->assertSessionHasErrors('applicant_email');
        $this->assertSame(0, RateLimiter::attempts('booking-submit:ip:127.0.0.1'));

        $this->post(route('booking.store'), $this->validBookingForm())
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking = Booking::sole();
        $this->assertNotEmpty($booking->access_token);
        $this->assertSame(1, RateLimiter::attempts('booking-submit:ip:127.0.0.1'));
        $this->assertSame(1, RateLimiter::attempts('booking-submit:email:aisyah@s.unikl.edu.my'));
    }

    public function test_the_form_pauses_once_one_network_address_has_booked_too_much(): void
    {
        config(['booking.submit_limit_per_ip' => 2]);
        RateLimiter::hit('booking-submit:ip:127.0.0.1', 600);
        RateLimiter::hit('booking-submit:ip:127.0.0.1', 600);

        $this->post(route('booking.store'), $this->validBookingForm())
            ->assertSessionHasErrors(['booking' => 'Too many bookings have been submitted in a short time. Please try again in 10 minutes.']);

        $this->assertSame(0, Booking::count());
    }

    public function test_the_form_pauses_once_one_email_has_booked_too_much(): void
    {
        config(['booking.submit_limit_per_email' => 1]);
        RateLimiter::hit('booking-submit:email:aisyah@s.unikl.edu.my', 3600);

        $this->post(route('booking.store'), $this->validBookingForm(['applicant_email' => ' Aisyah@s.unikl.edu.my ']))
            ->assertSessionHasErrors('booking');

        $this->assertSame(0, Booking::count());
    }
}
