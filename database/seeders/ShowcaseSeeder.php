<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AiProvider;
use App\Enums\FileKind;
use App\Enums\OcrStatus;
use App\Enums\Role;
use App\Models\FilePage;
use App\Models\Folder;
use App\Models\Note;
use App\Models\User;
use App\Services\Accounts;
use App\Services\Files\Uploads;
use App\Services\Notes\Folders;
use App\Services\Notes\Mentions;
use App\Services\Notes\Notes;
use App\Services\Notes\PdfNotes;
use App\Services\Notes\Templates;
use App\Services\Notes\WelcomeContent;
use App\Services\Search\Search;
use App\Settings\InstanceSettings;
use App\Support\Text\NoteLinks;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * The demo collection behind the screenshots of the in-app manual
 * (scripts/help-screenshots.sh) – never meant for a real instance.
 *
 * Everything goes through the app's own services, so the data looks exactly
 * like typed in: versions, search index, mentions. Times are spread over the
 * past nine days; every account's password is "geheim1234".
 */
final class ShowcaseSeeder extends Seeder
{
    public const PASSWORD = 'geheim1234';

    private const ASSETS = __DIR__.'/showcase';

    /** Fixed before the first fake clock – every moment counts back from it. */
    private Carbon $realNow;

    public function __construct(
        private readonly Accounts $accounts,
        private readonly Notes $notes,
        private readonly Folders $folders,
        private readonly Uploads $uploads,
    ) {}

    public function run(): void
    {
        $this->realNow = Carbon::now();

        $this->at('-9 days 09:00');
        $dennis = $this->accounts->create('Dennis', self::PASSWORD, Role::Admin);
        $this->accounts->create('Lea', self::PASSWORD, Role::Reader);
        $uwe = $this->accounts->create('Uwe', self::PASSWORD, Role::User);
        Auth::setUser($dennis);

        $folders = $this->createFolders();
        $weekly = $this->createMeetingNote($folders['meetings']);
        $relaunch = $this->createProjectNotes($folders['projects'], $weekly, $uwe);
        $this->createPersonalNotes($folders['recipes'], $folders['ideas'], $folders['travel']);
        $this->createLeaseContract($folders['documents']);
        $this->createTemplate();
        $this->createTrash();
        $this->mention($relaunch, from: $uwe, to: $dennis);

        Carbon::setTestNow();
        $welcome = Note::where('title', 'Willkommen')->firstOrFail();
        $this->notes->setPinned($welcome, true);
        $this->touch($welcome, '-9 days 09:00');
        // The AI-Assistant counts as set up – its screens show the chat.
        app(InstanceSettings::class)->setSecret(AiProvider::Mistral, 'demo-key-for-screenshots');
        app(InstanceSettings::class)->setChatProvider(AiProvider::Mistral);
        // MCP on, so the manual can show how an AI app is connected.
        app(InstanceSettings::class)->setMcpEnabled(true);
        app(Search::class)->rebuild();
    }

    /** @return array<string, Folder> */
    private function createFolders(): array
    {
        // The first account gets the welcome note and "Persönlich" › "Ideen" with it.
        if (app(WelcomeContent::class)->isNeeded()) {
            app(WelcomeContent::class)->seed('Dennis');
        }
        $personal = Folder::where('name', 'Persönlich')->firstOrFail();
        $work = $this->folders->create(null, 'Arbeit');
        $travel = $this->folders->create(null, 'Reisen');
        $this->folders->setColor($travel, 'orange');
        $this->folders->setIcon($travel, 'sparkles');
        $documents = $this->folders->create(null, 'Dokumente');
        $this->folders->setColor($documents, 'purple');

        return [
            'ideas' => Folder::where('name', 'Ideen')->firstOrFail(),
            'projects' => $this->folders->create($work->id, 'Projekte'),
            'meetings' => $this->folders->create($work->id, 'Meetings'),
            'recipes' => $this->folders->create($personal->id, 'Rezepte'),
            'travel' => $travel,
            'documents' => $documents,
        ];
    }

    private function createMeetingNote(Folder $meetings): Note
    {
        $this->at('-6 days 10:15');

        $offer = $this->day(2);

        return $this->notes->create($meetings->id, 'Weekly 30.09.', <<<MD
            Kurze Runde mit Lea und Uwe.

            ## Stand

            - Release 2.4 läuft stabil
            - Hosting-Frage ist noch offen
            - Nächste Woche: Retro

            ## Aufgaben

            - [x] Protokoll verschicken
            - [ ] Angebot vom Hoster einholen >{$offer}
            MD, ['meeting']);
    }

