<?php

declare(strict_types=1);

namespace App\Mail;

use App\Settings\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Asks to confirm a newly entered address (App\Services\EmailAddresses). */
final class EmailConfirmation extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $url,
        public readonly int $hours,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Bitte bestätige deine E-Mail-Adresse'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.email-confirmation', with: ['instance' => url('/'), 'brand' => app(Branding::class)->name()]);
    }
}
