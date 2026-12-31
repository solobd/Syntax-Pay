<?php
declare(strict_types=1);

namespace SyntaxPay\Controllers\Web;

use SyntaxPay\Core\RateLimiter;
use SyntaxPay\Core\Session;
use SyntaxPay\Core\View;
use SyntaxPay\Repositories\AuditRepository;
use SyntaxPay\Repositories\UserRepository;

final class AuthController extends BaseController
{
    public static function showLogin(): void
    {
        if (Session::userId() !== null) {
            self::redirect('/admin');
        }
        View::render('login', ['error' => null, 'email' => '']);
    }

    public static function login(): void
    {
        self::verifyCsrfOrFail();
        $email = substr(trim((string) ($_POST['email'] ?? '')), 0, 190);
        $password = substr((string) ($_POST['password'] ?? ''), 0, 1024);
        if (!RateLimiter::hit('login:' . client_ip(), 10, 600)) {
            View::render('login', ['error' => 'Too many attempts. Try again in a few minutes.', 'email' => $email]);
            return;
        }
        $user = UserRepository::findByEmail($email);
        // Verify against a dummy hash when the email is unknown, so
        // response timing does not reveal which emails exist.
        $hash = $user !== null
            ? (string) $user['password_hash']
            : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $passwordOk = password_verify($password, $hash);
        if ($user === null || (int) $user['is_active'] !== 1 || !$passwordOk) {
            AuditRepository::log('admin', null, 'admin.login_failed', 'user', null, ['email' => $email]);
            View::render('login', ['error' => 'Email or password is incorrect.', 'email' => $email]);
            return;
        }
        Session::login((int) $user['id']);
        UserRepository::markLogin((int) $user['id']);
        AuditRepository::log('admin', (string) $user['id'], 'admin.login', 'user', (string) $user['id']);
        self::redirect('/admin');
    }

    public static function logout(): void
    {
        self::verifyCsrfOrFail();
        Session::logout();
        self::redirect('/admin/login');
    }
}
