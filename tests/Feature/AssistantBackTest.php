<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Livewire\Settings\AssistantPanel;
use App\Livewire\Settings\TextRecognitionPanel;
use App\Models\User;
use App\Settings\InstanceSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

it('gives the permission back to an instance that ran a release without the assistant', function (): void {
    Schema::table('users', function (Blueprint $table): void {
        $table->dropColumn('can_use_ai');
    });

    $migration = require database_path('migrations/2026_11_07_000001_restore_assistant_permission.php');
    $migration->up();

    expect(User::factory()->writer()->create()->fresh()?->mayUseAi())->toBeTrue();
});

it('leaves the permission alone where it never went away', function (): void {
    $user = User::factory()->writer()->create(['can_use_ai' => false]);

    $migration = require database_path('migrations/2026_11_07_000001_restore_assistant_permission.php');
    $migration->up();

    expect($user->fresh()?->mayUseAi())->toBeFalse();
});

it('forgets the Mistral key from text recognition, the way the button asks for it', function (): void {
    $settings = app(InstanceSettings::class);
    $settings->setSecret(AiProvider::Mistral, 'test-key');
    $settings->setSecret(AiProvider::Openai, 'other-key');

    Livewire::actingAs(User::factory()->create())
        ->test(TextRecognitionPanel::class)
        ->call('forgetKey', AiProvider::Mistral->value)
        ->assertOk();

    expect($settings->hasSecret(AiProvider::Mistral))->toBeFalse()
        ->and($settings->hasSecret(AiProvider::Openai))->toBeTrue();
});

it('shows only the choice of service while everything is off', function (): void {
    Livewire::actingAs(User::factory()->create())
        ->test(AssistantPanel::class)
        ->assertSee('Ausgeschaltet. Niemand sieht den AI-Assistant')
        ->assertDontSee('DeepSeek')
        ->assertDontSee('Schlüssel für OpenAI');
});

it('asks for the key of the chosen service and lists its models', function (): void {
    Http::fake(['api.mistral.ai/v1/models' => Http::response(['data' => [['id' => 'mistral-medium-latest'], ['id' => 'mistral-small-latest']]])]);

    Livewire::actingAs(User::factory()->create())
        ->test(AssistantPanel::class)
        ->call('setChatProvider', 'mistral')
        ->assertSet('chatModel', 'mistral-medium-latest')
        ->assertSee('Trag unten den Schlüssel für Mistral ein.')
        ->set('mistralKey', 'my-key')
        ->call('testAccess', 'mistral')
        ->assertSet('mistralKey', '')
        ->assertSee('Mistral antwortet und bietet 2 Modelle an.')
        ->assertSeeHtml('<option value="mistral-small-latest">');

    expect(app(InstanceSettings::class)->secret(AiProvider::Mistral))->toBe('my-key')
        ->and(app(InstanceSettings::class)->assistantOn())->toBeTrue();
});

it('stores a model of its own and goes back to the default when emptied', function (): void {
    app(InstanceSettings::class)->setSecret(AiProvider::Openai, 'key');
    $panel = Livewire::actingAs(User::factory()->create())
        ->test(AssistantPanel::class)
        ->call('setChatProvider', 'openai')
        ->set('chatModel', ' gpt-6-astra ');

    expect(app(InstanceSettings::class)->chatModel())->toBe('gpt-6-astra');

    // Emptied, OpenAI has no model again – there is none built in.
    $panel->set('chatModel', '')->assertSet('chatModel', '')->assertSee('Noch kein Modell gewählt.');
});

it('takes only http and https addresses for an own server', function (): void {
    Http::fake(['localhost:11434/*' => Http::response(['data' => [['id' => 'llama3.1']]])]);
    $panel = Livewire::actingAs(User::factory()->create())
        ->test(AssistantPanel::class)
        ->call('setChatProvider', 'local')
        ->set('localUrl', 'file:///etc/passwd')
        ->call('saveLocalUrl')
        ->assertHasErrors('localUrl');

    expect(app(InstanceSettings::class)->localUrl())->toBeNull();

    $panel->set('localUrl', 'http://localhost:11434/v1/')->call('saveLocalUrl')->assertHasNoErrors();
    expect(app(InstanceSettings::class)->localUrl())->toBe('http://localhost:11434/v1');
});

it('keeps the services and keys away from everyone but admins', function (): void {
    Livewire::actingAs(User::factory()->writer()->create())
        ->test(AssistantPanel::class)
        ->call('setChatProvider', 'openai')
        ->assertForbidden();

    expect(app(InstanceSettings::class)->chatProvider())->toBeNull();
});
