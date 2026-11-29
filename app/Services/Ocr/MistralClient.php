<?php

declare(strict_types=1);

namespace App\Services\Ocr;

use App\Enums\AiProvider;
use App\Exceptions\MistralUnavailable;
use App\Exceptions\OcrRejected;
use App\Models\StoredFile;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Mistral OCR: upload a PDF once (purpose "ocr"), let it read page ranges,
 * delete the copy afterwards.
 *
 * Errors that are Mistral's (bad key, no connection, overload) become
 * MistralUnavailable – recognition pauses. Errors about the file become
 * OcrRejected – that file is marked failed.
 */
final readonly class MistralClient
{
    public function __construct(private InstanceSettings $settings) {}

    /** @return string the id of the copy at Mistral */
    public function upload(StoredFile $file): string
    {
        $handle = fopen($file->absolutePath(), 'rb');
        if ($handle === false) {
            throw new OcrRejected(__('Die Datei lässt sich nicht lesen.'));
        }
        $response = $this->send(fn (PendingRequest $request) => $request
            ->timeout((int) config('services.mistral.upload_timeout'))
            ->attach('file', $handle, $file->name ?: 'dokument.pdf', ['Content-Type' => 'application/pdf'])
            ->post('/files', ['purpose' => 'ocr']));
        $id = $response->json('id');
        if (! is_string($id)) {
            throw new OcrRejected(__('Mistral hat die Datei nicht angenommen.'));
        }

        return $id;
    }

    /**
     * @param  list<int>  $pages  0-based
     * @return list<string> Markdown per page, in page order
     */
    public function read(string $remoteId, array $pages): array
    {
        $body = [
            'model' => (string) config('services.mistral.ocr_model'),
            'document' => ['type' => 'file', 'file_id' => $remoteId],
            'include_image_base64' => false,
            'pages' => $pages,
        ];
        $response = $this->send(fn (PendingRequest $request) => $request
            ->timeout((int) config('services.mistral.ocr_timeout'))
            ->post('/ocr', $body));
        $list = $response->json('pages');
        $list = is_array($list) ? $list : [];
        // Order by `index` – whether counted from 0 or 1 then does not matter.
        usort($list, fn (array $a, array $b): int => ((int) ($a['index'] ?? 0)) <=> ((int) ($b['index'] ?? 0)));

        return array_map(fn (array $page): string => is_string($page['markdown'] ?? null) ? $page['markdown'] : '', $list);
    }

    /** Removes the copy at Mistral; failures are ignored – Mistral cleans up by itself. */
    public function delete(string $remoteId): void
    {
        try {
            $this->send(fn (PendingRequest $request) => $request->delete('/files/'.rawurlencode($remoteId)));
        } catch (MistralUnavailable|OcrRejected) {
            // Stays there for now.
        }
    }

    /** A free request that tells whether key and connection work. */
    public function test(): void
    {
        $this->send(fn (PendingRequest $request) => $request->get('/models'));
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function send(callable $call): Response
    {
        $key = $this->settings->secret(AiProvider::Mistral)
            ?? throw new MistralUnavailable(__('Für Mistral ist kein Schlüssel hinterlegt. Das geht in den Einstellungen unter „Texterkennung“.'), $this->badKeyPause());
        try {
            $response = $call(Http::withToken($key)
                ->acceptJson()
                ->baseUrl((string) config('services.mistral.url'))
                ->timeout((int) config('services.mistral.timeout')));
        } catch (ConnectionException $exception) {
            throw new MistralUnavailable(__('Mistral ist nicht erreichbar: :reason', ['reason' => $exception->getMessage()]), $this->errorPause(), mayHaveRun: true);
        }
        if (! $response->successful()) {
            $this->fail($response);
        }

        return $response;
    }

    private function fail(Response $response): never
    {
        $status = $response->status();
        if (in_array($status, [401, 403], true)) {
            // Until a new key arrives.
            throw new MistralUnavailable(__('Mistral lehnt den Schlüssel ab.'), $this->badKeyPause());
        }
        $detail = $response->json('message') ?? $response->json('error.message') ?? $response->json('detail');
        if (is_array($detail)) {
            $detail = json_encode($detail, JSON_UNESCAPED_UNICODE);
        }
        $message = is_string($detail) ? $detail : __('Mistral antwortet mit Fehler :status.', ['status' => $status]);
        if ($status === 429 || $status >= 500) {
            throw new MistralUnavailable($message, $this->errorPause());
        }
        throw new OcrRejected($message);
    }

    private function errorPause(): int
    {
        return (int) config('notes.ocr.pause_on_error_seconds');
    }

    private function badKeyPause(): int
    {
        return (int) config('notes.ocr.pause_on_bad_key_seconds');
    }
}
