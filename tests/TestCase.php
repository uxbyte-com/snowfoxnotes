<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\Search\Search;
use App\Support\Network\OutboundAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Caches that would outlive a test.
        app(Search::class)->reset();
        Storage::fake('local');
        // No DNS in tests: names lead to a public address, localhost to the loopback (App\Support\Network\OutboundAddress).
        OutboundAddress::resolveWith(fn (string $host): array => $host === 'localhost' ? ['127.0.0.1'] : ['93.184.216.34']);
        // Pages render without a frontend build.
        $this->withoutVite();
    }

    /**
     * Symfony sends "en-us" by default – a fresh instance would answer in English
     * (App\Support\Locale). Tests read the German source texts unless they ask for
     * another language themselves; this catches raw call()s as well as get()/post().
     *
     * @param  array<mixed>  $parameters
     * @param  array<mixed>  $cookies
     * @param  array<mixed>  $files
     * @param  array<mixed>  $server
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        return parent::call($method, $uri, $parameters, $cookies, $files, $server + ['HTTP_ACCEPT_LANGUAGE' => 'de'], $content);
    }

    protected function signIn(?User $user = null): User
    {
        $this->user = $user ?? User::factory()->create(['name' => 'Dennis']);
        $this->actingAs($this->user);

        return $this->user;
    }
}
