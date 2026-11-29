<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\StoredFile;

/**
 * What the share menu handed over, waiting in the session until the person
 * saves it as a note (App\Livewire\ShareTarget) – or throws it away.
 */
final readonly class SharedDraft
{
    private const SESSION_KEY = 'share.draft';

    /**
     * @param  list<string>  $files  ids of the files stored on receipt
     * @param  int  $skipped  files that were too large or too many – or came while signed out
     * @param  bool  $signedOut  it came while the session had run out: files were left out
     */
    public function __construct(
        public string $title = '',
        public string $text = '',
        public string $url = '',
        public array $files = [],
        public int $skipped = 0,
        public bool $signedOut = false,
    ) {}

    public static function put(self $draft): void
    {
        session()->put(self::SESSION_KEY, [
            'title' => $draft->title,
            'text' => $draft->text,
            'url' => $draft->url,
            'files' => $draft->files,
            'skipped' => $draft->skipped,
            'signedOut' => $draft->signedOut,
        ]);
    }

    public static function current(): ?self
    {
        $data = session(self::SESSION_KEY);
        if (! is_array($data)) {
            return null;
        }

        return new self(
            title: is_string($data['title'] ?? null) ? $data['title'] : '',
            text: is_string($data['text'] ?? null) ? $data['text'] : '',
            url: is_string($data['url'] ?? null) ? $data['url'] : '',
            files: array_values(array_filter(is_array($data['files'] ?? null) ? $data['files'] : [], is_string(...))),
            skipped: is_int($data['skipped'] ?? null) ? $data['skipped'] : 0,
            signedOut: ($data['signedOut'] ?? false) === true,
        );
    }

    public static function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /** Why files did not come along – null: all of them did. */
    public function skippedNotice(): ?string
    {
        if ($this->skipped === 0) {
            return null;
        }
        $count = Format::number($this->skipped);
        $one = $this->skipped === 1;

        return match (true) {
            $this->signedOut && $one => __('Du warst abgemeldet – :count Datei kam deshalb nicht mit. Teile sie bitte noch einmal.', ['count' => $count]),
            $this->signedOut => __('Du warst abgemeldet – :count Dateien kamen deshalb nicht mit. Teile sie bitte noch einmal.', ['count' => $count]),
            $one => __(':count Datei war zu groß oder zu viele und kam nicht mit – höchstens 10 Dateien zu je 20 MB.', ['count' => $count]),
            default => __(':count Dateien waren zu groß oder zu viele und kamen nicht mit – höchstens 10 Dateien zu je 20 MB.', ['count' => $count]),
        };
    }

    public function isEmpty(): bool
    {
        return trim($this->title.$this->text.$this->url) === '' && $this->files === [];
    }

    /**
     * A title to start with: what the app sent – else the first line of the
     * text, the site of the link or the first file's name.
     *
     * @param  iterable<StoredFile>  $files
     */
    public function suggestedTitle(iterable $files): string
    {
        if ($this->title !== '') {
            return $this->title;
        }
        $firstLine = trim(strtok($this->text, "\n") ?: '');
        if ($firstLine !== '' && ! self::isUrl($firstLine)) {
            return mb_substr($firstLine, 0, 80);
        }
        $host = parse_url($this->link(), PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            return preg_replace('/^www\./', '', $host) ?? $host;
        }
        foreach ($files as $file) {
            return $file->name;
        }

        return '';
    }

    /**
     * The note's text: what was shared, the link below it (unless the text
     * already holds it), then the pictures and the attachments.
     *
     * @param  iterable<StoredFile>  $files
     */
    public function markdown(string $text, iterable $files): string
    {
        $text = trim($text);
        $link = $this->link();
        // A text that is only the link becomes that link, once.
        $parts = [$text === $link ? '' : $text];
        if ($link !== '' && ($text === $link || ! str_contains($text, $link))) {
            $parts[] = '<'.$link.'>';
        }
        foreach ($files as $file) {
            $label = str_replace(['[', ']'], '', $file->name) ?: __('Datei');
            $parts[] = $file->isImage() ? '!['.$label.'](bild:'.$file->id.')' : '['.$label.'](datei:'.$file->id.')';
        }

        return implode("\n\n", array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    /** Some apps send the link in `url`, others inside `text`. */
    private function link(): string
    {
        if (self::isUrl($this->url)) {
            return $this->url;
        }

        return self::isUrl(trim($this->text)) ? trim($this->text) : '';
    }

    private static function isUrl(string $value): bool
    {
        return preg_match('#^https?://\S+$#i', $value) === 1;
    }
}
