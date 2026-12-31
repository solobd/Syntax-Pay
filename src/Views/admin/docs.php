<?php
/** Expects: $baseUrl, $siteName */
$base = rtrim((string) $baseUrl, '/');
$name = (string) ($siteName ?? 'Syntax Pay');

$curlCreate = <<<CODE
curl -X POST {$base}/api/v1/payments \\
  -H "Authorization: Bearer sp_live_YOUR_API_KEY" \\
  -H "Content-Type: application/json" \\
  -d '{
    "amount_paisa": 1550,
    "order_id": "INV-1001",
    "description": "Order INV-1001",
    "success_url": "https://your-site.com/payment/success",
    "cancel_url": "https://your-site.com/cart",
    "expiry_minutes": 30
  }'
CODE;

$phpCreate = <<<'CODE'
<?php
// Integrating site থেকে Syntax Pay API-তে payment তৈরির উদাহরণ।
// API key server-side config/environment-এ থাকে; browser-এ পাঠানো হয় না।

$syntaxPayUrl = 'https://pay.example.com'; // Syntax Pay installation-এর ঠিকানা
$apiKey = getenv('SYNTAXPAY_API_KEY');     // sp_live_...

$payload = [
    'amount_paisa' => 1550,                 // 1550 paisa = ৳15.50 (integer)
    'order_id'     => 'INV-1001',           // integrating site-এর unique order ID
    'description'  => 'Order INV-1001',
    'success_url'  => 'https://your-site.com/payment/success',
    'cancel_url'   => 'https://your-site.com/cart',
    'expiry_minutes' => 30,
    // 'method' => 'bkash',                 // ঐচ্ছিক: মাধ্যম নির্দিষ্ট করা যায়
];

$ch = curl_init($syntaxPayUrl . '/api/v1/payments');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 20,
]);
$response = json_decode((string) curl_exec($ch), true);
curl_close($ch);

if (!($response['ok'] ?? false)) {
    // error code ও message: $response['error']['code'], ['message']
    exit('Payment তৈরি করা যায়নি।');
}

// checkout_url-এ redirect:
header('Location: ' . $response['data']['checkout_url']);
exit;
CODE;

$phpWebhook = <<<'CODE'
<?php
// syntaxpay-webhook.php — integrating site-এর webhook endpoint।
// এই URL ও secret Syntax Pay admin-এর Webhooks অংশে সংরক্ষিত থাকে।

$webhookSecret = getenv('SYNTAXPAY_WEBHOOK_SECRET'); // whsec_...

$rawBody   = (string) file_get_contents('php://input');
$timestamp = (string) ($_SERVER['HTTP_X_SYNTAXPAY_TIMESTAMP'] ?? '');
$signature = (string) ($_SERVER['HTTP_X_SYNTAXPAY_SIGNATURE'] ?? '');

// ১) Timestamp যাচাই: ৫ মিনিটের বেশি পুরোনো request গ্রহণযোগ্য নয়।
if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit('Stale timestamp');
}

// ২) Signature যাচাই সম্পন্ন না হলে payload ব্যবহার করা হয় না।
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

// ৩) event_id unique column-এ সংরক্ষণ করা হয়, ফলে double credit হয় না।
//    Retry-তে একই event এলে 200 response ফেরত যায়।
//    উদাহরণ (PDO):
//    $stmt = $pdo->prepare(
//      'INSERT IGNORE INTO processed_events (event_id) VALUES (?)');
//    $stmt->execute([$event['event_id']]);
//    if ($stmt->rowCount() === 0) { http_response_code(200); exit('OK'); }

// ৪) order_id দিয়ে order শনাক্ত করে amount মিলিয়ে সেবা সক্রিয় করা হয়।
//    $orderId    = $event['order_id'];
//    $amountPaisa = (int) $event['amount_paisa'];
//    amount order-এর মোট টাকার সঙ্গে মিললে:
//      - order paid হিসেবে চিহ্নিত হয় / balance-এ টাকা যোগ হয়
//      - সংশ্লিষ্ট package বা সেবা সক্রিয় হয়

http_response_code(200);
echo 'OK';
CODE;

$curlStatus = <<<CODE
curl {$base}/api/v1/payments/INV-PAYMENT-ID \\
  -H "Authorization: Bearer sp_live_YOUR_API_KEY"
CODE;

$phpStatus = <<<'CODE'
<?php
// Webhook না পৌঁছালে status API দিয়ে payment-এর অবস্থা যাচাই করা যায়।
$ch = curl_init('https://pay.example.com/api/v1/payments/' . $paymentId);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . getenv('SYNTAXPAY_API_KEY')],
    CURLOPT_TIMEOUT => 20,
]);
$response = json_decode((string) curl_exec($ch), true);
curl_close($ch);

