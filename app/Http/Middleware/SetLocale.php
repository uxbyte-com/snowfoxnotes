<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Answers in the language of the account, the instance or the browser (App\Support\Locale). */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        Locale::apply(Locale::for($user instanceof User ? $user : null, $request));

        return $next($request);
    }
}
