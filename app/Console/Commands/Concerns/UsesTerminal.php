<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prompts only where someone can answer. Without a terminal – cron, a script –
 * a required prompt would ask for ever: on Windows it reads an empty answer
 * again and again. A missing argument then fails as any other would.
 */
trait UsesTerminal
{
    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        if ($this->hasTerminal()) {
            parent::interact($input, $output);
        }
    }

    private function hasTerminal(): bool
    {
        return $this->input->isInteractive() && ($this->laravel->runningUnitTests() || (defined('STDIN') && stream_isatty(STDIN)));
    }
}
