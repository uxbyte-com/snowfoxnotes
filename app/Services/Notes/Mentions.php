<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Mention;
use App\Models\Note;
use App\Models\User;
use App\Services\Access\FolderAccess;
use App\Support\Text\Markdown;
use Illuminate\Database\Eloquent\Collection;

/** Calling someone into a note with `@`, and each account's inbox. */
final readonly class Mentions
{
    private const INBOX_LIMIT = 100;

    /**
     * Calls someone into the note – right when chosen, not only on saving.
     * Whoever names the same person twice is not in the inbox twice; a seen
     * entry becomes new again. Naming oneself is a reminder in one's own inbox.
     *
     * @return bool false when there is nobody to call
     */
    public function call(Note $note, int $fromUserId, int $toUserId): bool
    {
        $to = User::find($toUserId);
        // Calling someone into a note they may not see would hand them its title and first lines.
        if ($to === null || app(FolderAccess::class)->for($to)?->canSee($note->folder_id) === false) {
            return false;
        }
        $mention = Mention::firstOrNew([
            'note_id' => $note->id,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
        ]);
        $mention->forceFill([
            'title' => mb_substr($note->displayTitle(), 0, 200),
            'excerpt' => mb_substr(Markdown::plainText(Markdown::covered($note->markdown), 200), 0, 400),
            'seen_at' => null,
            'updated_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Takes a call back – the mention went from the text, or became someone
     * else. Only the caller's own: what others called stays.
     */
    public function withdraw(Note $note, int $fromUserId, int $toUserId): void
    {
        Mention::where('note_id', $note->id)->where('from_user_id', $fromUserId)->where('to_user_id', $toUserId)->delete();
    }

    /** @return Collection<int, Mention> newest first */
    public function inbox(int $userId): Collection
    {
        // Only notes the account still sees – a folder may have been made private since.
        return Mention::with('from')->whereHas('note')->where('to_user_id', $userId)->latest('updated_at')->limit(self::INBOX_LIMIT)->get();
    }

    public function unseenCount(int $userId): int
    {
        return Mention::whereHas('note')->where('to_user_id', $userId)->whereNull('seen_at')->count();
    }

    /**
     * Opening an entry marks it as seen.
     *
     * @return Mention|null null when it is not this account's
     */
    public function open(int $userId, string $id): ?Mention
    {
        $mention = Mention::where('to_user_id', $userId)->find($id);
        $mention?->update(['seen_at' => $mention->seen_at ?? now()]);

        return $mention;
    }

    public function markSeen(int $userId, string $id, bool $seen): void
    {
        Mention::where('to_user_id', $userId)->whereKey($id)->update(['seen_at' => $seen ? now() : null]);
    }

    public function markAllSeen(int $userId): void
    {
        Mention::where('to_user_id', $userId)->whereNull('seen_at')->update(['seen_at' => now()]);
    }

    public function remove(int $userId, string $id): void
    {
        Mention::where('to_user_id', $userId)->whereKey($id)->delete();
    }
}
