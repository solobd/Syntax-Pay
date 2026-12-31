<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

final class Config
{
    private static ?array $values = null;

    public static function path(): string
    {
        return dirname(__DIR__, 2) . '/config/config.php';
    }

    public static function lockPath(): string
    {
        return dirname(__DIR__, 2) . '/config/install.lock';
    }

    public static function installed(): bool
    {
        // Either file alone means "already installed": if config.php
        // exists but the lock was lost (or the other way round), the
        // installer must still refuse to run, otherwise anyone could
        // re-run it and point the site at a database they control.
        // To reinstall deliberately, delete both files by hand.
        return is_file(self::path()) || is_file(self::lockPath());
    }

    public static function load(): array
    {
        if (self::$values === null) {
            self::$values = is_file(self::path()) ? require self::path() : [];
            $tz = self::$values['timezone'] ?? 'Asia/Dhaka';
            date_default_timezone_set(is_string($tz) ? $tz : 'Asia/Dhaka');
        }
        return self::$values;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $values = self::load();
        return $values[$key] ?? $default;
    }

    public static function baseUrl(): string
    {
        // Admin → Settings site URL wins over the installer value.
        if (self::installed()) {
            try {
                $fromSettings = trim(\SyntaxPay\Repositories\SettingsRepository::get('site_url'));
                if (self::isValidBaseUrl($fromSettings)) {
                    return rtrim($fromSettings, '/');
                }
            } catch (\Throwable $e) {
                // Fall through to the configured value.
            }
        }
        $configured = self::get('base_url');
        if (is_string($configured) && self::isValidBaseUrl($configured)) {
            return rtrim($configured, '/');
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        // Never reflect an unvalidated Host header into generated URLs.
        if (!preg_match('/^[A-Za-z0-9.-]+(?::\d{1,5})?$/', $host)) {
            $host = 'localhost';
        }
        return ($https ? 'https://' : 'http://') . $host;
    }

    /** Absolute http/https URL with a real host and no credentials. */
    public static function isValidBaseUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 500 || preg_match('/[\s\x00-\x1F\x7F]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        return $scheme === 'https' || $scheme === 'http';
    }
}
