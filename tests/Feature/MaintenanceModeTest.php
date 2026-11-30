<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Maintenance;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Auth\CreatesStaffAccounts;
use Tests\TestCase;

/** Who can still make a new booking while booking maintenance mode is on. */
class MaintenanceModeTest extends TestCase
{
    use CreatesStaffAccounts, RefreshDatabase;

    private User $superAdmin;

    private User $admin;

    private User $labStaff;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();

        $this->seed(RoleSeeder::class);
        $this->superAdmin = $this->staff('super_admin', 'super@unikl.edu.my');
        $this->admin = $this->staff('admin', 'admin@unikl.edu.my');
        $this->labStaff = $this->staff('lab_staff', 'labstaff@unikl.edu.my');
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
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

    private function saveSettings(bool $maintenance, bool $closeInternal): void
    {
        $this->actingAs($this->superAdmin)->patch(route('admin.settings.update'), array_filter([
            'maintenance_mode' => $maintenance ? '1' : null,
            'maintenance_close_internal' => $closeInternal ? '1' : null,
            'maintenance_title' => 'Closed',
            'maintenance_message' => 'Back soon.',
        ]))->assertSessionHasNoErrors();

        Setting::flushCache();
    }

    public function test_with_maintenance_off_nobody_is_blocked(): void
    {
        $this->saveSettings(maintenance: false, closeInternal: true);

        $this->assertFalse(Maintenance::blocksBooking(null));
        $this->assertFalse(Maintenance::blocksBooking($this->labStaff));
        $this->assertFalse(Maintenance::blocksBooking($this->admin));
    }

    public function test_maintenance_on_closes_new_bookings_to_the_public_only(): void
    {
        $this->saveSettings(maintenance: true, closeInternal: false);

        $this->assertTrue(Maintenance::blocksBooking(null));
        $this->assertFalse(Maintenance::blocksBooking($this->labStaff));
        $this->assertFalse(Maintenance::blocksBooking($this->admin));
        $this->assertFalse(Maintenance::blocksBooking($this->superAdmin));
    }

    public function test_closing_for_lab_staff_and_admin_leaves_super_admins_able_to_book(): void
    {
        $this->saveSettings(maintenance: true, closeInternal: true);

        $this->assertTrue(Maintenance::blocksBooking(null));
        $this->assertTrue(Maintenance::blocksBooking($this->labStaff));
        $this->assertTrue(Maintenance::blocksBooking($this->admin));
        $this->assertFalse(Maintenance::blocksBooking($this->superAdmin));
    }

    public function test_the_booking_endpoint_enforces_it(): void
    {
        $this->saveSettings(maintenance: true, closeInternal: true);

        $this->actingAs($this->labStaff)->post(route('booking.store'), [])
            ->assertSessionHasErrors('maintenance');

        $this->actingAs($this->superAdmin)->post(route('booking.store'), [])
            ->assertSessionDoesntHaveErrors('maintenance');
    }

    public function test_closing_signs_lab_staff_and_admin_out_of_the_panel(): void
    {
        $this->saveSettings(maintenance: true, closeInternal: true);

        foreach ([$this->labStaff, $this->admin] as $user) {
            $this->actingAs($user)->get(route('admin.dashboard'))
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors(['email' => Maintenance::PANEL_CLOSED_MESSAGE]);

            $this->assertGuest();
        }

        $this->actingAs($this->superAdmin)->get(route('admin.settings.index'))->assertOk();
    }

    public function test_the_closed_message_does_not_mention_who_is_exempt(): void
    {
        // Lab Staff and Admin read it; they don't need to know Super Admins
        // get through.
        $this->assertStringNotContainsStringIgnoringCase('super', Maintenance::PANEL_CLOSED_MESSAGE);
        $this->assertStringNotContainsStringIgnoringCase('only', Maintenance::PANEL_CLOSED_MESSAGE);
    }

    public function test_a_background_request_gets_a_503_instead_of_a_redirect(): void
    {
        $this->saveSettings(maintenance: true, closeInternal: true);

        $this->actingAs($this->labStaff)->getJson(route('admin.dashboard'))
            ->assertStatus(503);

        $this->assertGuest();
    }

    public function test_lab_staff_and_admin_cannot_sign_in_while_closed_but_super_admins_can(): void
    {
        config(['sso.enabled' => false]);
        $this->saveSettings(maintenance: true, closeInternal: true);
        $this->post(route('logout'));

        foreach (['labstaff@unikl.edu.my', 'admin@unikl.edu.my'] as $email) {
            $this->from(route('login'))->post(route('login.attempt'), ['email' => $email, 'password' => self::PASSWORD])
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors(['email' => Maintenance::PANEL_CLOSED_MESSAGE]);

            $this->assertGuest();
        }

        // A wrong password still gets the ordinary answer, not the maintenance one.
        $this->from(route('login'))->post(route('login.attempt'), ['email' => 'admin@unikl.edu.my', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'Those credentials do not match our records.']);

        $this->post(route('login.attempt'), ['email' => 'super@unikl.edu.my', 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->superAdmin);
    }

    public function test_staff_keep_the_panel_while_only_public_bookings_are_closed(): void
    {
        $this->saveSettings(maintenance: true, closeInternal: false);

        $this->actingAs($this->labStaff)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_close_switch_does_nothing_while_maintenance_mode_is_off(): void
    {
        $this->saveSettings(maintenance: false, closeInternal: true);

        $this->actingAs($this->labStaff)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_a_value_saved_by_the_old_allow_internal_switch_keeps_its_meaning(): void
    {
        // Before this change the switch was "Allow Internal Access", saved as
        // maintenance_allow_internal. Off ('0') meant staff were blocked.
        Setting::set('maintenance_mode', '1');
        Setting::set('maintenance_allow_internal', '0');
        Setting::flushCache();

        $this->assertTrue(Maintenance::closesInternal());
        $this->assertTrue(Maintenance::blocksBooking($this->labStaff));

        $this->actingAs($this->superAdmin)->get(route('admin.settings.index'))
            ->assertSee('id="maintenance_close_internal" value="1" checked', false);
    }
}