$status = $response['data']['status'] ?? 'unknown';
// pending / submitted = যাচাই সম্পন্ন হয়নি
// verified            = সেবা সক্রিয় করা যায় (একবারই)
// expired / rejected  = সেবা সক্রিয় করা হয় না
CODE;

$codeBlock = static function (string $title, string $code, string $lang = ''): void {
    ?>
    <div class="code-block">
      <div class="code-head">
        <span><?= e($title) ?><?= $lang !== '' ? ' · ' . e($lang) : '' ?></span>
        <button class="btn btn-ghost btn-sm" type="button"
                data-copy="<?= e($code) ?>"><?= sp_icon('copy') ?> Copy</button>
      </div>
      <pre><code><?= e($code) ?></code></pre>
    </div>
    <?php
};
?>
<div class="docs-hero card">
  <div>
    <span class="docs-eyebrow"><?= sp_icon('book') ?> Integration Guide</span>
    <h2><?= e($name) ?> Integration</h2>
    <p>
      Integrating site API দিয়ে payment তৈরি করে। Customer checkout পেজে
      bKash, Nagad, Rocket বা Upay-তে টাকা পাঠিয়ে Transaction ID জমা দেয়।
      Merchant ফোনে আসা SMS-এর সঙ্গে তথ্য মিললে payment verified হয় এবং
      <?= e($name) ?> webhook-এর মাধ্যমে integrating site-কে জানায়।
      এই পেজে integration-এর ধাপ, API request ও webhook handling বর্ণনা করা হয়েছে।
    </p>
    <div class="docs-flow" aria-label="Payment flow">
      <span>Integrating site</span><?= sp_icon('arrow') ?>
      <span>API payment</span><?= sp_icon('arrow') ?>
      <span>Checkout</span><?= sp_icon('arrow') ?>
      <span>SMS যাচাই</span><?= sp_icon('arrow') ?>
      <span>Webhook</span><?= sp_icon('arrow') ?>
      <span>সেবা সক্রিয়</span>
    </div>
  </div>
</div>

<nav class="docs-toc card" aria-label="Documentation contents">
  <a href="#step-1">১. প্রস্তুতি</a>
  <a href="#step-2">২. Payment তৈরি</a>
  <a href="#step-3">৩. Checkout</a>
  <a href="#step-4">৪. Webhook</a>
  <a href="#step-5">৫. Status যাচাই</a>
  <a href="#example">পূর্ণ উদাহরণ</a>
  <a href="#operations">App, Paste SMS ও Cron</a>
  <a href="#checklist">শেষ checklist</a>
</nav>

