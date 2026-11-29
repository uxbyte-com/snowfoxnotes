<?php

declare(strict_types=1);

namespace App\Mail;

use App\Services\Reminders\Digest;
use App\Settings\Branding;
use App\Support\Day;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The morning reminder (App\Services\Reminders\Reminders) – what is due today, as plain text. */
final class Reminder extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly Digest $digest,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->digest->title());
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reminder', with: [
            'brand' => app(Branding::class)->name(),
            'day' => Day::long($this->digest->day),
            'url' => route('home', ['ansicht' => $this->digest->view()]),
            'settings' => route('settings', ['bereich' => 'workflow']),
        ]);
    }
}
