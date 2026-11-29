<?php

declare(strict_types=1);

use App\Enums\SelectionKind;
use App\Support\DropZone;
use App\Support\Ids;
use App\Support\Palette;
use App\Support\Selection;

it('makes short ids that pass its own check', function (): void {
    $id = Ids::make('nt_');

    expect($id)->toMatch('/^nt_[a-z0-9]{12,}$/')
        ->and(Ids::valid($id))->toBeTrue()
        ->and(Ids::make())->not->toBe(Ids::make());
});

it('accepts only harmless ids', function (?string $id, bool $valid): void {
    expect(Ids::valid($id))->toBe($valid);
})->with([
    'own id' => ['nt_lq2x3abc', true],
    'too short' => ['abc', false],
    'path' => ['../etc', false],
    'dot' => ['nt_1.php', false],
    'null' => [null, false],
]);

it('falls back to the default colour and icon', function (): void {
    expect(Palette::color('red'))->toBe('#FF3B30')
        ->and(Palette::color('nope'))->toBe(Palette::FOLDER_COLORS[Palette::DEFAULT_COLOR]['value'])
        ->and(Palette::color(null))->toBe(Palette::FOLDER_COLORS[Palette::DEFAULT_COLOR]['value'])
        ->and(Palette::isColor('teal'))->toBeTrue()
        ->and(Palette::isColor('#FF0000'))->toBeFalse()
        ->and(Palette::icon('pin'))->toBe('pin')
        ->and(Palette::icon('nope'))->toBe(Palette::DEFAULT_ICON);
});

it('parses the view in the address', function (?string $view, SelectionKind $kind, ?string $value): void {
    $selection = Selection::parse($view);

    expect($selection->kind)->toBe($kind)
        ->and($selection->value)->toBe($value)
        ->and(Selection::parse($selection->key()))->toEqual($selection);
})->with([
    'all' => ['all', SelectionKind::All, null],
    'pinned' => ['pinned', SelectionKind::Pinned, null],
    'tag' => ['tag:projekt:alt', SelectionKind::Tag, 'projekt:alt'],
    'folder' => ['folder:fd_1', SelectionKind::Folder, 'fd_1'],
    'unknown kind' => ['gibtsnicht', SelectionKind::All, null],
    'value missing' => ['folder', SelectionKind::All, null],
    'value not allowed' => ['trash:x', SelectionKind::All, null],
    'nothing' => [null, SelectionKind::All, null],
]);

it('answers what a selection is about', function (): void {
    $folder = Selection::folder('fd_1');

    expect($folder->key())->toBe('folder:fd_1')
        ->and($folder->folderId())->toBe('fd_1')
        ->and($folder->tag())->toBeNull()
        ->and($folder->is(SelectionKind::Folder))->toBeTrue()
        ->and($folder->is(SelectionKind::Folder, 'fd_2'))->toBeFalse()
        ->and(Selection::parse('tag:x')->tag())->toBe('x')
        ->and(Selection::parse('media')->listsNotes())->toBeFalse()
        ->and(Selection::parse('trash')->listsNotes())->toBeTrue();
});

it('tells drop zones apart', function (): void {
    expect(DropZone::parse('folder:fd_1')->folderId())->toBe('fd_1')
        ->and(DropZone::folder('fd_1'))->toEqual(DropZone::parse('folder:fd_1'))
        ->and(DropZone::parse('trash')->folderId())->toBeNull()
        ->and(DropZone::parse('trash')->isTrash())->toBeTrue()
        ->and(DropZone::parse('root-notes')->isTopLevelNotes())->toBeTrue()
        ->and(DropZone::parse('root-folders')->isTopLevelFolders())->toBeTrue()
        ->and(DropZone::parse('root-folders')->isTopLevelNotes())->toBeFalse();
});
