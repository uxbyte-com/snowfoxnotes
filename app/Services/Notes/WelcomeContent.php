<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\Language;
use App\Models\Folder;
use App\Models\Note;
use App\Services\Search\Search;
use App\Support\Locale;
use App\Support\Palette;

/**
 * What an empty instance starts with: a folder, a subfolder and a pinned note
 * that explains the app – in the language the first account is set up in.
 */
final readonly class WelcomeContent
{
    public function __construct(private Search $search) {}

    public function isNeeded(): bool
    {
        return Note::withTrashed()->doesntExist() && Folder::withTrashed()->doesntExist();
    }

    public function seed(string $author): void
    {
        $content = self::content(Locale::current());
        $root = Folder::create(['name' => $content['folder'], 'color' => Palette::DEFAULT_COLOR, 'position' => 0]);
        Folder::create(['parent_id' => $root->id, 'name' => $content['subfolder'], 'color' => Palette::DEFAULT_COLOR, 'position' => 0]);
        $note = Note::forceCreate([
            'folder_id' => $root->id,
            'title' => $content['title'],
            'markdown' => $content['markdown'],
            'author' => $author,
            'edited_by' => $author,
            'pinned' => true,
        ]);
        $note->syncTags([$content['label']]);
        // Syncing labels saves no note attribute – index again so the label is searchable.
        $this->search->index($note);
    }

    /**
     * A whole text per language rather than sentences in the dictionary – like the help chapters.
     *
     * @return array{folder:string, subfolder:string, title:string, label:string, markdown:string}
     */
    private static function content(Language $language): array
    {
        return match ($language) {
            Language::German => [
                'folder' => 'Persönlich',
                'subfolder' => 'Ideen',
                'title' => 'Willkommen',
                'label' => 'willkommen',
                'markdown' => <<<'MD'
                    Diese App speichert alles **auf deinem eigenen Server** – alle Konten dieser Instanz sehen denselben Bestand.

                    ## Struktur

                    - **Ordner** ganz links, beliebig tief verschachtelbar
                    - Notizen können angeheftet und mit **Labels** versehen werden
                    - Gelöschtes landet zuerst im Papierkorb

                    ## Formatieren

                    Der Editor funktioniert wie ein normales Textprogramm – ~~durchgestrichen~~, ==hervorgehoben== oder als Liste:

                    - [x] Ordner anlegen
                    - [ ] Erste eigene Notiz schreiben

                    > Tipp: Über das Menü einer Notiz oder eines Ordners lässt sich beides **offline verfügbar** machen.
                    MD,
            ],
            Language::English => [
                'folder' => 'Personal',
                'subfolder' => 'Ideas',
                'title' => 'Welcome',
                'label' => 'welcome',
                'markdown' => <<<'MD'
                    This app keeps everything **on your own server** – every account on this instance sees the same notes.

                    ## Structure

                    - **Folders** on the far left, nested as deep as you like
                    - Notes can be pinned and given **labels**
                    - Anything you delete goes to the trash first

                    ## Formatting

                    The editor works like a regular word processor – ~~strikethrough~~, ==highlighted== or as a list:

                    - [x] Create a folder
                    - [ ] Write your first note

                    > Tip: From the menu of a note or a folder you can make either **available offline**.
                    MD,
            ],
        };
    }
}
