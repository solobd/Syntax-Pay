<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

use RuntimeException;

/**
 * Encryption for secrets that must be recovered to verify signatures
 * (webhook and device secrets). AES-256-GCM, key from config.php
 * which lives outside the web root.
 */
final class Crypto
{
    private static function key(): string
    {
        $encoded = (string) Config::get('encryption_key', '');
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('Encryption key is missing or invalid in config.php');
        }
        return $key;
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed');
        }
        return 'v1:' . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($cipher);
    }

    public static function decrypt(string $stored): string
    {
        $parts = explode(':', $stored);
        if (count($parts) !== 4 || $parts[0] !== 'v1') {
            throw new RuntimeException('Invalid encrypted value');
        }
        $plain = openssl_decrypt(
            (string) base64_decode($parts[3], true),
            'aes-256-gcm',
            self::key(),
            OPENSSL_RAW_DATA,
            (string) base64_decode($parts[1], true),
            (string) base64_decode($parts[2], true)
        );
        if ($plain === false) {
            throw new RuntimeException('Decryption failed');
        }
        return $plain;
    }

    public static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    public static function hmac(string $secret, string $data): string
    {
        return hash_hmac('sha256', $data, $secret);
    }

    public static function equals(string $known, string $given): bool
    {
        return hash_equals($known, $given);
    }
}
