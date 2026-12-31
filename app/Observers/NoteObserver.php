<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Note;
use App\Services\Search\Search;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what hangs off a note in step with it: the search index on every
 * change, and keywords, versions, annotations, mentions and the PDF file once the note
 * is gone for good.
 */
final readonly class NoteObserver
{
    public function __construct(private Search $search) {}

    public function saved(Note $note): void
    {
        $this->search->index($note);
    }

    public function deleted(Note $note): void
    {
        $this->search->index($note);
    }

    public function restored(Note $note): void
    {
        $this->search->index($note);
    }

    public function forceDeleted(Note $note): void
    {
        $this->search->forget($note->id);
        $note->labels()->detach();
        DB::table('note_keywords')->where('note_id', $note->id)->delete();
        $note->versions()->delete();
        $note->annotations()->delete();
        $note->mentions()->delete();
        $note->pdf?->purge();
    }
}
