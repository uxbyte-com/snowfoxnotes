<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * What a server in front may tell the app: the protocol from anyone, the
 * visitor's address only from named proxies, the host never.
 */

beforeEach(function (): void {
    Route::get('_proxy-probe', fn (Request $request): array => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
        'host' => $request->getHost(),
    ]);
});

/** @return array{ip:string, secure:bool, host:string} */
function probe(array $headers): array
{
    return test()->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->get('/_proxy-probe', $headers)
        ->assertOk()
        ->json();
}

it('takes HTTPS from a proxy, but not a made-up visitor address or host', function (): void {
    $seen = probe(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'angreifer.example']);

    expect($seen['ip'])->toBe('10.0.0.1')
        ->and($seen['secure'])->toBeTrue()
        ->and($seen['host'])->not->toBe('angreifer.example');
});

it('believes the visitor address from a named proxy – and only from that one', function (): void {
    config(['notes.trusted_proxies' => '10.0.0.0/8, 192.0.2.1']);
    expect(probe(['X-Forwarded-For' => '203.0.113.7'])['ip'])->toBe('203.0.113.7');

    config(['notes.trusted_proxies' => '192.0.2.1']);
    expect(probe(['X-Forwarded-For' => '203.0.113.7'])['ip'])->toBe('10.0.0.1');
});

it('takes the host from no header, named proxy or not', function (): void {
    config(['notes.trusted_proxies' => '10.0.0.1']);

    expect(probe(['X-Forwarded-Host' => 'angreifer.example'])['host'])->not->toBe('angreifer.example');
});
