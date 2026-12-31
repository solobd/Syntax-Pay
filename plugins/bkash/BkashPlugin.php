<?php
declare(strict_types=1);

namespace SyntaxPay\Plugins;

use SyntaxPay\Core\ParsedSms;
use SyntaxPay\Core\PaymentPlugin;
use SyntaxPay\Core\SmsParse;

/**
 * bKash plugin.
 *
 * Parser written from the provider SMS formats (sample values shown):
 *   "Cash In Tk 800.00 from 01712345678 successful. Fee Tk 0.00.
 *    Balance Tk 1,000.00. TrxID ABC123XYZ0 at 01/01/2026 10:00. ..."
 *   "You have received Tk 165.00 from 01912345678. Fee Tk 0.00.
 *    Balance Tk 500.00. TrxID XYZ789ABC1 at 01/01/2026 10:00"
 *
 * Only these money-received shapes are accepted. Send Money, Cash Out,
 * payment, recharge, OTP and promo messages are ignored; anything else
 * returns null and goes to manual review.
 */
final class BkashPlugin implements PaymentPlugin
{
    public function id(): string
    {
        return 'bkash';
    }

    public function displayName(): string
    {
        return 'bKash';
    }

    public function senderIds(): array
    {
        return ['bKash', '16247'];
    }

    public function parseSms(string $sender, string $body): ?ParsedSms
    {
        $text = SmsParse::normalize($body);
        $lower = strtolower($text);

        if (SmsParse::containsAny($lower, [
            'otp', 'verification code', 'one time password',
            'cash out', 'you have sent', 'send money tk',
            'payment tk', 'recharge', 'you have paid',
        ])) {
            return new ParsedSms('ignored');
        }

        $amount = null;
        $senderNumber = null;
        if (preg_match('/\bCash In Tk\.?\s*([\d,]+(?:\.\d{1,2})?)\s+from\s+(01\d{9})\b/i', $text, $m)
            || preg_match('/\bYou have received Tk\.?\s*([\d,]+(?:\.\d{1,2})?)\s+from\s+(01\d{9})\b/i', $text, $m)) {
            $amount = SmsParse::paisa($m[1]);
            $senderNumber = $m[2];
        }
        if ($amount === null) {
            return null;
        }

        $trxId = SmsParse::trxId($text, ['TrxID'], 8, 12);
        if ($trxId === null) {
            return null;
        }

        return new ParsedSms('received', $trxId, $amount, $senderNumber);
    }
}
