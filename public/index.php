<?php
declare(strict_types=1);

/** Syntax Pay front controller. Document root must point to public/. */

$root = dirname(__DIR__);
require $root . '/src/Core/helpers.php';
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'SyntaxPay\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use SyntaxPay\Controllers\Api\ApiController;
use SyntaxPay\Controllers\Web\AdminController;
use SyntaxPay\Controllers\Web\AssetController;
use SyntaxPay\Controllers\Web\AuthController;
use SyntaxPay\Controllers\Web\CheckoutController;
use SyntaxPay\Controllers\Web\InstallController;
use SyntaxPay\Core\Config;
use SyntaxPay\Core\View;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
    . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; "
    . "connect-src 'self'; form-action 'self'; base-uri 'self'; "
    . "frame-ancestors 'self'; object-src 'none'");
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');

// Static assets (served from src/assets, outside the web root).
if (str_starts_with($path, '/assets/')) {
    AssetController::serve(substr($path, strlen('/assets/')));
    exit;
}

// Installer gate.
if (!Config::installed()) {
    if ($path === '/install' && $method === 'GET') {
        InstallController::show();
    } elseif ($path === '/install' && $method === 'POST') {
        InstallController::install();
    } else {
        header('Location: /install');
    }
    exit;
}
Config::load();

