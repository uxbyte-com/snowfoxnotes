<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Livewire\Events;
use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Models\Note;
use App\Models\User;
use App\Services\Notes\Keywords;
use App\Services\Search\Search;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** OpenAI's streamed answer carrying the keywords as JSON. */
function keywordAnswer(array $keywords): string
{
    $content = json_encode(['keywords' => $keywords]);

    return 'data: '.json_encode(['choices' => [['delta' => ['content' => $content]]]])."\n\ndata: [DONE]\n\n";
}

function fakeKeywords(array $keywords): void
{
    Http::fake(['api.openai.com/*' => Http::response(keywordAnswer($keywords), 200, ['Content-Type' => 'text/event-stream'])]);
}

function longNote(array $attributes = []): Note
{
    return Note::factory()->create([
        'title' => 'Mietvertrag Berlin',
        'markdown' => 'Treffen mit Frau Schulz von der Hausverwaltung Nordlicht am Montag. Die Kaution für die Wohnung in Kreuzberg wird überwiesen, Übergabe im März.',
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    config(['services.openai.key' => 'env-key', 'services.keywords.model' => 'gpt-test']);
    $this->signIn();
});

it('reads the keywords out of JSON, a plain list or a fenced answer', function (): void {
    expect(Keywords::parse('{"keywords": ["Berlin", "Mietvertrag", "berlin", "#Kaution", "x"]}'))->toBe(['Berlin', 'Mietvertrag', 'Kaution'])
        ->and(Keywords::parse("- Frau Schulz\n- Hausverwaltung Nordlicht"))->toBe(['Frau Schulz', 'Hausverwaltung Nordlicht'])
        ->and(Keywords::parse("```json\n[\"Kreuzberg\"]\n```"))->toBe(['Kreuzberg'])
        ->and(Keywords::parse('{"keywords": ["Siemens", "Risiken: Datenmigration, Datenschutz (DSB)"]}'))->toBe(['Siemens'])
        ->and(Keywords::parse(json_encode(['keywords' => range('a', 'z')])))->toBe([])
        ->and(count(Keywords::parse(json_encode(['keywords' => array_map(fn (int $i): string => "Wort {$i}", range(1, 20))]))))->toBe(8);
});

it('takes the OpenAI key from the environment while none is stored', function (): void {
    expect(app(Keywords::class)->enabled())->toBeTrue()
        ->and(app(InstanceSettings::class)->secret(AiProvider::Openai))->toBe('env-key');

    app(InstanceSettings::class)->setSecret(AiProvider::Openai, 'stored-key');

    expect(app(InstanceSettings::class)->secret(AiProvider::Openai))->toBe('stored-key');
});

it('stays off without a key or when switched off', function (): void {
    config(['services.openai.key' => null]);
    expect(app(Keywords::class)->enabled())->toBeFalse();

    config(['services.openai.key' => 'env-key', 'services.keywords.enabled' => false]);
    expect(app(Keywords::class)->enabled())->toBeFalse();
});

it('picks keywords while writing, finds the note by them and leaves the note itself alone', function (): void {
    fakeKeywords(['Hausverwaltung Nordlicht', 'Kreuzberg', 'Kaution']);
    $note = longNote();
    $revision = $note->revision;
    $updated = $note->updated_at?->toJSON();

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->call('refreshKeywords', $note->id)
        ->assertSee('Hausverwaltung Nordlicht')
        ->assertSee('Kreuzberg');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.openai.com/v1/chat/completions'
        && $request['model'] === 'gpt-test'
        && $request['response_format'] === ['type' => 'json_object']
        && $request->hasHeader('Authorization', 'Bearer env-key')
        && str_contains((string) $request['messages'][1]['content'], 'Frau Schulz'));

    $note->refresh();
    expect($note->keywords())->toBe(['Hausverwaltung Nordlicht', 'Kreuzberg', 'Kaution'])
        ->and($note->revision)->toBe($revision)
        ->and($note->updated_at?->toJSON())->toBe($updated)
        // "Nordlicht" stands only in the keywords' order of words, "Kaution" in the text – both find it.
        ->and(app(Search::class)->matchingIds('Kaution'))->toContain($note->id)
        ->and(Note::query()->whereKey($note->id)->value('keywords_source'))->not->toBeNull();
});

it('finds a note by a keyword that is not in its text', function (): void {
    fakeKeywords(['Wohnungssuche']);
    $note = longNote();

    app(Keywords::class)->refresh($note);

    expect(app(Search::class)->matchingIds('Wohnungssuche'))->toBe([$note->id]);
});

