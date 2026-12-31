<?php
declare(strict_types=1);

namespace SyntaxPay\Services;

use SyntaxPay\Core\Config;

/**
 * Protects webhook URLs against SSRF: HTTPS only, no credentials in the
 * URL, and every resolved address must be a public IP.
 * Note: DNS is checked at save and at send time; a hostile DNS server
 * could still rebind between check and connect on some hosts.
 */
final class SsrfGuard
{
    /** Returns an error message, or null when the URL is acceptable. */
    public static function validateWebhookUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return 'Invalid URL';
        }
        $allowInsecure = (bool) Config::get('allow_insecure_webhooks', false);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https' && !($allowInsecure && $scheme === 'http')) {
            return 'Webhook URL must use HTTPS';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Webhook URL must not contain credentials';
        }
        $host = trim((string) $parts['host'], '[]');
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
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
        }
        if ($ips === []) {
            return 'Webhook host cannot be resolved';
        }
        foreach ($ips as $ip) {
            $public = filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
            if ($public === false && !$allowInsecure) {
                return 'Webhook URL must point to a public address';
            }
        }
        return null;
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