try {
    // Public pages
    if ($path === '/' && $method === 'GET') {
        header('Location: /admin');
    } elseif ($path === '/install') {
        InstallController::show();
    } elseif (preg_match('#^/pay/([a-f0-9]{32})$#', $path, $m) && $method === 'GET') {
        CheckoutController::show($m[1]);
    } elseif (preg_match('#^/pay/([a-f0-9]{32})/submit$#', $path, $m) && $method === 'POST') {
        CheckoutController::submit($m[1]);
    } elseif (preg_match('#^/pay/([a-f0-9]{32})/status$#', $path, $m) && $method === 'GET') {
        CheckoutController::status($m[1]);

    // Admin auth
    } elseif ($path === '/admin/login' && $method === 'GET') {
        AuthController::showLogin();
    } elseif ($path === '/admin/login' && $method === 'POST') {
        AuthController::login();
    } elseif ($path === '/admin/logout' && $method === 'POST') {
        AuthController::logout();

    // Admin panel
    } elseif ($path === '/admin' && $method === 'GET') {
        AdminController::dashboard();
    } elseif ($path === '/admin/accounts' && $method === 'GET') {
        AdminController::accounts();
    } elseif ($path === '/admin/accounts' && $method === 'POST') {
        AdminController::accountCreate();
    } elseif (preg_match('#^/admin/accounts/(\d+)/update$#', $path, $m) && $method === 'POST') {
        AdminController::accountUpdate((int) $m[1]);
    } elseif (preg_match('#^/admin/accounts/(\d+)/delete$#', $path, $m) && $method === 'POST') {
        AdminController::accountDelete((int) $m[1]);
    } elseif ($path === '/admin/payments' && $method === 'GET') {
        AdminController::payments();
    } elseif ($path === '/admin/payments/new' && $method === 'GET') {
        AdminController::paymentNew();
    } elseif ($path === '/admin/payments/new' && $method === 'POST') {
        AdminController::paymentCreate();
    } elseif (preg_match('#^/admin/payments/(\d+)/(verify|reject|expire|delete)$#', $path, $m) && $method === 'POST') {
        AdminController::paymentAction((int) $m[1], $m[2]);
    } elseif ($path === '/admin/review' && $method === 'GET') {
        AdminController::review();
    } elseif (preg_match('#^/admin/review/payments/(\d+)/verify$#', $path, $m) && $method === 'POST') {
        AdminController::reviewVerify((int) $m[1]);
    } elseif (preg_match('#^/admin/review/payments/(\d+)/reject$#', $path, $m) && $method === 'POST') {
        AdminController::reviewReject((int) $m[1]);
    } elseif (preg_match('#^/admin/review/sms/(\d+)/assign$#', $path, $m) && $method === 'POST') {
        AdminController::reviewAssignSms((int) $m[1]);
    } elseif (preg_match('#^/admin/review/sms/(\d+)/dismiss$#', $path, $m) && $method === 'POST') {
        AdminController::reviewDismissSms((int) $m[1]);
    } elseif (preg_match('#^/admin/sms/(\d+)/delete$#', $path, $m) && $method === 'POST') {
        AdminController::smsDelete((int) $m[1]);
    } elseif ($path === '/admin/paste-sms' && $method === 'GET') {
        AdminController::pasteSms();
    } elseif ($path === '/admin/paste-sms' && $method === 'POST') {
        AdminController::pasteSmsSubmit();
    } elseif ($path === '/admin/api-keys' && $method === 'GET') {
        AdminController::apiKeys();
    } elseif ($path === '/admin/api-keys' && $method === 'POST') {
        AdminController::apiKeyCreate();
    } elseif (preg_match('#^/admin/api-keys/(\d+)/toggle$#', $path, $m) && $method === 'POST') {
        AdminController::apiKeyToggle((int) $m[1]);
    } elseif (preg_match('#^/admin/api-keys/(\d+)/delete$#', $path, $m) && $method === 'POST') {
        AdminController::apiKeyDelete((int) $m[1]);
    } elseif ($path === '/admin/devices' && $method === 'GET') {
        AdminController::devices();
    } elseif ($path === '/admin/devices/pairing-code' && $method === 'POST') {
        AdminController::devicePairingCode();
    } elseif (preg_match('#^/admin/devices/(\d+)/revoke$#', $path, $m) && $method === 'POST') {
        AdminController::deviceRevoke((int) $m[1]);
    } elseif (preg_match('#^/admin/devices/(\d+)/delete$#', $path, $m) && $method === 'POST') {
        AdminController::deviceDelete((int) $m[1]);
    } elseif (preg_match('#^/admin/devices/(\d+)/accounts$#', $path, $m) && $method === 'POST') {
        AdminController::deviceAccounts((int) $m[1]);
    } elseif ($path === '/admin/webhooks' && $method === 'GET') {
        AdminController::webhooks();
    } elseif ($path === '/admin/webhooks' && $method === 'POST') {
        AdminController::webhookCreate();
    } elseif (preg_match('#^/admin/webhooks/(\d+)/update$#', $path, $m) && $method === 'POST') {
        AdminController::webhookUpdate((int) $m[1]);
    } elseif (preg_match('#^/admin/webhooks/(\d+)/delete$#', $path, $m) && $method === 'POST') {
        AdminController::webhookDelete((int) $m[1]);
    } elseif ($path === '/admin/audit' && $method === 'GET') {
        AdminController::audit();
    } elseif ($path === '/admin/settings' && $method === 'GET') {
        AdminController::settings();
    } elseif ($path === '/admin/settings' && $method === 'POST') {
        AdminController::settingsSave();
    } elseif ($path === '/admin/docs' && $method === 'GET') {
        AdminController::docs();

    // Web cron trigger (key protected)
    } elseif ($path === '/cron/run' && $method === 'GET') {
        // Header preferred (query strings end up in server logs);
        // ?key= still works for web-cron services that cannot set headers.
        $given = (string) ($_SERVER['HTTP_X_CRON_KEY'] ?? ($_GET['key'] ?? ''));
        $expected = (string) Config::get('cron_key', '');
        if ($expected === '' || !hash_equals($expected, $given)) {
            http_response_code(403);
            echo 'Forbidden';
        } else {
            header('Content-Type: application/json');
            echo json_encode(\SyntaxPay\Services\CronService::run());
        }

    // REST API
    } elseif ($path === '/api/v1/health' && $method === 'GET') {
        ApiController::health();
    } elseif ($path === '/api/v1/payments' && $method === 'POST') {
        ApiController::createPayment();
    } elseif (preg_match('#^/api/v1/payments/([A-Za-z0-9]+)$#', $path, $m) && $method === 'GET') {
        ApiController::paymentStatus($m[1]);
    } elseif ($path === '/api/v1/devices/pair' && $method === 'POST') {
        ApiController::pairDevice();
    } elseif ($path === '/api/v1/devices/config' && $method === 'GET') {
        ApiController::deviceConfig();
    } elseif ($path === '/api/v1/sms' && $method === 'POST') {
        ApiController::submitSms();
    } else {
        http_response_code(404);
        if (str_starts_with($path, '/api/')) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Endpoint not found']]);
        } else {
            View::render('error', ['heading' => '404 Not Found', 'message' => 'The page you requested does not exist.']);
        }
    }
} catch (\Throwable $e) {
    error_log('SyntaxPay: ' . $e->getMessage());
    http_response_code(500);
    if (str_starts_with($path, '/api/')) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => ['code' => 'SERVER_ERROR', 'message' => 'Internal server error']]);
    } else {
        $debug = (bool) Config::get('debug', false);
        View::render('error', [
            'heading' => 'Something went wrong',
            'message' => $debug ? $e->getMessage() : 'Please try again later.',
        ]);
    }
}
