<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The AI services the app can talk to. OpenAI and Mistral answer in the AI-Assistant
 * and take dictation, Mistral also reads scans. "Eigener Server" is anything that
 * speaks the OpenAI interface – Ollama, LM Studio, LocalAI, vLLM – and keeps the
 * notes on hardware of one's own.
 */
enum AiProvider: string
{
    case Openai = 'openai';
    case Mistral = 'mistral';
    case Local = 'local';

    public function label(): string
    {
        return match ($this) {
            self::Openai => 'OpenAI',
            self::Mistral => 'Mistral',
            self::Local => __('Eigener Server'),
        };
    }

    /** Where the encrypted API key is stored. */
    public function secretKey(): SettingKey
    {
        return match ($this) {
            self::Openai => SettingKey::SecretOpenai,
            self::Mistral => SettingKey::SecretMistral,
            self::Local => SettingKey::SecretLocal,
        };
    }

    /** A key from the environment (OPENAI_API_KEY) – used while none is stored in the settings. */
    public function configuredKey(): ?string
    {
        $key = $this === self::Openai ? config('services.openai.key') : null;

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    /** An own server often runs without a key; the services never do. */
    public function needsKey(): bool
    {
        return $this !== self::Local;
    }

    /** The service's address – an own server has none until an admin enters it. */
    public function fixedUrl(): ?string
    {
        return match ($this) {
            self::Openai => (string) config('services.openai.url'),
            self::Mistral => (string) config('services.mistral.url'),
            self::Local => null,
        };
    }

    /**
     * The model the AI-Assistant uses until an admin picks another – only where
     * the service keeps a name that follows its newest model (Mistral's
     * "-latest"). OpenAI renames its models every few months; a name built in
     * here would soon be gone, so there the admin picks from what the service
     * lists (Settings → AI-Assistant, after testing the access).
     */
    public function defaultChatModel(): ?string
    {
        return match ($this) {
            self::Mistral => 'mistral-medium-latest',
            self::Openai, self::Local => null,
        };
    }

    public function defaultTranscribeModel(): ?string
    {
        return match ($this) {
            self::Mistral => 'voxtral-mini-latest',
            self::Openai, self::Local => null,
        };
    }

    /** Newer OpenAI models refuse `max_tokens`; Mistral and most own servers know only that one. */
    public function tokenLimitField(): string
    {
        return $this === self::Openai ? 'max_completion_tokens' : 'max_tokens';
    }

    /** Whether notes leave the instance's own hardware when this service answers. */
    public function isExternal(): bool
    {
        return $this !== self::Local;
    }

    public function missingKeyMessage(): string
    {
        return __('Für :provider ist kein Schlüssel hinterlegt. Das geht in den Einstellungen unter „AI-Assistant“.', ['provider' => $this->label()]);
    }
}
