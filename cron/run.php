<?php
declare(strict_types=1);

/**
 * Cron entry point. Run every minute:
 *   php /path/to/syntax-pay/cron/run.php
 * Or from a web cron service:
 *   https://pay.example.com/cron/run?key=YOUR_CRON_KEY
 */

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

use SyntaxPay\Core\Config;
use SyntaxPay\Services\CronService;

if (!Config::installed()) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Syntax Pay is not installed yet.\n");
        exit(1);
    }
    http_response_code(503);
    echo 'Not installed';
    exit;
}
Config::load();

if (PHP_SAPI !== 'cli') {
    $given = (string) ($_SERVER['HTTP_X_CRON_KEY'] ?? ($_GET['key'] ?? ''));
    $expected = (string) Config::get('cron_key', '');
    if ($expected === '' || !hash_equals($expected, $given)) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    header('Content-Type: application/json');
}

$result = CronService::run();
echo json_encode($result) . (PHP_SAPI === 'cli' ? "\n" : '');
