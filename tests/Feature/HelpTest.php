<?php

declare(strict_types=1);

use App\Enums\HelpChapter;
use App\Enums\Language;
use App\Livewire\Help;
use App\Models\Mention;
use App\Models\Note;
use App\Models\Template;
use App\Models\User;
use App\Settings\InstanceSettings;
use Database\Seeders\ShowcaseSeeder;

// A German instance – test requests ask for English (Accept-Language) and would get it on a fresh one.
beforeEach(fn () => app(InstanceSettings::class)->setLanguage(Language::German));

it('shows every chapter of the manual to every role', function (string $role): void {
    $this->signIn(User::factory()->{$role}()->create());

    $response = $this->get(route('help'))->assertOk()->assertSee('So funktioniert Snowfox Notes');

    foreach (HelpChapter::cases() as $chapter) {
        $response->assertSee('id="'.$chapter->value.'"', false)->assertSee($chapter->title());
    }
})->with(['admin', 'writer', 'reader']);

it('shows the English manual to an account that speaks English', function (): void {
    $this->signIn(User::factory()->create(['preferences' => ['language' => 'en']]));

    $this->get(route('help'))->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertSee('How Snowfox Notes works')
        ->assertSee('The app has three columns.')
        ->assertSee('Do I have to press “Save” anywhere?')
        ->assertDontSee('Die App besteht aus drei Spalten.')
        ->assertSee('id="'.HelpChapter::Writing->value.'"', false);
});

it('has an English version of every chapter', function (): void {
    foreach (HelpChapter::cases() as $chapter) {
        expect(resource_path('views/livewire/help/en/'.$chapter->value.'.blade.php'))->toBeFile();
    }

    expect(Help::chapterViews(Language::English))->each->toStartWith('livewire.help.en.')
        ->and(Help::chapterViews(Language::German))->each->not->toStartWith('livewire.help.en.');
});

it('only links to chapters that exist and shows the same screenshots in English', function (): void {
    $this->signIn();
    preg_match_all('#/help/([\w-]+\.webp)#', (string) $this->get(route('help'))->getContent(), $german);

    $this->signIn(User::factory()->create(['preferences' => ['language' => 'en']]));
    $html = (string) $this->get(route('help'))->getContent();
    preg_match_all('#/help/([\w-]+\.webp)#', $html, $english);
    expect($english[1])->toBe($german[1]);

    preg_match_all('/href="#([\w-]+)"/', $html, $anchors);
    $chapters = array_map(fn (HelpChapter $chapter): string => $chapter->value, HelpChapter::cases());
    expect(array_diff(array_unique($anchors[1]), $chapters))->toBe([]);
});

it('links every role to the source code, as the AGPL asks', function (string $role): void {
    config(['notes.source_url' => 'https://example.org/mein-snowfox']);
    $this->signIn(User::factory()->{$role}()->create());

    $this->get(route('help'))->assertOk()
        ->assertSee('GNU AGPL 3.0')
        ->assertSee('href="https://example.org/mein-snowfox"', false);
})->with(['admin', 'writer', 'reader']);

it('only shows screenshots that exist and only links to chapters that exist', function (): void {
    $this->signIn();
    $html = $this->get(route('help'))->getContent();

    preg_match_all('#/help/([\w-]+\.webp)#', (string) $html, $images);
    expect($images[1])->not->toBeEmpty();
    foreach (array_unique($images[1]) as $image) {
        expect(public_path('help/'.$image))->toBeFile();
    }

    preg_match_all('/href="#([\w-]+)"/', (string) $html, $anchors);
    $chapters = array_map(fn (HelpChapter $chapter): string => $chapter->value, HelpChapter::cases());
    expect(array_diff(array_unique($anchors[1]), $chapters))->toBe([]);
});

it('is reachable from the sidebar and the settings', function (): void {
    $this->signIn();

    $this->get('/')->assertSee(route('help'), false);
    $this->get(route('settings'))->assertSee(route('help'), false);
});

it('takes every screenshot of the manual with the screenshot script', function (): void {
    $this->signIn();
    preg_match_all('#/help/([\w-]+)\.webp#', (string) $this->get(route('help'))->getContent(), $images);
    $script = (string) file_get_contents(base_path('scripts/help-screenshots.mjs'));

    foreach (array_unique($images[1]) as $name) {
        expect($script)->toContain("'{$name}'");
    }
});

it('builds the showcase collection the screenshots are taken of', function (): void {
    $this->seed(ShowcaseSeeder::class);

    expect(User::pluck('name')->sort()->values()->all())->toBe(['Dennis', 'Lea', 'Uwe'])
        ->and(Note::where('title', 'Relaunch Website')->firstOrFail()->versions()->count())->toBeGreaterThan(0)
        ->and(Note::where('title', 'Mietvertrag Musterstraße 12')->firstOrFail()->isPdf())->toBeTrue()
        ->and(Note::onlyTrashed()->pluck('title')->all())->toBe(['Alte Einkaufsliste'])
        ->and(Template::where('name', 'Meeting-Protokoll')->exists())->toBeTrue()
        ->and(Mention::count())->toBe(1);
});
