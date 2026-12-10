<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Lab;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Auth\CreatesStaffAccounts;
use Tests\TestCase;

/**
 * Free-text fields are stored in TEXT columns (64 KB). Past that MySQL errors
 * out with a 500, so the limit is checked up front and answered with a normal
 * validation message instead.
 */
class InputLengthLimitsTest extends TestCase
{
    use CreatesStaffAccounts, RefreshDatabase;

    /** See MicrosoftSsoLoginTest: lab 9's data migration needs FKs off on an empty DB. */
    protected function beforeRefreshingDatabase(): void
    {
        Schema::disableForeignKeyConstraints();
    }

    protected function afterRefreshingDatabase(): void
    {
        Schema::enableForeignKeyConstraints();
    }

    public function test_a_booking_purpose_is_capped(): void
    {
        $lab = Lab::create(['name' => 'Lab', 'lab_type' => 'research', 'location' => 'A', 'capacity' => 5, 'status' => 'active']);
        $date = now()->addWeek()->next('Tuesday')->toDateString();

        $this->post(route('booking.store'), [
            'type' => 'equipment',
            'applicant_name' => 'Aisyah',
            'applicant_id' => '52224123456',
            'applicant_email' => 'aisyah@s.unikl.edu.my',
            'applicant_phone' => '0123456789',
            'applicant_department' => 'MBBS',
            'applicant_role' => 'Postgraduate',
            'booking_date_from' => $date,
            'booking_date_to' => $date,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'purpose' => str_repeat('a', 2001),
            'lab_ids' => [$lab->id],
        ])->assertSessionHasErrors('purpose');

        $this->assertSame(0, Booking::count());
    }

    public function test_an_admin_remark_is_capped(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = $this->staff('admin', 'admin@unikl.edu.my');

        $booking = (new Booking)->forceFill([
            'ref' => 'BK-001',
            'applicant_name' => 'Aisyah',
            'applicant_id' => '52224123456',
            'applicant_email' => 'aisyah@s.unikl.edu.my',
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

        $this->actingAs($admin)
            ->patch(route('admin.bookings.update', $booking), [
                'status' => 'approved',
                'admin_remark' => str_repeat('a', 2001),
            ])
            ->assertSessionHasErrors('admin_remark');

        $this->assertSame('pending', $booking->refresh()->status);
    }
}
