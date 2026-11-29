<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * Reads the export of one app (App\Enums\ImportSource).
 *
 * Two steps, because a large export does not fit into one request:
 * `plan()` lists every note once – quickly, without converting anything –
 * and `read()` then turns one planned note into Markdown, a few dozen per
 * request (App\Services\Import\Importer).
 */
interface ImportReader
{
    /**
     * The notes in the export, in the order they are imported.
     *
     * @return list<PlannedNote>
     */
    public function plan(ImportContext $context): array;

    public function read(PlannedNote $note, ImportContext $context): ImportedNote;
}
