<?php

declare(strict_types=1);

namespace App\Services\Ocr;

use App\Enums\OcrStatus;
use App\Exceptions\MistralUnavailable;
use App\Exceptions\OcrRejected;
use App\Models\FilePage;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use App\Services\Search\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Scanned pages of PDFs – by Mistral OCR, once per file.
 *
 * Shared webspace has no background service, so recognition runs in stages:
 * the browser asks `ocr/step` while something waits, and each request starts
 * new blocks for a few seconds at most. Only pages without a row in `file_pages`
 * get read, so it also picks up where it stopped.
 *
 * Per file: upload to Mistral once, let it read block after block, delete the
 * copy there at the end and re-index the notes the PDF belongs to.
 *
 * A request the server cuts off leaves no trace but the attempt counted before
 * it – which is what stops a file from being paid for again and again.
 */
final readonly class OcrWorker
{
    private const LOCK = 'ocr';

    private const ROWS_PER_INSERT = 50;

    public function __construct(
        private OcrQueue $queue,
        private MistralClient $mistral,
        private Search $search,
    ) {}

    /** One stage: recognise until the time is up or nothing waits any more. */
    public function work(float $seconds = 20.0): OcrStepResult
    {
        if (! $this->queue->hasKey() || $this->queue->isPaused()) {
            return new OcrStepResult(0, error: $this->queue->isPaused() ? (string) $this->queue->pauseReason() : null);
        }
        // Two tabs, one job.
        $lock = Cache::lock(self::LOCK, (int) config('notes.ocr.lock_seconds'));
        if (! $lock->get()) {
            return new OcrStepResult($this->queue->waiting(), busy: true);
        }
        @set_time_limit(max(60, (int) ceil($seconds) + 120));
        $started = microtime(true);
        $finished = [];
        $error = null;
        try {
            while (microtime(true) - $started < $seconds && ($file = $this->queue->next()) !== null) {
                try {
                    if ($this->step($file)) {
                        $finished[] = $file->id;
                    }
                } catch (MistralUnavailable $unavailable) {
                    // The file is not at fault – it keeps waiting. After a timeout that is less
                    // certain: Mistral may have worked on it, so that attempt stays counted.
                    if (! $unavailable->mayHaveRun) {
                        $file->forceFill(['text_attempts' => 0])->save();
                    }
                    $this->queue->pause($unavailable->getMessage(), $unavailable->retryAfter);
                    $error = $unavailable->getMessage();
                    break;
                } catch (OcrRejected|RuntimeException $rejected) {
                    // Anything else that goes wrong with this file fails it too – otherwise every step would hit it again.
                    $file->forceFill(['text_status' => OcrStatus::Failed, 'text_error' => mb_substr($rejected->getMessage(), 0, 500)])->save();
                    $this->dropRemote($file);
                    $error = $file->name.': '.$rejected->getMessage();
                    break;
                }
            }
        } finally {
            $lock->release();
        }

        return new OcrStepResult($this->queue->waiting(), $finished, error: $error);
    }

    /**
     * One block of pages.
     *
     * @return bool true when the file is done with it
     */
    public function step(StoredFile $file): bool
    {
        if ($file->size > (int) config('notes.ocr.max_bytes')) {
            throw new OcrRejected(__('Größer als 50 MB – das nimmt die Texterkennung nicht an.'));
        }
        if (! StoredFile::disk()->exists($file->path())) {
            throw new OcrRejected(__('Die Datei liegt nicht mehr auf dem Server.'));
        }
        if ($file->text_attempts >= (int) config('notes.ocr.max_attempts')) {
            throw new OcrRejected(__('Mistral kam mit dieser Datei mehrmals nicht zum Ende.'));
        }
        $file->forceFill(['text_attempts' => $file->text_attempts + 1])->save();

        if ($file->text_remote === null || $file->text_remote === '') {
            $file->forceFill(['text_remote' => $this->mistral->upload($file)])->save();
        }

        $pages = array_slice($this->queue->unreadPages($file), 0, (int) config('notes.ocr.batch_pages'));
        $texts = $this->mistral->read((string) $file->text_remote, array_map(fn (int $page): int => $page - 1, $pages));
        $this->storePages($file, $pages, $texts);
        $file->forceFill(['text_attempts' => 0])->save();

        return $this->settle($file);
    }

    /**
     * After new pages: a file is done once every page has its row. Its copy at
     * Mistral goes then, and the notes it belongs to learn the text.
     *
     * @return bool true when the file is done
     */
    public function settle(StoredFile $file): bool
    {
        $read = $file->pages()->count();
        $complete = $read >= (int) $file->text_total;
        $file->forceFill(['text_pages' => $read] + ($complete ? ['text_status' => OcrStatus::Done, 'text_at' => now(), 'text_error' => null] : []))->save();
        if ($complete) {
            $this->dropRemote($file);
            $this->reindexNotesOf($file);
        }

        return $complete;
    }

    /**
     * A page Mistral leaves out gets an empty row all the same – it would only be asked for again.
     *
     * @param  list<int>  $pages  counted from 1
     * @param  list<string>  $texts  Markdown per page, in the same order
     */
    private function storePages(StoredFile $file, array $pages, array $texts): void
    {
        $rows = [];
        foreach ($pages as $offset => $page) {
            $rows[] = ['file_id' => $file->id, 'page' => $page, 'text' => $this->clean($texts[$offset] ?? '')];
        }
        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
                FilePage::query()->upsert($chunk, ['file_id', 'page'], ['text']);
            }
        });
    }

    /** Image references of the recognition are not needed – the text remains. */
    private function clean(string $markdown): string
    {
        $markdown = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $markdown) ?? $markdown;

        return trim(preg_replace("/\n{3,}/", "\n\n", $markdown) ?? $markdown);
    }

    private function dropRemote(StoredFile $file): void
    {
        if ($file->text_remote === null || $file->text_remote === '') {
            return;
        }
        $this->mistral->delete($file->text_remote);
        $file->forceFill(['text_remote' => null])->save();
    }

    /** Re-indexes the notes the file belongs to – as their PDF or as an attachment. */
    public function reindexNotesOf(StoredFile $file): void
    {
        FolderAccess::unrestricted(fn () => Note::with('labels')
            ->where(fn (Builder $query) => $query
                ->where('pdf_file_id', $file->id)
                ->orWhere('markdown', 'like', '%(datei:'.$file->id.')%'))
            ->get()
            ->each(fn (Note $note) => $this->search->index($note)));
    }
}
