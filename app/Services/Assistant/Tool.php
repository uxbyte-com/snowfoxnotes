<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/**
 * A function the assistant may call.
 *
 * Reading tools answer at once. Writing tools return a Proposal that only runs
 * after the human confirmed it. Deleting is limited to the trash; only the
 * human removes things for good.
 */
interface Tool
{
    public function name(): string;

    /** Does it change anything? Then readers do not get it, and it needs confirmation. */
    public function writes(): bool;

    /**
     * The function definition for the model: description and JSON schema of
     * the parameters (the name is added by the registry).
     *
     * @return array{description:string, parameters:array<string, mixed>}
     */
    public function definition(): array;

    /** A finished answer for the model (reading tools, errors) or a proposal. */
    public function evaluate(ToolArguments $arguments): string|Proposal;
}
