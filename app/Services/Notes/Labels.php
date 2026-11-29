<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Label;
use App\Models\Note;
use App\Models\Scopes\VisibleLabels;
use App\Services\Search\Search;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Labels across notes. Renaming and deleting touch the notes' labels but not
 * the notes themselves – only their search entries are refreshed.
 *
 * Both reach only the notes the account may change: a note in a folder it
 * only reads or does not see at all keeps its label – and with it the label.
 */
final readonly class Labels
{
    public function __construct(private Search $search) {}

    /** @return string|null the normalised name, null when nothing usable was given */
    public function create(string $name): ?string
    {
        $label = Label::normalize($name);
        if ($label === '') {
            return null;
        }
        Label::ensure($label);

        return $label;
    }

    /**
     * Renaming applies to all notes; renaming onto an existing label merges both.
     *
     * @return string|null the new name, null when nothing changed
     */
    public function rename(string $from, string $to): ?string
    {
        $target = Label::normalize($to);
        if ($target === '' || $target === $from) {
            return null;
        }
        DB::transaction(function () use ($from, $target): void {
            $notes = $this->writableNotes($from);
            // Carried only by notes others may change: there is nothing to rename, and no new label to leave behind.
            if ($notes->isEmpty() && DB::table('note_label')->where('label', $from)->exists()) {
                return;
            }
            Label::ensure($target);
            foreach ($notes as $note) {
                DB::table('note_label')->insertOrIgnore(['note_id' => $note->id, 'label' => $target]);
            }
            $this->detach($from, $notes);
        });

        return $target;
    }

    /** Deleting removes the label from its notes without touching them otherwise. */
    public function delete(string $name): void
    {
        DB::transaction(fn () => $this->detach($name, $this->writableNotes($name)));
    }

    /** @return Collection<int, Note> the notes with this label the account may change, trashed ones too */
    private function writableNotes(string $label): Collection
    {
        return Note::withTrashed()
            ->whereIn('id', DB::table('note_label')->where('label', $label)->select('note_id'))
            ->get()
            ->filter(fn (Note $note): bool => Gate::allows('update', $note))
            ->values();
    }

    /**
     * Takes the label off these notes; the label itself goes once no note
     * carries it any more.
     *
     * @param  Collection<int, Note>  $notes
     */
    private function detach(string $label, Collection $notes): void
    {
        DB::table('note_label')->where('label', $label)->whereIn('note_id', $notes->pluck('id'))->delete();
        if (! DB::table('note_label')->where('label', $label)->exists()) {
            Label::withoutGlobalScope(VisibleLabels::class)->whereKey($label)->delete();
        }
        foreach ($notes as $note) {
            $this->search->index($note);
        }
    }
}
