<?php
declare(strict_types=1);

namespace SyntaxPay\Controllers\Web;

use SyntaxPay\Core\Config;
use SyntaxPay\Core\Database;
use SyntaxPay\Core\View;

final class InstallController extends BaseController
{
    private static function checks(): array
    {
        $configDir = dirname(Config::path());
        return [
            ['PHP 8.1 or newer (' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.1.0', '>=')],
            ['PDO MySQL extension', extension_loaded('pdo_mysql')],
            ['OpenSSL extension', extension_loaded('openssl')],
            ['cURL extension', extension_loaded('curl')],
            ['mbstring extension', extension_loaded('mbstring')],
            ['config/ folder writable', is_writable($configDir)],
        ];
    }

    public static function show(): void
    {
        if (Config::installed()) {
            View::render('error', [
                'heading' => 'Already installed',
                'message' => 'Syntax Pay is installed and the installer is locked.',
            ]);
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        View::render('install', [
            'errors' => [],
            'checks' => self::checks(),
            'old' => [
                'base_url' => ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? ''),
            ],
        ]);
    }

    public static function install(): void
    {
        if (Config::installed()) {
            View::render('error', [
                'heading' => 'Already installed',
                'message' => 'Syntax Pay is installed and the installer is locked.',
            ]);
            return;
        }
        $old = [
            'db_host' => trim((string) ($_POST['db_host'] ?? 'localhost')),
            'db_port' => trim((string) ($_POST['db_port'] ?? '3306')),
            'db_name' => trim((string) ($_POST['db_name'] ?? '')),
            'db_user' => trim((string) ($_POST['db_user'] ?? '')),
            'app_name' => trim((string) ($_POST['app_name'] ?? 'Syntax Pay')),
            'base_url' => rtrim(trim((string) ($_POST['base_url'] ?? '')), '/'),
            'admin_name' => trim((string) ($_POST['admin_name'] ?? '')),
            'admin_email' => trim((string) ($_POST['admin_email'] ?? '')),
        ];
        $dbPass = (string) ($_POST['db_pass'] ?? '');
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        $errors = [];
        foreach (self::checks() as [$label, $ok]) {
            if (!$ok) {
                $errors[] = 'Requirement not met: ' . $label;
            }
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $old['db_name'])) {
            $errors[] = 'Database name may contain letters, numbers and underscores only.';
        }
        if (!filter_var($old['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid admin email.';
        }
        if (strlen($adminPassword) < 10) {
            $errors[] = 'Admin password must be at least 10 characters.';
        }
        if (!Config::isValidBaseUrl($old['base_url'])) {
            $errors[] = 'Enter a valid base URL, e.g. https://pay.example.com';
        }
        if ($old['admin_name'] === '' || strlen($old['admin_name']) > 120) {
            $errors[] = 'Enter the admin name (max 120 characters).';
        }
        if ($errors === []) {
            try {
                self::runInstall($old, $dbPass, $adminPassword);
                header('Location: /admin/login');
                exit;
            } catch (\Throwable $e) {
                // Detail goes to the server log only; the installer is
                // reachable without login, so database errors (host,
                // user, paths) must not be shown to visitors.
                error_log('SyntaxPay install: ' . $e->getMessage());
                $errors[] = 'Installation failed. Check the database host, name, '
                    . 'user and password, and that the config/ folder is writable.';
            }
        }
        View::render('install', ['errors' => $errors, 'checks' => self::checks(), 'old' => $old]);
    }

    private static function runInstall(array $old, string $dbPass, string $adminPassword): void
    {
        $pdo = Database::connectServer($old['db_host'], (int) $old['db_port'], $old['db_user'], $dbPass);
        // Create the database when the user has permission; on shared
        // hosting it usually already exists.
        try {
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $old['db_name']
                . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (\PDOException $e) {
            // Continue: selecting it below will fail loudly if it is missing.
        }
        $pdo->exec('USE `' . $old['db_name'] . '`');
        $schema = (string) file_get_contents(dirname(__DIR__, 3) . '/database/schema.sql');
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            // Strip leading comment lines.
            $lines = array_filter(
                explode("\n", $statement),
                static fn ($line) => !str_starts_with(trim($line), '--')
            );
            $sql = trim(implode("\n", $lines));
            if ($sql !== '') {
                $pdo->exec($sql);
            }
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $stmt->execute([$old['admin_email']]);
        if ((int) $stmt->fetchColumn() === 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, \'admin\', 1, NOW(), NOW())'
            );
            $stmt->execute([
                $old['admin_name'], $old['admin_email'],
                password_hash($adminPassword, PASSWORD_DEFAULT),
            ]);
        }
        $config = [
            'app_name' => $old['app_name'],
            'base_url' => $old['base_url'],
            'timezone' => 'Asia/Dhaka',
            'debug' => false,
            'db' => [
                'host' => $old['db_host'],
                'port' => (int) $old['db_port'],
                'name' => $old['db_name'],
                'user' => $old['db_user'],
                'pass' => $dbPass,
            ],
            'encryption_key' => base64_encode(random_bytes(32)),
            'cron_key' => random_token(24),
            'allow_insecure_webhooks' => false,
        ];
        $written = file_put_contents(
            Config::path(),
            "<?php\n// Generated by the Syntax Pay installer. Keep this file private.\nreturn "
            . var_export($config, true) . ";\n",
            LOCK_EX
        );
        if ($written === false) {
            throw new \RuntimeException('Could not write config/config.php (check folder permissions)');
        }
        @chmod(Config::path(), 0640);
        file_put_contents(Config::lockPath(), date('c') . "\n");
    }
}
