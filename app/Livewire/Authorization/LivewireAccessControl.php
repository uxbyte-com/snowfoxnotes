<?php

declare(strict_types=1);

namespace App\Livewire\Authorization;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Features\SupportEvents\SupportEvents;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Throwable;

use function Livewire\before;

/**
 * Who may do what in Livewire – decided on the server, deny by default.
 *
 * - **Admin** may do everything.
 * - **User** may do everything a component allows writers (its default).
 * - **Reader** only reads: only actions and properties marked
 *   `#[Allow(Role::Reader)]`.
 *
 * Whoever adds a new writing action has nothing to lock – it is locked
 * already. The interface only hides what is forbidden. Events from the
 * browser are judged by the method that listens to them.
 */
final class LivewireAccessControl
{
    /** Livewire's own actions that change nothing. */
    private const HARMLESS = ['$refresh', '$commit'];

    /** @var array<string, Role> */
    private static array $required = [];

    /** @var array<string, bool> */
    private static array $needsAi = [];

    public static function install(): void
    {
        // `before`: Livewire runs event listeners in its own call hook already –
        // the check has to come before it, not after.
        before('call', function (Component $component, string $method, array $params): void {
            if (! self::allowsCall(Auth::user(), $component, $method, $params)) {
                throw new AuthorizationException(self::denied());
            }
        });
        before('update', function (Component $component, string $path): void {
            if (! self::allowsUpdate(Auth::user(), $component, $path)) {
                throw new AuthorizationException(self::denied());
            }
        });
    }

    private static function denied(): string
    {
        return __('Dafür fehlt diesem Konto das Recht.');
    }

    /** @param  array<int, mixed>  $params */
    public static function allowsCall(?User $user, Component $component, string $method, array $params = []): bool
    {
        // Without signing in there is only the sign-in page – it handles itself.
        if ($user === null || $user->isAdmin() || in_array($method, self::HARMLESS, true)) {
            return true;
        }
        if ($method === '__dispatch') {
            $method = self::listenerOf($component, $params[0] ?? null);
            if ($method === null) {
                return false;
            }
            if (in_array($method, self::HARMLESS, true)) {
                return true;
            }
        }
        if (! method_exists($component, $method)) {
            return false;
        }
        if (self::needsAi($component, $method) && ! $user->can('ai')) {
            return false;
        }

        return self::satisfies($user, self::requiredFor($component, new ReflectionMethod($component, $method)));
    }

    public static function allowsUpdate(?User $user, Component $component, string $path): bool
    {
        if ($user === null || $user->isAdmin()) {
            return true;
        }
        $property = explode('.', $path)[0];
        if (! property_exists($component, $property)) {
            return false;
        }

        return self::satisfies($user, self::requiredFor($component, new ReflectionProperty($component, $property)));
    }

    private static function satisfies(User $user, Role $required): bool
    {
        return match ($required) {
            Role::Admin => $user->isAdmin(),
            Role::User => $user->canWrite(),
            Role::Reader => true,
        };
    }

    private static function requiredFor(Component $component, ReflectionMethod|ReflectionProperty $member): Role
    {
        // Methods and properties are cached apart – one of each may share a name.
        $key = $component::class.($member instanceof ReflectionMethod ? '::' : '::$').$member->getName();
        if (isset(self::$required[$key])) {
            return self::$required[$key];
        }
        $allow = $member->getAttributes(Allow::class)[0] ?? null;

        return self::$required[$key] = $allow?->newInstance()->role ?? self::componentDefault($component);
    }

    private static function componentDefault(Component $component): Role
    {
        $attribute = (new ReflectionClass($component))->getAttributes(RequiresRole::class)[0] ?? null;

        return $attribute?->newInstance()->role ?? Role::User;
    }

    private static function needsAi(Component $component, string $method): bool
    {
        $key = $component::class.'::'.$method;

        return self::$needsAi[$key] ??= (new ReflectionMethod($component, $method))->getAttributes(RequiresAi::class) !== [];
    }

    /** The method that listens to a browser event – null when nobody does. */
    private static function listenerOf(Component $component, mixed $event): ?string
    {
        if (! is_string($event)) {
            return null;
        }
        try {
            $method = SupportEvents::getListenerMethodName($component, $event);
        } catch (Throwable) {
            return null;
        }

        return is_string($method) ? $method : null;
    }
}
