<?php
declare(strict_types=1);

/** Escape output for HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Versioned asset URL. The ?v= filemtime makes the browser fetch the new
 * file after an update instead of reusing a stale cached copy (assets are
 * served with a long Cache-Control, so unversioned URLs can keep an old
 * stylesheet alive for days and break the design after an upgrade).
 */
function asset_url(string $path): string
{
    $file = dirname(__DIR__) . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (int) filemtime($file) : 0;
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

/** Current time in the configured timezone, MySQL DATETIME format. */
function now_str(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Human-readable date/time for display, always in Asia/Dhaka:
 * "31 Dec 2026, 2:26 PM". Accepts a MySQL DATETIME string (stored in
 * Asia/Dhaka local time) or a Unix timestamp. Returns '-' when empty
 * or unparsable, so views never print a raw "2026-12-31 14:26:17".
 */
function fmt_dt(string|int|null $value): string
{
    if ($value === null || $value === '' || $value === 0 || $value === '0'
        || str_starts_with((string) $value, '0000-00-00')) {
        return '-';
    }
    $tz = new DateTimeZone('Asia/Dhaka');
    try {
        $dt = is_int($value)
            ? (new DateTimeImmutable('@' . $value))->setTimezone($tz)
            : new DateTimeImmutable((string) $value, $tz);
    } catch (Throwable) {
        return '-';
    }
    return $dt->format('j M Y, g:i A');
}

/** Format integer paisa as taka, e.g. 1550 -> "৳15.50". */
function taka(int $paisa): string
{
    $sign = $paisa < 0 ? '-' : '';
    $abs = abs($paisa);
    return $sign . '৳' . number_format(intdiv($abs, 100)) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Convert a taka string like "15.50" to integer paisa without floats.
 * Returns null when the format is invalid.
 */
function paisa_from_taka(string $value): ?int
{
    $value = trim(str_replace(',', '', $value));
    if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $value, $m)) {
        return null;
    }
    $paisa = ((int) $m[1]) * 100;
    if (isset($m[2])) {
        $paisa += (int) str_pad($m[2], 2, '0');
    }
    return $paisa;
}

/** Cryptographically secure random hex token. */
function random_token(int $bytes = 20): string
{
    return bin2hex(random_bytes($bytes));
}

/** Client IP address. */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** Normalise a Bangladeshi mobile number to 01XXXXXXXXX when possible. */
function normalize_bd_number(string $number): string
{
    $digits = preg_replace('/\D+/', '', $number) ?? '';
    if (str_starts_with($digits, '880') && strlen($digits) === 13) {
        $digits = substr($digits, 2);
    }
    return $digits;
}
