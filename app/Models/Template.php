<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPrefixedId;
use Database\Factories\TemplateFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Template for new notes – for one note, or a structure: a folder with
 * subfolders and notes, created together. Title, content and folder may carry
 * placeholders (`{{datum}}`, `{{kw}}` …), see App\Support\Text\Placeholders.
 * Templates are for the whole instance – everyone who writes uses them.
 *
 * `structure` holds a structure's folders (the root as empty path) and notes;
 * `key` is what links between its notes name. Null for a template of one note.
 *
 * @property string $id
 * @property string $name
 * @property string $description
 * @property string $category
 * @property string $title
 * @property string $markdown
 * @property list<string> $tags
 * @property string $folder where its notes go; for a structure the name of the folder it creates
 * @property array{folders: list<array{path: list<string>, icon: string}>, notes: list<array{key: string, path: list<string>, title: string, markdown: string, tags: list<string>}>}|null $structure
 * @property string|null $package the package it came from
 * @property string|null $package_key its key within that package
 * @property string|null $draft_note_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'description', 'category', 'title', 'markdown', 'tags', 'folder', 'structure', 'package', 'package_key', 'draft_note_id'])]
#[DateFormat('Y-m-d H:i:s.v')]
class Template extends Model
{
    /** @use HasFactory<TemplateFactory> */
    use HasFactory, HasPrefixedId;

    public const ID_PREFIX = 'tp_';

    /** As the table has them – a template made in code reads the same before it is loaded again. */
    protected $attributes = ['title' => '', 'markdown' => '', 'description' => '', 'category' => '', 'folder' => ''];

    protected function casts(): array
    {
        return ['tags' => 'array', 'structure' => 'array'];
    }

    public function isStructure(): bool
    {
        return $this->structure !== null;
    }

    /** Everything it holds as text – for the files it references (App\Services\Notes\Housekeeping). */
    public function allMarkdown(): string
    {
        return implode("\n", [$this->markdown, ...array_column($this->structure['notes'] ?? [], 'markdown')]);
    }
}
