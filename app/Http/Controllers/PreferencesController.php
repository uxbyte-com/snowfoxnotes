<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The browser hands over the preferences that belong to the account
 * (resources/js/stores/prefs.ts) – merged with what is stored, so a device
 * that does not know a newer key does not erase it. `null` removes a key:
 * back to the default, which then follows the instance (its accent, say).
 */
final class PreferencesController extends Controller
{
    /** The stored form stays small – a handful of short values. */
    private const MAX_BYTES = 4096;

    public function __invoke(Request $request): JsonResponse
    {
        abort_if(strlen($request->getContent()) > self::MAX_BYTES, 413);
        /** @var User $user */
        $user = $request->user();
        $input = $request->json()->all();
        $removed = array_keys(array_filter($input, fn (mixed $value): bool => $value === null));
        // Checked before merging: an unknown new value must not push out a valid stored one.
        $kept = array_diff_key($user->preferences ?? [], array_flip($removed));
        $merged = AccountPreferences::sanitize(AccountPreferences::sanitize($input) + $kept);
        $user->forceFill(['preferences' => $merged])->save();

        return response()->json($merged);
    }
}
