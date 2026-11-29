<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\AssistMode;
use App\Enums\Role;
use App\Exceptions\AiRequestFailed;
use App\Livewire\Authorization\Allow;
use App\Livewire\Authorization\RequiresAi;
use App\Livewire\Events;
use App\Services\Notes\NoteAssistant;
use App\Services\Notes\Notes;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Throwable;

/**
 * The assistant at work on the open note: suggestions from the note menu
 * (title, summary, labels) and reloading after the chat changed the note.
 * Part of NoteEditor – uses its `$note`, `$title`, `$stamp`, `editable()` and `reload()`.
 */
trait AssistsWithNote
{
    /**
     * The assistant's suggestion for this note: title, summary or labels.
     * Applied only with `applyAssist`.
     *
     * @return array{ok:bool, text?:string, labels?:list<string>, error?:string}
     */
    #[Renderless]
    #[RequiresAi]
    public function assistSuggest(NoteAssistant $assistant, string $mode): array
    {
        $note = $this->editable();
        $assistMode = AssistMode::tryFrom($mode);
        if ($note === null || $assistMode === null) {
            return ['ok' => false, 'error' => __('Diese Notiz lässt sich gerade nicht bearbeiten.')];
        }
        try {
            $suggestion = $assistant->suggest($note, $assistMode);
        } catch (AiRequestFailed $failure) {
            return ['ok' => false, 'error' => $failure->getMessage()];
        } catch (Throwable $error) {
            // Anything else (a broken connection mid-answer) is shown in the dialog as well – and logged.
            report($error);

            return ['ok' => false, 'error' => $error->getMessage()];
        }

        return is_array($suggestion) ? ['ok' => true, 'labels' => $suggestion] : ['ok' => true, 'text' => $suggestion];
    }

    /** @param  string|list<string>  $value */
    #[RequiresAi]
    public function applyAssist(NoteAssistant $assistant, string $mode, string|array $value): void
    {
        $note = $this->editable();
        $assistMode = AssistMode::tryFrom($mode);
        if ($note === null || $assistMode === null) {
            return;
        }
        if ($assistant->apply($note, $assistMode, $value)) {
            match ($assistMode) {
                AssistMode::Title => $this->title = $note->title,
                AssistMode::Summary => $this->stamp++,
                AssistMode::Labels => $this->dispatch(Events::TREE_CHANGED),
            };
        }
        $this->dispatch(Events::NOTE_SAVED, id: $note->id);
    }

    /** The editor took over text from the AI-Assistant – a rewritten passage or a diagram. */
    #[Renderless]
    #[RequiresAi]
    public function markAiText(Notes $notes): void
    {
        $note = $this->editable();
        if ($note !== null) {
            $notes->markAiText($note);
        }
    }

    #[On(Events::ASSISTANT_CHANGED_NOTE)]
    #[Allow(Role::Reader)]
    public function assistantChanged(string $id): void
    {
        if ($id === $this->note) {
            $this->reload();
        }
    }
}
