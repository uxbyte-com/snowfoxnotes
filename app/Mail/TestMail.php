<?php

declare(strict_types=1);

namespace App\Mail;

use App\Settings\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent from Einstellungen → E-Mail-Versand: does the access work? */
final class TestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Testmail von :brand', ['brand' => app(Branding::class)->name()]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.test', with: ['instance' => url('/'), 'brand' => app(Branding::class)->name()]);
    }
}
