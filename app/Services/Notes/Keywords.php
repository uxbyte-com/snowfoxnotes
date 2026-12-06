<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\AiProvider;
use App\Models\Note;
use App\Services\Ai\AiClient;
use App\Services\Search\Search;
use App\Settings\InstanceSettings;
use App\Support\Text\Markdown;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Keywords picked out of a note while it is written: people, places,
 * organisations, projects and topics – what one would search for later.
 *
 * OpenAI picks them (model in `services.keywords.model`); the editor asks
 * after a pause in typing. The text they were taken from is remembered as a
 * hash, so an unchanged note is never sent twice. They are shown at the note
 * and go into the search index (App\Services\Search\Search::index).
 */
final readonly class Keywords
{
    public const MAX_LENGTH = 40;

    private const INSTRUCTION = 'Du verschlagwortest Notizen, damit man sie später wiederfindet. '
        .'Wähle die wichtigsten Begriffe aus dem Text: Personen, Orte, Organisationen, Projekte, Produkte und zentrale Themen. '
        .'Jedes Schlagwort hat höchstens drei Wörter, steht in der Sprache der Notiz und in der üblichen Schreibweise (Eigennamen groß). '
        .'Keine allgemeinen Wörter wie „Notiz“, „Text“ oder „Idee“, keine ganzen Sätze, keine Raute. Das wichtigste zuerst, höchstens :max. '
        .'Antworte ausschließlich mit JSON der Form {"keywords": ["…", "…"]}.';

    public function __construct(private AiClient $ai, private InstanceSettings $settings, private Search $search) {}

    /** Switched on, with a model and an OpenAI key – from the settings or OPENAI_API_KEY. */
    public function enabled(): bool
    {
        return (bool) config('services.keywords.enabled')
            && $this->model() !== ''
            && $this->settings->isReachable(AiProvider::Openai);
    }

    /**
     * Takes the keywords anew when the note's text changed since last time.
     *
     * @param  string|null  $limitKey  who asks – brakes the requests per minute
     * @return bool whether the keywords changed
     */
    public function refresh(Note $note, ?string $limitKey = null): bool
    {
        if ($note->trashed() || $note->isPdf()) {
            return false;
        }
        $text = $this->textOf($note);
        if (mb_strlen($text) < (int) config('services.keywords.min_length')) {
            // Too little to go on – what was there no longer fits the note.
            return $this->store($note, [], null);
        }
        $source = sha1($text);
        if ($note->keywords_source === $source) {
            return false;
        }
        if ($limitKey !== null && ! RateLimiter::attempt('keywords:'.$limitKey, (int) config('services.keywords.per_minute'), fn () => true)) {
            return false;
        }

        $dismissed = $this->dismissed($note);

        return $this->store($note, $this->withoutDismissed($this->ask($text, $dismissed), $dismissed), $source);
    }

    /**
     * Takes a keyword off the note for good: it is remembered as dismissed,
     * so the AI does not bring it back when the note changes.
     */
    public function dismiss(Note $note, string $keyword): bool
    {
        $keyword = self::normalize($keyword);
        if (! in_array($keyword, $note->keywords(), true)) {
            return false;
        }
        DB::table('note_keywords')
            ->where('note_id', $note->id)
            ->where('keyword', $keyword)
            ->update(['dismissed' => true]);
        $this->search->index($note);

        return true;
    }

    /**
     * Cleans what the model answered: JSON as asked, a plain list otherwise.
     *
     * @return list<string>
     */
    public static function parse(string $answer): array
    {
        $answer = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($answer)));
        $decoded = json_decode($answer, true);
        $items = match (true) {
            is_array($decoded) && is_array($decoded['keywords'] ?? null) => $decoded['keywords'],
            is_array($decoded) && array_is_list($decoded) => $decoded,
            default => preg_split('/[,\n;]/u', $answer) ?: [],
        };

        $keywords = [];
        $seen = [];
        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }
            $keyword = self::normalize($item);
            $folded = mb_strtolower($keyword);
            // Longer than a keyword is a sentence – cut, it would make no sense.
            if (mb_strlen($keyword) < 2 || mb_strlen($keyword) > self::MAX_LENGTH || isset($seen[$folded])) {
                continue;
            }
            $seen[$folded] = true;
            $keywords[] = $keyword;
        }

        return array_slice($keywords, 0, (int) config('services.keywords.max', 8));
    }

    /** Without list marks, quotes or a leading `#`, spaces collapsed. */
    public static function normalize(string $value): string
    {
        $value = (string) preg_replace('/^\s*(?:[-*•]|\d+[.)])\s+/u', '', $value);
        $value = trim($value, " \t\n\r\0\x0B\"'„“”«»#.");
        $value = (string) preg_replace('/\s+/u', ' ', $value);

        return trim($value);
    }

    /**
     * @param  list<string>  $dismissed  removed by hand – the model picks others instead
     * @return list<string>
     */
    private function ask(string $text, array $dismissed): array
    {
        $instruction = str_replace(':max', (string) config('services.keywords.max'), self::INSTRUCTION)
            .($dismissed !== [] ? ' Diese Schlagwörter wurden abgelehnt, nimm sie nicht: '.implode(', ', $dismissed).'.' : '');
        $answer = $this->ai->complete(AiProvider::Openai, $this->model(), [
            ['role' => 'system', 'content' => $instruction],
            ['role' => 'user', 'content' => $text],
        ], json: true)->content;

        return self::parse($answer);
    }

    /**
     * Writes the keywords without touching the note itself – neither its
     * revision nor when it was changed.
     *
     * @param  list<string>  $keywords
     */
    private function store(Note $note, array $keywords, ?string $source): bool
    {
        $changed = $note->keywords() !== $keywords;
        if (! $changed && $note->keywords_source === $source) {
            return false;
        }
        DB::transaction(function () use ($note, $keywords, $source): void {
            // The dismissed ones stay – they keep the AI from bringing them back.
            DB::table('note_keywords')->where('note_id', $note->id)->where('dismissed', false)->delete();
            DB::table('note_keywords')->insert(array_map(
                fn (string $keyword, int $position): array => ['note_id' => $note->id, 'keyword' => $keyword, 'position' => $position],
                $keywords,
                array_keys($keywords),
            ));
            DB::table('notes')->where('id', $note->id)->update(['keywords_source' => $source]);
        });
        $note->keywords_source = $source;
        $note->syncOriginalAttribute('keywords_source');
        if ($changed) {
            $this->search->index($note);
        }

        return $changed;
    }

    /** @return list<string> */
    private function dismissed(Note $note): array
    {
        return array_values(array_map(strval(...), DB::table('note_keywords')
            ->where('note_id', $note->id)
            ->where('dismissed', true)
            ->pluck('keyword')
            ->all()));
    }

    /**
     * @param  list<string>  $keywords
     * @param  list<string>  $dismissed
     * @return list<string>
     */
    private function withoutDismissed(array $keywords, array $dismissed): array
    {
        $folded = array_map(mb_strtolower(...), $dismissed);

        return array_values(array_filter($keywords, fn (string $keyword): bool => ! in_array(mb_strtolower($keyword), $folded, true)));
    }

    private function textOf(Note $note): string
    {
        $length = (int) config('services.keywords.text_length');
        $body = Markdown::plainText($note->markdown, $length);

        return trim((trim($note->title) !== '' ? trim($note->title)."\n\n" : '').$body);
    }

    private function model(): string
    {
        return trim((string) config('services.keywords.model'));
    }
}
