<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\AssistMode;
use App\Models\Label;
use App\Models\Note;
use App\Services\Ai\AiClient;
use App\Support\Text\Markdown;

/** Title, summary or labels for a note – suggested by the AI, applied by the user. */
final readonly class NoteAssistant
{
    /** At most this many existing labels are offered to the model. */
    private const KNOWN_LABELS = 40;

    private const NOTE_TEXT_LENGTH = 6000;

    private const MAX_LABELS = 6;

    private const MAX_TITLE_LENGTH = 80;

    public function __construct(private AiClient $ai, private Notes $notes) {}

    /**
     * Asks the model and cleans up its answer.
     *
     * @return string|list<string> the text, or the labels for AssistMode::Labels
     */
    public function suggest(Note $note, AssistMode $mode): string|array
    {
        $existing = $mode === AssistMode::Labels
            ? Label::names(self::KNOWN_LABELS)
            : [];
        $content = (trim($note->title) !== '' ? 'Titel: '.trim($note->title)."\n\n" : '')
            .(Markdown::plainText($note->markdown, self::NOTE_TEXT_LENGTH) ?: '(Die Notiz ist leer.)');
        $answer = $this->ai->chat([
            ['role' => 'system', 'content' => $mode->instruction($existing)],
            ['role' => 'user', 'content' => $content],
        ])->content;

        return match ($mode) {
            AssistMode::Labels => $this->labels($answer),
            AssistMode::Title => $this->title($answer),
            AssistMode::Summary => trim($answer),
        };
    }

    /**
     * Applies an accepted suggestion. The summary goes to the top as a
     * paragraph of its own; labels are added to the existing ones.
     *
     * @param  string|list<string>  $value
     * @return bool whether the note changed
     */
    public function apply(Note $note, AssistMode $mode, string|array $value): bool
    {
        if (is_array($value)) {
            if ($mode !== AssistMode::Labels) {
                return false;
            }
            $this->notes->setTags($note, [...$note->tags(), ...array_filter($value, is_string(...))]);

            return true;
        }
        $value = trim($value);
        if ($value === '' || $mode === AssistMode::Labels) {
            return false;
        }
        if ($mode === AssistMode::Title) {
            $this->notes->updateContent($note, title: $value);

            return true;
        }
        $summary = (string) preg_replace('/\n{2,}/', "\n", $value);
        $this->notes->updateContent($note, markdown: trim($note->markdown) !== '' ? $summary."\n\n".ltrim($note->markdown) : $summary);
        $this->notes->markAiText($note);

        return true;
    }

    /** @return list<string> */
    private function labels(string $answer): array
    {
        return array_values(collect(preg_split('/[,\n;]/u', $answer) ?: [])
            ->map(fn (string $part): string => Label::normalize($part))
            ->filter(fn (string $part): bool => mb_strlen($part) > 1)
            ->unique()
            ->take(self::MAX_LABELS)
            ->all());
    }

    /** First line, without quotes or a final full stop. */
    private function title(string $answer): string
    {
        $line = trim(strtok(trim($answer), "\n") ?: '');

        return trim(mb_substr(trim(preg_replace('/^["\'„»]|["\'“«.]$/u', '', $line) ?? $line), 0, self::MAX_TITLE_LENGTH));
    }
}
