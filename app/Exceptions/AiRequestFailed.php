<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\AiProvider;

/**
 * A request to an AI provider did not succeed – no key, no connection, or
 * the provider answered with an error. The message is already phrased for
 * the user; `$providerStatus` is the provider's HTTP status (0 when unreachable).
 */
final class AiRequestFailed extends UserFacingException
{
    public function __construct(string $message, public readonly AiProvider $provider, public readonly int $providerStatus = 0)
    {
        parent::__construct($message, 422);
    }

    public static function missingKey(AiProvider $provider): self
    {
        return new self($provider->missingKeyMessage(), $provider);
    }

    public static function unreachable(AiProvider $provider, string $detail): self
    {
        return new self(__(':provider ist nicht erreichbar: :reason', ['provider' => $provider->label(), 'reason' => $detail]), $provider);
    }
}
