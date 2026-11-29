<?php

declare(strict_types=1);

use App\Support\Totp;

// RFC 6238, appendix B (SHA-1): the ASCII secret "12345678901234567890", the last six of the eight digits.
const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

it('makes the codes of the RFC test vectors', function (int $time, string $code): void {
    expect(Totp::code(RFC_SECRET, Totp::step($time)))->toBe($code);
})->with([
    [59, '287082'],
    [1111111109, '081804'],
    [1111111111, '050471'],
    [1234567890, '005924'],
    [2000000000, '279037'],
    [20000000000, '353130'],
]);

it('encodes Base32 as RFC 4648 does and reads what people type', function (): void {
    expect(Totp::base32Encode('12345678901234567890'))->toBe(RFC_SECRET)
        ->and(Totp::base32Decode('gezd gnbv-gy3t qojq gezd gnbv gy3t qojq'))->toBe('12345678901234567890')
        ->and(strlen(Totp::newSecret()))->toBe(32);
});

it('accepts a step of clock drift either side, but every code only once', function (): void {
    $time = 1234567890;
    $current = Totp::code(RFC_SECRET, Totp::step($time));
    $previous = Totp::code(RFC_SECRET, Totp::step($time) - 1);
    $tooOld = Totp::code(RFC_SECRET, Totp::step($time) - 2);

    expect(Totp::match(RFC_SECRET, $current, $time))->toBe(Totp::step($time))
        ->and(Totp::match(RFC_SECRET, $previous, $time))->toBe(Totp::step($time) - 1)
        ->and(Totp::match(RFC_SECRET, $tooOld, $time))->toBeNull()
        ->and(Totp::match(RFC_SECRET, $current, $time, lastStep: Totp::step($time)))->toBeNull()
        ->and(Totp::match(RFC_SECRET, '12345', $time))->toBeNull()
        ->and(Totp::match(RFC_SECRET, 'abcdef', $time))->toBeNull();
});

it('builds the address the authenticator apps read from the QR code', function (): void {
    expect(Totp::uri('ABC', 'Mira', 'Snowfox Notes'))
        ->toBe('otpauth://totp/Snowfox%20Notes:Mira?secret=ABC&issuer=Snowfox%20Notes&algorithm=SHA1&digits=6&period=30');
});
