<?php
declare(strict_types=1);

namespace SyntaxPay\Controllers\Web;

use SyntaxPay\Core\Config;
use SyntaxPay\Core\Crypto;
use SyntaxPay\Core\PluginRegistry;
use SyntaxPay\Core\Session;
use SyntaxPay\Repositories\ApiKeyRepository;
use SyntaxPay\Repositories\AuditRepository;
use SyntaxPay\Repositories\DeviceRepository;
use SyntaxPay\Repositories\GatewayAccountRepository;
use SyntaxPay\Repositories\PaymentRepository;
use SyntaxPay\Repositories\SettingsRepository;
use SyntaxPay\Repositories\SmsLogRepository;
use SyntaxPay\Repositories\WebhookRepository;
use SyntaxPay\Services\MatchingService;
use SyntaxPay\Services\SsrfGuard;

final class AdminController extends BaseController
{
    private static function pluginMetas(): array
    {
        $metas = [];
        foreach (PluginRegistry::all() as $entry) {
            $metas[] = $entry['meta'];
        }
        return $metas;
    }

    public static function dashboard(): void
    {
        $user = self::requireAdmin();
        $reviewPayments = PaymentRepository::listFiltered('review', null, null, 500);
        self::renderAdmin($user, 'dashboard', 'Dashboard', 'admin/dashboard', [
            'stats' => PaymentRepository::stats(),
            'recent' => PaymentRepository::listFiltered(null, null, null, 10),
            'reviewCount' => count($reviewPayments) + count(SmsLogRepository::reviewQueue(500)),
            'deviceCount' => count(array_filter(
                DeviceRepository::all(),
                static fn ($d) => (int) $d['is_active'] === 1
            )),
        ]);
    }

    // ---------- Gateway accounts ----------

    public static function accounts(): void
    {
        $user = self::requireAdmin();
        $editing = null;
        if (!empty($_GET['edit'])) {
            $editing = GatewayAccountRepository::findById((int) $_GET['edit']);
        }
        self::renderAdmin($user, 'accounts', 'Gateway Accounts', 'admin/accounts', [
            'accounts' => GatewayAccountRepository::all(),
            'plugins' => self::pluginMetas(),
            'editing' => $editing,
        ]);
    }

