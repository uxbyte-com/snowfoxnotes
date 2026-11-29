<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Role;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Models\AccessToken;
use App\Settings\InstanceSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → MCP-Server: whether AI apps may connect at all, and every key of
 * every account – an admin can take any of them back. Admins only.
 */
#[RequiresRole(Role::Admin)]
final class McpPanel extends Component
{
    use ReportsOutcome;

    public function setEnabled(InstanceSettings $settings, bool $enabled): void
    {
        $settings->setMcpEnabled($enabled);
        $this->succeed($enabled
            ? __('MCP ist an. Jedes Konto legt sich unter Einstellungen → Verbindungen eigene Schlüssel an.')
            : __('MCP ist aus. Verbundene KI-Apps kommen nicht mehr herein; die Schlüssel bleiben für später.'));
    }

    public function revoke(string $id): void
    {
        $token = AccessToken::with('user')->find($id);
        if ($token === null) {
            return;
        }
        $token->delete();
        $this->succeed(__('Verbindung „:name“ von :person getrennt.', ['name' => $token->name, 'person' => $token->user->name]));
    }

    public function render(InstanceSettings $settings): View
    {
        return view('livewire.settings.mcp', [
            'enabled' => $settings->mcpEnabled(),
            'tokens' => AccessToken::with('user')->latest()->get(),
            'endpoint' => route('mcp'),
        ]);
    }
}
