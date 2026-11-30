<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Auth\CreatesStaffAccounts;
use Tests\TestCase;

/** staff:scramble-default-passwords and staff:set-password. */
class StaffPasswordCommandsTest extends TestCase
{
    use CreatesStaffAccounts, RefreshDatabase;

    private const OLD_DEFAULT = 'Rcmp@1234';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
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

    private function onOldDefault(string $role, string $email, array $attributes = []): User
    {
        return $this->staff($role, $email, $attributes + ['password_hash' => Hash::make(self::OLD_DEFAULT)]);
    }

    public function test_scramble_replaces_only_the_old_default(): void
    {
        $labStaff = $this->onOldDefault('lab_staff', 'lab@unikl.edu.my');
        $inactive = $this->onOldDefault('admin', 'gone@unikl.edu.my', ['is_active' => false]);
        $ownPassword = $this->staff('super_admin', 'super@unikl.edu.my');

        $this->artisan('staff:scramble-default-passwords')
            ->expectsOutputToContain('2 account(s) now have a random password')
            ->assertSuccessful();

        $this->assertFalse(Hash::check(self::OLD_DEFAULT, $labStaff->fresh()->password_hash));
        $this->assertFalse(Hash::check(self::OLD_DEFAULT, $inactive->fresh()->password_hash));
        $this->assertTrue(Hash::check(self::PASSWORD, $ownPassword->fresh()->password_hash));
    }

    public function test_scramble_dry_run_changes_nothing(): void
    {
        $labStaff = $this->onOldDefault('lab_staff', 'lab@unikl.edu.my');

        $this->artisan('staff:scramble-default-passwords', ['--dry-run' => true])
            ->expectsOutputToContain('1 account(s) would get a random password. Nothing was changed')
            ->assertSuccessful();

        $this->assertTrue(Hash::check(self::OLD_DEFAULT, $labStaff->fresh()->password_hash));
    }

    public function test_scramble_is_safe_to_run_again(): void
    {
        $this->onOldDefault('lab_staff', 'lab@unikl.edu.my');

        $this->artisan('staff:scramble-default-passwords')->assertSuccessful();
        $this->artisan('staff:scramble-default-passwords')
            ->expectsOutput('No account uses the old default password.')
            ->assertSuccessful();
    }

    public function test_set_password_gives_emergency_access_while_sso_is_off(): void
    {
        config(['sso.enabled' => false]);
        $superAdmin = $this->staff('super_admin', 'super@unikl.edu.my');

        $this->artisan('staff:set-password', ['email' => ' Super@UniKL.edu.my '])
            ->expectsQuestion('New password (at least 12 characters)', 'Long-enough-123')
            ->expectsQuestion('Type it again', 'Long-enough-123')
            ->assertSuccessful();

        $this->post(route('login.attempt'), ['email' => 'super@unikl.edu.my', 'password' => 'Long-enough-123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($superAdmin);
    }

    public function test_set_password_refuses_short_or_mismatched_passwords(): void
    {
        $user = $this->staff('admin', 'admin@unikl.edu.my');

        $this->artisan('staff:set-password', ['email' => 'admin@unikl.edu.my'])
            ->expectsQuestion('New password (at least 12 characters)', 'short')
            ->assertFailed();

        $this->artisan('staff:set-password', ['email' => 'admin@unikl.edu.my'])
            ->expectsQuestion('New password (at least 12 characters)', 'Long-enough-123')
            ->expectsQuestion('Type it again', 'Long-enough-124')
            ->assertFailed();

        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password_hash));
    }

    public function test_set_password_only_works_for_active_staff(): void
    {
        $this->staff('admin', 'gone@unikl.edu.my', ['is_active' => false]);
        $this->staff('viewer', 'viewer@unikl.edu.my');

        foreach (['nobody@unikl.edu.my', 'gone@unikl.edu.my', 'viewer@unikl.edu.my'] as $email) {
            $this->artisan('staff:set-password', ['email' => $email])
                ->expectsOutput('No active staff account has that email address.')
                ->assertFailed();
        }
    }
}
