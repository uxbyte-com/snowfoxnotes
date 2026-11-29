<?php

declare(strict_types=1);

use App\Exceptions\UserFacingException;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\PrepareDatabase;
use App\Http\Middleware\RunDueWork;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrustProxies;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The MCP endpoint lives outside the web group: no session, the access key is all.
        then: function (): void {
            Route::group([], __DIR__.'/../routes/mcp.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Before anything else: the sessions themselves live in the database.
        $middleware->prepend(PrepareDatabase::class);
        // Recognise HTTPS behind a proxy (webspace with a server in front) – the visitor's address only from
        // proxies named in NOTES_TRUSTED_PROXIES, the host never (App\Http\Middleware\TrustProxies).
        $middleware->replace(Illuminate\Http\Middleware\TrustProxies::class, TrustProxies::class);
        // No framing by foreign sites, no sniffing, no full addresses in referrers.
        $middleware->web(append: SecurityHeaders::class);
        // In the language of the account, the instance or the browser – once the session says who is asking.
        $middleware->web(append: SetLocale::class);
        // Backup steps and morning reminders run after the responses to the people working here (App\Services\Clock).
        $middleware->web(append: RunDueWork::class);
        // The share menu posts without a token; that request only keeps a draft (App\Http\Controllers\ShareController).
        $middleware->validateCsrfTokens(except: ['teilen']);
        // HTTPS only – after the proxies above, so a forwarded HTTPS counts.
        $middleware->append(ForceHttps::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Signed out: only a page the person opened becomes the place to return to after signing in –
        // not a background fetch such as the service worker loading the offline view, which would
        // otherwise overwrite it (and send someone agreeing to an AI app's request to /offline).
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }
            $navigates = in_array($request->header('Sec-Fetch-Mode'), [null, 'navigate'], true);

            return $navigates ? redirect()->guest(route('login')) : redirect()->route('login');
        });
        // Messages meant for the user reach the browser as they are; `error` is what resources/js/lib/http.ts reads first.
        $exceptions->render(function (UserFacingException $exception, Request $request) {
            if (! $request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }

            return response()->json(
                ['error' => $exception->getMessage(), 'message' => $exception->getMessage()],
                $exception->status,
            );
        });
    })->create();
