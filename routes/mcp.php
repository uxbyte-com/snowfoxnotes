<?php

declare(strict_types=1);

use App\Http\Controllers\McpController;
use App\Http\Controllers\OAuthController;
use App\Http\Middleware\AuthenticateMcp;
use Illuminate\Support\Facades\Route;

/*
 * The MCP endpoint for AI apps. Outside the `web` group: no session, no
 * cookies, no CSRF – the access key in the Authorization header is all.
 * Throttled per account, so a looping app cannot tie up the host.
 */
Route::post('mcp', [McpController::class, 'handle'])->middleware([AuthenticateMcp::class, 'throttle:120,1'])->name('mcp');
Route::match(['get', 'delete'], 'mcp', [McpController::class, 'stream']);

/*
 * OAuth for apps such as claude.ai and ChatGPT: how they find the sign-in
 * (RFC 9728, RFC 8414 – also under the OpenID name and below the app's own
 * path, so an install in a sub-directory is found as well), how they
 * register (RFC 7591) and where they exchange codes for keys. The consent
 * page itself needs the session and lives in routes/web.php.
 */
Route::get('.well-known/oauth-protected-resource', [OAuthController::class, 'resourceMetadata'])->name('oauth.resource-metadata');
Route::get('.well-known/oauth-protected-resource/mcp', [OAuthController::class, 'resourceMetadata']);
Route::get('.well-known/oauth-authorization-server', [OAuthController::class, 'serverMetadata'])->name('oauth.server-metadata');
Route::get('.well-known/openid-configuration', [OAuthController::class, 'serverMetadata']);
Route::post('oauth/register', [OAuthController::class, 'register'])->middleware('throttle:20,1')->name('oauth.register');
Route::post('oauth/token', [OAuthController::class, 'token'])->middleware('throttle:60,1')->name('oauth.token');
