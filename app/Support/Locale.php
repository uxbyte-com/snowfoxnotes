<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Language;
use App\Models\User;
use App\Settings\InstanceSettings;
use Illuminate\Http\Request;

/**
 * Which language a request is answered in:
 *
 * 1. what the account chose (Einstellungen → Konto),
 * 2. otherwise what the instance chose (Einstellungen → Auftritt),
 * 3. otherwise – a fresh instance – what the browser asks for,
 * 4. otherwise German.
 *
 * The instance takes the language its first account was set up in, so a
 * fresh instance does not switch language once someone signs in.
 */
final class Locale
{
    public static function for(?User $user, ?Request $request = null): Language
    {
        $chosen = $user?->preferences['language'] ?? null;
        if (is_string($chosen) && ($language = Language::tryFrom($chosen)) !== null) {
            return $language;
        }

        return app(InstanceSettings::class)->language() ?? self::asked($request) ?? self::fallback();
    }

    /** Applies the language to the app – translations, Carbon, validation. */
    public static function apply(Language $language): void
    {
        app()->setLocale($language->value);
    }

    public static function current(): Language
    {
        return Language::tryFrom(app()->getLocale()) ?? self::fallback();
    }

    private static function asked(?Request $request): ?Language
    {
        $preferred = $request?->getPreferredLanguage(Language::codes());

        // Symfony answers with the first offered language when nothing matches – that is no request.
        return $preferred !== null && $request->getLanguages() !== [] ? Language::tryFrom($preferred) : null;
    }

    private static function fallback(): Language
    {
        return Language::tryFrom((string) config('app.fallback_locale')) ?? Language::German;
    }
}
