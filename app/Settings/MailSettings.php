<?php

declare(strict_types=1);

namespace App\Settings;

use App\Enums\MailSecurity;

/** The SMTP access an admin entered under Einstellungen → E-Mail-Versand. */
final readonly class MailSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public MailSecurity $security,
        public string $username,
        public ?string $password,
        public string $fromAddress,
        public string $fromName,
    ) {}
}
