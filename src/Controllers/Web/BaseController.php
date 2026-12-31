<?php
declare(strict_types=1);

namespace SyntaxPay\Controllers\Web;

use SyntaxPay\Core\Session;
use SyntaxPay\Core\View;
use SyntaxPay\Repositories\SettingsRepository;
use SyntaxPay\Repositories\UserRepository;

abstract class BaseController
{
    protected static function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit;
    }

    /** Returns the logged-in admin row or redirects to login. */
    protected static function requireAdmin(): array
    {
        $userId = Session::userId();
        if ($userId === null) {
            self::redirect('/admin/login');
        }
        $user = UserRepository::findById($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            Session::logout();
            self::redirect('/admin/login');
        }
        return $user;
    }

    protected static function verifyCsrfOrFail(): void
    {
        if (!Session::verifyCsrf()) {
            http_response_code(419);
            View::render('error', [
                'heading' => 'Session expired',
                'message' => 'Please go back, reload the page and try again.',
            ]);
            exit;
        }
    }

    protected static function renderAdmin(array $user, string $page, string $title, string $template, array $data = []): void
    {
        View::render('admin/layout', array_merge($data, [
            'user' => $user,
            'page' => $page,
            'title' => $title,
            'content_template' => $template,
            'siteName' => SettingsRepository::siteName(),
            'maintenanceMode' => SettingsRepository::maintenanceMode(),
        ]));
    }

    protected static function flashRedirect(string $path, string $type, string $message): void
    {
        Session::flash($type, $message);
        self::redirect($path);
    }
}
