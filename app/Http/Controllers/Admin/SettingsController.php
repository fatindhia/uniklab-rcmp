<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MaintenanceNotice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Maintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SettingsController extends Controller
{
    public function index()
    {
        $pageTitle = 'System Settings';

        $settings = [
            'maintenance_mode' => Maintenance::isActive(),
            'maintenance_close_internal' => Maintenance::closesInternal(),
            'maintenance_title' => Maintenance::title(),
            'maintenance_message' => Maintenance::message(),
            'maintenance_email_subject' => Maintenance::emailSubject(),
            'maintenance_email_body' => Maintenance::emailBody(),
        ];

        $noticeRecipientCount = User::maintenanceNoticeRecipients()->count();

        return view('admin.settings.index', compact('pageTitle', 'settings', 'noticeRecipientCount'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'maintenance_title' => ['required', 'string', 'max:150'],
            'maintenance_message' => ['required', 'string', 'max:2000'],
            'notify_administrators' => ['nullable', 'boolean'],
            'maintenance_email_subject' => ['nullable', 'required_if_accepted:notify_administrators', 'string', 'max:150'],
            'maintenance_email_body' => ['nullable', 'required_if_accepted:notify_administrators', 'string', 'max:5000'],
        ], [
            'maintenance_email_subject.required_if_accepted' => 'Write the email subject before sending it to administrators.',
            'maintenance_email_body.required_if_accepted' => 'Write the email message before sending it to administrators.',
        ]);

        Setting::set('maintenance_mode', $request->boolean('maintenance_mode') ? '1' : '0');
        // Stored inverted, as "allow": see Maintenance::closesInternal().
        Setting::set('maintenance_allow_internal', $request->boolean('maintenance_close_internal') ? '0' : '1');
        Setting::set('maintenance_title', $data['maintenance_title']);
        Setting::set('maintenance_message', $data['maintenance_message']);

        // Kept like the maintenance message, so the next notice starts from
        // the last one instead of a blank form.
        foreach (['maintenance_email_subject', 'maintenance_email_body'] as $key) {
            if (filled($data[$key] ?? null)) {
                Setting::set($key, $data[$key]);
            }
        }

        $status = 'Settings updated.';

        if ($request->boolean('notify_administrators')) {
            $status .= ' '.$this->emailAdministrators($request->user());
        }

        return back()->with('status', $status);
    }

    /**
     * Sends the just-saved subject and message, with the current maintenance
     * status, to the active Lab Staff and Admin accounts (see
     * User::scopeMaintenanceNoticeRecipients). Best-effort, like the booking
     * emails: the settings are already saved, so one unreachable address is
     * reported and skipped, never fatal.
     */
    private function emailAdministrators(User $sender): string
    {
        $recipients = User::maintenanceNoticeEmails();

        if ($recipients->isEmpty()) {
            return 'No active Lab Staff or Admin accounts to email.';
        }

        $notice = new MaintenanceNotice(
            Maintenance::emailSubject(),
            Maintenance::emailBody(),
            Maintenance::isActive(),
        );

        $accepted = [];

        foreach ($recipients as $email) {
            try {
                Mail::to($email)->send(clone $notice);
                $accepted[] = $email;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Same reasoning as BookingController::sendBookingSubmittedEmails():
        // keeps "who was told, and by whom?" answerable afterwards, since the
        // email itself no longer names the sender.
        Log::info('Maintenance notice "'.Maintenance::emailSubject().'" (mode '.(Maintenance::isActive() ? 'on' : 'off').') sent by '
            .$sender->displayName().'; mail accepted by SMTP for: '.(implode(', ', $accepted) ?: 'nobody'));

        $sent = count($accepted);

        return $sent === $recipients->count()
            ? 'Notice emailed to '.$sent.' '.str('administrator')->plural($sent).'.'
            : 'Notice emailed to '.$sent.' of '.$recipients->count().' administrators; the rest failed (see the log).';
    }
}
