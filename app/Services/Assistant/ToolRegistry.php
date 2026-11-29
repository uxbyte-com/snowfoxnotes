<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Exceptions\UserFacingException;
use App\Services\Assistant\Tools\AppendToNote;
use App\Services\Assistant\Tools\CreateFolder;
use App\Services\Assistant\Tools\CreateNote;
use App\Services\Assistant\Tools\ListCalendar;
use App\Services\Assistant\Tools\ListFolders;
use App\Services\Assistant\Tools\ListInbox;
use App\Services\Assistant\Tools\ListLabels;
use App\Services\Assistant\Tools\ListTemplates;
use App\Services\Assistant\Tools\MoveFolder;
use App\Services\Assistant\Tools\MoveNote;
use App\Services\Assistant\Tools\ReadNote;
use App\Services\Assistant\Tools\ReadPdf;
use App\Services\Assistant\Tools\RenameFolder;
use App\Services\Assistant\Tools\SearchNotes;
use App\Services\Assistant\Tools\TrashFolder;
use App\Services\Assistant\Tools\TrashNote;
use App\Services\Assistant\Tools\UpdateNote;
use App\Services\Assistant\Tools\UseTemplate;
use Illuminate\Contracts\Container\Container;
use Throwable;

/**
 * All tools of the assistant, in the order the model gets them.
 *
 * Tools answer in text – for the model as much as for MCP, in the current
 * language. A failure comes from fail() and starts with "Fehler: " ("Error: ");
 * that is how the assistant and MCP tell it from a result.
 */
final readonly class ToolRegistry
{
    /** @var list<class-string<Tool>> */
    private const TOOLS = [
        ListFolders::class,
        ListLabels::class,
        SearchNotes::class,
        ReadNote::class,
        ReadPdf::class,
        ListCalendar::class,
        ListTemplates::class,
        ListInbox::class,
        CreateFolder::class,
        RenameFolder::class,
        MoveFolder::class,
        CreateNote::class,
        UseTemplate::class,
        UpdateNote::class,
        AppendToNote::class,
        MoveNote::class,
        TrashNote::class,
        TrashFolder::class,
    ];

    /** @var array<string, Tool> */
    private array $tools;

    public function __construct(Container $container)
    {
        $tools = [];
        foreach (self::TOOLS as $class) {
            $tool = $container->make($class);
            $tools[$tool->name()] = $tool;
        }
        $this->tools = $tools;
    }

    /**
     * Function definitions for the model. Readers only get the reading tools –
     * what the model does not know it cannot propose.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(bool $mayWrite): array
    {
        $definitions = [];
        foreach ($this->tools as $name => $tool) {
            if ($mayWrite || ! $tool->writes()) {
                $definitions[] = ['name' => $name, ...$tool->definition()];
            }
        }

        return $definitions;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /** Does the tool change anything? False for unknown names. */
    public function writes(string $name): bool
    {
        return isset($this->tools[$name]) && $this->tools[$name]->writes();
    }

    /** Evaluates a call: a finished answer (reading, errors) or a proposal to confirm. */
    public function evaluate(string $name, string $rawArguments, bool $mayWrite): string|Proposal
    {
        $tool = $this->tools[$name] ?? null;
        if ($tool === null) {
            return self::fail(__('Unbekanntes Werkzeug „:name“.', ['name' => $name]));
        }
        if ($tool->writes() && ! $mayWrite) {
            return self::fail(__('Dieses Konto darf nur lesen. Ändern kann hier nichts.'));
        }
        $arguments = ToolArguments::fromJson($rawArguments);
        if ($arguments === null) {
            return self::fail(__('Die Argumente waren kein gültiges JSON.'));
        }
        try {
            return $tool->evaluate($arguments);
        } catch (Throwable $error) {
            return self::failure($error);
        }
    }

    /** A failure for the model or the AI app: "Fehler: " and the reason. */
    public static function fail(string $reason): string
    {
        return __('Fehler: :reason', ['reason' => $reason]);
    }

    public static function failed(string $outcome): bool
    {
        return str_starts_with($outcome, self::fail(''));
    }

    /**
     * A failure from an exception: its message when it is meant for people,
     * otherwise a general one – what went wrong inside stays in the log and
     * never goes out to the AI provider or app.
     */
    public static function failure(Throwable $error): string
    {
        if ($error instanceof UserFacingException) {
            return self::fail($error->getMessage());
        }
        report($error);

        return self::fail(__('Das ging gerade nicht. Versuch es bitte noch einmal.'));
    }
}
