<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;
use App\Settings\InstanceSettings;

/**
 * The sections of the settings page, in display order (`?bereich=` in the address).
 *
 * Two groups: what belongs to this account and device, and what applies to the
 * whole instance.
 */
enum SettingsCategory: string
{
    case Account = 'account';
    case Appearance = 'appearance';
    case Reading = 'reading';
    case Accessibility = 'accessibility';
    case Workflow = 'workflow';
    case Device = 'device';
    case Connections = 'connections';
    case Branding = 'branding';
    case Members = 'members';
    case Invites = 'invites';
    case Mail = 'mail';
    case Mcp = 'mcp';
    case TextRecognition = 'ocr';
    case Assistant = 'ai';
    case Data = 'data';
    case Backup = 'backup';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Account => __('Konto'),
            self::Appearance => __('Darstellung'),
            self::Reading => __('Lesen'),
            self::Accessibility => __('Bedienungshilfen'),
            self::Workflow => __('Notizen und Start'),
            self::Device => __('Dieses Gerät'),
            self::Connections => __('Verbindungen'),
            self::Branding => __('Auftritt'),
            self::Members => __('Mitglieder'),
            self::Invites => __('Einladungen'),
            self::Mail => __('E-Mail-Versand'),
            self::Mcp => __('MCP-Server'),
            self::TextRecognition => __('Texterkennung'),
            self::Assistant => __('AI-Assistant'),
            self::Data => __('Daten'),
            self::Backup => __('Sichern und Einlesen'),
            self::System => __('System'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Account => 'person',
            self::Appearance => 'appearance',
            self::Reading => 'text',
            self::Accessibility => 'accessibility',
            self::Workflow => 'notes',
            self::Device => 'device',
            self::Connections => 'link',
            self::Branding => 'image',
            self::Members => 'people',
            self::Invites => 'key',
            self::Mail => 'envelope',
            self::Mcp => 'plug',
            self::TextRecognition => 'pdf',
            self::Assistant => 'sparkles',
            self::Data => 'database',
            self::Backup => 'download',
            self::System => 'gear',
        };
    }

    /** The short line under the name in the list. */
    /** @param  bool  $newVersion  a newer version is out (App\Services\Update\UpdateCheck) – shown on System */
    public function hint(User $user, bool $newVersion = false): string
    {
        return match ($this) {
            self::Account => __('Name, E-Mail, Passwort'),
            self::Appearance => __('Hell oder dunkel, Akzentfarbe'),
            self::Reading => __('Schrift, Größe, Zeilen'),
            self::Accessibility => __('Kontrast, Bewegung, Links'),
            self::Workflow => __('Startansicht, Liste, Rechtschreibung'),
            self::Device => __('Offline, Rundgang, Tastenkürzel'),
            self::Connections => __('Deine KI per MCP'),
            self::Branding => __('Name, Logo, Farbe, CSS'),
            self::Members => __('Konten und Rollen'),
            self::Invites => __('Zugangscode, neue Konten'),
            self::Mail => __('SMTP, Testmail'),
            self::Mcp => __('KI-Apps zulassen, Verbindungen'),
            self::TextRecognition => __('PDFs durchsuchbar machen'),
            self::Assistant => $user->isAdmin() ? __('Dienst, Modell, Diktat') : __('AI-Assistant am Handy'),
            self::Data => __('Bestand, Papierkorb, Versionen'),
            self::Backup => __('ZIP-Sicherung, Markdown'),
            self::System => $newVersion ? __('Neue Fassung erschienen') : __('Fassung, Updates, Zeitsteuerung'),
        };
    }

    /** One sentence under the title of the open section: what it is about. */
    public function description(User $user): string
    {
        return match ($this) {
            self::Account => __('Wie du dich anmeldest und unter welchem Namen du in Notizen stehst.'),
            self::Appearance => __('Farben der App gelten für dein Konto auf allen Geräten, der Name unter dem Symbol nur auf diesem.'),
            self::Reading => __('Wie der Text deiner Notizen aussieht. Gilt für dein Konto auf allen Geräten – die Schriftgröße nur auf diesem.'),
            self::Accessibility => __('Kräftigere Kontraste, weniger Bewegung, deutlichere Links. Gilt für dein Konto auf allen Geräten.'),
            self::Workflow => __('Wo Snowfox startet, wohin neue Notizen gehen und wie Liste und Editor arbeiten. Gilt für dein Konto auf allen Geräten.'),
            self::Device => __('Was dieses Gerät für unterwegs bereithält – und Hilfen für den Einstieg.'),
            self::Connections => __('Verbinde deine KI – etwa Claude oder ChatGPT – mit deinen Notizen. Sie arbeitet dann mit den Rechten deines Kontos.'),
            self::Branding => __('Wie diese Instanz heißt und aussieht – für alle, die mit ihr arbeiten. Ohne Angaben: Snowfox Notes.'),
            self::Members => __('Wer diese Instanz nutzt und mit welchen Rechten.'),
            self::Invites => __('Wie neue Personen selbst zu einem Konto kommen.'),
            self::Mail => __('Über welchen Server Snowfox Mails verschickt – etwa Links für ein neues Passwort.'),
            self::Mcp => __('Ob KI-Apps sich über MCP mit dieser Instanz verbinden dürfen – und mit welchen Schlüsseln.'),
            self::TextRecognition => __('Liest den Text in PDFs, damit die Suche ihn findet – auch aus Scans, wenn du das möchtest.'),
            self::Assistant => $user->isAdmin()
                ? __('Wer im AI-Assistant antwortet und das Diktat schreibt: OpenAI, Mistral oder ein eigener Server. Aus, bis du einen wählst.')
                : __('Wie der AI-Assistant auf diesem Gerät erscheint.'),
            self::Data => __('Was auf dem Server liegt und wie lange Gelöschtes aufgehoben wird.'),
            self::Backup => __('Den ganzen Bestand sichern oder Notizen von außen hereinholen.'),
            self::System => __('Welche Fassung läuft, Updates einspielen – und was zu festen Zeiten geschieht.'),
        };
    }

    /** Personal sections affect only this account or device; the others the whole instance. */
    public function isPersonal(): bool
    {
        return match ($this) {
            self::Account, self::Appearance, self::Reading, self::Accessibility, self::Workflow, self::Device, self::Connections => true,
            default => false,
        };
    }

    public function isVisibleTo(User $user): bool
    {
        return match ($this) {
            self::Branding, self::Members, self::Invites, self::Mail, self::Mcp, self::TextRecognition, self::System => $user->isAdmin(),
            // Admins see it always – to find out it exists; everyone else once MCP is on.
            self::Connections => $user->isAdmin() || app(InstanceSettings::class)->mcpEnabled(),
            // Services and keys are for admins; how the AI-Assistant comes in on the phone is for everyone who may use it.
            self::Assistant => $user->isAdmin() || $user->can('ai'),
            self::Backup => $user->canWrite(),
            default => true,
        };
    }

    /** @return list<self> the sections this account sees */
    public static function visibleTo(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $category): bool => $category->isVisibleTo($user)));
    }

    /**
     * The visible sections in their groups, for the list.
     *
     * @return array<string, list<self>> group title => sections
     */
    public static function groupedFor(User $user): array
    {
        $groups = [];
        foreach (self::visibleTo($user) as $category) {
            $groups[$category->isPersonal() ? __('Persönlich') : __('Diese Instanz')][] = $category;
        }

        return $groups;
    }

    /** Unknown or forbidden sections lead to the account. */
    public static function resolve(string $value, User $user): self
    {
        $category = self::tryFrom($value);

        return $category !== null && $category->isVisibleTo($user) ? $category : self::Account;
    }
}
