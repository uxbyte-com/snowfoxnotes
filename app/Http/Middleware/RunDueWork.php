<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Clock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets what is due happen after the response (App\Services\Clock): the next
 * step of the automatic backup, the morning reminders. On every request of
 * someone signed in, so a backup in steps also moves on while people only
 * click around and never reload. Costs a file check and two cached values
 * when nothing is due.
 */
final class RunDueWork
{
    public function __construct(private Clock $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (Auth::check()) {
            $this->clock->afterRequest();
        }

        return $response;
    }
}
