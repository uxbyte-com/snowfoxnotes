<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Exceptions\BlockedAddress;
use App\Exceptions\MailNotSent;
use App\Settings\Branding;
use App\Settings\InstanceSettings;
use App\Support\InstanceUrl;
use App\Support\Network\OutboundAddress;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Sends mail the way this instance is set up: over the SMTP access an admin
 * entered under Einstellungen → E-Mail-Versand – or, without one, over the
 * mailer of the .env (MAIL_MAILER and friends), unless that only logs.
 *
 * Sent right away within the request: shared webspace has no queue worker.
 */
final readonly class InstanceMailer
{
    private const MAILER = 'snowfox';

    /** Seconds to wait for the server – a hanging one must not hold the page for long. */
    private const TIMEOUT = 15;

    public function __construct(private InstanceSettings $settings, private Branding $branding) {}

    /** Can this instance send mail at all? Otherwise "forgot password" is not offered. */
    public function available(): bool
    {
        return $this->settings->mail() !== null || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /**
     * Links in the mail point to APP_URL, not to whatever host the request named (App\Support\InstanceUrl).
     *
     * @throws MailNotSent
     */
    public function send(string $to, Mailable $mail): void
    {
        InstanceUrl::during(fn () => $this->deliver($to, $mail));
    }

    /** @throws MailNotSent */
    private function deliver(string $to, Mailable $mail): void
    {
        $settings = $this->settings->mail();
        try {
            if ($settings === null) {
                Mail::to($to)->send($mail);

                return;
            }
            // Only a host in a network the server may reach (App\Support\Network\OutboundAddress).
            OutboundAddress::checkHost($settings->host, OutboundAddress::privateNetworksAllowed());
            config(['mail.mailers.'.self::MAILER => [
                'transport' => 'smtp',
                'scheme' => $settings->security->scheme(),
                'host' => $settings->host,
                'port' => $settings->port,
                'username' => $settings->username !== '' ? $settings->username : null,
                'password' => $settings->password,
                'timeout' => self::TIMEOUT,
            ]]);
            // The access may have changed within this request (save, then test).
            $manager = Mail::getFacadeRoot();
            if ($manager instanceof MailManager) {
                $manager->purge(self::MAILER);
            }
            $mail->from($settings->fromAddress !== '' ? $settings->fromAddress : $settings->username, $settings->fromName !== '' ? $settings->fromName : $this->branding->name());
            Mail::mailer(self::MAILER)->to($to)->send($mail);
        } catch (TransportExceptionInterface $error) {
            throw new MailNotSent($error->getMessage(), $error);
        } catch (BlockedAddress $blocked) {
            throw new MailNotSent($blocked->getMessage(), $blocked);
        }
    }
}
