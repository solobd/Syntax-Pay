<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

/** Fixed-window rate limiter backed by the rate_limits table. */
final class RateLimiter
{
    /** Returns true when the request is allowed. */
    public static function hit(string $bucket, int $limit, int $windowSeconds): bool
    {
        $windowStart = date('Y-m-d H:i:s', intdiv(time(), $windowSeconds) * $windowSeconds);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO rate_limits (bucket_key, window_start, hit_count) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE hit_count = hit_count + 1'
        );
        $stmt->execute([$bucket, $windowStart]);
        $stmt = $pdo->prepare('SELECT hit_count FROM rate_limits WHERE bucket_key = ? AND window_start = ?');
        $stmt->execute([$bucket, $windowStart]);
        return (int) $stmt->fetchColumn() <= $limit;
    }
}
