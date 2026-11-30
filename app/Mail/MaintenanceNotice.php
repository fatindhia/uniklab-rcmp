<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * The Super Admin's own subject and message about booking maintenance, sent
 * to Lab Staff and Admin from Settings when "Email Administrators" is ticked.
 * Kept deliberately plain: their text, plus a small "maintenance active" or
 * "bookings open" pill.
 */
class MaintenanceNotice extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $emailSubject,
        public string $emailBody,
        public bool $active,
    ) {}

    public function build(): self
    {
        return $this->subject($this->emailSubject)
            ->view('emails.maintenance-notice');
    }
}
