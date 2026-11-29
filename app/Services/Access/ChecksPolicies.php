<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Exceptions\AccessDenied;
use Illuminate\Support\Facades\Gate;

/**
 * Asks a policy (App\Policies) and ends in AccessDenied – the exception the
 * interface, the assistant and MCP turn into a sentence for the person, which
 * Laravel's own AuthorizationException would not.
 */
trait ChecksPolicies
{
    /**
     * @param  mixed  $arguments  the model, or `[Note::class, $folderId]`
     *
     * @throws AccessDenied
     */
    private function authorize(string $ability, mixed $arguments): void
    {
        $response = Gate::inspect($ability, $arguments);
        if ($response->denied()) {
            throw new AccessDenied($response->message());
        }
    }
}
