<?php

declare(strict_types=1);

use App\Livewire\Settings;
use App\Livewire\Settings\SystemPanel;
use App\Livewire\Sidebar;
use App\Livewire\Workspace;
use App\Models\User;
use App\Services\Update\UpdateCheck;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * Looking for new versions: it only tells, once a day, admins only – and
 * nothing is downloaded. The feed is faked; no test asks GitHub.
 */

const FEED = 'https://api.github.com/repos/example/snowfox/releases/latest';

/** GitHub's answer for a release with this tag. */
function githubRelease(string $tag): array
{
    return [
        'tag_name' => $tag,
        'url' => 'https://api.github.com/repos/example/snowfox/releases/1',
        'html_url' => 'https://github.com/example/snowfox/releases/tag/'.$tag,
    ];
}

beforeEach(function (): void {
    config(['notes.update_feed' => FEED, 'notes.version' => '2026-11-01.1200-aaaaaaa']);
    $this->withoutDefer();
});

it('tells admins about a newer version – in the sidebar and under System', function (): void {
    Http::fake([FEED => Http::response(githubRelease('v2026-11-02.0900-bbbbbbb'))]);
    $this->signIn();

    Livewire::test(Workspace::class);

    $latest = app(UpdateCheck::class)->available();
    expect($latest?->version)->toBe('2026-11-02.0900-bbbbbbb')
        ->and($latest?->url)->toBe('https://github.com/example/snowfox/releases/tag/v2026-11-02.0900-bbbbbbb');
    Livewire::test(Sidebar::class)->assertSeeHtml('update-dot');
    Livewire::test(Settings::class)->assertSee('Neue Fassung erschienen');
    Livewire::test(SystemPanel::class)
        ->assertSee('Neue Fassung erschienen')
        ->assertSeeHtml('href="https://github.com/example/snowfox/releases/tag/v2026-11-02.0900-bbbbbbb"');
    Http::assertSent(fn (Request $request): bool => $request->url() === FEED && $request->header('User-Agent') === ['Snowfox-Notes']);
});

it('says nothing about the running or an older version', function (string $tag): void {
    Http::fake([FEED => Http::response(githubRelease($tag))]);
    $this->signIn();

    Livewire::test(Workspace::class);

    expect(app(UpdateCheck::class)->available())->toBeNull();
    Livewire::test(Sidebar::class)->assertDontSeeHtml('update-dot');
    Livewire::test(SystemPanel::class)->assertDontSee('Neue Fassung erschienen');
})->with(['2026-11-01.1200-aaaaaaa', '2026-10-20.0800-ccccccc']);

it('looks at most once a day, and only when an admin opens the app', function (): void {
    Http::fake([FEED => Http::response(githubRelease('2026-11-02.0900-bbbbbbb'))]);

    $this->signIn(User::factory()->reader()->create());
    Livewire::test(Workspace::class);
    Http::assertNothingSent();

    $this->signIn(User::factory()->create());
    Livewire::test(Workspace::class);
    Livewire::test(Workspace::class);
    Http::assertSentCount(1);

    $this->travel(25)->hours();
    Livewire::test(Workspace::class);
    Http::assertSentCount(2);
});

it('never looks from a development build by itself', function (): void {
    config(['notes.version' => 'dev']);
    Http::fake();
    $this->signIn();

    Livewire::test(Workspace::class);

    Http::assertNothingSent();
});

it('stops looking once switched off and forgets what it found', function (): void {
    Http::fake([FEED => Http::response(githubRelease('2026-11-02.0900-bbbbbbb'))]);
    $this->signIn();
    Livewire::test(SystemPanel::class)->call('checkForUpdate')->assertSee('Fassung 2026-11-02.0900-bbbbbbb ist erschienen.');

    Livewire::test(SystemPanel::class)->call('setUpdateCheck', false)->assertDontSee('Neue Fassung erschienen');
    $this->travel(2)->days();
    Livewire::test(Workspace::class);

    Http::assertSentCount(1);
    expect(app(UpdateCheck::class)->latest())->toBeNull();
});

it('offers no looking at all without a feed', function (): void {
    config(['notes.update_feed' => '']);
    Http::fake();
    $this->signIn();

    Livewire::test(Workspace::class);
    Livewire::test(SystemPanel::class)->assertDontSee('Nach neuen Fassungen schauen');

    Http::assertNothingSent();
});

it('reports a feed that is away or talks nonsense, and keeps what it knew', function (): void {
    Http::fake([FEED => Http::sequence()
        ->push(githubRelease('2026-11-02.0900-bbbbbbb'))
        ->push('', 500)
        ->push(['tag_name' => '2026-11-03.0900-ddddddd', 'html_url' => 'javascript:alert(1)'])
        ->push(['tag_name' => '<script>', 'html_url' => 'https://example.com'])
        ->push([], 404)]);
    $this->signIn();
    $panel = Livewire::test(SystemPanel::class)->call('checkForUpdate');

    $panel->call('checkForUpdate')->assertSee('api.github.com hat die Frage abgelehnt (HTTP 500).');
    $panel->call('checkForUpdate')->assertSee('Die Antwort von api.github.com war nicht zu verstehen.');
    $panel->call('checkForUpdate')->assertSee('Die Antwort von api.github.com war nicht zu verstehen.');
    expect(app(UpdateCheck::class)->available()?->version)->toBe('2026-11-02.0900-bbbbbbb');

    $panel->call('checkForUpdate')->assertSee('Dort ist noch keine Fassung veröffentlicht.');
    expect(app(UpdateCheck::class)->available())->toBeNull();
});

it('reads a plain feed as well', function (): void {
    Http::fake([FEED => Http::response(['version' => '2026-11-05.1000-eeeeeee', 'url' => 'https://example.com/snowfox.zip'])]);
    $this->signIn();

    Livewire::test(SystemPanel::class)->call('checkForUpdate');

    expect(app(UpdateCheck::class)->available()?->url)->toBe('https://example.com/snowfox.zip');
});

it('is for admins only', function (): void {
    $this->signIn(User::factory()->writer()->create());

    Livewire::test(SystemPanel::class)->call('checkForUpdate')->assertForbidden();
});
