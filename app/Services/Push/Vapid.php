<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Enums\SettingKey;
use App\Settings\InstanceSettings;
use RuntimeException;

/**
 * The instance's identity towards the push services of the browsers (VAPID,
 * RFC 8292): a P-256 key pair it makes itself on first use, and the signed
 * token every push message carries. Plain OpenSSL – no library needed,
 * because the messages carry no content (PushSender) and so need no
 * encryption of their own.
 */
final readonly class Vapid
{
    /** A token is valid for twelve hours – the services accept at most 24. */
    private const TOKEN_SECONDS = 43200;

    public function __construct(private InstanceSettings $settings) {}

    /** The public key as the browser wants it for subscribing: the uncompressed point, base64url. */
    public function publicKey(): string
    {
        $public = $this->settings->get(SettingKey::VapidPublic);
        if ($public === null || $this->settings->vapidPrivateKey() === null) {
            $public = $this->makeKeys();
        }

        return $public;
    }

    /** The `Authorization` header for a push service – `$endpoint` decides the audience. */
    public function authorization(string $endpoint): string
    {
        $public = $this->publicKey();
        $private = (string) $this->settings->vapidPrivateKey();
        $parts = parse_url($endpoint);
        $audience = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
        $header = self::base64url((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64url((string) json_encode([
            'aud' => $audience,
            'exp' => now()->getTimestamp() + self::TOKEN_SECONDS,
            // Who to tell when something is wrong with these messages – the instance itself.
            'sub' => url('/'),
        ], JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($header.'.'.$claims, $der, $private, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The push key could not sign.');
        }

        return 'vapid t='.$header.'.'.$claims.'.'.self::base64url(self::rawSignature($der)).', k='.$public;
    }

    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function makeKeys(): string
    {
        $options = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, ...self::opensslConfig()];
        $key = openssl_pkey_new($options);
        if ($key === false || ! openssl_pkey_export($key, $pem, null, self::opensslConfig())) {
            throw new RuntimeException('No push key could be made: '.openssl_error_string());
        }
        $details = openssl_pkey_get_details($key);
        if (! is_array($details) || ! isset($details['ec']['x'], $details['ec']['y'])) {
            throw new RuntimeException('The push key has no public point.');
        }
        $public = self::base64url("\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT));
        $this->settings->setVapidKeys($public, $pem);

        return $public;
    }

    /**
     * PHP for Windows cannot make keys without a configuration of its own, and
     * brings one along – Linux servers have theirs.
     *
     * @return array{config?: string}
     */
    private static function opensslConfig(): array
    {
        $bundled = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';

        return PHP_OS_FAMILY === 'Windows' && is_file($bundled) ? ['config' => $bundled] : [];
    }

    /** OpenSSL signs in DER; a JWT wants r and s side by side, 32 bytes each. */
    private static function rawSignature(string $der): string
    {
        $offset = 2;
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            if (($der[$offset] ?? '') !== "\x02") {
                throw new RuntimeException('Unexpected signature.');
            }
            $length = ord($der[$offset + 1]);
            $value = ltrim(substr($der, $offset + 2, $length), "\0");
            $parts[] = str_pad($value, 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }
}
