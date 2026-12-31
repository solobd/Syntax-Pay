<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

/**
 * One payment method = one folder in plugins/ implementing this interface.
 * Adding a method must not require core changes.
 */
interface PaymentPlugin
{
    /** Machine id, e.g. "bkash". Must match plugin.json "id". */
    public function id(): string;

    /** Display name, e.g. "bKash". */
    public function displayName(): string;

    /** Approved SMS sender IDs for this method. */
    public function senderIds(): array;

    /**
     * Parse one SMS. Return null when the format is not recognised;
     * the SMS then goes to manual review and is never auto-verified.
     * Parsers are written only from real sample SMS, never guessed.
     */
    public function parseSms(string $sender, string $body): ?ParsedSms;
}
