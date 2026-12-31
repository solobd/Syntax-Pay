<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

final class Session
{
    /** Admin login stays valid for 30 days from sign-in. */
    public const LIFETIME = 30 * 24 * 3600;

    private static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        // Keep server-side session data for the same 30 days as the cookie;
        // the PHP default gc_maxlifetime (24 minutes) would otherwise log
        // the admin out long before the cookie expires. Sessions live in
        // storage/sessions (outside the web root) so shared-hosting garbage
        // collection for other sites cannot delete them early. If that
        // folder is not writable we fall back to the server default path.
        ini_set('session.gc_maxlifetime', (string) self::LIFETIME);
        ini_set('session.cookie_lifetime', (string) self::LIFETIME);
        $savePath = dirname(__DIR__, 2) . '/storage/sessions';
        if (!is_dir($savePath)) {
            @mkdir($savePath, 0700, true);
        }
        if (is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }
        session_set_cookie_params([
            'lifetime' => self::LIFETIME,
            'path' => '/',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_name('syntaxpay_session');
        session_start();
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function userId(): ?int
    {
        self::start();
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function login(int $userId): void
    {
        self::start();
        self::regenerate();
        $_SESSION['user_id'] = $userId;
        $_SESSION['login_at'] = time();
        $_SESSION['csrf_token'] = random_token(24);
    }

    /** Unix time the current admin signed in, when known. */
    public static function loginAt(): ?int
    {
        self::start();
        return isset($_SESSION['login_at']) ? (int) $_SESSION['login_at'] : null;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        // Expire the cookie in the browser as well as destroying the data.
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => '/',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_destroy();
    }

    public static function flash(string $key, ?string $value = null): ?string
    {
        self::start();
        if ($value !== null) {
            $_SESSION['_flash'][$key] = $value;
            return $value;
        }
        $stored = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return is_string($stored) ? $stored : null;
    }

    public static function csrfToken(): string
    {
        self::start();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = random_token(24);
        }
        return (string) $_SESSION['csrf_token'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::csrfToken()) . '">';
    }

    public static function verifyCsrf(): bool
    {
        self::start();
        $given = (string) ($_POST['_csrf'] ?? '');
        return $given !== '' && hash_equals(self::csrfToken(), $given);
    }
}
