<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Mention;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Notes\Mentions;
use App\Support\Format;
use Illuminate\Support\Facades\Auth;

/**
 * Where the account was called in with `@` – read only: it marks nothing as
 * seen, and calling someone in stays with the human, who knows whom they mean.
 */
final readonly class ListInbox implements Tool
{
    private const SHOWN = 30;

    public function __construct(private Mentions $mentions) {}

    public function name(): string
    {
        return 'listInbox';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return [
            'description' => __('Listet den Posteingang dieses Kontos: Notizen, in denen es jemand mit @ erwähnt hat, neueste zuerst, noch nicht gesehene mit [neu]. readNote liest eine davon ganz.'),
            'parameters' => Schema::object(),
        ];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $userId = (int) Auth::id();
        $entries = $this->mentions->inbox($userId)->take(self::SHOWN);
        if ($entries->isEmpty()) {
            return __('Im Posteingang ist nichts.');
        }

        return $entries->map(fn (Mention $mention): string => '- '.($mention->seen_at === null ? '['.__('neu').'] ' : '')
            .__('„:title“ (id: :id) von :from, :when', [
                'title' => $mention->title,
                'id' => $mention->note_id,
                'from' => $mention->from_user_id === $userId ? __('Du selbst') : ($mention->from->name ?? __('Jemand')),
                'when' => Format::listDate($mention->updated_at),
            ])
            .($mention->excerpt !== '' ? ': '.$mention->excerpt : ''))->implode("\n");
    }
}