<div class="stack docs-stack">
  <section class="card card-pad docs-step" id="step-1">
    <div class="docs-step-head"><span class="step-num">১</span>
      <div><h2 class="section-title">প্রস্তুতি</h2>
      <p class="section-sub">Integration-এর আগে gateway account, webhook ও API key তৈরি করা প্রয়োজন।</p></div>
    </div>
    <ol class="docs-list">
      <li><strong>Gateway account:</strong>
        <a href="/admin/accounts">Gateway Accounts</a> অংশে bKash, Nagad, Rocket ও Upay
        account-এর নম্বর, নাম ও ধরন (Personal, Agent বা Merchant) সংরক্ষণ করা হয়।
        Checkout পেজে এই নম্বরই customer-কে দেখানো হয়।</li>
      <li><strong>Webhook:</strong>
        <a href="/admin/webhooks">Webhooks</a> অংশে integrating site-এর webhook URL
        (যেমন <span class="mono">https://your-site.com/syntaxpay-webhook.php</span>) সংরক্ষণ করা হয়।
        Secret সরাসরি দেওয়া যায়; খালি রাখলে সিস্টেম secret তৈরি করে একবার দেখায়।
        Secret integrating site-এর server-side config বা environment-এ সংরক্ষিত থাকে।</li>
      <li><strong>API key:</strong>
        <a href="/admin/api-keys">API Keys</a> অংশে integrating site-এর জন্য key তৈরি করা হয়।
        প্রয়োজনে default webhook নির্ধারণ করা যায়।
        Plain key (<span class="mono">sp_live_...</span>) শুধু একবার দেখানো হয় এবং
        server-side config-এ সংরক্ষিত থাকে। Browser বা mobile app-এ API key রাখা হয় না।</li>
      <li><strong>Settings:</strong>
        <a href="/admin/settings">Settings</a> অংশে site name, site URL, checkout expiry,
        default ভাষা ও সক্রিয় payment method নির্ধারণ করা হয়।
        Maintenance mode চালু থাকলে checkout payment বন্ধ থাকে।</li>
    </ol>
    <div class="alert alert-info"><?= sp_icon('info') ?><div>
      API-র ঠিকানা: <span class="mono"><?= e($base) ?>/api/v1</span> ·
      সব request-এ header থাকবে <span class="mono">Authorization: Bearer sp_live_...</span>
    </div></div>
  </section>

  <section class="card card-pad docs-step" id="step-2">
    <div class="docs-step-head"><span class="step-num">২</span>
      <div><h2 class="section-title">API দিয়ে payment তৈরি</h2>
      <p class="section-sub">Payment তৈরির request integrating site-এর server থেকে পাঠানো হয়।</p></div>
    </div>
    <ul class="docs-list">
      <li><strong>amount_paisa</strong> integer হিসেবে পাঠানো হয় (1550 = ৳15.50)।
        বিকল্প হিসেবে <span class="mono">amount_taka: "15.50"</span> string গ্রহণযোগ্য।</li>
      <li><strong>order_id</strong> integrating site-এর unique order নম্বর।
        একই API key ও order_id দিয়ে পুনরায় request এলে নতুন payment তৈরি না হয়ে
        বিদ্যমান payment ফেরত আসে (idempotent)।</li>
      <li><strong>success_url</strong> থাকলে verified payment-এর পর checkout পেজ সেখানে redirect করে;
        না থাকলে home page-এ redirect হয়। <strong>cancel_url</strong> payment-এর মেয়াদ শেষ হলে
        ফেরার লিংক হিসেবে দেখানো হয়।</li>
      <li><strong>method</strong> না থাকলে checkout পেজে customer মাধ্যম নির্বাচন করে।
        <span class="mono">bkash</span>, <span class="mono">nagad</span>,
        <span class="mono">rocket</span> বা <span class="mono">upay</span> দিলে মাধ্যম নির্দিষ্ট থাকে।</li>
      <li>সফল request-এর response <strong>201</strong> এবং <span class="mono">data.checkout_url</span>।
        Error response-এর format:
        <span class="mono">{ "ok": false, "error": { "code": "...", "message": "..." } }</span></li>
    </ul>
    <?php $codeBlock('Payment তৈরি — cURL', $curlCreate, 'bash'); ?>
    <?php $codeBlock('Payment তৈরি — PHP', $phpCreate, 'PHP'); ?>
  </section>

  <section class="card card-pad docs-step" id="step-3">
    <div class="docs-step-head"><span class="step-num">৩</span>
      <div><h2 class="section-title">Checkout</h2>
      <p class="section-sub">Payment তৈরির পর customer-কে response-এর checkout_url-এ redirect করা হয়।</p></div>
    </div>
    <ol class="docs-list">
      <li>Checkout পেজে মাধ্যম, merchant নম্বর ও টাকার পরিমাণ দেখানো হয়।
        Customer ওই নম্বরে নির্দিষ্ট পরিমাণ টাকা পাঠায়। পেজের ভাষা বাংলা বা English করা যায়।</li>
      <li>টাকা পাঠানোর পর <strong>Transaction ID (TrxID)</strong> checkout পেজে জমা দেওয়া হয়।
        পেজ নির্দিষ্ট বিরতিতে payment status যাচাই করে।</li>
      <li>Merchant ফোনের SMS-এর সঙ্গে তথ্য মিললে payment <strong>verified</strong> হয়।
        Checkout পেজ success অবস্থা দেখিয়ে কয়েক সেকেন্ড পর <strong>success_url</strong>-এ
        redirect করে; success_url না থাকলে home page-এ redirect হয়।</li>
      <li>নির্ধারিত সময় শেষ হলে payment <strong>expired</strong> হয়।
        নতুন payment তৈরি ছাড়া একই checkout লিংকে আর টাকা জমা দেওয়া যায় না।
        একই TrxID একাধিক payment-এ ব্যবহার করা যায় না।</li>
    </ol>
    <div class="alert alert-warn"><?= sp_icon('alert') ?><div>
      Success URL-এ পৌঁছানো payment verified হওয়ার প্রমাণ নয়, কারণ URL-টি সরাসরিও খোলা যায়।
      সেবা সক্রিয় করার ভিত্তি হলো যাচাইকৃত <strong>webhook</strong>, অথবা status API-তে
      <strong>verified</strong> অবস্থা।
    </div></div>
  </section>

  <section class="card card-pad docs-step" id="step-4">
    <div class="docs-step-head"><span class="step-num">৪</span>
      <div><h2 class="section-title">Webhook</h2>
      <p class="section-sub">Payment verified হলে <?= e($name) ?> নির্ধারিত webhook URL-এ JSON payload পাঠায়।</p></div>
    </div>
    <p class="docs-text">Webhook-এ আসবে <span class="mono">event_id</span>, <span class="mono">type: payment.verified</span>,
      <span class="mono">payment_id</span>, <span class="mono">order_id</span>,
      <span class="mono">amount_paisa</span>, <span class="mono">method</span>,
      <span class="mono">trx_id</span> ও <span class="mono">verified_at</span>।
      Header-এ থাকবে <span class="mono">X-SyntaxPay-Timestamp</span> ও
      <span class="mono">X-SyntaxPay-Signature: sha256=HMAC(secret, timestamp + "." + body)</span>।</p>
    <ol class="docs-list">
      <li><strong>Signature যাচাই:</strong> signature না মিললে response হয় 401 এবং payload প্রক্রিয়া করা হয় না।</li>
      <li><strong>Idempotency:</strong> <span class="mono">event_id</span> processed event হিসেবে
        unique ভাবে সংরক্ষণ করা হয়। Retry-তে একই event এলে সেবা দ্বিতীয়বার সক্রিয় না করে 200 response ফেরত যায়।</li>
      <li><strong>Amount যাচাই:</strong> payload-এর <span class="mono">order_id</span> ও
        <span class="mono">amount_paisa</span> integrating site-এর order record-এর সঙ্গে মিলতে হয়।
        না মিললে সেবা সক্রিয় হয় না।</li>
      <li>যাচাই সম্পন্ন হলে সংশ্লিষ্ট order বা সেবা সক্রিয় করে <strong>200</strong> response দেওয়া হয়।
        সফল response না পেলে delivery cron-এর মাধ্যমে ১, ৫ ও ১৫ মিনিট এবং ১ ও ৬ ঘণ্টা পর পুনরায় চেষ্টা করা হয়।</li>
    </ol>
    <?php $codeBlock('Webhook receiver — PHP', $phpWebhook, 'PHP'); ?>
    <p class="docs-text small muted">সম্পূর্ণ নমুনা receiver:
      <span class="mono">examples/webhook-receiver.php</span></p>
  </section>

  <section class="card card-pad docs-step" id="step-5">
    <div class="docs-step-head"><span class="step-num">৫</span>
      <div><h2 class="section-title">Payment status যাচাই API</h2>
      <p class="section-sub">Webhook delivery বিলম্বিত হলে status API দিয়ে payment-এর অবস্থা যাচাই করা যায়।</p></div>
    </div>
    <ul class="docs-list">
      <li><span class="mono">GET /api/v1/payments/{id}</span> — numeric ID বা public_id দুটোই গ্রহণযোগ্য।
        Response শুধু সংশ্লিষ্ট API key দিয়ে তৈরি payment-এর ক্ষেত্রে পাওয়া যায়।</li>
      <li>Status-এর সম্ভাব্য মান: <strong>pending</strong>, <strong>submitted</strong>,
        <strong>verified</strong>, <strong>review</strong>, <strong>expired</strong> ও <strong>rejected</strong>।</li>
      <li>Status verified হলেও সেবা সক্রিয় করার প্রক্রিয়া idempotent হতে হয়,
        যাতে webhook ও status API দুই পথে একই payment দুইবার প্রক্রিয়া না হয়।</li>
    </ul>
    <?php $codeBlock('Status যাচাই — cURL', $curlStatus, 'bash'); ?>
    <?php $codeBlock('Status যাচাই — PHP', $phpStatus, 'PHP'); ?>
  </section>

  <section class="card card-pad docs-step" id="example">
    <div class="docs-step-head"><span class="step-num">★</span>
      <div><h2 class="section-title">উদাহরণ: wallet balance-এ টাকা যোগ</h2>
      <p class="section-sub">Wallet-ভিত্তিক সিস্টেমে Add Money flow-এর সাধারণ রূপ।</p></div>
    </div>
    <ol class="docs-list">
      <li>Customer ৳100 Add Money নির্বাচন করলে integrating site একটি pending
        add-money record তৈরি করে। Record-এর ID <span class="mono">order_id</span> হিসেবে
        (যেমন <span class="mono">ADD-5001</span>), amount_paisa <span class="mono">10000</span> এবং
        success_url হিসেবে wallet পেজের ঠিকানা API request-এ পাঠানো হয়।</li>
      <li>Customer checkout পেজে দেখানো bKash নম্বরে ৳100 পাঠিয়ে TrxID জমা দেয়।
        Merchant ফোনের SMS-এর সঙ্গে তথ্য মিললে payment verified হয়।</li>
      <li>Webhook payload-এ <span class="mono">order_id: ADD-5001</span> ও
        <span class="mono">amount_paisa: 10000</span> থাকে। Receiver signature ও event_id যাচাই করে
        record-টি paid হিসেবে চিহ্নিত করে এবং balance-এ ৳100 যোগ করে।</li>
      <li>এরপর customer success_url-এ ফিরে হালনাগাদ balance দেখতে পায়।
        Webhook বিলম্বিত হলে status API দিয়েও verified অবস্থা যাচাই করা যায়;
        idempotency-র কারণে balance একবারই যোগ হয়।</li>
      <li>একই পদ্ধতি package, subscription বা course access-এর ক্ষেত্রেও প্রযোজ্য:
        সেবাটি order_id-র সঙ্গে যুক্ত থাকে এবং verified webhook-এর পর সক্রিয় হয়।</li>
    </ol>
  </section>

  <section class="card card-pad docs-step" id="operations">
    <div class="docs-step-head"><span class="step-num">⚙</span>
      <div><h2 class="section-title">SMS যাচাই ও পরিচালনা</h2>
      <p class="section-sub">Android companion app, Paste SMS, Review Queue, cron ও maintenance mode সংক্রান্ত তথ্য।</p></div>
    </div>
    <ul class="docs-list">
      <li><strong>Android companion app:</strong> merchant ফোনের app-এ
        <a href="/admin/devices">Devices</a> অংশের pairing code (মেয়াদ ১০ মিনিট, একবার ব্যবহারযোগ্য)
        ও server ঠিকানা (<span class="mono"><?= e($base) ?></span>) দেওয়া হয়।
        Devices পেজে ওই ফোনের জন্য trusted gateway account নির্ধারণ করা হয়।
        App শুধু bKash, Nagad, Rocket ও Upay-এর নতুন SMS server-এ পাঠায়।</li>
      <li><strong>Paste SMS:</strong> companion app ছাড়া
        <a href="/admin/paste-sms">Paste SMS</a> অংশে merchant ফোনের SMS জমা দেওয়া যায়।
        SMS একই নিয়মে parse ও match করা হয়।</li>
      <li><strong>Review Queue:</strong> amount বা account না মিললে, অথবা SMS সন্দেহজনক হলে
        payment <a href="/admin/review">Review Queue</a>-তে থাকে এবং স্বয়ংক্রিয়ভাবে verified হয় না।
        Admin সেখান থেকে সিদ্ধান্ত নিতে পারেন।</li>
      <li><strong>Cron:</strong> প্রতি মিনিটে cron চালানো প্রয়োজন; command
        <a href="/admin/settings">Settings</a> পেজে পাওয়া যায়।
        Cron মেয়াদোত্তীর্ণ payment expire করে এবং ব্যর্থ webhook delivery পুনরায় চেষ্টা করে।
        শেষ cron run-এর সময় Settings পেজে দেখানো হয়।</li>
      <li><strong>Maintenance mode:</strong> চালু থাকলে admin login থাকলেও checkout payment
        বন্ধ থাকে এবং API দিয়ে নতুন payment তৈরি করা যায় না। Payment status ও webhook সক্রিয় থাকে।
        Admin login ও admin panel খোলা থাকে এবং panel-এ সতর্ক banner দেখানো হয়।</li>
    </ul>
  </section>

  <section class="card card-pad docs-step" id="checklist">
    <div class="docs-step-head"><span class="step-num">✓</span>
      <div><h2 class="section-title">Production checklist</h2>
      <p class="section-sub">Production-এ চালুর আগে নিচের বিষয়গুলো যাচাই করা হয়।</p></div>
    </div>
    <ul class="docs-check">
      <li>Gateway account-এর নম্বর ও নাম ঠিক আছে</li>
      <li>API key ও webhook secret শুধু সার্ভারে আছে, browser-এ নয়</li>
      <li>Webhook receiver signature যাচাই করে, event_id দিয়ে double credit আটকায়</li>
      <li>amount_paisa order-এর টাকার সঙ্গে মিলিয়ে তবেই সেবা চালু হয়</li>
      <li>Success page দেখেই সেবা চালু হয় না — webhook/status verified লাগে</li>
      <li>Cron প্রতি মিনিটে চলছে (Settings-এ last run দেখা যাচ্ছে)</li>
      <li>Merchant ফোনে app pairing ও trusted account ঠিক আছে, অথবা Paste SMS দিয়ে test হয়েছে</li>
      <li>Maintenance mode বন্ধ আছে</li>
    </ul>
  </section>
</div>
