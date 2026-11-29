<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Exceptions\BlockedAddress;
use App\Livewire\Settings\AssistantPanel;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Backup\Offsite;
use App\Settings\InstanceSettings;
use App\Support\Network\OutboundAddress;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * Requests the server sends on its own must not reach what only it can reach:
 * the metadata service of a cloud host never, localhost and private networks
 * only where that is allowed.
 */

it('tells public, private and never-reachable addresses apart', function (string $ip, bool $public, bool $private): void {
    expect(OutboundAddress::isAllowed($ip, false))->toBe($public)
        ->and(OutboundAddress::isAllowed($ip, true))->toBe($private);
})->with([
    'public v4' => ['93.184.216.34', true, true],
    'public v6' => ['2606:2800:220:1:248:1893:25c8:1946', true, true],
    'cloud metadata' => ['169.254.169.254', false, false],
    'link-local v6' => ['fe80::1', false, false],
    'this network' => ['0.0.0.0', false, false],
    'multicast' => ['224.0.0.1', false, false],
    'loopback' => ['127.0.0.1', false, true],
    'loopback v6' => ['::1', false, true],
    'home network' => ['192.168.1.20', false, true],
    'company network' => ['10.1.2.3', false, true],
    'docker network' => ['172.17.0.1', false, true],
    'carrier NAT' => ['100.64.0.1', false, true],
    'unique local v6' => ['fd12:3456::1', false, true],
    'v4 dressed as v6' => ['::ffff:169.254.169.254', false, false],
    'private v4 dressed as v6' => ['::ffff:10.0.0.1', false, true],
    'v4 dressed as v6, in hex' => ['::ffff:a9fe:a9fe', false, false],
    'loopback dressed as v6, in hex' => ['::ffff:7f00:1', false, true],
    'public v4 dressed as v6' => ['::ffff:5db8:d822', true, true],
    'old v4-compatible form' => ['::a9fe:a9fe', false, false],
    'NAT64' => ['64:ff9b::a9fe:a9fe', false, false],
    '6to4' => ['2002:a9fe:a9fe::1', false, false],
    'Teredo' => ['2001:0:4136:e378::1', false, false],
    'AWS metadata over v6' => ['fd00:ec2::254', false, false],
    'Alibaba metadata' => ['100.100.100.200', false, false],
]);

it('does not let a name lead to the metadata service in IPv6 dress', function (): void {
    OutboundAddress::resolveWith(fn (string $host): array => ['::ffff:a9fe:a9fe']);

    expect(fn () => OutboundAddress::check('https://tricky.example/x', true))->toThrow(BlockedAddress::class)
        ->and(fn () => OutboundAddress::check('http://[::ffff:a9fe:a9fe]/latest/meta-data/', true))->toThrow(BlockedAddress::class);
});

it('checks every address a name has – one bad answer is enough', function (): void {
    OutboundAddress::resolveWith(fn (string $host): array => ['93.184.216.34', '169.254.169.254']);

    expect(fn () => OutboundAddress::check('https://tricky.example/x', true))->toThrow(BlockedAddress::class);
});

it('pins the request to the checked address and follows no redirect', function (): void {
    $options = OutboundAddress::options('https://ollama.example:8443/v1', true);

    expect($options['allow_redirects'])->toBeFalse()
        ->and($options['curl'][CURLOPT_RESOLVE])->toBe(['ollama.example:8443:93.184.216.34']);
});

it('refuses addresses without http or a host, and names no server knows', function (): void {
    OutboundAddress::resolveWith(fn (string $host): array => []);

    expect(fn () => OutboundAddress::check('file:///etc/passwd', true))->toThrow(BlockedAddress::class)
        ->and(fn () => OutboundAddress::check('https://', true))->toThrow(BlockedAddress::class)
        ->and(fn () => OutboundAddress::check('https://gibt-es-nicht.example', true))->toThrow(BlockedAddress::class, 'kennt kein Namensserver');
});

it('keeps an own AI server away from the cloud metadata, and from localhost when hosting', function (): void {
    $this->signIn();
    $panel = Livewire::test(AssistantPanel::class)->call('setChatProvider', 'local');

    $panel->set('localUrl', 'http://169.254.169.254/latest')->call('saveLocalUrl')->assertHasErrors('localUrl');
    expect(app(InstanceSettings::class)->localUrl())->toBeNull();

    // On one's own server, Ollama on localhost is what this is for.
    Http::fake(['localhost:11434/*' => Http::response(['data' => [['id' => 'llama3.1']]])]);
    $panel->set('localUrl', 'http://localhost:11434/v1')->call('saveLocalUrl')->assertHasNoErrors();

    // Hosting for others: no way into the server's own network.
    config(['notes.outbound.private_networks' => false]);
    $panel->set('localUrl', 'http://127.0.0.1:11434/v1')->call('saveLocalUrl')->assertHasErrors('localUrl');
    expect(fn () => app(AiClient::class)->models(AiProvider::Local))->toThrow(BlockedAddress::class);
});

it('lets push messages go to the push services only', function (): void {
    expect(PushSubscription::isPushService('https://fcm.googleapis.com/fcm/send/abc'))->toBeTrue()
        ->and(PushSubscription::isPushService('https://updates.push.services.mozilla.com/wpush/v2/x'))->toBeTrue()
        ->and(PushSubscription::isPushService('https://web.push.apple.com/QG'))->toBeTrue()
        ->and(PushSubscription::isPushService('https://wns2-db5p.notify.windows.com/w/?token=x'))->toBeTrue()
        ->and(PushSubscription::isPushService('https://169.254.169.254/latest'))->toBeFalse()
        ->and(PushSubscription::isPushService('https://intern.example.org/admin'))->toBeFalse()
        ->and(PushSubscription::isPushService('https://fcm.googleapis.com.evil.example/x'))->toBeFalse();

    $this->signIn(User::factory()->writer()->create());
    $this->post(route('push.subscribe'), ['endpoint' => 'https://intern.example.org/admin'])->assertStatus(422);
});

it('reaches no WebDAV folder in a network it may not reach', function (): void {
    expect(app(Offsite::class)->check(['url' => 'https://169.254.169.254/dav', 'user' => 'a', 'password' => 'b']))
        ->toContain('führt in ein Netz');
});