    private function createProjectNotes(Folder $projects, Note $weekly, User $uwe): Note
    {
        $this->at('-5 days 14:30');
        $moodboard = $this->uploads->storeUpload(
            new UploadedFile(self::ASSETS.'/moodboard.png', 'Moodboard.png', 'image/png', null, true),
            FileKind::Image, 1200, 760,
        );
        $relaunch = $this->notes->create($projects->id, 'Relaunch Website', '', ['projekt', 'web']);
        $weeklyLink = NoteLinks::format($weekly->id, 'Weekly 30.09.');
        $text = <<<MD
            Ziel: eine ruhigere Startseite, die in fünf Sekunden sagt, was wir machen.

            ## Nächste Schritte

            - [x] Moodboard abstimmen
            - [x] Texte vom Team einsammeln
            - [ ] Startseite entwerfen
            - [ ] Bildsprache festlegen
            - [ ] Termin mit [@Uwe](person:{$uwe->id}) für die Technik

            ## Moodboard

            ![Moodboard](bild:{$moodboard->id})

            Besprochen im {$weeklyLink}
            MD;
        $launch = "\n\nDer Termin für den Launch steht: **1. November**.";
        // Three saves on different days – the version history has something to show.
        $this->notes->updateContent($relaunch, markdown: $text);
        $this->at('-3 days 16:00');
        $this->notes->updateContent($relaunch, markdown: $text.$launch);
        $this->at('-0 days 11:20');
        $this->notes->updateContent($relaunch, markdown: str_replace('- [ ] Startseite entwerfen', '- [x] Startseite entwerfen', $text).$launch);

        $this->at('-4 days 09:40');
        $this->notes->create($projects->id, 'Ablauf Bestellung', <<<'MD'
            So läuft eine Bestellung durch das System – Grundlage für die neue Statusseite.

            ```mermaid
            flowchart TD
                A[Bestellung eingegangen] --> B{Bezahlt?}
                B -- ja --> C[Versand vorbereiten]
                B -- nein --> D[Erinnerung senden]
                C --> E[Zugestellt]
            ```
            MD, ['projekt']);

        return $relaunch;
    }

    private function createPersonalNotes(Folder $recipes, Folder $ideas, Folder $travel): void
    {
        $this->at('-2 days 19:05');
        $this->notes->create($recipes->id, 'Tomatensuppe', <<<'MD'
            Für 4 Portionen · 35 Minuten

            ## Zutaten

            | Menge | Zutat |
            | --- | --- |
            | 1 kg | reife Tomaten |
            | 2 | Zwiebeln |
            | 1 Zehe | Knoblauch |
            | 500 ml | Gemüsebrühe |

            ## Zubereitung

            1. Zwiebeln und Knoblauch glasig dünsten.
            2. Tomaten dazu, 20 Minuten köcheln lassen.
            3. Mit Brühe auffüllen, pürieren, abschmecken.

            > Tipp: Ein Schuss Sahne und frisches Basilikum zum Schluss.
            MD, ['rezept']);

        $this->at('-5 days 20:15');
        $this->notes->create($ideas->id, 'Spanisch – Lektion 4', <<<'MD'
            Erst laut sagen, dann aufdecken.

            > [!spoiler]- Wo ist der Bahnhof?
            > **¿Dónde está la estación?**

            > [!spoiler]- Ich hätte gern einen Kaffee mit Milch.
            > Quisiera un café con leche.

            > [!spoiler]- Die Rechnung, bitte.
            > La cuenta, por favor.
            >
            > Locker unter Freunden: *¿Nos traes la cuenta?*
            MD, ['spanisch']);

        $this->at('-1 days 08:30');
        $this->notes->create(
            $ideas->id,
            'Ideen fürs Wochenende',
            "Flohmarkt am Main, Fahrradtour an den See, endlich das Regal aufbauen.\n\n- [ ] Fahrrad aufpumpen >".$this->day(1)."\n- [ ] Wetter checken >".$this->day(0),
            ['idee'],
        );

        $this->at('-7 days 18:00');
        $packing = $this->notes->create(
            $travel->id,
            'Lissabon – Packliste',
            "- [x] Reisepass\n- [x] Ladegerät\n- [ ] Sonnencreme\n- [ ] Bequeme Schuhe\n- [ ] Unterkunft ausdrucken >".$this->day(-1),
            ['reise'],
        );
        $this->notes->setPinned($packing, true);
        $this->at('-7 days 18:20');
        $plan = $this->notes->create($travel->id, 'Lissabon – Reiseplan', <<<'MD'
            | Tag | Plan |
            | --- | --- |
            | Freitag | Ankunft, Alfama zu Fuß |
            | Samstag | Belém, Pastéis de Nata |
            | Sonntag | Sintra mit dem Zug |
            MD, ['reise']);
        // The calendar shows the trip on the day it starts.
        $this->notes->setDate($plan, $this->day(9));
    }

