<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\BulkAction;
use App\Exceptions\AccessDenied;
use App\Models\Note;
use App\Services\Access\ChecksPolicies;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Several notes at once – from the list's selection mode. All of them or
 * none: a note among them the account may not change stops the whole batch
 * before anything happened.
 */
final readonly class NoteBatch
{
    use ChecksPolicies;

    public function __construct(private Notes $notes) {}

    /**
     * @param  list<string>  $ids
     * @param  string|null  $argument  target folder (move), label (label) or '1'/'0' (pin)
     * @return list<string> ids of notes that left the view
     *
     * @throws AccessDenied
     */
    public function apply(BulkAction $action, array $ids, ?string $argument = null): array
    {
        $notes = Note::withTrashed()->whereIn('id', $ids)->get();
        $this->assertMayChange($notes, $action, $argument);
        $removed = [];
        foreach ($notes as $note) {
            // Deleting for good only from the trash: a stale selection must not take a live note with it.
            if ($action === BulkAction::Destroy && ! $note->trashed()) {
                continue;
            }
            $this->applyTo($note, $action, $argument);
            if ($action->removesNotes()) {
                $removed[] = $note->id;
            }
        }

        return $removed;
    }

    /**
     * @param  Collection<int, Note>  $notes
     *
     * @throws AccessDenied
     */
    private function assertMayChange(Collection $notes, BulkAction $action, ?string $argument): void
    {
        if ($action === BulkAction::Move) {
            $this->authorize('create', [Note::class, $argument]);
        }
        $locked = $notes->filter(fn (Note $note): bool => Gate::denies('update', $note))->count();
        if ($locked > 0) {
            throw new AccessDenied($locked === 1
                ? __(':count der gewählten Notizen liegt in einem Ordner, den du nur lesen darfst – geändert wurde nichts.', ['count' => Format::number($locked)])
                : __(':count der gewählten Notizen liegen in einem Ordner, den du nur lesen darfst – geändert wurde nichts.', ['count' => Format::number($locked)]));
        }
        if ($action === BulkAction::Move) {
            foreach ($notes as $note) {
                $this->authorize('move', [$note, $argument]);
            }
        }
    }

    private function applyTo(Note $note, BulkAction $action, ?string $argument): void
    {
        if ($note->trashed() && $action !== BulkAction::Restore && $action !== BulkAction::Destroy) {
            return;
        }
        match ($action) {
            BulkAction::Move => $this->notes->move($note, $argument),
            BulkAction::Label => $argument !== null && $argument !== '' ? $this->notes->setTags($note, [...$note->tags(), $argument]) : null,
            BulkAction::Pin => $this->notes->setPinned($note, $argument === '1'),
            BulkAction::Trash => $this->notes->trash($note),
            BulkAction::Restore => $note->trashed() ? $this->notes->restore($note) : null,
            BulkAction::Destroy => $this->notes->deleteForever($note),
        };
    }
}
