<?php

declare(strict_types=1);

use App\Livewire\Sidebar;
use App\Livewire\Workspace;
use App\Models\Folder;
use App\Models\Note;
use App\Models\User;
use App\Services\Notes\Mentions;
use App\Services\Notes\Notes;
use App\Support\AccountPreferences;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Preferences that follow the account from device to device. The browser
 * sends them (resources/js/stores/prefs.ts); the server keeps only what it
 * knows, renders them for the start script and applies start view and the
 * folder for new notes itself.
 */

it('keeps only known preferences and merges them with the stored ones', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('preferences'), ['theme' => 'dark', 'accent' => 'teal', 'fontSize' => 'xlarge', 'evil' => '<script>'])
        ->assertOk()->assertExactJson(['theme' => 'dark', 'accent' => 'teal']);
    $this->postJson(route('preferences'), ['theme' => 'neon', 'listPreview' => false, 'startView' => 'folder:../x'])
        ->assertOk()->assertExactJson(['theme' => 'dark', 'accent' => 'teal', 'listPreview' => false]);

    expect($user->refresh()->preferences)->toBe(['theme' => 'dark', 'accent' => 'teal', 'listPreview' => false]);
    $this->postJson(route('preferences'), ['theme' => str_repeat('x', 5000)])->assertStatus(413);

    // Back to the default: the key goes, so the account follows the instance again.
    $this->postJson(route('preferences'), ['accent' => null, 'synced' => true])
        ->assertOk()->assertExactJson(['theme' => 'dark', 'listPreview' => false, 'synced' => true]);
});

it('keeps only sidebar rows that can be hidden, in their own order', function (): void {
    $this->actingAs(User::factory()->create());

    $this->postJson(route('preferences'), ['sidebarHidden' => 'templates trash calendar  templates <b>'])
        ->assertOk()->assertExactJson(['sidebarHidden' => 'calendar templates']);
    $this->postJson(route('preferences'), ['sidebarHidden' => 'all trash'])
        ->assertOk()->assertExactJson(['sidebarHidden' => 'calendar templates']);
    $this->postJson(route('preferences'), ['sidebarHidden' => null])->assertOk()->assertExactJson([]);
});

it('remembers which news the account has seen – a release id, nothing else', function (): void {
    $this->actingAs(User::factory()->create());

    $this->postJson(route('preferences'), ['newsSeen' => '2026-11-04'])->assertOk()->assertExactJson(['newsSeen' => '2026-11-04']);
    $this->postJson(route('preferences'), ['newsSeen' => '<script>'])->assertOk()->assertExactJson(['newsSeen' => '2026-11-04']);
});

it('marks every row that can be hidden in the sidebar', function (): void {
    $this->actingAs(User::factory()->create());

    $html = (string) $this->get('/')->assertOk()->getContent();
    foreach (AccountPreferences::SIDEBAR_ROWS as $row) {
        // The inbox only appears once there are several people – one person has nobody to receive from.
        if ($row !== 'inbox') {
            expect($html)->toContain('data-row="'.$row.'"');
        }
    }
});

it('shows what is new in the inbox as a badge – and no counts at calendar, templates and media', function (): void {
    $me = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($me);
    app(Mentions::class)->call(app(Notes::class)->create(null, 'Für dich', 'Schau mal'), $other->id, $me->id);

    $html = Livewire::test(Sidebar::class, ['view' => 'all'])->html();
    expect($html)->toContain('row__count--badge">1</span>')
        ->and(substr_count($html, 'row__count--badge'))->toBe(1);
    foreach (['calendar', 'templates', 'media'] as $row) {
        expect($html)->toMatch('/data-row="'.$row.'"(?:(?!<\/button>).)*<span class="row__count"><\/span>/s');
    }
});

it('needs a signed-in account', function (): void {
    $this->postJson(route('preferences'), ['theme' => 'dark'])->assertUnauthorized();
});

it('hands the account preferences to the page before any script runs', function (): void {
    $user = User::factory()->create(['preferences' => ['theme' => 'dark', 'typeface' => 'literata']]);

    $html = (string) $this->actingAs($user)->get('/')->assertOk()->getContent();
    preg_match('/<html[^>]* data-prefs="([^"]*)"/', $html, $match);
    expect(json_decode(html_entity_decode($match[1] ?? ''), true))->toBe(['theme' => 'dark', 'typeface' => 'literata']);

    auth()->logout();
    $this->get(route('login'))->assertDontSee('data-prefs', false);
});

/** The workspace as opened from an address – with `?ansicht=…` or without. */
function openWorkspace(?string $view = null): Testable
{
    return Livewire::withQueryParams($view !== null ? ['ansicht' => $view] : [])->test(Workspace::class);
}

it('opens the workspace where the person likes to start – unless the address says otherwise', function (): void {
    $folder = Folder::factory()->create();
    $this->actingAs(User::factory()->create(['preferences' => ['startView' => 'folder:'.$folder->id]]));

    openWorkspace()->assertSet('view', 'folder:'.$folder->id);
    openWorkspace('pinned')->assertSet('view', 'pinned');

    $folder->delete();
    openWorkspace()->assertSet('view', 'all');
});

it('puts new notes into the chosen folder when no folder is open', function (): void {
    $chosen = Folder::factory()->create();
    $open = Folder::factory()->create();
    $this->actingAs(User::factory()->create(['preferences' => ['defaultFolder' => $chosen->id]]));

    openWorkspace()->call('createNote');
    expect(Note::where('folder_id', $chosen->id)->count())->toBe(1);

    openWorkspace('folder:'.$open->id)->call('createNote');
    expect(Note::where('folder_id', $open->id)->count())->toBe(1);

    $chosen->delete();
    openWorkspace()->call('createNote');
    expect(Note::whereNull('folder_id')->count())->toBe(1);
});
