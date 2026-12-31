<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\EditorDialog;
use App\Enums\Role;
use App\Enums\SelectionKind;
use App\Exceptions\AiRequestFailed;
use App\Livewire\Authorization\Allow;
use App\Livewire\Concerns\AssistsWithNote;
use App\Livewire\Concerns\ManagesNoteVersions;
use App\Livewire\Concerns\ManagesPdfNotes;
use App\Livewire\Concerns\ReportsAccessDenied;
use App\Models\Label;
use App\Models\Note;
use App\Models\User;
use App\Services\Access\FolderAccess;
use App\Services\Files\MediaLibrary;
use App\Services\Notes\Keywords;
use App\Services\Notes\LinkTargets;
use App\Services\Notes\Mentions;
use App\Services\Notes\Notes;
use App\Services\Notes\PdfNotes;
use App\Services\Notes\Templates;
use App\Services\Notes\Versions;
use App\Services\Ocr\OcrQueue;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Column 3: title, metadata, labels, keywords and the editor.
 *
 * Typing happens in the browser (TipTap), saving here. The editor sits behind
 * `wire:ignore` and is only rebuilt when the note or its content changes from
 * outside – `$stamp` counts that up. What the editor wrote itself triggers no
 * rebuild, otherwise the cursor would jump to the start on every save.
 *
 * Version history, the PDF panel and the assistant's suggestions live in
 * the concerns used below.
 */
final class NoteEditor extends Component
{
    use AssistsWithNote;
    use ManagesNoteVersions;
    use ManagesPdfNotes;
    use ReportsAccessDenied;

    #[Reactive]
    #[Allow(Role::Reader)]
    public string $note = '';

    /** Counts changes from outside: restored version, assistant, another device. */
    public int $stamp = 0;

    public string $title = '';

    /** Which note `$title` belongs to. */
    public string $loaded = '';

    /** The open dialog (an EditorDialog value) or null – a string, as the browser sees it. */
    public ?string $dialog = null;

    public function rendering(): void
    {
        if ($this->loaded !== $this->note) {
            $this->loaded = $this->note;
            $this->title = $this->current()->title ?? '';
            $this->dialog = null;
        }
    }

    public function updatedTitle(Notes $notes): void
    {
        $note = $this->editable();
        if ($note !== null) {
            $before = $note->revision;
            $notes->updateContent($note, title: $this->title);
            $this->announceRevision($note, $before);
            $this->dispatch(Events::NOTE_SAVED, id: $note->id);
        }
    }

    /**
     * The editor names the note it wrote in: its last save can arrive after
     * the column has already switched to another note – without the id that
     * text would land in the new one.
     *
     * @return array{revision:int, conflict:bool}
     */
    #[Renderless]
    public function saveContent(Notes $notes, string $markdown, int $base = 0, ?string $id = null): array
    {
        $note = $id === null || $id === $this->note ? $this->editable() : Note::find($id);
        if ($note === null) {
            return ['revision' => 0, 'conflict' => false];
        }
        $result = $notes->saveFromEditor($note, $markdown, $base);
        $this->dispatch(Events::NOTE_SAVED, id: $note->id);

        return $result->toArray();
    }

    /** Was the note changed elsewhere? The browser asks regularly and reloads when it has nothing unsaved. */
    #[Renderless]
    #[Allow(Role::Reader)]
    public function remoteRevision(): int
    {
        return $this->current()->revision ?? 0;
    }

    /** Reloads – after a change on another device. */
    #[Allow(Role::Reader)]
    public function reload(): void
    {
        $this->stamp++;
        $this->title = $this->current()->title ?? '';
    }

