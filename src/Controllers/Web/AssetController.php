<?php
declare(strict_types=1);

namespace SyntaxPay\Controllers\Web;

/**
 * Serves static assets from src/assets through PHP.
 * (Shared-hosting extraction can break direct public/assets reads,
 * so assets live outside the web root like the SMS Gateway.)
 */
final class AssetController
{
    private const TYPES = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'webp' => 'image/webp',
    ];

    public static function serve(string $path): void
    {
        $base = realpath(dirname(__DIR__, 2) . '/assets');
        $file = $base === false ? false : realpath($base . '/' . $path);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($base === false || $file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)
            || !isset(self::TYPES[$ext]) || !is_file($file)) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $mtime = (int) filemtime($file);
        $etag = '"' . md5($file . $mtime) . '"';
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return;
        }
        header('Content-Type: ' . self::TYPES[$ext]);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=604800');
        header('ETag: ' . $etag);
        readfile($file);
    }
}
