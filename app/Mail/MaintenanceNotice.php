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
            ->view('emails.maintenance-notice', ['paragraphs' => $this->bodyParagraphs()]);
    }

    /**
     * The message as paragraphs of lines, split where the Super Admin left a
     * blank line. The template gives every line its own <p>, because Outlook
     * ignores white-space:pre-line (it ran the whole message into one block)
     * and, in justified text, stretches a line ending in <br> across the
     * full width.
     *
     * @return list<list<string>>
     */
    public function bodyParagraphs(): array
    {
        return collect(preg_split('/\R(?:[ \t]*\R)+/u', trim($this->emailBody)))
            ->map(fn (string $paragraph) => array_map('rtrim', preg_split('/\R/u', $paragraph)))
            ->filter(fn (array $lines) => trim(implode('', $lines)) !== '')
            ->values()
            ->all();
    }
}
