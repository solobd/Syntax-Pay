<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

/**
 * Result of parsing one SMS.
 * type: 'received' (money received), 'ignored' (send money / cash out /
 * OTP / promo), or 'unparsed' (format not recognised -> manual review).
 */
final class ParsedSms
{
    public function __construct(
        public string $type = 'unparsed',
        public ?string $trxId = null,
        public ?int $amountPaisa = null,
        public ?string $senderNumber = null,
        public ?string $merchantNumber = null,
    ) {
    }
}
