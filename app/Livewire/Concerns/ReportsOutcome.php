<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

/**
 * One line of feedback above a settings section: what worked, or what did not.
 * View: livewire/settings/partials/outcome.blade.php.
 */
trait ReportsOutcome
{
    public ?string $message = null;

    /** Also set by the browser when an upload fails before the server saw it. */
    public ?string $problem = null;

    protected function succeed(string $message): void
    {
        $this->message = $message;
        $this->problem = null;
    }

    protected function fail(string $problem): void
    {
        $this->problem = $problem;
    }

    protected function clearOutcome(): void
    {
        $this->message = null;
        $this->problem = null;
    }
}
