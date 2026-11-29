<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Models\User;
use App\Services\Mcp\AccessTokens;
use App\Settings\InstanceSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Settings → Verbindungen: one's own access keys for AI apps (MCP). Everyone
 * may have keys – a reader's keys only ever read.
 */
#[RequiresRole(Role::Reader)]
final class ConnectionsPanel extends Component
{
    use ReportsOutcome;

    public string $newName = '';

    public bool $newCanWrite = false;

    /**
     * The key just issued. Not a public property: it only lives for the answer
     * that shows it and never travels along in the component's state – the next
     * action of any kind and it is gone.
     */
    private ?string $issued = null;

    public function create(AccessTokens $tokens, InstanceSettings $settings): void
    {
        if (! $settings->mcpEnabled()) {
            $this->fail(__('MCP ist auf dieser Instanz ausgeschaltet.'));

            return;
        }
        try {
            [$token, $this->issued] = $tokens->issue($this->user(), $this->newName, $this->newCanWrite);
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());

            return;
        }
        $this->reset('newName', 'newCanWrite');
        $this->succeed(__('Schlüssel „:name“ erstellt. Kopiere ihn jetzt – er wird nur dieses eine Mal gezeigt.', ['name' => $token->name]));
    }

    /** Only one's own keys – the id alone does not reach anyone else's. */
    public function revoke(string $id): void
    {
        $token = $this->user()->accessTokens()->find($id);
        if ($token === null) {
            return;
        }
        $token->delete();
        $this->succeed(__('Verbindung „:name“ getrennt. Die App kommt nicht mehr herein.', ['name' => $token->name]));
    }

    /** Hides the key – any round trip does, since it is not kept. */
    public function dismissIssued(): void {}

    public function render(InstanceSettings $settings): View
    {
        return view('livewire.settings.connections', [
            'user' => $this->user(),
            'issued' => $this->issued,
            'enabled' => $settings->mcpEnabled(),
            'tokens' => $this->user()->accessTokens()->latest()->get(),
            'endpoint' => route('mcp'),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
