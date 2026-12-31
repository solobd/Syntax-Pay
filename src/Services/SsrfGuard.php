<?php
declare(strict_types=1);

namespace SyntaxPay\Services;

use SyntaxPay\Core\Config;

/**
 * Protects webhook URLs against SSRF: HTTPS only (standard port),
 * no credentials in the URL, and every resolved address must be a
 * genuinely public IP. PHP's FILTER_FLAG_NO_PRIV_RANGE /
 * NO_RES_RANGE are not enough on their own — they pass CGNAT
 * (100.64.0.0/10), documentation/benchmarking ranges, multicast and
 * IPv4-mapped IPv6 loopback (::ffff:127.0.0.1) — so the special
 * ranges are rejected explicitly here.
 *
 * Delivery additionally pins the validated IP with CURLOPT_RESOLVE
 * (see pinnedResolve), so a hostile DNS answer cannot change
 * between the check and the connection (DNS rebinding).
 */
final class SsrfGuard
{
    /** Non-public IPv4 ranges: [network address, prefix length]. */
    private const BLOCKED_V4 = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.88.99.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ];

    /** True only for a globally routable public IP address. */
    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 4) {
            $value = unpack('N', $packed)[1];
            foreach (self::BLOCKED_V4 as [$network, $prefix]) {
                $networkValue = unpack('N', (string) inet_pton($network))[1];
                $mask = (0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF;
                if (($value & $mask) === ($networkValue & $mask)) {
                    return false;
                }
            }
            return true;
        }
        // IPv6. Unwrap IPv4-mapped / compatible forms first so that
        // ::ffff:127.0.0.1 is judged as 127.0.0.1.
        if (str_starts_with($packed, "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")
            || str_starts_with($packed, str_repeat("\x00", 12))) {
            return self::isPublicIp((string) inet_ntop(substr($packed, 12)));
        }
        $first = ord($packed[0]);
        $second = ord($packed[1]);
        if ($packed === inet_pton('::1')) {
            return false;
        }
        if (($first & 0xFE) === 0xFC) {
            return false; // fc00::/7 unique local
        }
        if ($first === 0xFE && ($second & 0xC0) === 0x80) {
            return false; // fe80::/10 link-local
        }
        if ($first === 0xFF) {
            return false; // ff00::/8 multicast
        }
        if ($first === 0x20 && $second === 0x01 && ord($packed[2]) === 0x0D && ord($packed[3]) === 0xB8) {
            return false; // 2001:db8::/32 documentation
        }
        if ($first === 0x20 && $second === 0x01 && ord($packed[2]) === 0x00 && ord($packed[3]) === 0x00) {
            return false; // 2001::/32 Teredo (embeds an IPv4 address)
        }
        if ($first === 0x20 && $second === 0x02) {
            return false; // 2002::/16 6to4 (embeds an IPv4 address)
        }
        // Only global unicast 2000::/3 is acceptable.
        return ($first & 0xE0) === 0x20;
    }

    /** All A/AAAA addresses for a host (the host itself when it is an IP). */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $ips = [];
        $resolved = gethostbynamel($host);
        if (is_array($resolved)) {
            $ips = array_merge($ips, $resolved);
        }
        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $record) {
                if (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
        return array_values(array_unique($ips));
    }

    /**
     * Parse and structurally validate a webhook URL.
     * Returns [parts, error]; exactly one of them is non-null.
     */
    private static function parseWebhookUrl(string $url): array
    {
        if (strlen($url) > 500 || preg_match('/[\s\x00-\x1F\x7F]/', $url)) {
            return [null, 'Webhook URL is too long or contains invalid characters'];
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return [null, 'Invalid URL'];
        }
        $allowInsecure = (bool) Config::get('allow_insecure_webhooks', false);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https' && !($allowInsecure && $scheme === 'http')) {
            return [null, 'Webhook URL must use HTTPS'];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return [null, 'Webhook URL must not contain credentials'];
        }
        // Standard ports only, so a webhook cannot be aimed at some
        // other service that happens to listen on a public address.
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (!$allowInsecure && $port !== 443) {
            return [null, 'Webhook URL must use the standard HTTPS port (443)'];
        }
        $parts['port'] = $port;
        $parts['scheme'] = $scheme;
        return [$parts, null];
    }

    /** Returns an error message, or null when the URL is acceptable. */
    public static function validateWebhookUrl(string $url): ?string
    {
        [$parts, $error] = self::parseWebhookUrl($url);
        if ($error !== null) {
            return $error;
        }
        $allowInsecure = (bool) Config::get('allow_insecure_webhooks', false);
        $host = trim((string) $parts['host'], '[]');
        $ips = self::resolve($host);
        if ($ips === []) {
            return 'Webhook host cannot be resolved';
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip) && !$allowInsecure) {
                return 'Webhook URL must point to a public address';
            }
        }
        return null;
    }

    /**
     * Validate a webhook URL for delivery and return CURLOPT_RESOLVE
     * entries pinning the hostname to a validated public IP, so the
     * address cannot change between validation and connection.
     * Returns [resolveEntries, error]; entries is [] for IP-literal
     * hosts (nothing to pin) and when insecure webhooks are allowed
     * for local development.
     */
    public static function pinnedResolve(string $url): array
    {
        [$parts, $error] = self::parseWebhookUrl($url);
        if ($error !== null) {
            return [null, $error];
        }
        $allowInsecure = (bool) Config::get('allow_insecure_webhooks', false);
        $host = trim((string) $parts['host'], '[]');
        $ips = self::resolve($host);
        if ($ips === []) {
            return [null, 'Webhook host cannot be resolved'];
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip) && !$allowInsecure) {
                return [null, 'Webhook URL must point to a public address'];
            }
        }
        if ($allowInsecure || filter_var($host, FILTER_VALIDATE_IP)) {
            return [[], null];
        }
        // Prefer IPv4 for the pinned entry; fall back to IPv6.
        $chosen = $ips[0];
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $chosen = $ip;
                break;
            }
        }
        $entry = strtolower($host) . ':' . (int) $parts['port'] . ':' . $chosen;
        return [[$entry], null];
    }

    /**
     * Check for customer redirect URLs (success/cancel). Only absolute
     * http/https URLs with a real host are accepted — javascript:, data:,
     * protocol-relative and credential-bearing URLs are rejected, so a
     * stored value can never turn the checkout success page into an
     * open-redirect / script-injection vector. The URL is supplied by the
     * merchant (API key or admin), never by the customer.
     */
    public static function validateRedirectUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 500) {
            return 'URL is empty or too long (max 500 characters)';
        }
        if (preg_match('/[\s\x00-\x1F\x7F]/', $url)) {
            return 'URL must not contain spaces or control characters';
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return 'Invalid URL';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https' && $scheme !== 'http') {
            return 'URL must use HTTP or HTTPS';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'URL must not contain credentials';
        }
        $host = trim((string) $parts['host'], '[]');
        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $isDomain = filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && str_contains($host, '.');
        if (!$isIp && !$isDomain && $host !== 'localhost') {
            return 'URL host is not valid';
        }
        return null;
    }
}
