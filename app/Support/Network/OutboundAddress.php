<?php

declare(strict_types=1);

namespace App\Support\Network;

use App\Exceptions\BlockedAddress;
use Closure;

/**
 * Where the server may send a request of its own – the guard against
 * server-side request forgery (SSRF). Someone who may enter an address (a
 * push subscription from any account, a WebDAV folder, an own AI server, an
 * entry in a template catalog) must not be able to make the server knock on
 * doors only it can reach.
 *
 * - Never: link-local addresses (169.254.0.0/16, fe80::/10 – among them the
 *   metadata service of every cloud host), "this network" 0.0.0.0/8,
 *   multicast, reserved and broadcast ranges. Nothing legitimate lives there.
 * - Only where allowed: loopback and private networks (127.0.0.0/8, 10/8,
 *   172.16/12, 192.168/16, 100.64/10, ::1, fc00::/7). On one's own server that
 *   is where Ollama, the Nextcloud at home or the mail server sit – so it is
 *   allowed by default (`NOTES_ALLOW_PRIVATE_NETWORKS`), and some callers
 *   never allow it (push services and catalog downloads are public).
 *
 * Every name is resolved and every address it has is checked. The request
 * then goes to exactly the address that was checked (CURLOPT_RESOLVE) and
 * follows no redirect – otherwise a second DNS answer or a 302 would lead
 * around the check.
 */
final class OutboundAddress
{
    private const NEVER = [
        '0.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        // Metadata services outside link-local: Alibaba Cloud, and AWS over IPv6 (inside fc00::/7).
        '100.100.100.200/32', 'fd00:ec2::254/128',
        '::/128', 'fe80::/10', 'ff00::/8', '2001:db8::/32', '100::/64',
        // Teredo hides an IPv4 address behind a relay – nothing a server here needs.
        '2001::/32',
    ];

    private const PRIVATE = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10',
        '::1/128', 'fc00::/7',
    ];

    /** @var (Closure(string): list<string>)|null replaces DNS in tests */
    private static ?Closure $resolver = null;

    /** Whether loopback and private networks may be reached where a caller allows them. */
    public static function privateNetworksAllowed(): bool
    {
        return (bool) config('notes.outbound.private_networks', true);
    }

    /**
     * The options for a request to `$url`: pinned to the checked address, no
     * redirects. Throws when the address is not to be reached.
     *
     * @return array<string, mixed> for PendingRequest::withOptions()
     */
    public static function options(string $url, bool $privateAllowed): array
    {
        [$host, $port, $ips] = self::check($url, $privateAllowed);
        $options = ['allow_redirects' => false];
        if (defined('CURLOPT_RESOLVE') && filter_var($host, FILTER_VALIDATE_IP) === false) {
            $ip = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];
            $options['curl'] = [CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip]];
        }

        return $options;
    }

    /**
     * Checks an address and every IP its host resolves to.
     *
     * @return array{0: string, 1: int, 2: non-empty-list<string>} host, port and its addresses
     */
    public static function check(string $url, bool $privateAllowed): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw BlockedAddress::invalid();
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        return [$host, $port, self::checkHost($host, $privateAllowed)];
    }

    /**
     * Checks a host name alone – for SMTP, which has no URL.
     *
     * @return non-empty-list<string> the addresses it resolves to
     */
    public static function checkHost(string $host, bool $privateAllowed): array
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);
        if ($ips === []) {
            throw BlockedAddress::unresolved($host);
        }
        foreach ($ips as $ip) {
            if (! self::isAllowed($ip, $privateAllowed)) {
                throw BlockedAddress::blocked($host);
            }
        }

        return $ips;
    }

    public static function isAllowed(string $ip, bool $privateAllowed): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        // An IPv4 address inside an IPv6 one counts as what it is – in any notation.
        $ip = self::embeddedIpv4($ip) ?? $ip;
        if (self::inAny($ip, self::NEVER)) {
            return false;
        }

        return $privateAllowed || ! self::inAny($ip, self::PRIVATE);
    }

    /** For tests: resolve names without DNS. Null brings DNS back. */
    public static function resolveWith(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }
        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * The IPv4 address an IPv6 address carries, where the network delivers to it:
     * mapped (::ffff:a.b.c.d, also written ::ffff:a9fe:a9fe), the old compatible
     * form (::a.b.c.d), NAT64 (64:ff9b::/96) and 6to4 (2002::/16).
     */
    private static function embeddedIpv4(string $ip): ?string
    {
        $bytes = inet_pton($ip);
        if ($bytes === false || strlen($bytes) !== 16) {
            return null;
        }
        $zeros = str_repeat("\0", 10);
        $prefix96 = substr($bytes, 0, 12);
        $embedded = match (true) {
            $prefix96 === $zeros."\xff\xff",
            $prefix96 === "\x00\x64\xff\x9b".str_repeat("\0", 8) => substr($bytes, 12, 4),
            // ::1 and :: are IPv6 addresses of their own, not 0.0.0.1 and 0.0.0.0.
            $prefix96 === $zeros."\0\0" && ltrim(substr($bytes, 12), "\0") !== '' && substr($bytes, 12) !== "\0\0\0\1" => substr($bytes, 12, 4),
            str_starts_with($bytes, "\x20\x02") => substr($bytes, 2, 4),
            default => null,
        };

        return $embedded !== null ? (inet_ntop($embedded) ?: null) : null;
    }

    /** @param  list<string>  $ranges */
    private static function inAny(string $ip, array $ranges): bool
    {
        $address = inet_pton($ip);
        if ($address === false) {
            return true;
        }
        foreach ($ranges as $range) {
            [$network, $bits] = explode('/', $range);
            $base = inet_pton($network);
            if ($base === false || strlen($base) !== strlen($address)) {
                continue;
            }
            $bits = (int) $bits;
            $bytes = intdiv($bits, 8);
            if (substr($address, 0, $bytes) !== substr($base, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0 || ((ord($address[$bytes]) ^ ord($base[$bytes])) & (0xFF << (8 - $rest) & 0xFF)) === 0) {
                return true;
            }
        }

        return false;
    }
}