it('sends an unchanged note only once', function (): void {
    fakeKeywords(['Kreuzberg']);
    $note = longNote();

    app(Keywords::class)->refresh($note);
    app(Keywords::class)->refresh($note->fresh());

    Http::assertSentCount(1);
});

it('asks again once the text changed', function (): void {
    fakeKeywords(['Kreuzberg']);
    $note = longNote();
    app(Keywords::class)->refresh($note);

    $note->update(['markdown' => $note->markdown.' Außerdem: Umzugsfirma Blitz beauftragen.']);
    app(Keywords::class)->refresh($note->fresh());

    Http::assertSentCount(2);
});

it('sends nothing for a short note and drops keywords that no longer fit', function (): void {
    fakeKeywords(['Kreuzberg']);
    $note = longNote();
    app(Keywords::class)->refresh($note);

    $note->update(['title' => '', 'markdown' => 'Kurz.']);
    app(Keywords::class)->refresh($note->fresh());

    Http::assertSentCount(1);
    expect($note->fresh()?->keywords())->toBe([]);
});

it('sends nothing for an account without AI permission', function (): void {
    fakeKeywords(['Kreuzberg']);
    $this->signIn(User::factory()->writer()->withoutAi()->create());
    $note = longNote();

    Livewire::test(NoteEditor::class, ['note' => $note->id])->call('refreshKeywords', $note->id);

    Http::assertNothingSent();
    expect($note->keywords())->toBe([]);
});

it('keeps writing when OpenAI fails', function (): void {
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'nope']], 500)]);
    $note = longNote();

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->call('refreshKeywords', $note->id)
        ->assertOk();

    expect($note->keywords())->toBe([]);
});

it('brakes the requests per account', function (): void {
    config(['services.keywords.per_minute' => 1]);
    fakeKeywords(['Kreuzberg']);
    $first = longNote();
    $second = longNote(['title' => 'Anderes']);

    app(Keywords::class)->refresh($first, 'acc');
    app(Keywords::class)->refresh($second, 'acc');

    Http::assertSentCount(1);
});

it('searches all notes for a clicked keyword', function (): void {
    $note = longNote();

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->call('searchKeyword', 'Kreuzberg')
        ->assertDispatched(Events::SEARCH_NOTES, query: 'Kreuzberg');

    Livewire::test(NoteList::class)
        ->dispatch(Events::SEARCH_NOTES, query: 'Kreuzberg')
        ->assertSet('search', 'Kreuzberg')
        ->assertSet('everywhere', true);
});

it('forgets the keywords of a note deleted for good', function (): void {
    fakeKeywords(['Kreuzberg']);
    $note = longNote();
    app(Keywords::class)->refresh($note);

    $note->forceDelete();

    expect(DB::table('note_keywords')->count())->toBe(0);
});

it('takes a keyword away with the X – out of sight and out of the search', function (): void {
    fakeKeywords(['Wohnungssuche', 'Kreuzberg']);
    $note = longNote();
    app(Keywords::class)->refresh($note);

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->assertSee('Schlagwort Wohnungssuche entfernen')
        ->call('removeKeyword', 'Wohnungssuche')
        ->assertDontSee('Nach „Wohnungssuche“ suchen')
        ->assertSee('Kreuzberg');

    expect($note->keywords())->toBe(['Kreuzberg'])
        ->and(app(Search::class)->matchingIds('Wohnungssuche'))->toBe([]);
});

it('does not bring a removed keyword back when the note changes', function (): void {
    fakeKeywords(['Wohnungssuche', 'Kreuzberg']);
    $note = longNote();
    app(Keywords::class)->refresh($note);
    app(Keywords::class)->dismiss($note, 'Wohnungssuche');

    $note->update(['markdown' => $note->markdown.' Umzugsfirma Blitz beauftragen.']);
    app(Keywords::class)->refresh($note->fresh());

    expect($note->keywords())->toBe(['Kreuzberg']);
    Http::assertSent(fn (Request $request): bool => str_contains((string) $request['messages'][0]['content'], 'abgelehnt, nimm sie nicht: Wohnungssuche'));
});

it('lets readers see keywords but not remove them', function (): void {
    fakeKeywords(['Kreuzberg']);
    $note = longNote();
    app(Keywords::class)->refresh($note);
    $this->signIn(User::factory()->reader()->create());

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->assertSee('Kreuzberg')
        ->assertDontSee('Schlagwort Kreuzberg entfernen')
        ->call('removeKeyword', 'Kreuzberg');

    expect($note->keywords())->toBe(['Kreuzberg']);
});
