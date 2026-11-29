<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\AiProvider;
use App\Enums\Role;
use App\Exceptions\BlockedAddress;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Services\Ai\AiClient;
use App\Settings\InstanceSettings;
use App\Support\Network\OutboundAddress;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

/**
 * Settings → AI-Assistant: who answers in the chat and who takes dictation,
 * their models, and the access to each service. Everything starts off; the
 * AI-Assistant appears only once a service is chosen here. A new key replaces the
 * old one and is never shown again. Admins only.
 */
#[RequiresRole(Role::Admin)]
final class AssistantPanel extends Component
{
    use ReportsOutcome;

    public string $chatModel = '';

    public string $transcribeModel = '';

    public string $openaiKey = '';

    public string $mistralKey = '';

    public string $localKey = '';

    public string $localUrl = '';

    /** @var array{kind:'ok'|'error', text:string}|null */
    public ?array $chatStatus = null;

    /** @var array<string, array{kind:'ok'|'error', text:string}> by provider value */
    public array $accessStatus = [];

    /** @var array<string, list<string>> what each service lists, for the suggestions – asked when its access is tested */
    public array $models = [];

    public function mount(InstanceSettings $settings): void
    {
        $this->chatModel = (string) $settings->chatModel();
        $this->transcribeModel = (string) $settings->transcribeModel();
        $this->localUrl = (string) $settings->localUrl();
    }

    public function setChatProvider(InstanceSettings $settings, string $provider): void
    {
        $settings->setChatProvider(AiProvider::tryFrom($provider));
        $this->chatModel = (string) $settings->chatModel();
        $this->chatStatus = null;
    }

    public function setTranscribeProvider(InstanceSettings $settings, string $provider): void
    {
        $settings->setTranscribeProvider(AiProvider::tryFrom($provider));
        $this->transcribeModel = (string) $settings->transcribeModel();
    }

    public function updatedChatModel(InstanceSettings $settings): void
    {
        $settings->setChatModel($this->chatModel);
        $this->chatModel = (string) $settings->chatModel();
        $this->chatStatus = null;
    }

    public function updatedTranscribeModel(InstanceSettings $settings): void
    {
        $settings->setTranscribeModel($this->transcribeModel);
        $this->transcribeModel = (string) $settings->transcribeModel();
    }

    /** The address of the own server – http or https, nothing else. */
    public function saveLocalUrl(InstanceSettings $settings, AiClient $ai): void
    {
        $this->validate(['localUrl' => ['nullable', 'url:http,https', 'max:500']], attributes: ['localUrl' => __('Adresse')]);
        if (trim($this->localUrl) !== '') {
            try {
                OutboundAddress::check(trim($this->localUrl), OutboundAddress::privateNetworksAllowed());
            } catch (BlockedAddress $blocked) {
                $this->addError('localUrl', $blocked->getMessage());

                return;
            }
        }
        $settings->setLocalUrl($this->localUrl);
        $this->localUrl = (string) $settings->localUrl();
        $this->testAccess($settings, $ai, AiProvider::Local->value);
    }

    /** Stores a typed key and asks the service for its models – free, and it tells whether the access works. */
    public function testAccess(InstanceSettings $settings, AiClient $ai, string $provider): void
    {
        $chosen = AiProvider::tryFrom($provider);
        if ($chosen === null) {
            return;
        }
        $typed = match ($chosen) {
            AiProvider::Openai => $this->openaiKey,
            AiProvider::Mistral => $this->mistralKey,
            AiProvider::Local => $this->localKey,
        };
        if (trim($typed) !== '') {
            $settings->setSecret($chosen, $typed);
        }
        $this->openaiKey = $this->mistralKey = $this->localKey = '';
        try {
            $this->models[$chosen->value] = $ai->models($chosen);
            $this->accessStatus[$chosen->value] = ['kind' => 'ok', 'text' => __(':provider antwortet und bietet :count Modelle an.', ['provider' => $chosen->label(), 'count' => count($this->models[$chosen->value])])];
        } catch (Throwable $error) {
            unset($this->models[$chosen->value]);
            $this->accessStatus[$chosen->value] = ['kind' => 'error', 'text' => $error->getMessage()];
        }
    }

    /** One short question to the chosen model – shows whether the AI-Assistant will answer. */
    public function testChat(AiClient $ai): void
    {
        try {
            $ai->testChat();
            $this->chatStatus = ['kind' => 'ok', 'text' => __('Das Modell antwortet. Der AI-Assistant ist bereit.')];
        } catch (Throwable $error) {
            $this->chatStatus = ['kind' => 'error', 'text' => $error->getMessage()];
        }
    }

    public function forgetKey(InstanceSettings $settings, string $provider): void
    {
        $chosen = AiProvider::tryFrom($provider);
        if ($chosen === null) {
            return;
        }
        $settings->setSecret($chosen, '');
        unset($this->accessStatus[$chosen->value], $this->models[$chosen->value]);
    }

    public function render(InstanceSettings $settings): View
    {
        $chat = $settings->chatProvider();
        $dictation = $settings->transcribeProvider();
        // Only the services in use need an access – and an access stays visible while a key is stored.
        $accesses = array_values(array_filter(
            AiProvider::cases(),
            fn (AiProvider $provider): bool => $provider === $chat || $provider === $dictation || ($provider->needsKey() && $settings->hasSecret($provider)),
        ));

        return view('livewire.settings.assistant', [
            'chat' => $chat,
            'dictation' => $dictation,
            'assistantOn' => $settings->assistantOn(),
            'dictationOn' => $settings->dictationOn(),
            'accesses' => $accesses,
            'stored' => array_combine(
                array_map(fn (AiProvider $provider): string => $provider->value, AiProvider::cases()),
                array_map(fn (AiProvider $provider): bool => $settings->hasSecret($provider), AiProvider::cases()),
            ),
            'reachable' => array_combine(
                array_map(fn (AiProvider $provider): string => $provider->value, AiProvider::cases()),
                array_map(fn (AiProvider $provider): bool => $settings->isReachable($provider), AiProvider::cases()),
            ),
        ]);
    }
}
