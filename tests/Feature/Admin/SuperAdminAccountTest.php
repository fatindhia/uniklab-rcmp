<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Auth\CreatesStaffAccounts;
use Tests\TestCase;

/**
 * Manage Staff is open to Admins, but a super admin account is not theirs to
 * touch: hidden from their list, and refused if they post to it directly.
 */
class SuperAdminAccountTest extends TestCase
{
    use CreatesStaffAccounts, RefreshDatabase;

    private User $admin;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = $this->staff('admin', 'admin@unikl.edu.my');
        $this->superAdmin = $this->staff('super_admin', 'super@unikl.edu.my', ['full_name' => 'Root Account']);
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

    public function test_an_admin_cannot_demote_or_deactivate_a_super_admin(): void
    {
        // Omitting is_active is how the form says "deactivate".
        $this->actingAs($this->admin)
            ->patch(route('admin.staff.update', $this->superAdmin), [
                'full_name' => 'Renamed',
                'role_id' => $this->roleId('lab_staff'),
            ])
            ->assertNotFound();

        $this->superAdmin->refresh();
        $this->assertTrue($this->superAdmin->isSuperAdmin());
        $this->assertTrue($this->superAdmin->is_active);
        $this->assertSame('Root Account', $this->superAdmin->full_name);
    }

    public function test_an_admin_still_manages_everyone_else(): void
    {
        $labStaff = $this->staff('lab_staff', 'tech@unikl.edu.my');

        $this->actingAs($this->admin)
            ->patch(route('admin.staff.update', $labStaff), [
                'full_name' => 'Lab Technician',
                'role_id' => $this->roleId('admin'),
                'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($labStaff->refresh()->isAdmin());
        $this->assertSame('Lab Technician', $labStaff->full_name);
    }

    public function test_a_super_admin_can_still_edit_another_super_admin(): void
    {
        $other = $this->staff('super_admin', 'other-super@unikl.edu.my');

        $this->actingAs($this->superAdmin)
            ->patch(route('admin.staff.update', $other), [
                'full_name' => 'Second Root',
                'role_id' => $this->roleId('super_admin'),
                'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Second Root', $other->refresh()->full_name);
    }

    private function roleId(string $name): int
    {
        return Role::where('name', $name)->value('id');
    }
}
