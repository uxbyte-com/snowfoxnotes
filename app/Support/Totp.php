<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Time-based one-time passwords (RFC 6238) as authenticator apps make them:
 * HMAC-SHA1, six digits, a new code every 30 seconds. The secret travels as
 * Base32 (RFC 4648) – the form the apps read from the QR code.
 */
final class Totp
{
    public const DIGITS = 6;

    public const PERIOD = 30;

    /** One step either side – clocks of phones and servers drift apart a little. */
    private const WINDOW = 1;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 160 random bits, as RFC 4226 recommends. */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function step(int $time): int
    {
        return intdiv($time, self::PERIOD);
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($number % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The step the code belongs to – only steps after `$lastStep`, so a code
     * that was used once (or an older one) never works again.
     */
    public static function match(string $secret, string $code, int $time, ?int $lastStep = null): ?int
    {
        if (preg_match('/^\d{'.self::DIGITS.'}$/', $code) !== 1) {
            return null;
        }
        $now = self::step($time);
        for ($step = $now - self::WINDOW; $step <= $now + self::WINDOW; $step++) {
            if (($lastStep === null || $step > $lastStep) && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** What the QR code holds: `otpauth://totp/Issuer:Account?…`. */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account).'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Five bits per character; the last one is padded with zeros. */
    public static function base32Encode(string $bytes): string
    {
        $encoded = '';
        $buffer = 0;
        $bits = 0;
        for ($i = 0, $length = strlen($bytes); $i < $length; $i++) {
            $buffer = ($buffer << 8) | ord($bytes[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $encoded .= self::BASE32[($buffer >> $bits) & 0x1F];
            }
            $buffer &= (1 << $bits) - 1;
        }
        if ($bits > 0) {
            $encoded .= self::BASE32[($buffer << (5 - $bits)) & 0x1F];
        }

        return $encoded;
    }

    /** Spaces, hyphens and lower case are what people type when copying a key by hand. */
    public static function base32Decode(string $encoded): string
    {
        $bytes = '';
        $buffer = 0;
        $bits = 0;
        foreach (str_split(strtoupper((string) preg_replace('/[\s=-]/', '', $encoded))) as $char) {
            $value = strpos(self::BASE32, $char);
            if ($value === false) {
                continue;
            }
            $buffer = ($buffer << 5) | $value;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $bytes .= chr(($buffer >> $bits) & 0xFF);
                $buffer &= (1 << $bits) - 1;
            }
        }

        return $bytes;
    }
}
