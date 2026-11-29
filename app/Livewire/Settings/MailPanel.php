<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\MailSecurity;
use App\Enums\Role;
use App\Exceptions\MailNotSent;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Mail\TestMail;
use App\Models\User;
use App\Services\Mail\InstanceMailer;
use App\Settings\InstanceSettings;
use App\Support\InstanceUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Settings → E-Mail-Versand: the SMTP access mail goes out over – links for
 * a new password, confirming addresses. The password is stored encrypted and
 * never shown again; an empty field keeps it. Admins only.
 */
#[RequiresRole(Role::Admin)]
final class MailPanel extends Component
{
    use ReportsOutcome;

    public string $host = '';

    public int $port = 587;

    public string $security = 'starttls';

    public string $username = '';

    public string $password = '';

    public string $fromAddress = '';

    public string $fromName = '';

    public string $testTo = '';

    public function mount(InstanceSettings $settings): void
    {
        $mail = $settings->mail();
        if ($mail !== null) {
            $this->host = $mail->host;
            $this->port = $mail->port;
            $this->security = $mail->security->value;
            $this->username = $mail->username;
            $this->fromAddress = $mail->fromAddress;
            $this->fromName = $mail->fromName;
        }
        $this->testTo = $this->user()->email ?? '';
    }

    /** Choosing the kind of encryption suggests its usual port. */
    public function updatedSecurity(): void
    {
        $this->port = (MailSecurity::tryFrom($this->security) ?? MailSecurity::StartTls)->defaultPort();
    }

    public function save(InstanceSettings $settings): void
    {
        $this->clearOutcome();
        $this->fromAddress = trim($this->fromAddress);
        $this->username = trim($this->username);
        // Without an address of its own the user name sends, so that one has to be an address then.
        $sender = $this->fromAddress !== '' ? 'fromAddress' : 'username';
        $this->validate([
            'security' => ['required', Rule::enum(MailSecurity::class)],
            'host' => ['required', 'string'],
            'port' => ['required', 'integer', 'between:1,65535'],
            $sender => ['required', 'email:filter'],
        ], [
            'security' => __('Wähle, wie die Verbindung verschlüsselt wird.'),
            'host' => __('Gib den SMTP-Server an, etwa smtp.example.org.'),
            'port' => __('Der Port liegt zwischen 1 und 65535.'),
            $sender => __('Als Absender braucht es eine E-Mail-Adresse – als eigenes Feld oder als Benutzername.'),
        ]);
        $settings->setMail($this->host, $this->port, MailSecurity::from($this->security), $this->username, $this->password === '' ? null : $this->password, $this->fromAddress, $this->fromName);
        $this->password = '';
        $this->succeed(__('Gespeichert. Schick dir zur Probe eine Testmail.'));
    }

    public function sendTest(InstanceMailer $mailer): void
    {
        $this->clearOutcome();
        $to = $this->testTo = trim($this->testTo);
        $this->validate(['testTo' => ['required', 'email:filter']], ['testTo' => __('Gib die Adresse an, an die die Testmail gehen soll.')]);
        if (! $mailer->available()) {
            $this->fail(__('Speichere zuerst die Zugangsdaten.'));

            return;
        }
        try {
            $mailer->send($to, new TestMail);
        } catch (MailNotSent $error) {
            $this->fail($error->getMessage());

            return;
        }
        $this->succeed(__('Testmail an :address verschickt. Schau auch im Spam-Ordner nach.', ['address' => $to]));
    }

    public function forget(InstanceSettings $settings): void
    {
        $settings->forgetMail();
        $this->reset('host', 'port', 'security', 'username', 'password', 'fromAddress', 'fromName');
        $this->succeed(__('Zugangsdaten entfernt. „Passwort vergessen“ ist damit aus.'));
    }

    public function render(InstanceSettings $settings): View
    {
        $mail = $settings->mail();

        return view('livewire.settings.mail', [
            'configured' => $mail !== null,
            'hasPassword' => $mail?->password !== null,
            'securities' => MailSecurity::cases(),
            // A real mailer in the .env counts as well – then the page only says so.
            'fromEnv' => $mail === null && ! in_array(config('mail.default'), ['log', 'array'], true),
            // Without APP_URL, links in mails take their address from the request (App\Support\InstanceUrl).
            'suggestedUrl' => InstanceUrl::configured() === null ? request()->getSchemeAndHttpHost().request()->getBaseUrl() : null,
        ]);
    }

    /** What keeps the entered server from being saved – null when nothing does. */
    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
