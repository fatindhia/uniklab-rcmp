<?php

namespace Tests\Feature\Admin;

use App\Mail\MaintenanceNotice;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Auth\CreatesStaffAccounts;
use Tests\TestCase;

class MaintenanceNoticeTest extends TestCase
{
    use CreatesStaffAccounts, RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        Mail::fake();

        $this->seed(RoleSeeder::class);
        $this->superAdmin = $this->staff('super_admin', 'super@unikl.edu.my', ['full_name' => 'Siti Super']);
    }

    protected function tearDown(): void
    {
        // Maintenance mode left on in the static cache would close the
        // booking form for whichever test runs next.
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

    private function save(array $overrides = [])
    {
        return $this->actingAs($this->superAdmin)->patch(route('admin.settings.update'), $overrides + [
            'maintenance_mode' => '1',
            'maintenance_title' => 'System upgrade',
            'maintenance_message' => 'Bookings reopen at 10pm tonight.',
            'maintenance_email_subject' => 'Booking system down tonight',
            'maintenance_email_body' => "Hi team,\n\nPlease hold any walk-in bookings until 10pm.",
        ]);
    }

    public function test_every_active_lab_staff_and_admin_is_emailed_when_asked(): void
    {
        $this->staff('lab_staff', 'labstaff@unikl.edu.my', ['lab_types' => null]);
        $this->staff('admin', 'admin@unikl.edu.my');
        $this->staff('admin', 'gone@unikl.edu.my', ['is_active' => false]);
        $this->staff('viewer', 'viewer@unikl.edu.my');
        $this->staff('super_admin', 'other-super@unikl.edu.my');

        $this->save(['notify_administrators' => '1'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Settings updated. Notice emailed to 2 administrators.');

        // Lab staff count even with no lab assigned.
        foreach (['labstaff@unikl.edu.my', 'admin@unikl.edu.my'] as $email) {
            Mail::assertSent(MaintenanceNotice::class, fn ($mail) => $mail->hasTo($email));
        }

        Mail::assertSent(MaintenanceNotice::class, 2);

        // Super admins are the ones who switch maintenance mode, so neither
        // the sender nor any other super admin gets a copy.
        foreach (['super@unikl.edu.my', 'other-super@unikl.edu.my', 'gone@unikl.edu.my', 'viewer@unikl.edu.my'] as $email) {
            Mail::assertNotSent(MaintenanceNotice::class, fn ($mail) => $mail->hasTo($email));
        }
    }

    public function test_with_no_lab_staff_or_admins_nothing_is_sent(): void
    {
        $this->save(['notify_administrators' => '1'])
            ->assertSessionHas('status', 'Settings updated. No active Lab Staff or Admin accounts to email.');

        Mail::assertNothingSent();
    }

    public function test_each_email_goes_to_one_person_only(): void
    {
        // Two recipients, so a mailable reused without cloning would show up
        // as the second email carrying both addresses.
        $this->staff('admin', 'admin@unikl.edu.my');
        $this->staff('lab_staff', 'labstaff@unikl.edu.my');

        $this->save(['notify_administrators' => '1']);

        Mail::assertSent(MaintenanceNotice::class, 2);
        Mail::assertNotSent(MaintenanceNotice::class, fn ($mail) => count($mail->to) !== 1);
    }

    public function test_nothing_is_sent_unless_the_option_is_ticked(): void
    {
        $this->staff('admin', 'admin@unikl.edu.my');

        $this->save()
            ->assertSessionHas('status', 'Settings updated.');

        Mail::assertNothingSent();
    }

    public function test_an_unmailable_address_is_skipped_without_stopping_the_rest(): void
    {
        $this->staff('admin', 'not-an-email');
        $this->staff('admin', 'admin@unikl.edu.my');
        $this->staff('lab_staff', 'labstaff@unikl.edu.my');

        $this->save(['notify_administrators' => '1'])
            ->assertSessionHas('status', 'Settings updated. Notice emailed to 2 administrators.');

        Mail::assertSent(MaintenanceNotice::class, 2);
    }

    public function test_the_email_is_just_the_subject_and_message_the_super_admin_wrote(): void
    {
        $this->staff('admin', 'admin@unikl.edu.my');

        $this->save(['notify_administrators' => '1', 'maintenance_close_internal' => '1']);

        Mail::assertSent(MaintenanceNotice::class, function (MaintenanceNotice $mail) {
            $mail->build();
            $html = $mail->render();

            return $mail->subject === 'Booking system down tonight'
                && str_contains($html, 'Please hold any walk-in bookings until 10pm.')
                && str_contains($html, 'Maintenance active')
                // Kept general on purpose: no status rows, sender or visitor message.
                && ! str_contains($html, 'Sent by')
                && ! str_contains($html, 'Siti Super')
                && ! str_contains($html, 'Super Admins can still book')
                && ! str_contains($html, 'Bookings reopen at 10pm tonight.');
        });
    }

    public function test_line_breaks_survive_in_outlook(): void
    {
        // Typed into the textarea, so the browser sends CRLF line endings.
        $body = "Dear All,\r\n\r\nPlease be informed that the system will be unavailable.\r\n"
            ."- Start date: 30 November 2026, 4.15pm\r\n- End date: To Be Announced (TBA)\r\n"
            ." \r\n\r\nBest Regards,\r\nSuper Admin";

        $mail = new MaintenanceNotice('Scheduled maintenance', $body, true);

        $this->assertSame([
            ['Dear All,'],
            ['Please be informed that the system will be unavailable.', '- Start date: 30 November 2026, 4.15pm', '- End date: To Be Announced (TBA)'],
            ['Best Regards,', 'Super Admin'],
        ], $mail->bodyParagraphs());

        $html = $mail->render();

        // Every line is its own block, justified, with no reliance on the CSS
        // Outlook ignores.
        foreach (['Dear All,', '- Start date: 30 November 2026, 4.15pm', '- End date: To Be Announced (TBA)', 'Super Admin'] as $line) {
            $this->assertMatchesRegularExpression('#<p style="[^"]*text-align:justify[^"]*">'.preg_quote(e($line), '#').'</p>#', $html);
        }
        $this->assertStringNotContainsString('pre-line', $html);
    }

    public function test_the_message_is_shown_as_text_not_html(): void
    {
        $this->staff('admin', 'admin@unikl.edu.my');

        $this->save(['notify_administrators' => '1', 'maintenance_email_body' => '<a href="https://evil.test">Click</a>']);

        Mail::assertSent(MaintenanceNotice::class, function (MaintenanceNotice $mail) {
            $html = $mail->render();

            return ! str_contains($html, '<a href="https://evil.test">')
                && str_contains($html, '&lt;a href=&quot;https://evil.test&quot;&gt;Click&lt;/a&gt;');
        });
    }

    public function test_subject_and_message_are_required_only_when_sending(): void
    {
        $this->staff('admin', 'admin@unikl.edu.my');

        $this->save(['notify_administrators' => '1', 'maintenance_email_subject' => '', 'maintenance_email_body' => ''])
            ->assertSessionHasErrors(['maintenance_email_subject', 'maintenance_email_body']);

        Mail::assertNothingSent();

        $this->save(['maintenance_email_subject' => '', 'maintenance_email_body' => ''])
            ->assertSessionHasNoErrors();
    }

    public function test_the_last_subject_and_message_are_kept_for_next_time(): void
    {
        $this->save(['notify_administrators' => '1']);

        Setting::flushCache();

        $this->actingAs($this->superAdmin)->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('value="Booking system down tonight"', false)
            ->assertSee('Please hold any walk-in bookings until 10pm.');
    }

    public function test_switching_maintenance_off_sends_an_open_status(): void
    {
        $this->staff('admin', 'admin@unikl.edu.my');

        $this->save([
            'notify_administrators' => '1',
            'maintenance_mode' => '0',
            'maintenance_email_subject' => 'Bookings are open again',
        ]);

        Mail::assertSent(MaintenanceNotice::class, function (MaintenanceNotice $mail) {
            $mail->build();
            $html = $mail->render();

            return ! $mail->active
                && $mail->subject === 'Bookings are open again'
                && str_contains($html, 'Bookings open')
                && ! str_contains($html, 'Maintenance active');
        });
    }

    public function test_the_settings_page_offers_the_option_with_the_recipient_count(): void
    {
        $this->staff('admin', 'admin@unikl.edu.my');
        $this->staff('lab_staff', 'labstaff@unikl.edu.my');

        // The signed-in super admin is not counted.
        $this->actingAs($this->superAdmin)->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Email Administrators')
            ->assertSee('(2 accounts)')
            ->assertSee('name="notify_administrators"', false)
            ->assertSee('name="maintenance_email_subject"', false)
            ->assertSee('name="maintenance_email_body"', false);
    }

    public function test_only_super_admins_can_send_it(): void
    {
        $admin = $this->staff('admin', 'admin@unikl.edu.my');

        $this->actingAs($admin)->patch(route('admin.settings.update'), [
            'maintenance_title' => 'x',
            'maintenance_message' => 'y',
            'notify_administrators' => '1',
            'maintenance_email_subject' => 's',
            'maintenance_email_body' => 'b',
        ])->assertForbidden();

        Mail::assertNothingSent();
    }
}
