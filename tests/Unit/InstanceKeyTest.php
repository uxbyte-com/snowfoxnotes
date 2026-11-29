<?php

declare(strict_types=1);

use App\Support\InstanceKey;

/*
 * The key of an instance whose .env brings none: made once, then always the same.
 */

beforeEach(function (): void {
    $this->path = sys_get_temp_dir().'/instance-key-'.bin2hex(random_bytes(4));
});

afterEach(function (): void {
    @unlink($this->path);
});

it('makes a key of its own once and keeps it', function (): void {
    $key = InstanceKey::load($this->path);

    expect($key)->toStartWith('base64:')
        ->and(strlen((string) base64_decode(substr($key, 7), true)))->toBe(32)
        ->and(InstanceKey::load($this->path))->toBe($key)
        ->and(trim((string) file_get_contents($this->path)))->toBe($key);
});

it('gives every instance a different key', function (): void {
    $other = $this->path.'-other';
    try {
        expect(InstanceKey::load($this->path))->not->toBe(InstanceKey::load($other));
    } finally {
        @unlink($other);
    }
});

it('reads a key that is already there', function (): void {
    file_put_contents($this->path, "base64:c2Nob24gZGE=\n");

    expect(InstanceKey::load($this->path))->toBe('base64:c2Nob24gZGE=');
});
