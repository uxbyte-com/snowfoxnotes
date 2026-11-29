<?php

declare(strict_types=1);

namespace App\Services\Ocr;

use App\Enums\AiProvider;
use App\Enums\FileKind;
use App\Enums\OcrMode;
use App\Enums\OcrStatus;
use App\Models\FilePage;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use App\Settings\InstanceSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which PDFs wait for their text, and who may read them.
 *
 * A PDF goes through two stages. First a browser takes out the text it carries
 * (BrowserReading) – until then `text_total` is null. Every page with a row in
 * `file_pages` is done; what is left are scanned pages, and those go to whoever
 * the mode names. Mistral never gets a file before the first stage is through,
 * nor one that sits in a restricted folder unless the admin allowed that.
 *
 * When it is Mistral's fault rather than the file's – wrong key, no
 * connection, overload – the PDF keeps waiting and recognition pauses for a
 * few minutes. Otherwise every page view would send the same futile request.
 */
final readonly class OcrQueue
{
    public function __construct(private InstanceSettings $settings, private FolderAccess $access) {}

    public function mode(): OcrMode
    {
        return $this->settings->ocrMode();
    }

    public function hasKey(): bool
    {
        return $this->settings->hasSecret(AiProvider::Mistral);
    }

    /** Is this a PDF whose text is worth reading? */
    public function qualifies(StoredFile $file): bool
    {
        if ($file->kind === FileKind::Pdf) {
            return true;
        }

        return $file->kind === FileKind::Attachment
            && ($file->mime === 'application/pdf' || str_ends_with(mb_strtolower($file->name), '.pdf'));
    }

    /** After uploading: mark for reading. */
    public function enqueue(StoredFile $file): void
    {
        if ($file->complete && $this->qualifies($file) && $file->text_status === null) {
            $file->forceFill(['text_status' => OcrStatus::Pending, 'text_pages' => 0, 'text_error' => null])->save();
        }
    }

    /** @return array{pending:int, done:int, failed:int, pages:int} */
    public function summary(): array
    {
        $counts = StoredFile::query()
            ->whereNotNull('text_status')
            ->complete()
            ->selectRaw('text_status, COUNT(*) AS n')
            ->groupBy('text_status')
            ->pluck('n', 'text_status');

        return [
            'pending' => (int) ($counts[OcrStatus::Pending->value] ?? 0),
            'done' => (int) ($counts[OcrStatus::Done->value] ?? 0),
            'failed' => (int) ($counts[OcrStatus::Failed->value] ?? 0),
            'pages' => FilePage::query()->count(),
        ];
    }

    /** How many files Mistral could read right now. */
    public function waiting(): int
    {
        return $this->forMistral()->count();
    }

    /** The oldest file for Mistral. */
    public function next(): ?StoredFile
    {
        return $this->forMistral()->first();
    }

    /** Is there anything a browser could push along? Rendered onto the page, so it starts by itself. */
    public function hasWork(): bool
    {
        return StoredFile::where('text_status', OcrStatus::Pending)
            ->complete()
            ->when($this->mode() === OcrMode::Off, fn (Builder $query) => $query->whereNull('text_total'))
            ->exists();
    }

    /** May this file go to Mistral? Only once a note holds it: before that nobody knows who it is for. */
    public function goesToMistral(StoredFile $file): bool
    {
        if ($this->mode() !== OcrMode::Mistral) {
            return false;
        }
        $places = $this->placesOf($file);

        return $places->isNotEmpty() && ($this->settings->ocrSendsPrivate() || ! $this->isRestricted($places));
    }

    /** Are the scanned pages of this file for Tesseract? With Mistral chosen, that is what restricted folders get. */
    public function readsInBrowser(StoredFile $file): bool
    {
        return match ($this->mode()) {
            OcrMode::Off => false,
            OcrMode::Browser => true,
            OcrMode::Mistral => ! $this->settings->ocrSendsPrivate() && $this->isRestricted($this->placesOf($file)),
        };
    }

    /** Is the file in a note at all? One that is not yet belongs to whoever uploaded it. */
    public function isHeld(StoredFile $file): bool
    {
        return $this->placesOf($file)->isNotEmpty();
    }

    /**
     * Pages still without a row, counted from 1.
     *
     * @return list<int>
     */
    public function unreadPages(StoredFile $file): array
    {
        $read = $file->pages()->pluck('page')->all();

        return array_values(array_diff(range(1, max(1, (int) $file->text_total)), $read));
    }

    /** What a waiting PDF waits for – in one sentence. */
    public function waitingFor(StoredFile $file): string
    {
        if ($file->text_total === null) {
            return __('Der Text wird gelesen, sobald jemand mit Schreibrecht die App öffnet.');
        }

        return match (true) {
            $this->mode() === OcrMode::Off => __('Die Scan-Seiten werden nicht erkannt. Das lässt sich unter Einstellungen → Texterkennung ändern.'),
            $this->readsInBrowser($file) => __('Die Scan-Seiten werden erkannt, sobald die App an einem Computer offen ist.'),
            ! $this->hasKey() => __('Für die Scan-Seiten fehlt der Mistral-Schlüssel (Einstellungen → Texterkennung).'),
            default => __('Die Scan-Seiten werden gerade erkannt …'),
        };
    }

    public function isPaused(): bool
    {
        return $this->settings->isOcrPaused();
    }

    /** Why recognition rests right now – for the settings. */
    public function pauseReason(): ?string
    {
        return $this->settings->ocrPauseReason();
    }

    public function pause(string $reason, int $seconds): void
    {
        $this->settings->pauseOcr($seconds, $reason);
    }

    public function resume(): void
    {
        $this->settings->resumeOcr();
    }

    /**
     * @return int how many
     */
    public function retryFailed(): int
    {
        return StoredFile::where('text_status', OcrStatus::Failed)
            ->update(['text_status' => OcrStatus::Pending, 'text_error' => null, 'text_attempts' => 0]);
    }

    /**
     * Reads everything again – after a better model, for instance. The search
     * keeps the old text until the new one is there.
     *
     * @return int how many
     */
    public function redoAll(): int
    {
        $files = StoredFile::whereIn('text_status', [OcrStatus::Done, OcrStatus::Failed]);
        foreach ((clone $files)->pluck('id')->chunk(500) as $ids) {
            FilePage::whereIn('file_id', $ids)->delete();
        }

        return $files->update(['text_status' => OcrStatus::Pending, 'text_pages' => 0, 'text_total' => null, 'text_error' => null, 'text_attempts' => 0]);
    }

    /** @return Collection<int, StoredFile> */
    private function forMistral(): Collection
    {
        if ($this->mode() !== OcrMode::Mistral || ! $this->hasKey() || $this->isPaused()) {
            return collect();
        }

        return StoredFile::where('text_status', OcrStatus::Pending)
            ->complete()
            ->whereNotNull('text_total')
            ->orderBy('created_at')
            ->get()
            ->filter(fn (StoredFile $file): bool => $this->goesToMistral($file))
            ->values()
            ->toBase();
    }

    /**
     * Where the notes holding the file lie; null stands for "outside any folder".
     *
     * @return Collection<int, string|null>
     */
    private function placesOf(StoredFile $file): Collection
    {
        /** @var Collection<int, string|null> */
        return FolderAccess::unrestricted(fn () => Note::withTrashed()
            ->where(fn (Builder $query) => $query
                ->where('pdf_file_id', $file->id)
                ->orWhere('markdown', 'like', '%(datei:'.$file->id.')%'))
            ->pluck('folder_id'));
    }

    /** @param  Collection<int, string|null>  $places */
    private function isRestricted(Collection $places): bool
    {
        return $places->intersect($this->access->restrictedFolderIds())->isNotEmpty();
    }
}
