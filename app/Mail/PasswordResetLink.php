<?php

declare(strict_types=1);

namespace App\Mail;

use App\Settings\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The link to set a new password (App\Services\PasswordResets). */
final class PasswordResetLink extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $url,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Neues Passwort für :brand', ['brand' => app(Branding::class)->name()]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.password-reset', with: ['instance' => url('/'), 'brand' => app(Branding::class)->name()]);
    }
}
