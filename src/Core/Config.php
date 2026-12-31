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
        return is_file(self::path()) && is_file(self::lockPath());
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
                if (preg_match('#^https?://[^/\s]+#', $fromSettings)) {
                    return rtrim($fromSettings, '/');
                }
            } catch (\Throwable $e) {
                // Fall through to the configured value.
            }
        }
        $configured = self::get('base_url');
        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/');
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return ($https ? 'https://' : 'http://') . $host;
    }
}