    public function addTag(Notes $notes, string $tag): void
    {
        $tag = Label::normalize($tag);
        $note = $this->editable();
        if ($note === null || $tag === '' || in_array($tag, $note->tags(), true)) {
            return;
        }
        $before = $note->revision;
        $notes->setTags($note, [...$note->tags(), $tag]);
        $this->announceRevision($note, $before);
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function removeTag(Notes $notes, string $tag): void
    {
        $this->withEditable(function (Note $note) use ($notes, $tag): void {
            $before = $note->revision;
            $notes->setTags($note, array_values(array_diff($note->tags(), [$tag])));
            $this->announceRevision($note, $before);
        });
    }

    /**
     * The editor asks after a pause in typing: the AI picks the note's keywords
     * anew if its text changed. Nothing is sent for an unchanged note.
     */
    public function refreshKeywords(Keywords $keywords, ?string $id = null): void
    {
        $note = $id === null || $id === $this->note ? $this->editable() : null;
        if ($note === null || Gate::denies('keywords') || Gate::denies('update', $note)) {
            $this->skipRender();

            return;
        }
        try {
            $changed = $keywords->refresh($note, (string) Auth::id());
        } catch (AiRequestFailed $failure) {
            // Keywords are a side matter – writing goes on, the log tells why they are missing.
            Log::warning('Keywords: '.$failure->getMessage());
            $changed = false;
        }
        if (! $changed) {
            $this->skipRender();
        }
    }

    /** The X at a keyword: it goes and does not come back for this note. */
    public function removeKeyword(Keywords $keywords, string $keyword): void
    {
        $note = $this->editable();
        if ($note === null || Gate::denies('update', $note) || ! $keywords->dismiss($note, $keyword)) {
            $this->skipRender();
        }
    }

    /** A keyword was clicked: the list searches all notes for it. */
    #[Allow(Role::Reader)]
    public function searchKeyword(string $keyword): void
    {
        $this->dispatch(Events::SEARCH_NOTES, query: $keyword);
        $this->skipRender();
    }

    /** The day the note belongs to (calendar) – empty takes it away. */
    public function setDate(Notes $notes, string $date = ''): void
    {
        $this->withEditable(function (Note $note) use ($notes, $date): void {
            $before = $note->revision;
            $notes->setDate($note, $date);
            $this->announceRevision($note, $before);
        });
    }

    /** The calendar ticked a task of the open note – its text has to come again. */
    #[On(Events::NOTE_CHANGED)]
    #[Allow(Role::Reader)]
    public function changedElsewhere(string $id): void
    {
        if ($id === $this->note) {
            $this->reload();
        }
    }

    public function togglePin(Notes $notes): void
    {
        $this->withEditable(fn (Note $note) => $notes->togglePinned($note));
    }

    public function move(Notes $notes, ?string $folderId): void
    {
        $this->withEditable(fn (Note $note) => $notes->move($note, $folderId));
    }

    public function trash(Notes $notes): void
    {
        $this->withEditable(function (Note $note) use ($notes): void {
            $notes->trash($note);
            $this->dispatch(Events::TREE_CHANGED);
            $this->dispatch(Events::NOTE_REMOVED, id: $note->id);
        }, refreshTree: false);
    }

    public function restore(Notes $notes): void
    {
        $note = $this->current();
        if ($note?->trashed()) {
            $notes->restore($note);
            $this->stamp++;
            $this->dispatch(Events::TREE_CHANGED);
        }
    }

    public function destroy(Notes $notes): void
    {
        $note = $this->current();
        // Only from the trash – as the editor offers it.
        if ($note !== null && $note->trashed()) {
            $notes->deleteForever($note);
            $this->dispatch(Events::TREE_CHANGED);
            $this->dispatch(Events::NOTE_REMOVED, id: $note->id);
        }
    }

    public function duplicate(Notes $notes): void
    {
        $this->withEditable(function (Note $note) use ($notes): void {
            $copy = $notes->duplicate($note);
            $this->dispatch(Events::TREE_CHANGED);
            $this->dispatch(Events::OPEN_NOTE, id: $copy->id);
        }, refreshTree: false);
    }

    /** 'exists' while a template of that name would be replaced without `replace` – the browser asks first. */
    public function saveAsTemplate(Templates $templates, string $name, bool $replace = false): string
    {
        if (! $replace && $templates->named($name) !== null) {
            return 'exists';
        }
        $this->withEditable(fn (Note $note) => $templates->createFrom($note, $name));

        return 'saved';
    }

    /** The note was the content of a template being edited: back into the template, the note goes. */
    public function applyTemplateDraft(Templates $templates): void
    {
        $this->settleTemplateDraft($templates, apply: true);
    }

    public function discardTemplateDraft(Templates $templates): void
    {
        $this->settleTemplateDraft($templates, apply: false);
    }

    private function settleTemplateDraft(Templates $templates, bool $apply): void
    {
        $this->withEditable(function (Note $note) use ($templates, $apply): void {
            $template = $templates->draftOf($note);
            if ($template === null) {
                return;
            }
            $apply ? $templates->applyDraft($template) : $templates->discardDraft($template);
            $this->dispatch(Events::NOTE_REMOVED, id: $note->id);
            $this->redirect(route('home', ['ansicht' => SelectionKind::Templates->value]));
        }, refreshTree: false);
    }

    /** @return list<array{id:string, title:string, path:string}> notes for the link dialog */
    #[Renderless]
    #[Allow(Role::Reader)]
    public function linkTargets(LinkTargets $targets, string $query = ''): array
    {
        return $targets->find($query, $this->note);
    }

    /** Calls someone into this note (see Mentions::call). */
    #[Renderless]
    public function mention(Mentions $mentions, int $userId): bool
    {
        $note = $this->current();
        if ($note === null || ! $mentions->call($note, (int) Auth::id(), $userId)) {
            return false;
        }
        $this->dispatch(Events::INBOX_CHANGED);

        return true;
    }

    /** The person is no longer called into this note (see Mentions::withdraw). */
    #[Renderless]
    public function withdrawMention(Mentions $mentions, int $userId): void
    {
        $note = $this->current();
        if ($note !== null) {
            $mentions->withdraw($note, (int) Auth::id(), $userId);
            $this->dispatch(Events::INBOX_CHANGED);
        }
    }

    public function render(Notes $notes, PdfNotes $pdfNotes, MediaLibrary $media, FolderAccess $access, OcrQueue $ocr, Versions $versions, Templates $templates): View
    {
        $note = $this->current();
        if ($note === null) {
            return view('livewire.note-editor', ['model' => null]);
        }
        $refreshed = $notes->refreshLinks($note->markdown);
        $trashed = $note->trashed();
        // The role – and the folder: one shared only for reading keeps its notes locked (App\Services\Access).
        $canWrite = $access->canWrite($note->folder_id);

        return view('livewire.note-editor', [
            'model' => $note,
            'trashed' => $trashed,
            // Readers see a note like one in the trash: reading yes, changing no.
            'locked' => $trashed || ! $canWrite,
            'menuInfo' => [
                'id' => $note->id,
                'pinned' => $note->pinned,
                'deleted' => $trashed,
                'folderId' => $note->folder_id,
                'title' => $note->displayTitle(),
                'pdf' => $note->isPdf(),
                'writable' => $canWrite,
            ],
            'path' => $note->folder !== null ? $note->folder->path() : [],
            'payload' => [
                'id' => $note->id,
                'markdown' => $refreshed['markdown'],
                'missing' => $refreshed['missing'],
                'files' => $media->embeddedIn($note->markdown),
                'revision' => $note->revision,
                'editable' => ! $trashed && $canWrite,
                'keywords' => ! $trashed && $canWrite && Gate::allows('keywords'),
            ],
            'pdfNotes' => $note->isPdf() && ! $note->trashed() ? $pdfNotes->related($note) : collect(),
            'pdfFile' => $note->isPdf() ? $note->pdf : null,
            // The PDF panel says what its text waits for.
            'ocrWaiting' => $note->pdf !== null ? $ocr->waitingFor($note->pdf) : null,
            'backlinks' => $trashed ? collect() : Note::query()->linkingTo($note->id)->orderByDesc('updated_at')->get(),
            // Oneself first – naming oneself puts the note into one's own inbox, as a reminder.
            'people' => User::orderByRaw('id = ? desc', [Auth::id()])->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'self' => $user->id === Auth::id()]),
            'keywords' => $note->keywords(),
            'labelSuggestions' => Label::whereNotIn('name', $note->tags())->orderBy('name')->pluck('name'),
            'versions' => $this->dialog === EditorDialog::Versions->value ? $note->versions()->get() : collect(),
            'maxVersions' => $versions->maxPerNote(),
            'templateDraft' => $templates->draftOf($note),
        ]);
    }

    private function current(): ?Note
    {
        return $this->note === '' ? null : Note::withTrashed()->with('labels')->find($this->note);
    }

    private function editable(): ?Note
    {
        $note = $this->current();

        return $note !== null && ! $note->trashed() ? $note : null;
    }

    /** @param  callable(Note): mixed  $change */
    private function withEditable(callable $change, bool $refreshTree = true): void
    {
        $note = $this->editable();
        if ($note !== null) {
            $change($note);
            if ($refreshTree) {
                $this->dispatch(Events::TREE_CHANGED);
            }
        }
    }

    /** The editor in the browser writes on a revision – it learns when title or labels moved it. */
    private function announceRevision(Note $note, int $before): void
    {
        if ($note->revision !== $before) {
            $this->dispatch(Events::NOTE_REVISION, id: $note->id, previous: $before, revision: $note->revision);
        }
    }
}
