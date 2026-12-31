<?php
declare(strict_types=1);

/**
 * Router for PHP's built-in server (local development only):
 *   php -S localhost:8000 -t public public/router.php
 * On Apache, public/.htaccess does this job.
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$file = realpath(__DIR__ . $path);
if ($path !== '/' && $file !== false && is_file($file)
    && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR)) {
    return false;
}
require __DIR__ . '/index.php';
