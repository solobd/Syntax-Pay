<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Config;
use SyntaxPay\Core\Database;

/**
 * Key/value site settings (admin → Settings).
 *
 * The table is created lazily on first use, so updating a live site by
 * extracting a new ZIP over the old folder works without running any
 * manual migration; fresh installs get it from database/schema.sql.
 */
final class SettingsRepository
{
    private static bool $ensured = false;

    /** @var array<string,string>|null */
    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'site_name' => (string) Config::get('app_name', 'Syntax Pay'),
            'site_url' => (string) Config::get('base_url', ''),
            'checkout_expiry_minutes' => '30',
            'default_language' => 'bn',
            'method_enabled_bkash' => '1',
            'method_enabled_nagad' => '1',
            'method_enabled_rocket' => '1',
            'method_enabled_upay' => '1',
            'maintenance_mode' => '0',
            'maintenance_message' => 'সিস্টেম আপডেট চলছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।',
            'cron_last_run_at' => '',
            'cron_last_result' => '',
        ];
    }

    private static function ensureTable(): void
    {
        if (self::$ensured) {
            return;
        }
        Database::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS settings (
              setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
              setting_value TEXT NULL,
              updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        self::$ensured = true;
    }

    /** All settings merged over the defaults. */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $values = self::defaults();
        try {
            self::ensureTable();
            $rows = Database::pdo()
                ->query('SELECT setting_key, setting_value FROM settings')
                ->fetchAll();
            foreach ($rows as $row) {
                $values[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }
        } catch (\Throwable $e) {
            // Settings must never break checkout/API if the DB hiccups.
            error_log('SyntaxPay settings: ' . $e->getMessage());
        }
        return self::$cache = $values;
    }

    public static function get(string $key, ?string $default = null): string
    {
        $all = self::all();
        return $all[$key] ?? ($default ?? '');
    }

    public static function setMany(array $values): void
    {
        self::ensureTable();
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value, updated_at)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value),
                                     updated_at = VALUES(updated_at)'
        );
        foreach ($values as $key => $value) {
            $stmt->execute([(string) $key, (string) $value, now_str()]);
        }
        self::$cache = null;
    }

    public static function siteName(): string
    {
        $name = trim(self::get('site_name'));
        return $name !== '' ? $name : 'Syntax Pay';
    }

    public static function expiryMinutes(): int
    {
        return max(5, min(1440, (int) self::get('checkout_expiry_minutes', '30')));
    }

    public static function defaultLanguage(): string
    {
        return self::get('default_language', 'bn') === 'en' ? 'en' : 'bn';
    }

    public static function methodEnabled(string $method): bool
    {
        return self::get('method_enabled_' . $method, '1') === '1';
    }

    public static function maintenanceMode(): bool
    {
        return self::get('maintenance_mode', '0') === '1';
    }

    public static function maintenanceMessage(): string
    {
        $message = trim(self::get('maintenance_message'));
        return $message !== ''
            ? $message
            : 'সিস্টেম আপডেট চলছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
    }
}