    public static function accountCreate(): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $data = self::accountInput();
        if ($data === null) {
            self::flashRedirect('/admin/accounts', 'error', 'Invalid method or account number.');
        }
        try {
            $id = GatewayAccountRepository::create($data);
        } catch (\PDOException $e) {
            self::flashRedirect('/admin/accounts', 'error', 'This account number already exists for the method.');
            return;
        }
        AuditRepository::log('admin', (string) $user['id'], 'gateway_account.created', 'gateway_account', (string) $id);
        self::flashRedirect('/admin/accounts', 'ok', 'Gateway account added.');
    }

    public static function accountUpdate(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $data = self::accountInput();
        if ($data === null) {
            self::flashRedirect('/admin/accounts?edit=' . $id, 'error', 'Invalid method or account number.');
        }
        try {
            GatewayAccountRepository::update($id, $data);
        } catch (\PDOException $e) {
            self::flashRedirect('/admin/accounts?edit=' . $id, 'error', 'This account number already exists for the method.');
            return;
        }
        AuditRepository::log('admin', (string) $user['id'], 'gateway_account.updated', 'gateway_account', (string) $id);
        self::flashRedirect('/admin/accounts', 'ok', 'Gateway account updated.');
    }

    public static function accountDelete(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $account = GatewayAccountRepository::findById($id);
        if ($account === null) {
            self::flashRedirect('/admin/accounts', 'error', 'Gateway account not found.');
        }
        GatewayAccountRepository::delete($id);
        AuditRepository::log('admin', (string) $user['id'], 'gateway_account.deleted', 'gateway_account', (string) $id, [
            'method' => $account['method'],
            'account_number' => $account['account_number'],
            'account_name' => $account['account_name'],
        ]);
        self::flashRedirect('/admin/accounts', 'ok', 'Gateway account deleted.');
    }

    private static function accountInput(): ?array
    {
        $method = (string) ($_POST['method'] ?? '');
        $number = normalize_bd_number((string) ($_POST['account_number'] ?? ''));
        if (!PluginRegistry::exists($method) || !preg_match('/^01\d{9}$/', $number)) {
            return null;
        }
        $type = (string) ($_POST['account_type'] ?? 'personal');
        return [
            'method' => $method,
            'account_number' => $number,
            'account_name' => trim((string) ($_POST['account_name'] ?? '')) ?: null,
            'account_type' => in_array($type, ['personal', 'agent', 'merchant'], true) ? $type : 'personal',
            'instructions' => trim((string) ($_POST['instructions'] ?? '')) ?: null,
            'sort_order' => (int) ($_POST['sort_order'] ?? 0),
            'is_active' => ($_POST['is_active'] ?? '1') === '1',
        ];
    }

    // ---------- Payments ----------

    public static function payments(): void
    {
        $user = self::requireAdmin();
        $status = (string) ($_GET['status'] ?? '');
        $method = (string) ($_GET['method'] ?? '');
        $search = trim((string) ($_GET['q'] ?? ''));
        self::renderAdmin($user, 'payments', 'Payments', 'admin/payments', [
            'payments' => PaymentRepository::listFiltered($status ?: null, $method ?: null, $search ?: null),
            'status' => $status, 'method' => $method, 'search' => $search,
            'plugins' => self::pluginMetas(),
            'baseUrl' => Config::baseUrl(),
        ]);
    }

    public static function paymentNew(): void
    {
        $user = self::requireAdmin();
        self::renderAdmin($user, 'payments', 'New Payment Link', 'admin/payment_new', [
            'plugins' => array_values(array_filter(
                self::pluginMetas(),
                static fn ($meta) => SettingsRepository::methodEnabled((string) $meta['id'])
            )),
            'webhooks' => WebhookRepository::all(),
            'created' => null,
            'expiryDefault' => SettingsRepository::expiryMinutes(),
        ]);
    }

    public static function paymentCreate(): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $amountPaisa = paisa_from_taka((string) ($_POST['amount_taka'] ?? ''));
        if ($amountPaisa === null || $amountPaisa <= 0) {
            self::flashRedirect('/admin/payments/new', 'error', 'Enter a valid amount, e.g. 100.00');
        }
        $method = (string) ($_POST['method'] ?? '');
        $accountId = null;
        if ($method !== '') {
            if (!PluginRegistry::exists($method)) {
                self::flashRedirect('/admin/payments/new', 'error', 'Unknown payment method.');
            }
            if (!SettingsRepository::methodEnabled($method)) {
                self::flashRedirect('/admin/payments/new', 'error', 'This method is turned off in Settings.');
            }
            $account = GatewayAccountRepository::firstActiveForMethod($method);
            if ($account === null) {
                self::flashRedirect('/admin/payments/new', 'error', 'No active gateway account for this method.');
            }
            $accountId = (int) $account['id'];
        }
        $successUrl = trim((string) ($_POST['success_url'] ?? ''));
        $cancelUrl = trim((string) ($_POST['cancel_url'] ?? ''));
        foreach (['Success redirect URL' => $successUrl, 'Cancel URL' => $cancelUrl] as $label => $value) {
            if ($value !== '' && ($err = SsrfGuard::validateRedirectUrl($value)) !== null) {
                self::flashRedirect('/admin/payments/new', 'error', $label . ': ' . $err);
            }
        }
        $expiry = isset($_POST['expiry_minutes']) && $_POST['expiry_minutes'] !== ''
            ? max(5, min(1440, (int) $_POST['expiry_minutes']))
            : SettingsRepository::expiryMinutes();
        $publicId = random_token(16);
        $webhookId = (int) ($_POST['webhook_id'] ?? 0);
        $id = PaymentRepository::create([
            'public_id' => $publicId,
            'order_id' => trim((string) ($_POST['order_id'] ?? '')) ?: null,
            'amount_paisa' => $amountPaisa,
            'method' => $method ?: null,
            'gateway_account_id' => $accountId,
            'customer_name' => trim((string) ($_POST['customer_name'] ?? '')) ?: null,
            'customer_phone' => trim((string) ($_POST['customer_phone'] ?? '')) ?: null,
            'description' => trim((string) ($_POST['description'] ?? '')) ?: null,
            'success_url' => $successUrl !== '' ? $successUrl : null,
            'cancel_url' => $cancelUrl !== '' ? $cancelUrl : null,
            'webhook_id' => $webhookId > 0 ? $webhookId : null,
            'expires_at' => date('Y-m-d H:i:s', time() + $expiry * 60),
        ]);
        AuditRepository::log('admin', (string) $user['id'], 'payment.created', 'payment', (string) $id);
        self::renderAdmin($user, 'payments', 'New Payment Link', 'admin/payment_new', [
            'plugins' => array_values(array_filter(
                self::pluginMetas(),
                static fn ($meta) => SettingsRepository::methodEnabled((string) $meta['id'])
            )),
            'webhooks' => WebhookRepository::all(),
            'created' => ['checkout_url' => Config::baseUrl() . '/pay/' . $publicId],
            'expiryDefault' => SettingsRepository::expiryMinutes(),
        ]);
    }

    // ---------- Payment actions (verify / reject / expire / delete) ----------

    /** Where an action returns to. Whitelisted keys only — never a raw URL. */
    private static function paymentReturnPath(): string
    {
        $paths = [
            'payments' => '/admin/payments',
            'review' => '/admin/review',
            'dashboard' => '/admin',
        ];
        return $paths[(string) ($_POST['return_to'] ?? 'payments')] ?? '/admin/payments';
    }

    public static function paymentAction(int $id, string $action): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $return = self::paymentReturnPath();
        $adminId = (int) $user['id'];
        switch ($action) {
            case 'verify':
                $ok = MatchingService::manualVerify($id, $adminId);
                self::flashRedirect($return, $ok ? 'ok' : 'error',
                    $ok ? 'Payment #' . $id . ' verified.'
                        : 'Payment #' . $id . ' cannot be verified from its current state.');
                break;
            case 'reject':
                $ok = MatchingService::manualReject($id, $adminId);
                self::flashRedirect($return, $ok ? 'ok' : 'error',
                    $ok ? 'Payment #' . $id . ' rejected.'
                        : 'Payment #' . $id . ' cannot be rejected from its current state.');
                break;
            case 'expire':
                $ok = MatchingService::manualExpire($id, $adminId);
                self::flashRedirect($return, $ok ? 'ok' : 'error',
                    $ok ? 'Payment #' . $id . ' expired.'
                        : 'Payment #' . $id . ' cannot be expired from its current state.');
                break;
            case 'delete':
                $result = MatchingService::deletePayment($id, $adminId);
                if ($result === null) {
                    self::flashRedirect($return, 'error', 'Payment #' . $id . ' was not found.');
                }
                $message = 'Payment #' . $id . ' deleted permanently.';
                if ($result['webhook_delivered'] > 0) {
                    $message .= ' Its webhook was already delivered and cannot be recalled.';
                }
                if ($result['webhook_pending_cancelled'] > 0) {
                    $message .= ' ' . $result['webhook_pending_cancelled']
                        . ' pending webhook deliver'
                        . ($result['webhook_pending_cancelled'] === 1 ? 'y was' : 'ies were')
                        . ' cancelled.';
                }
                self::flashRedirect($return, 'ok', $message);
                break;
            default:
                self::flashRedirect($return, 'error', 'Unknown payment action.');
        }
    }

    // ---------- Review queue ----------

    public static function review(): void
    {
        $user = self::requireAdmin();
        self::renderAdmin($user, 'review', 'Review Queue', 'admin/review', [
            'payments' => PaymentRepository::listFiltered('review', null, null),
            'smsList' => SmsLogRepository::reviewQueue(),
            'plugins' => self::pluginMetas(),
        ]);
    }

    public static function reviewVerify(int $id): void
    {
        $_POST['return_to'] = 'review';
        self::paymentAction($id, 'verify');
    }

    public static function reviewReject(int $id): void
    {
        $_POST['return_to'] = 'review';
        self::paymentAction($id, 'reject');
    }

    public static function reviewAssignSms(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $method = (string) ($_POST['method'] ?? '');
        $trxId = strtoupper(trim((string) ($_POST['trx_id'] ?? '')));
        $amountPaisa = paisa_from_taka((string) ($_POST['amount_taka'] ?? ''));
        if (!PluginRegistry::exists($method) || $trxId === '' || $amountPaisa === null || $amountPaisa <= 0) {
            self::flashRedirect('/admin/review', 'error', 'Fill in method, TrxID and a valid amount.');
        }
        try {
            $status = MatchingService::assignSms(
                $id, $method, $trxId, $amountPaisa,
                trim((string) ($_POST['merchant_number'] ?? '')) ?: null,
                ($_POST['account_confirmed'] ?? '') === '1',
                (int) $user['id']
            );
        } catch (\PDOException $e) {
            self::flashRedirect('/admin/review', 'error', 'This TrxID is already recorded for the method.');
            return;
        }
        $messages = [
            'matched' => 'SMS matched and payment verified.',
            'unmatched' => 'SMS saved. Waiting for the customer to submit this TrxID.',
            'review' => 'SMS needs review (amount/account mismatch or late).',
        ];
        self::flashRedirect('/admin/review', 'ok', $messages[$status] ?? 'SMS processed.');
    }

    public static function reviewDismissSms(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $sms = SmsLogRepository::findById($id);
        if ($sms === null) {
            self::flashRedirect('/admin/review', 'error', 'SMS not found.');
        }
        SmsLogRepository::updateFields($id, ['status' => 'dismissed', 'review_reason' => 'dismissed_by_admin']);
        AuditRepository::log('admin', (string) $user['id'], 'sms.dismissed', 'sms_log', (string) $id, [
            'method' => $sms['method'], 'trx_id' => $sms['trx_id'],
            'previous_status' => $sms['status'],
        ]);
        self::flashRedirect('/admin/review', 'ok', 'SMS dismissed.');
    }

    public static function smsDelete(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $return = ((string) ($_POST['return_to'] ?? 'review')) === 'paste'
            ? '/admin/paste-sms' : '/admin/review';
        $sms = SmsLogRepository::findById($id);
        if ($sms === null) {
            self::flashRedirect($return, 'error', 'SMS not found.');
        }
        AuditRepository::log('admin', (string) $user['id'], 'sms.deleted', 'sms_log', (string) $id, [
            'method' => $sms['method'], 'trx_id' => $sms['trx_id'],
            'amount_paisa' => $sms['amount_paisa'] !== null ? (int) $sms['amount_paisa'] : null,
            'previous_status' => $sms['status'],
            'payment_id' => $sms['payment_id'] !== null ? (int) $sms['payment_id'] : null,
        ]);
        SmsLogRepository::delete($id);
        self::flashRedirect($return, 'ok', 'SMS deleted permanently.');
    }

    // ---------- Paste SMS ----------

    public static function pasteSms(): void
    {
        $user = self::requireAdmin();
        $result = null;
        $flash = Session::flash('paste_result');
        if ($flash !== null) {
            $decoded = json_decode($flash, true);
            $result = is_array($decoded) ? $decoded : null;
        }
        self::renderAdmin($user, 'paste', 'Paste SMS', 'admin/paste_sms', [
            'plugins' => self::pluginMetas(),
            'result' => $result,
            'recent' => SmsLogRepository::recent(10),
        ]);
    }

    public static function pasteSmsSubmit(): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $body = trim((string) ($_POST['sms_body'] ?? ''));
        if (strlen($body) < 10 || strlen($body) > 2000) {
            self::flashRedirect('/admin/paste-sms', 'error', 'Paste the full SMS text (10-2000 characters).');
        }
        $method = (string) ($_POST['method'] ?? '');
        if ($method !== '' && !PluginRegistry::exists($method)) {
            self::flashRedirect('/admin/paste-sms', 'error', 'Unknown payment method.');
        }
        $result = MatchingService::pasteSms(
            $body,
            $method !== '' ? $method : null,
            ($_POST['account_confirmed'] ?? '') === '1',
            (int) $user['id']
        );
        $result['body'] = $body;
        Session::flash('paste_result', (string) json_encode($result));
        self::redirect('/admin/paste-sms');
    }

    // ---------- API keys ----------

    public static function apiKeys(): void
    {
        $user = self::requireAdmin();
        self::renderAdmin($user, 'apikeys', 'API Keys', 'admin/apikeys', [
            'keys' => ApiKeyRepository::all(),
            'webhooks' => WebhookRepository::all(),
            'newKey' => Session::flash('new_api_key'),
        ]);
    }

    public static function apiKeyCreate(): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            self::flashRedirect('/admin/api-keys', 'error', 'Give the key a name.');
        }
        $webhookId = (int) ($_POST['default_webhook_id'] ?? 0);
        [$id, $plain] = ApiKeyRepository::create($name, $webhookId > 0 ? $webhookId : null);
        AuditRepository::log('admin', (string) $user['id'], 'api_key.created', 'api_key', (string) $id);
        Session::flash('new_api_key', $plain);
        self::redirect('/admin/api-keys');
    }

    public static function apiKeyToggle(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $key = ApiKeyRepository::findById($id);
        if ($key === null) {
            self::flashRedirect('/admin/api-keys', 'error', 'API key not found.');
        }
        $activate = (int) $key['is_active'] !== 1;
        ApiKeyRepository::setActive($id, $activate);
        AuditRepository::log('admin', (string) $user['id'],
            $activate ? 'api_key.enabled' : 'api_key.disabled', 'api_key', (string) $id, [
                'name' => $key['name'], 'key_prefix' => $key['key_prefix'],
            ]);
        self::flashRedirect('/admin/api-keys', 'ok',
            'API key "' . $key['name'] . '" ' . ($activate ? 'enabled.' : 'disabled.'));
    }

    public static function apiKeyDelete(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $key = ApiKeyRepository::findById($id);
        if ($key === null) {
            self::flashRedirect('/admin/api-keys', 'error', 'API key not found.');
        }
        ApiKeyRepository::delete($id);
        AuditRepository::log('admin', (string) $user['id'], 'api_key.deleted', 'api_key', (string) $id, [
            'name' => $key['name'], 'key_prefix' => $key['key_prefix'],
            'was_active' => (int) $key['is_active'] === 1,
        ]);
        self::flashRedirect('/admin/api-keys', 'ok', 'API key deleted.');
    }

    // ---------- Devices ----------

    public static function devices(): void
    {
        $user = self::requireAdmin();
        $devices = DeviceRepository::all();
        $deviceAccounts = [];
        foreach ($devices as $device) {
            $deviceAccounts[(int) $device['id']] = DeviceRepository::accountIds((int) $device['id']);
        }
        self::renderAdmin($user, 'devices', 'Devices', 'admin/devices', [
            'devices' => $devices,
            'accounts' => GatewayAccountRepository::all(),
            'deviceAccounts' => $deviceAccounts,
            'pairingCode' => Session::flash('pairing_code'),
            'baseUrl' => Config::baseUrl(),
        ]);
    }

    public static function devicePairingCode(): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $code = DeviceRepository::createPairingCode((int) $user['id']);
        AuditRepository::log('admin', (string) $user['id'], 'device.pairing_code_created');
        Session::flash('pairing_code', $code);
        self::redirect('/admin/devices');
    }

    public static function deviceRevoke(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $device = DeviceRepository::findById($id);
        if ($device === null) {
            self::flashRedirect('/admin/devices', 'error', 'Device not found.');
        }
        if ((int) $device['is_active'] !== 1) {
            self::flashRedirect('/admin/devices', 'error', 'This device is already revoked.');
        }
        DeviceRepository::revoke($id);
        AuditRepository::log('admin', (string) $user['id'], 'device.revoked', 'device', (string) $id, [
            'name' => $device['name'], 'public_id' => $device['public_id'],
        ]);
        self::flashRedirect('/admin/devices', 'ok', 'Device revoked. It will stop forwarding SMS.');
    }

    public static function deviceDelete(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $device = DeviceRepository::findById($id);
        if ($device === null) {
            self::flashRedirect('/admin/devices', 'error', 'Device not found.');
        }
        DeviceRepository::delete($id);
        AuditRepository::log('admin', (string) $user['id'], 'device.deleted', 'device', (string) $id, [
            'name' => $device['name'], 'public_id' => $device['public_id'],
            'was_active' => (int) $device['is_active'] === 1,
        ]);
        self::flashRedirect('/admin/devices', 'ok',
            'Device deleted. Pair the phone again if you need it back.');
    }

    public static function deviceAccounts(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $ids = array_map('intval', (array) ($_POST['account_ids'] ?? []));
        DeviceRepository::setAccounts($id, $ids);
        AuditRepository::log('admin', (string) $user['id'], 'device.accounts_updated', 'device', (string) $id);
        self::flashRedirect('/admin/devices', 'ok', 'Trusted accounts saved.');
    }

    // ---------- Webhooks ----------

    public static function webhooks(): void
    {
        $user = self::requireAdmin();
        $editing = null;
        if (!empty($_GET['edit'])) {
            $editing = WebhookRepository::findById((int) $_GET['edit']);
        }
        self::renderAdmin($user, 'webhooks', 'Webhooks', 'admin/webhooks', [
            'webhooks' => WebhookRepository::all(),
            'logs' => WebhookRepository::recentLogs(),
            'editing' => $editing,
            'newSecret' => Session::flash('new_webhook_secret'),
        ]);
    }

    public static function webhookCreate(): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $name = trim((string) ($_POST['name'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $error = $name === '' ? 'Give the webhook a name.' : SsrfGuard::validateWebhookUrl($url);
        if ($error !== null) {
            self::flashRedirect('/admin/webhooks', 'error', $error);
        }
        $secret = trim((string) ($_POST['secret'] ?? ''));
        if ($secret !== '' && strlen($secret) < 16) {
            self::flashRedirect('/admin/webhooks', 'error', 'Webhook secret must be at least 16 characters, or leave it empty to generate one.');
        }
        $generated = false;
        if ($secret === '') {
            $secret = 'whsec_' . random_token(24);
            $generated = true;
        }
        $id = WebhookRepository::create($name, $url, Crypto::encrypt($secret));
        AuditRepository::log('admin', (string) $user['id'], 'webhook.created', 'webhook', (string) $id);
        if ($generated) {
            Session::flash('new_webhook_secret', $secret);
        }
        Session::flash('ok', 'Webhook added.');
        self::redirect('/admin/webhooks');
    }

    public static function webhookUpdate(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $name = trim((string) ($_POST['name'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $error = $name === '' ? 'Give the webhook a name.' : SsrfGuard::validateWebhookUrl($url);
        if ($error !== null) {
            self::flashRedirect('/admin/webhooks?edit=' . $id, 'error', $error);
        }
        $secret = trim((string) ($_POST['secret'] ?? ''));
        if ($secret !== '' && strlen($secret) < 16) {
            self::flashRedirect('/admin/webhooks?edit=' . $id, 'error', 'Webhook secret must be at least 16 characters, or leave it empty to keep the current one.');
        }
        WebhookRepository::update(
            $id, $name, $url,
            $secret !== '' ? Crypto::encrypt($secret) : null,
            ($_POST['is_active'] ?? '1') === '1'
        );
        AuditRepository::log('admin', (string) $user['id'], 'webhook.updated', 'webhook', (string) $id);
        self::flashRedirect('/admin/webhooks', 'ok', 'Webhook updated.');
    }

    public static function webhookDelete(int $id): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $webhook = WebhookRepository::findById($id);
        if ($webhook === null) {
            self::flashRedirect('/admin/webhooks', 'error', 'Webhook not found.');
        }
        $cancelled = WebhookRepository::deletePendingForWebhook($id);
        WebhookRepository::delete($id);
        AuditRepository::log('admin', (string) $user['id'], 'webhook.deleted', 'webhook', (string) $id, [
            'name' => $webhook['name'],
            'host' => parse_url((string) $webhook['url'], PHP_URL_HOST),
            'pending_cancelled' => $cancelled,
        ]);
        $message = 'Webhook deleted.';
        if ($cancelled > 0) {
            $message .= ' ' . $cancelled . ' pending deliver'
                . ($cancelled === 1 ? 'y was' : 'ies were') . ' cancelled.';
        }
        self::flashRedirect('/admin/webhooks', 'ok', $message);
    }


    // ---------- Settings ----------

    public static function settings(): void
    {
        $user = self::requireAdmin();
        $settings = SettingsRepository::all();
        $cronResult = json_decode((string) ($settings['cron_last_result'] ?? ''), true);
        self::renderAdmin($user, 'settings', 'Settings', 'admin/settings', [
            'settings' => $settings,
            'plugins' => self::pluginMetas(),
            'sessionDays' => intdiv(Session::LIFETIME, 86400),
            'loginAt' => Session::loginAt(),
            'cronCommand' => 'php ' . dirname(__DIR__, 3) . '/cron/run.php',
            'cronLastRunAt' => (string) ($settings['cron_last_run_at'] ?? ''),
            'cronResult' => is_array($cronResult) ? $cronResult : null,
        ]);
    }

    public static function settingsSave(): void
    {
        $user = self::requireAdmin();
        self::verifyCsrfOrFail();
        $siteName = trim((string) ($_POST['site_name'] ?? ''));
        $siteUrl = rtrim(trim((string) ($_POST['site_url'] ?? '')), '/');
        $expiry = (int) ($_POST['checkout_expiry_minutes'] ?? 30);
        $language = (string) ($_POST['default_language'] ?? 'bn');
        $maintenanceMessage = trim((string) ($_POST['maintenance_message'] ?? ''));
        if ($siteName === '' || mb_strlen($siteName) > 80) {
            self::flashRedirect('/admin/settings', 'error', 'Site name is required (max 80 characters).');
        }
        if ($siteUrl !== '' && !Config::isValidBaseUrl($siteUrl)) {
            self::flashRedirect('/admin/settings', 'error', 'Site URL must be a valid http:// or https:// address without credentials');
        }
        if ($expiry < 5 || $expiry > 1440) {
            self::flashRedirect('/admin/settings', 'error', 'Checkout expiry must be between 5 and 1440 minutes.');
        }
        if (!in_array($language, ['bn', 'en'], true)) {
            self::flashRedirect('/admin/settings', 'error', 'Choose a valid default language.');
        }
        if (mb_strlen($maintenanceMessage) > 300) {
            self::flashRedirect('/admin/settings', 'error', 'Maintenance message is too long (max 300 characters).');
        }
        $values = [
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'checkout_expiry_minutes' => (string) $expiry,
            'default_language' => $language,
            'maintenance_mode' => ($_POST['maintenance_mode'] ?? '0') === '1' ? '1' : '0',
            'maintenance_message' => $maintenanceMessage,
        ];
        foreach (self::pluginMetas() as $meta) {
            $id = (string) $meta['id'];
            $values['method_enabled_' . $id] =
                ($_POST['method_enabled_' . $id] ?? '0') === '1' ? '1' : '0';
        }
        $before = SettingsRepository::all();
        SettingsRepository::setMany($values);
        $changed = [];
        foreach ($values as $key => $value) {
            if (($before[$key] ?? '') !== $value) {
                $changed[$key] = ['from' => $before[$key] ?? '', 'to' => $value];
            }
        }
        AuditRepository::log('admin', (string) $user['id'], 'settings.updated', 'settings', null, [
            'changed' => $changed,
        ]);
        self::flashRedirect('/admin/settings', 'ok', 'Settings saved successfully.');
    }

    // ---------- Documentation ----------

    public static function docs(): void
    {
        $user = self::requireAdmin();
        self::renderAdmin($user, 'docs', 'Documentation', 'admin/docs', [
            'baseUrl' => Config::baseUrl(),
            'siteName' => SettingsRepository::siteName(),
        ]);
    }

    // ---------- Audit ----------

    public static function audit(): void
    {
        $user = self::requireAdmin();
        self::renderAdmin($user, 'audit', 'Audit Logs', 'admin/audit', [
            'logs' => AuditRepository::recent(),
        ]);
    }
}
