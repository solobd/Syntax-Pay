<?php
declare(strict_types=1);

/**
 * Sample Syntax Pay webhook receiver.
 * Copy this into your own site (any PHP system) and fill in the secret
 * you created in Syntax Pay admin -> Webhooks.
 *
 * Rules:
 *  - Verify the HMAC signature before trusting anything.
 *  - Treat event_id as an idempotency key: never credit twice.
 *  - Answer 200 quickly; do heavy work after responding if needed.
 */

$webhookSecret = getenv('SYNTAXPAY_WEBHOOK_SECRET') ?: 'whsec_replace_me';

$rawBody = (string) file_get_contents('php://input');
$timestamp = (string) ($_SERVER['HTTP_X_SYNTAXPAY_TIMESTAMP'] ?? '');
$signature = (string) ($_SERVER['HTTP_X_SYNTAXPAY_SIGNATURE'] ?? '');

if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit('Stale timestamp');
}
$expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);
if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    exit('Bad signature');
}

$event = json_decode($rawBody, true);
if (!is_array($event) || ($event['type'] ?? '') !== 'payment.verified') {
    http_response_code(400);
    exit('Unknown event');
}

// In your system, after verification:
// 1. Check event_id was not processed before (unique column).
// 2. Find the order by $event['order_id'].
// 3. Confirm $event['amount_paisa'] matches the order total.
// 4. Mark the order paid / credit the customer balance.

http_response_code(200);
echo 'OK';
