<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\Role;
use App\Enums\SettingsCategory;
use App\Livewire\Authorization\RequiresRole;
use App\Models\Folder;
use App\Models\Template;
use App\Models\User;
use App\Services\Mail\InstanceMailer;
use App\Services\Notes\FolderTree;
use App\Services\Push\Vapid;
use App\Services\Update\UpdateCheck;
use App\Services\Update\Updater;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The settings – a page of its own instead of the three columns: the list of
 * sections and the selected one (a component per section in
 * App\Livewire\Settings).
 *
 * What lands on the server here applies to everyone: accounts, invite code,
 * trash period, the assistant's keys and models. Appearance, reading and
 * accessibility are a device matter and stay in the browser.
 */
#[Layout('layouts.app')]
#[RequiresRole(Role::Reader)]
final class Settings extends Component
{
    #[Url(as: 'bereich', except: 'account')]
    public string $category = 'account';

    public function mount(Updater $updater): void
    {
        // Templates moved out of the settings into a gallery of their own – old links still find them.
        if ($this->category === 'templates') {
            $this->redirect(route('home', ['ansicht' => 'templates']));

            return;
        }
        // After an update the System section reports how it went.
        $requested = $updater->hasResult() ? SettingsCategory::System->value : $this->category;
        $this->category = SettingsCategory::resolve($requested, $this->user())->value;
    }

    public function show(string $category): void
    {
        $this->category = SettingsCategory::resolve($category, $this->user())->value;
    }

    public function render(UpdateCheck $updates): View
    {
        $user = $this->user();
        $active = SettingsCategory::resolve($this->category, $user);

        return view('livewire.settings', [
            'user' => $user,
            'newVersion' => $user->isAdmin() && $updates->available() !== null,
            'groups' => SettingsCategory::groupedFor($user),
            'active' => $active,
            // Start view and default folder offer every folder, by its path.
            'folders' => $active === SettingsCategory::Workflow ? self::folderPaths() : [],
            // Daily notes start from a template of one note – a whole structure would be too much for a day.
            'dailyTemplates' => $active === SettingsCategory::Workflow
                ? Template::whereNull('structure')->orderBy('name')->pluck('name', 'id')->all()
                : [],
            // The morning reminder: the key a device subscribes to push with, and whether a mail can come at all.
            'reminders' => $active === SettingsCategory::Workflow ? [
                'pushKey' => app(Vapid::class)->publicKey(),
                'email' => $user->hasConfirmedEmail() ? $user->email : null,
                'mail' => app(InstanceMailer::class)->available(),
            ] : null,
        ])->title(__('Einstellungen – Snowfox Notes'));
    }

    /** @return array<string, string> id => "Projekte › Website", in tree order */
    private static function folderPaths(): array
    {
        $tree = FolderTree::load();

        return $tree->all()->mapWithKeys(fn (Folder $folder): array => [$folder->id => $tree->path($folder->id)])->sort()->all();
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
