<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\Assistant\ConversationStore;
use App\Settings\InstanceSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The button at the bottom right and the chat panel of the AI-Assistant.
 *
 * The conversation itself runs through a stream of its own
 * (AssistantController), because the answer is read while it forms. This
 * component only delivers what opening needs: whether it is on, who answers,
 * and the history so far.
 */
final class Assistant extends Component
{
    public function render(InstanceSettings $settings, ConversationStore $conversations): View
    {
        $user = auth()->user();
        $provider = $settings->chatProvider();

        return view('livewire.assistant', [
            'allowed' => (bool) $user?->can('ai'),
            // Who answers, shown in the panel – people should know they talk to an AI and where their words go.
            'provider' => $provider?->label(),
            'model' => $settings->chatModel(),
            'external' => $provider?->isExternal() ?? true,
            'config' => [
                'configured' => $settings->assistantOn(),
                'dictation' => $settings->dictationOn(),
                'entries' => $user !== null ? $conversations->load((int) $user->getAuthIdentifier())->entries : [],
                'settingsUrl' => route('settings', ['bereich' => 'ai']),
            ],
        ]);
    }
}