    /** A three-page PDF with its text already recognised and two remarks on it. */
    private function createLeaseContract(Folder $documents): void
    {
        $this->at('-2 days 10:00');
        $name = 'Mietvertrag Musterstraße 12';
        $bytes = (string) file_get_contents(self::ASSETS.'/lease.pdf');
        $file = $this->uploads->begin(FileKind::Pdf, $name.'.pdf', 'application/pdf', strlen($bytes));
        $this->uploads->append($file, 0, $bytes);
        $pdf = $this->notes->createPdf($file->fresh() ?? $file, $documents->id, 3);
        $this->notes->updateContent($pdf, title: $name);

        $pages = [
            1 => "Mietvertrag über Wohnraum\nMusterstraße 12 · 60311 Frankfurt am Main\n§ 1 Vertragsparteien – Thomas Beispiel (Vermieter), Anna Muster (Mieterin)\n§ 2 Mietsache – drei Zimmer, Küche, Bad, Balkon, ca. 78 m²\n§ 3 Mietzeit – ab 1. November 2026, unbefristet",
            2 => "§ 4 Miete und Nebenkosten – Kaltmiete 980,00 €, Betriebskosten 190,00 €, Heizung 85,00 €, Gesamtmiete 1.255,00 €\n§ 5 Kaution – drei Kaltmieten (2.940,00 €), zahlbar in drei Raten",
            3 => "§ 6 Kündigung – drei Monate zum Monatsende, schriftlich\n§ 7 Schönheitsreparaturen\n§ 8 Haustiere – Kleintiere erlaubt",
        ];
        foreach ($pages as $page => $text) {
            FilePage::create(['file_id' => $file->id, 'page' => $page, 'text' => $text]);
        }
        $file->forceFill(['text_status' => OcrStatus::Done, 'text_pages' => count($pages)])->save();

        $pdfNotes = app(PdfNotes::class);
        $pdfNotes->remark($pdf->fresh() ?? $pdf, 'Kaution in drei Raten – mit der Bank klären', 2);
        $pdfNotes->remark($pdf->fresh() ?? $pdf, 'Kündigungsfrist notieren', 3);
    }

    private function createTemplate(): void
    {
        $this->at('-3 days 12:00');
        $draft = $this->notes->create(null, 'Meeting-Protokoll', "**Datum:** {{datum}}\n\n## Teilnehmende\n\n- \n\n## Beschlüsse\n\n- \n\n## Aufgaben\n\n- [ ] ");
        app(Templates::class)->createFrom($draft, 'Meeting-Protokoll');
        $this->notes->deleteForever($draft);
    }

    private function createTrash(): void
    {
        $this->at('-8 days 09:00');
        $old = $this->notes->create(null, 'Alte Einkaufsliste', "- Milch\n- Brot\n- Äpfel");
        $this->at('-2 days 09:00');
        $this->notes->trash($old);
    }

    /** Someone calls someone else into a note – it shows up in the inbox. */
    private function mention(Note $note, User $from, User $to): void
    {
        $this->at('-1 days 15:10');
        Auth::setUser($from);
        $this->notes->append($note->fresh() ?? $note, '[@'.$to->name.'](person:'.$to->id.') – kannst du dir die Startseite bis Freitag anschauen?');
        app(Mentions::class)->call($note->fresh() ?? $note, $from->id, $to->id);
        Auth::setUser($to);
    }

    /** A day counted from the real today – the calendar shows tasks and dates around it. */
    private function day(int $offset): string
    {
        return $this->realNow->copy()->addDays($offset)->format('Y-m-d');
    }

    /** Sets the clock to a moment like "-5 days 14:30": five days ago at half past two. */
    private function at(string $when): void
    {
        Carbon::setTestNow($this->moment($when));
    }

    private function touch(Note $note, string $when): void
    {
        $note->timestamps = false;
        $note->forceFill(['updated_at' => $this->moment($when)])->save();
    }

    private function moment(string $when): Carbon
    {
        // Carbon itself would read the time part of "-5 days 14:30" differently.
        if (preg_match('/^-(\d+) days (\d+):(\d+)$/', $when, $parts) !== 1) {
            throw new InvalidArgumentException("Not a showcase moment: {$when}");
        }

        return $this->realNow->copy()->subDays((int) $parts[1])->setTime((int) $parts[2], (int) $parts[3]);
    }
}
