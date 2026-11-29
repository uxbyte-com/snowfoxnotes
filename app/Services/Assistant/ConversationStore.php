<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use Illuminate\Support\Facades\Cache;

/**
 * Conversations per account, in the cache – a streamed answer can no longer
 * write into the session, because that has been saved by then.
 */
final readonly class ConversationStore
{
    private const TTL_DAYS = 2;

    public function load(int $userId): Conversation
    {
        $state = Cache::get($this->key($userId));

        return is_array($state) ? Conversation::fromArray($state) : new Conversation;
    }

    public function save(int $userId, Conversation $conversation): void
    {
        Cache::put($this->key($userId), $conversation->toArray(), now()->addDays(self::TTL_DAYS));
    }

    public function forget(int $userId): void
    {
        Cache::forget($this->key($userId));
    }

    private function key(int $userId): string
    {
        return 'assistant:'.$userId;
    }
}
