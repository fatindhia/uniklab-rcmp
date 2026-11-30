<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Support\Maintenance;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The local-only "pick an account" sign-in (AuthController::devLogin). */
class DevLoginTest extends TestCase
{
    use CreatesStaffAccounts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        $this->seed(RoleSeeder::class);

        $this->app['env'] = 'local';
        config(['sso.dev_login' => true, 'sso.enabled' => false]);

        // Laravel skips CSRF only while env is "testing"; these tests change
        // env, so without this every POST would stop at a 419 instead.
        $this->withoutMiddleware(PreventRequestForgery::class);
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

    public function test_the_login_page_lists_active_panel_accounts_instead_of_the_password_form(): void
    {
        $this->staff('lab_staff', 'labstaff@unikl.edu.my', ['full_name' => 'Lina Lab']);
        $this->staff('admin', 'gone@unikl.edu.my', ['full_name' => 'Gone Admin', 'is_active' => false]);
        $this->staff('viewer', 'viewer@unikl.edu.my', ['full_name' => 'Vera Viewer']);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Local Development Login')
            ->assertSee('name="staff_id"', false)
            ->assertSee('Lina Lab — labstaff@unikl.edu.my')
            ->assertDontSee('Gone Admin')
            ->assertDontSee('Vera Viewer')
            ->assertDontSee('name="password"', false);
    }

    public function test_picking_an_account_signs_in_as_it(): void
    {
        $user = $this->staff('lab_staff', 'labstaff@unikl.edu.my');

        $this->post(route('login.dev'), ['staff_id' => $user->staff_id])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_at);
    }

    public function test_an_inactive_or_role_less_account_is_refused(): void
    {
        $gone = $this->staff('admin', 'gone@unikl.edu.my', ['is_active' => false]);
        $viewer = $this->staff('viewer', 'viewer@unikl.edu.my');

        foreach ([$gone, $viewer] as $user) {
            $this->post(route('login.dev'), ['staff_id' => $user->staff_id])
                ->assertSessionHasErrors('email');

            $this->assertGuest();
        }
    }

    public function test_maintenance_closures_apply_just_like_the_real_sign_in(): void
    {
        Setting::set('maintenance_mode', '1');
        Setting::set('maintenance_allow_internal', '0');

        $labStaff = $this->staff('lab_staff', 'labstaff@unikl.edu.my');
        $superAdmin = $this->staff('super_admin', 'super@unikl.edu.my');

        $this->post(route('login.dev'), ['staff_id' => $labStaff->staff_id])
            ->assertSessionHasErrors(['email' => Maintenance::PANEL_CLOSED_MESSAGE]);
        $this->assertGuest();

        $this->post(route('login.dev'), ['staff_id' => $superAdmin->staff_id])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($superAdmin);
    }

    public static function switchedOff(): array
    {
        return [
            'production environment' => ['production', true, false],
            'testing environment' => ['testing', true, false],
            'DEV_LOGIN not set' => ['local', false, false],
            'SSO switched on' => ['local', true, true],
        ];
    }

    /** Every one of the three conditions is needed; none alone opens it. */
    #[DataProvider('switchedOff')]
    public function test_it_does_not_exist_unless_every_condition_holds(string $env, bool $devLogin, bool $sso): void
    {
        $this->app['env'] = $env;
        config(['sso.dev_login' => $devLogin, 'sso.enabled' => $sso]);
        $user = $this->staff('super_admin', 'super@unikl.edu.my');

        $this->post(route('login.dev'), ['staff_id' => $user->staff_id])->assertNotFound();
        $this->assertGuest();

        $this->get(route('login'))->assertDontSee('name="staff_id"', false);
    }
}
