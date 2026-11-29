<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\AiProvider;
use App\Enums\OcrMode;
use App\Enums\Role;
use App\Livewire\Authorization\Allow;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Livewire\Events;
use App\Services\Ocr\MistralClient;
use App\Services\Ocr\OcrQueue;
use App\Settings\InstanceSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * Settings → Texterkennung: who reads scanned pages, the Mistral key and how far
 * the PDFs are. A new key replaces the old one; it is never shown again. Admins only.
 */
#[RequiresRole(Role::Admin)]
final class TextRecognitionPanel extends Component
{
    use ReportsOutcome;

    public string $mistralKey = '';

    /** @var array{kind:'ok'|'error', text:string}|null */
    public ?array $mistralStatus = null;

    public function setMode(InstanceSettings $settings, OcrQueue $ocr, string $mode): void
    {
        $settings->setOcrMode(OcrMode::tryFrom($mode) ?? OcrMode::Browser);
        $ocr->resume();
        $this->dispatch(Events::PDF_TEXT_START);
    }

    public function setSendPrivate(InstanceSettings $settings, bool $allowed): void
    {
        $settings->setOcrSendsPrivate($allowed);
        $this->dispatch(Events::PDF_TEXT_START);
    }

    /** With a key, recognition starts. */
    public function testMistral(InstanceSettings $settings, MistralClient $mistral, OcrQueue $ocr): void
    {
        if (trim($this->mistralKey) !== '') {
            $settings->setSecret(AiProvider::Mistral, $this->mistralKey);
        }
        $this->mistralKey = '';
        // New key or new attempt: an earlier pause no longer applies.
        $ocr->resume();
        try {
            $mistral->test();
            $this->mistralStatus = ['kind' => 'ok', 'text' => __('Server und :provider antworten.', ['provider' => 'Mistral'])];
        } catch (Throwable $error) {
            $this->mistralStatus = ['kind' => 'error', 'text' => $error->getMessage()];

            return;
        }
        if ($ocr->waiting() > 0) {
            $this->dispatch(Events::PDF_TEXT_START);
        }
    }

    public function forgetKey(InstanceSettings $settings): void
    {
        $settings->setSecret(AiProvider::Mistral, '');
        $this->mistralStatus = null;
    }

    /** Recognition made progress – show the numbers anew. */
    #[On(Events::PDF_TEXT_CHANGED)]
    #[Allow(Role::Reader)]
    public function pdfTextChanged(): void {}

    /** Started by hand – a pause after an error no longer applies. */
    public function startPdfText(OcrQueue $ocr): void
    {
        $ocr->resume();
        $this->dispatch(Events::PDF_TEXT_START);
    }

    public function retryPdfText(OcrQueue $ocr): void
    {
        $ocr->resume();
        if ($ocr->retryFailed() > 0) {
            $this->dispatch(Events::PDF_TEXT_START);
        }
    }

    public function redoPdfText(OcrQueue $ocr): void
    {
        if ($ocr->redoAll() > 0) {
            $this->dispatch(Events::PDF_TEXT_START);
        }
    }

    public function render(OcrQueue $ocr, InstanceSettings $settings): View
    {
        return view('livewire.settings.text-recognition', [
            'mode' => $ocr->mode(),
            'hasMistral' => $ocr->hasKey(),
            'sendPrivate' => $settings->ocrSendsPrivate(),
            'pdfText' => $ocr->summary(),
            'pdfTextPause' => $ocr->pauseReason(),
        ]);
    }
}
