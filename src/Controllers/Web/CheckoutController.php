<?php
declare(strict_types=1);

namespace SyntaxPay\Controllers\Web;

use SyntaxPay\Core\PluginRegistry;
use SyntaxPay\Core\RateLimiter;
use SyntaxPay\Core\Session;
use SyntaxPay\Core\View;
use SyntaxPay\Repositories\GatewayAccountRepository;
use SyntaxPay\Repositories\PaymentRepository;
use SyntaxPay\Repositories\SettingsRepository;
use SyntaxPay\Services\MatchingService;

final class CheckoutController extends BaseController
{
    /** Methods the customer can choose: plugin meta + first active account. */
    private static function availableMethods(?string $presetMethod): array
    {
        $methods = [];
        foreach (PluginRegistry::all() as $id => $entry) {
            if (!SettingsRepository::methodEnabled($id)) {
                continue;
            }
            if ($presetMethod !== null && $presetMethod !== '' && $id !== $presetMethod) {
                continue;
            }
            $account = GatewayAccountRepository::firstActiveForMethod($id);
            if ($account !== null) {
                $methods[] = ['meta' => $entry['meta'], 'account' => $account];
            }
        }
        return $methods;
    }

    private static function renderPay(array $payment, string $lang, ?string $selected, ?string $error): void
    {
        $methods = self::availableMethods($payment['method'] ?? null);
        if ($selected === null && count($methods) === 1) {
            $selected = (string) $methods[0]['meta']['id'];
        }
        $account = null;
        foreach ($methods as $entry) {
            if ($entry['meta']['id'] === $selected) {
                $account = $entry['account'];
            }
        }
        if ($account === null) {
            $selected = null;
        }
        View::render('checkout/pay', [
            'siteName' => SettingsRepository::siteName(),
            'payment' => $payment,
            'methods' => $methods,
            'selected' => $selected,
            'account' => $account,
            'lang' => $lang,
            'error' => $error,
        ]);
    }

    /**
     * Maintenance mode blocks checkout payment for everyone, including
     * a signed-in admin. Admin login and the whole admin panel always
     * stay open so maintenance can be turned off from Settings.
     */
    private static function maintenanceBlocksCheckout(): bool
    {
        return SettingsRepository::maintenanceMode();
    }

    private static function renderMaintenance(string $lang): void
    {
        http_response_code(503);
        View::render('checkout/maintenance', [
            'siteName' => SettingsRepository::siteName(),
            'message' => SettingsRepository::maintenanceMessage(),
            'lang' => $lang,
        ]);
    }

    public static function show(string $publicId): void
    {
        $payment = PaymentRepository::findByPublicId($publicId);
        if ($payment === null) {
            http_response_code(404);
            View::render('error', ['heading' => 'Payment not found', 'message' => 'This payment link is invalid.']);
            return;
        }
        // Lazy expiry so the page is correct even before cron runs.
        if (in_array($payment['status'], ['pending', 'submitted'], true)
            && strtotime((string) $payment['expires_at']) < time()) {
            PaymentRepository::updateFields((int) $payment['id'], ['status' => 'expired']);
            $payment['status'] = 'expired';
        }
        $langParam = (string) ($_GET['lang'] ?? '');
        $lang = in_array($langParam, ['bn', 'en'], true)
            ? $langParam : SettingsRepository::defaultLanguage();
        if (self::maintenanceBlocksCheckout()
            && !in_array($payment['status'], ['verified'], true)) {
            self::renderMaintenance($lang);
            return;
        }
        $selected = isset($_GET['method']) ? (string) $_GET['method'] : ($payment['method'] ?? null);
        self::renderPay($payment, $lang, $selected, Session::flash('checkout_error'));
    }

    public static function submit(string $publicId): void
    {
        self::verifyCsrfOrFail();
        $langParam = (string) ($_POST['lang'] ?? '');
        $lang = in_array($langParam, ['bn', 'en'], true)
            ? $langParam : SettingsRepository::defaultLanguage();
        if (self::maintenanceBlocksCheckout()) {
            self::renderMaintenance($lang);
            return;
        }
        $payment = PaymentRepository::findByPublicId($publicId);
        if ($payment === null) {
            http_response_code(404);
            View::render('error', ['heading' => 'Payment not found', 'message' => 'This payment link is invalid.']);
            return;
        }
        $method = (string) ($_POST['method'] ?? '');
        $trxId = strtoupper(trim((string) ($_POST['trx_id'] ?? '')));
        $fail = static function (string $bnMsg, string $enMsg) use ($publicId, $lang, $method): void {
            Session::flash('checkout_error', $lang === 'bn' ? $bnMsg : $enMsg);
            header('Location: /pay/' . $publicId . '?lang=' . $lang . '&method=' . urlencode($method));
            exit;
        };
        if (!RateLimiter::hit('checkout:' . client_ip(), 20, 600)) {
            $fail('অনেকবার চেষ্টা করেছেন। কিছুক্ষণ পরে আবার চেষ্টা করুন।', 'Too many attempts. Please try again later.');
        }
        if (!PluginRegistry::exists($method)) {
            $fail('পেমেন্ট মাধ্যম বাছুন।', 'Please choose a payment method.');
        }
        if (!SettingsRepository::methodEnabled($method)) {
            $fail('এই মাধ্যম এখন বন্ধ আছে। অন্য মাধ্যম বাছুন।', 'This method is turned off. Please choose another method.');
        }
        if (!empty($payment['method']) && $payment['method'] !== $method) {
            $fail('এই পেমেন্টের মাধ্যম নির্দিষ্ট করা আছে।', 'The method for this payment is fixed.');
        }
        if (!preg_match('/^[A-Z0-9]{6,40}$/', $trxId)) {
            $fail('সঠিক Transaction ID দিন।', 'Enter a valid Transaction ID.');
        }
        $account = GatewayAccountRepository::firstActiveForMethod($method);
        if ($account === null) {
            $fail('এই মাধ্যম এখন চালু নেই।', 'This method is not active right now.');
        }
        $result = MatchingService::submitTrx(
            (int) $payment['id'], $method, (int) $account['id'], $trxId
        );
        if (!$result['ok']) {
            $fail(
                'এই Transaction ID ইতোমধ্যে ব্যবহার হয়েছে বা পেমেন্ট শেষ হয়ে গেছে।',
                (string) ($result['error'] ?? 'Could not submit Transaction ID.')
            );
        }
        header('Location: /pay/' . $publicId . '?lang=' . $lang . '&method=' . urlencode($method));
        exit;
    }

    /** JSON status for checkout polling. */
    public static function status(string $publicId): void
    {
        header('Content-Type: application/json');
        $payment = PaymentRepository::findByPublicId($publicId);
        if ($payment === null) {
            http_response_code(404);
            echo json_encode(['ok' => false]);
            return;
        }
        // Reflect expiry immediately even before cron runs.
        $status = (string) $payment['status'];
        if (in_array($status, ['pending', 'submitted'], true)
            && strtotime((string) $payment['expires_at']) < time()) {
            $status = 'expired';
        }
        echo json_encode([
            'ok' => true,
            'status' => $status,
            'amount_paisa' => (int) $payment['amount_paisa'],
            'method' => $payment['method'],
            'expires_at' => $payment['expires_at'],
        ]);
    }
}
