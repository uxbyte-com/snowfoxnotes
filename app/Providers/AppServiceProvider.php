<?php

declare(strict_types=1);

namespace App\Providers;

use App\Livewire\Authorization\LivewireAccessControl;
use App\Models\User;
use App\Services\Notes\Keywords;
use App\Settings\Branding;
use App\Settings\InstanceSettings;
use App\Support\InstanceKey;
use App\Support\Locale;
use App\View\Composers\ClientBootstrap;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // No APP_KEY in the .env (a published package brings none): the instance's own, from storage/.
        if ((string) config('app.key') === '') {
            config(['app.key' => InstanceKey::load(InstanceKey::path())]);
        }
    }

    public function boot(): void
    {
        // A field missing from a model's #[Fillable] fails loudly in tests instead of vanishing.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Gate::define('write', fn (User $user): bool => $user->canWrite());
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());
        // The AI-Assistant is off until an admin chooses a service – then it is for whoever may use it.
        Gate::define('ai', fn (User $user): bool => $user->mayUseAi() && $this->app->make(InstanceSettings::class)->assistantOn());
        // Keywords go to OpenAI whichever service answers in the AI-Assistant – the same permission, its own switch.
        Gate::define('keywords', fn (User $user): bool => $user->mayUseAi() && $user->canWrite() && $this->app->make(Keywords::class)->enabled());

        // The same rules for every Livewire action and property, deny by default.
        LivewireAccessControl::install();

        View::composer(['layouts.app', 'offline', 'oauth.page'], ClientBootstrap::class);
        // How the instance presents itself (App\Settings\Branding) – for the views that show it, instead of each fetching it.
        View::composer(
            ['layouts.head', 'layouts.partials.*', 'livewire.help', 'livewire.share-target', 'livewire.sign-in'],
            fn (ViewContract $view) => $view->with('branding', app(Branding::class)),
        );

        // The browser reads resources as plain objects, without a `data` envelope.
        JsonResource::withoutWrapping();

        // Artisan has no session and no account: commands speak the instance's language. Before the
        // database exists (installing, migrating) there is none to read – then it stays the default.
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            $this->app->booted(fn () => rescue(fn () => Locale::apply(Locale::for(null)), report: false));
        }
    }
}
