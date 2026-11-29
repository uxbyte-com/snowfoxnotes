<?php

declare(strict_types=1);

namespace App\Services\Ocr;

use App\Enums\OcrMode;
use App\Enums\OcrStatus;
use App\Models\FilePage;
use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * The part of reading PDFs that happens in the browser (resources/js/lib/pdf-text.ts).
 *
 * The browser can only read what its account may open, so the server hands out
 * one file at a time, among those. What comes back is trusted no further than
 * that: pages only ever fill gaps, they never replace text that is there.
 */
final readonly class BrowserReading
{
    /** A browser that has gone quiet for this long has given the file up. */
    private const CLAIM_SECONDS = 180;

    public function __construct(
        private OcrQueue $queue,
        private OcrWorker $worker,
        private FolderAccess $access,
    ) {}

    /**
     * The next file for this browser. `$recognises`: it can run Tesseract too –
     * phones and tablets only take out the text a PDF carries.
     *
     * @return array{id:string, url:string, scan:list<int>}|null with `scan` empty: read the text it carries
     */
    public function next(bool $recognises): ?array
    {
        $scans = $recognises && $this->queue->mode() !== OcrMode::Off;
        $files = StoredFile::where('text_status', OcrStatus::Pending)
            ->complete()
            ->when(! $scans, fn (Builder $query) => $query->whereNull('text_total'))
            ->orderBy('created_at')
            ->get();

        foreach ($files as $file) {
            if ($file->text_total !== null && ! $this->queue->readsInBrowser($file)) {
                continue;
            }
            if (! $this->mayRead($file) || ! $this->claim($file)) {
                continue;
            }
            if (! StoredFile::disk()->exists($file->path())) {
                $this->fail($file, __('Die Datei liegt nicht mehr auf dem Server.'));

                continue;
            }

            return [
                'id' => $file->id,
                'url' => $file->url(),
                'scan' => $file->text_total === null ? [] : $this->queue->unreadPages($file),
            ];
        }

        return null;
    }

    /** May the signed-in account read this file? One no note holds yet only its uploader. */
    public function mayRead(StoredFile $file): bool
    {
        return $this->access->canSeeFile($file->id)
            && ($this->queue->isHeld($file) || $file->owner_id === Auth::id());
    }

    /**
     * Pages from the browser.
     *
     * @param  list<array{page:int, text:?string}>  $pages
     * @param  int|null  $total  the page count, with the last pages of the first stage
     * @return bool true when the file is done with it
     */
    public function receive(StoredFile $file, array $pages, ?int $total, bool $last): bool
    {
        if ($file->text_status !== OcrStatus::Pending) {
            return false;
        }
        $limit = $total ?? $file->text_total ?? PHP_INT_MAX;
        $rows = [];
        foreach ($pages as $page) {
            if ($page['page'] <= $limit) {
                $rows[] = ['file_id' => $file->id, 'page' => $page['page'], 'text' => str_replace("\0", '', (string) $page['text'])];
            }
        }
        FilePage::query()->insertOrIgnore($rows);
        if (! $last) {
            $this->claim($file);

            return false;
        }

        if ($total !== null) {
            $file->pages()->where('page', '>', $total)->delete();
            $file->forceFill(['text_total' => $total])->save();
        }
        $this->release($file);
        // Nothing to go on: a stray "last" before anyone counted the pages.
        if ($file->text_total === null) {
            return false;
        }
        $complete = $this->worker->settle($file);
        if (! $complete) {
            // What the PDF carries is searchable now, while its scans wait.
            $this->worker->reindexNotesOf($file);
        }

        return $complete;
    }

    /** No browser can open this one – a password, or broken. Waiting would not help. */
    public function reject(StoredFile $file): void
    {
        if ($file->text_status === OcrStatus::Pending) {
            $this->fail($file, __('Das PDF ließ sich nicht öffnen. Vielleicht hat es ein Passwort, oder es ist beschädigt.'));
        }
    }

    private function fail(StoredFile $file, string $reason): void
    {
        $file->forceFill(['text_status' => OcrStatus::Failed, 'text_error' => $reason])->save();
        $this->release($file);
    }

    /** One browser per file: recognising a scan twice is minutes of someone's battery. */
    private function claim(StoredFile $file): bool
    {
        $key = $this->claimKey($file);
        $holder = Cache::get($key);
        if ($holder !== null && $holder !== Auth::id()) {
            return false;
        }
        Cache::put($key, Auth::id(), self::CLAIM_SECONDS);

        return true;
    }

    private function release(StoredFile $file): void
    {
        Cache::forget($this->claimKey($file));
    }

    private function claimKey(StoredFile $file): string
    {
        return 'ocr-browser:'.$file->id;
    }
}
