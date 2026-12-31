<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

/**
 * Small shared helpers for the SMS parsers in plugins/.
 *
 * Amounts are converted with string math only (integer paisa, never
 * float). Parsers stay strict: when a message does not clearly match
 * a money-received format they return null and the SMS goes to manual
 * review instead of being auto-verified.
 */
final class SmsParse
{
    /** Collapse all whitespace (including newlines) to single spaces. */
    public static function normalize(string $body): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $body));
    }

    /** True when the lower-cased body contains any of the phrases. */
    public static function containsAny(string $lowerBody, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            if (str_contains($lowerBody, $phrase)) {
                return true;
            }
        }
        return false;
    }

    /** "1,650.50" -> 165050 paisa. Null when the format is invalid. */
    public static function paisa(string $amount): ?int
    {
        $amount = str_replace(',', '', trim($amount));
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $amount, $m)) {
            return null;
        }
        $paisa = ((int) $m[1]) * 100;
        if (isset($m[2])) {
            $paisa += (int) str_pad($m[2], 2, '0');
        }
        return $paisa > 0 ? $paisa : null;
    }

    /**
     * Extract a transaction id after one of the given labels,
     * e.g. "TrxID ABC123XYZ0" or "TxnID: AB12CD34".
     */
    public static function trxId(string $body, array $labels, int $min = 6, int $max = 16): ?string
    {
        foreach ($labels as $label) {
            if (preg_match('/\b' . preg_quote($label, '/') . '\b[:\s]*([A-Za-z0-9]{' . $min . ',' . $max . '})\b/', $body, $m)) {
                return strtoupper($m[1]);
            }
        }
        return null;
    }

    /** Sender mobile number after "from", e.g. "from 01712345678". */
    public static function senderFrom(string $body): ?string
    {
        if (preg_match('/\bfrom\s+(?:A\/C[:\s]*)?(01\d{9})\b/i', $body, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * Amount tied to a money-received phrase, in either order:
     * "received Tk 165.00" or "Tk 165.00 received".
     * Fee and Balance amounts elsewhere in the SMS are not picked up
     * because the amount must sit next to the credit phrase.
     */
    public static function amountNearCredit(string $body, array $creditPhrases): ?int
    {
        $phrases = implode('|', array_map(
            static fn (string $p): string => preg_quote($p, '/'),
            $creditPhrases
        ));
        $amount = '([\d,]+(?:\.\d{1,2})?)';
        $currency = '(?:Tk\.?|BDT)';
        if (preg_match('/(?:' . $phrases . ')[^.]{0,40}?' . $currency . '\s*' . $amount . '/i', $body, $m)) {
            return self::paisa($m[1]);
        }
        if (preg_match('/' . $currency . '\s*' . $amount . '[^.]{0,40}?(?:' . $phrases . ')/i', $body, $m)) {
            return self::paisa($m[1]);
        }
        if (preg_match('/\bAmount[:\s]+' . $currency . '?\s*' . $amount . '/i', $body, $m)) {
            return self::paisa($m[1]);
        }
        return null;
    }
}
