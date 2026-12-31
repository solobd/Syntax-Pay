<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

final class View
{
    public static function render(string $template, array $data = []): void
    {
        $file = dirname(__DIR__) . '/Views/' . $template . '.php';
        if (!is_file($file)) {
            http_response_code(500);
            echo 'View not found';
            return;
        }
        extract($data, EXTR_SKIP);
        require $file;
    }
}
