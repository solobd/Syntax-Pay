<?php
declare(strict_types=1);

namespace SyntaxPay\Plugins;

use SyntaxPay\Core\ParsedSms;
use SyntaxPay\Core\PaymentPlugin;
use SyntaxPay\Core\SmsParse;

/**
 * Upay plugin.
 *
 * No real sample SMS was available yet, so this parser is deliberately
 * strict and generic: it accepts a message only when it clearly shows
 * a money-received phrase (received / cash in / add money / credited),
 * an amount written next to that phrase, and a TrxID. Outgoing
 * messages (sent, cash out, withdrawal, debit, payment) and OTP/promo
 * are ignored. Anything doubtful returns null and goes to manual
 * review — it is never auto-verified. Matching still requires
 * method + account + TrxID + amount to match a payment exactly.
 *
 * When the merchant supplies a real Upay SMS sample, tighten this
 * parser to that exact format.
 */
final class UpayPlugin implements PaymentPlugin
{
    public function id(): string
    {
        return 'upay';
    }

    public function displayName(): string
    {
        return 'Upay';
    }

    public function senderIds(): array
    {
        return ['upay'];
    }

    public function parseSms(string $sender, string $body): ?ParsedSms
    {
        $text = SmsParse::normalize($body);
        $lower = strtolower($text);

        if (SmsParse::containsAny($lower, [
            'otp', 'verification code', 'one time password',
            'cash out', 'you have sent', 'money sent', 'sent tk', 'send money',
            'withdrawal', 'debited', 'payment tk', 'recharge',
        ])) {
            return new ParsedSms('ignored');
        }

        $creditPhrases = ['received', 'cash in', 'add money', 'credited'];
        if (!SmsParse::containsAny($lower, $creditPhrases)) {
            return null;
        }

        $amount = SmsParse::amountNearCredit($text, $creditPhrases);
        $trxId = SmsParse::trxId($text, ['TrxID'], 6, 16);
        if ($amount === null || $trxId === null) {
            return null;
        }

        return new ParsedSms('received', $trxId, $amount, SmsParse::senderFrom($text));
    }
}
