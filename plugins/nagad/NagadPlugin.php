<?php
declare(strict_types=1);

namespace SyntaxPay\Plugins;

use SyntaxPay\Core\ParsedSms;
use SyntaxPay\Core\PaymentPlugin;
use SyntaxPay\Core\SmsParse;

/**
 * Nagad plugin.
 *
 * Parser written from the provider SMS formats (sample values shown):
 *   "Add Money from Bank is Successful. From: IBBL Amount: Tk 403.75
 *    TxnID: AB12CD34 Balance: Tk 500.00 01/01/2026 10:00"
 *   "Cash In Received. Amount: Tk 50.00 Uddokta: 01812345678
 *    TxnID: EF56GH78 Balance: 1,000.00 01/01/2026 10:00"
 *   "Money Received. Amount: Tk 3090.00 Sender: 01612345678 Ref: N/A
 *    TxnID: IJ90KL12 Balance: Tk 5,000.00 01/01/2026 10:00"
 *
 * Only these money-received headers are accepted. Money Sent, Cash Out,
 * payment, OTP and promo messages are ignored; anything else returns
 * null and goes to manual review.
 */
final class NagadPlugin implements PaymentPlugin
{
    public function id(): string
    {
        return 'nagad';
    }

    public function displayName(): string
    {
        return 'Nagad';
    }

    public function senderIds(): array
    {
        return ['Nagad'];
    }

    public function parseSms(string $sender, string $body): ?ParsedSms
    {
        $text = SmsParse::normalize($body);
        $lower = strtolower($text);

        if (SmsParse::containsAny($lower, [
            'otp', 'verification code', 'one time password',
            'money sent', 'cash out', 'send money successful',
            'payment successful', 'recharge successful',
        ])) {
            return new ParsedSms('ignored');
        }

        $isReceived = str_starts_with($lower, 'money received')
            || str_starts_with($lower, 'cash in received')
            || (str_starts_with($lower, 'add money') && str_contains($lower, 'successful'));
        if (!$isReceived) {
            return null;
        }

        if (!preg_match('/\bAmount[:\s]+(?:Tk\.?\s*)?([\d,]+(?:\.\d{1,2})?)/i', $text, $m)) {
            return null;
        }
        $amount = SmsParse::paisa($m[1]);
        $trxId = SmsParse::trxId($text, ['TxnID'], 6, 12);
        if ($amount === null || $trxId === null) {
            return null;
        }

        $senderNumber = null;
        if (preg_match('/\b(?:Sender|Uddokta)[:\s]+(01\d{9})\b/i', $text, $m)) {
            $senderNumber = $m[1];
        }

        return new ParsedSms('received', $trxId, $amount, $senderNumber);
    }
}
