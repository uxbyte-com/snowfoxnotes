<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How the connection to the SMTP server is encrypted. Plain SMTP is not
 * offered: the password would cross the network readably.
 */
enum MailSecurity: string
{
    /** Encrypted from the first byte – usually port 465. */
    case Tls = 'tls';

    /** Starts plain and switches to encryption – usually port 587. */
    case StartTls = 'starttls';

    public function label(): string
    {
        return match ($this) {
            self::Tls => 'SSL/TLS',
            self::StartTls => 'STARTTLS',
        };
    }

    public function defaultPort(): int
    {
        return match ($this) {
            self::Tls => 465,
            self::StartTls => 587,
        };
    }

    /** The scheme Laravel's SMTP transport takes; `smtp` switches to STARTTLS by itself. */
    public function scheme(): string
    {
        return match ($this) {
            self::Tls => 'smtps',
            self::StartTls => 'smtp',
        };
    }
}
