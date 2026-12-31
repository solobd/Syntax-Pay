<?php
use SyntaxPay\Core\Session;
use SyntaxPay\Services\SsrfGuard;
/**
 * Expects: $payment, $methods (list of [meta, account]), $selected (method id|null),
 * $account (selected gateway account|null), $lang ('bn'|'en'), $error (?string)
 */
require dirname(__DIR__) . '/partials_icons.php';
$bn = ($lang ?? 'bn') === 'bn';
$t = $bn ? [
    'pay' => 'পেমেন্ট করুন', 'amount' => 'পরিমাণ', 'choose' => 'পেমেন্ট মাধ্যম বাছুন',
    'send_to' => 'এই নম্বরে টাকা পাঠান', 'copy' => 'কপি', 'copied' => 'কপি হয়েছে',
    'exact' => 'ঠিক এই পরিমাণ টাকা পাঠান',
    'trx' => 'Transaction ID (TrxID) দিন', 'submit' => 'যাচাই করুন',
    'waiting' => 'পেমেন্টের অপেক্ষায়… টাকা পাঠিয়ে TrxID জমা দিন।',
    'submitted' => 'TrxID জমা হয়েছে। যাচাই চলছে, একটু অপেক্ষা করুন…',
    'verified' => 'পেমেন্ট সফল হয়েছে!', 'review' => 'পেমেন্ট যাচাইয়ের জন্য পর্যালোচনায় আছে।',
    'expired' => 'সময় শেষ হয়ে গেছে। নতুন পেমেন্ট লিংক নিন।',
    'rejected' => 'পেমেন্ট গ্রহণ করা হয়নি।', 'time_left' => 'বাকি সময়',
    'order' => 'অর্ডার', 'return' => 'সাইটে ফিরে যান', 'secure' => 'নিরাপদ পেমেন্ট',
    'no_method' => 'এখন কোনো পেমেন্ট মাধ্যম চালু নেই। পরে আবার চেষ্টা করুন।',
    'step_method' => 'মাধ্যম বাছুন', 'step_send' => 'টাকা পাঠান', 'step_verify' => 'যাচাই করুন',
    'send_money' => 'Send Money', 'account_name' => 'অ্যাকাউন্টের নাম',
    'how' => 'কীভাবে পেমেন্ট করবেন',
    'how_1' => 'উপরের নম্বরে ঠিক %s Send Money করুন।',
    'how_2' => 'পাঠানো শেষে SMS-এ পাওয়া Transaction ID (TrxID) নিচে বসান।',
    'how_3' => '“যাচাই করুন” চাপুন — মিললেই পেমেন্ট সম্পন্ন হবে।',
    'trx_hint' => 'টাকা পাঠানোর পর SMS-এ TrxID পাবেন, যেমন ABC123XYZ',
    'method' => 'মাধ্যম', 'total' => 'মোট পরিমাণ',
    'footer' => 'আপনার পেমেন্ট %s দিয়ে নিরাপদে যাচাই করা হয়। সমস্যা হলে যেখান থেকে লিংক পেয়েছেন সেখানে যোগাযোগ করুন।',
    'do_not_close' => 'যাচাই শেষ না হওয়া পর্যন্ত এই পেজ বন্ধ করবেন না।',
    'redirecting' => '%s সেকেন্ডের মধ্যে আপনাকে পাঠানো হচ্ছে…', 'go_now' => 'এখনই যান',
] : [
    'pay' => 'Make Payment', 'amount' => 'Amount', 'choose' => 'Choose payment method',
    'send_to' => 'Send money to this number', 'copy' => 'Copy', 'copied' => 'Copied',
    'exact' => 'Send exactly this amount',
    'trx' => 'Enter Transaction ID (TrxID)', 'submit' => 'Verify Payment',
    'waiting' => 'Waiting for payment… Send money and submit the TrxID.',
    'submitted' => 'TrxID submitted. Verification in progress, please wait…',
    'verified' => 'Payment successful!', 'review' => 'Payment is under review.',
    'expired' => 'Time expired. Please request a new payment link.',
    'rejected' => 'Payment was not accepted.', 'time_left' => 'Time left',
    'order' => 'Order', 'return' => 'Return to site', 'secure' => 'Secure payment',
    'no_method' => 'No payment method is active right now. Please try later.',
    'step_method' => 'Choose method', 'step_send' => 'Send money', 'step_verify' => 'Verify',
    'send_money' => 'Send Money', 'account_name' => 'Account name',
    'how' => 'How to pay',
    'how_1' => 'Send Money exactly %s to the number above.',
    'how_2' => 'After sending, enter the Transaction ID (TrxID) from the SMS below.',
    'how_3' => 'Tap “Verify Payment” — once matched, your payment is complete.',
    'trx_hint' => 'You will get the TrxID in the SMS after sending, e.g. ABC123XYZ',
    'method' => 'Method', 'total' => 'Total amount',
    'footer' => 'Your payment is verified securely by %s. If anything goes wrong, contact the site that gave you this link.',
    'do_not_close' => 'Please do not close this page until verification finishes.',
    'redirecting' => 'Redirecting you in %s seconds…', 'go_now' => 'Go now',
];
$status = (string) $payment['status'];
// After a verified payment the customer is redirected automatically:
// to the merchant's success/redirect URL when one was given at creation
// (re-validated here), otherwise to the home page.
$redirectUrl = null;
if ($status === 'verified') {
    $candidate = trim((string) ($payment['success_url'] ?? ''));
    $redirectUrl = ($candidate !== '' && SsrfGuard::validateRedirectUrl($candidate) === null)
        ? $candidate : '/';
}
$redirectSeconds = 4;
$publicId = (string) $payment['public_id'];
$amountRaw = sprintf('%d.%02d', intdiv((int) $payment['amount_paisa'], 100), abs((int) $payment['amount_paisa']) % 100);
$activeStep = $status === 'submitted' ? 3 : ($account !== null ? 2 : 1);
$selectedMeta = null;
foreach ($methods as $entry) {
    if ($entry['meta']['id'] === $selected) {
        $selectedMeta = $entry['meta'];
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $bn ? 'bn' : 'en' ?>">
<head><?php $title = $t['pay']; require dirname(__DIR__) . '/partials_head.php'; ?>
<?php if ($redirectUrl !== null): ?>
<meta http-equiv="refresh" content="<?= $redirectSeconds + 1 ?>;url=<?= e($redirectUrl) ?>">
<?php endif; ?></head>
<body class="checkout-page">
<div class="checkout-shell"
     data-checkout data-status="<?= e($status) ?>"
     data-expires-at="<?= strtotime((string) $payment['expires_at']) ?>"
     data-created-at="<?= !empty($payment['created_at']) ? strtotime((string) $payment['created_at']) : '' ?>"
     data-status-url="/pay/<?= e($publicId) ?>/status"
     <?php if ($redirectUrl !== null): ?>data-redirect-url="<?= e($redirectUrl) ?>"
     data-redirect-seconds="<?= $redirectSeconds ?>"<?php endif; ?>>

  <div class="checkout-top">
    <img class="checkout-logo" src="<?= asset_url('img/logo-transparent.png') ?>" alt="<?= e($siteName ?? 'Syntax Pay') ?>" width="170" style="max-width:170px;height:auto">
    <div class="lang-toggle" role="group" aria-label="Language">
      <a class="<?= $bn ? 'on' : '' ?>"
         href="/pay/<?= e($publicId) ?>?lang=bn<?= $selected ? '&method=' . e($selected) : '' ?>">বাংলা</a>
      <a class="<?= !$bn ? 'on' : '' ?>"
         href="/pay/<?= e($publicId) ?>?lang=en<?= $selected ? '&method=' . e($selected) : '' ?>">English</a>
    </div>
  </div>

  <div class="card checkout-card">
    <div class="amount-hero">
      <span class="secure-badge"><?= sp_icon('shield') ?><?= e($t['secure']) ?></span>
      <div class="amount-label"><?= e($t['total']) ?></div>
      <div class="amount-value"><?= e(taka((int) $payment['amount_paisa'])) ?></div>
      <?php if (!empty($payment['description'])): ?>
        <div class="desc-line"><?= e($payment['description']) ?></div>
      <?php endif; ?>
      <?php if (!empty($payment['order_id'])): ?>
        <div class="order-chip"><?= e($t['order']) ?>&nbsp;<strong><?= e($payment['order_id']) ?></strong></div>
      <?php endif; ?>
      <?php if (in_array($status, ['pending', 'submitted'], true)): ?>
        <div class="countdown-wrap">
          <div class="countdown-pill" data-countdown-pill>
            <span class="pulse-dot pulse"></span>
            <span><?= e($t['time_left']) ?>: <strong data-countdown>--:--</strong></span>
          </div>
          <div class="countdown-track" aria-hidden="true"><span data-countdown-bar></span></div>
        </div>
      <?php endif; ?>
    </div>

    <?php if (in_array($status, ['pending', 'submitted'], true)): ?>
      <ol class="pay-steps" aria-label="<?= e($t['how']) ?>">
        <li class="<?= $activeStep > 1 ? 'done' : 'on' ?>"><span class="step-dot"><?= $activeStep > 1 ? sp_icon('check') : '1' ?></span><?= e($t['step_method']) ?></li>
        <li class="<?= $activeStep > 2 ? 'done' : ($activeStep === 2 ? 'on' : '') ?>"><span class="step-dot"><?= $activeStep > 2 ? sp_icon('check') : '2' ?></span><?= e($t['step_send']) ?></li>
        <li class="<?= $activeStep === 3 ? 'on' : '' ?>"><span class="step-dot">3</span><?= e($t['step_verify']) ?></li>
      </ol>
    <?php endif; ?>

    <div class="checkout-body">
      <?php if (!empty($error)): ?>
        <div class="alert alert-bad" role="alert"><?= sp_icon('alert') ?><div><?= e($error) ?></div></div>
      <?php endif; ?>

      <?php if (in_array($status, ['verified', 'expired', 'rejected', 'review'], true)): ?>
        <?php
          $hero = [
              'verified' => ['ok', 'check', $t['verified']],
              'expired' => ['bad', 'clock', $t['expired']],
              'rejected' => ['bad', 'x', $t['rejected']],
              'review' => ['warn', 'review', $t['review']],
          ][$status];
        ?>
        <div class="status-hero">
          <div class="status-ic <?= e($hero[0]) ?>"><?= sp_icon($hero[1]) ?></div>
          <p><?= e($hero[2]) ?></p>
          <dl class="pay-summary">
            <div><dt><?= e($t['amount']) ?></dt><dd><?= e(taka((int) $payment['amount_paisa'])) ?></dd></div>
            <?php if (!empty($payment['order_id'])): ?>
              <div><dt><?= e($t['order']) ?></dt><dd><?= e($payment['order_id']) ?></dd></div>
            <?php endif; ?>
            <?php if ($selectedMeta !== null): ?>
              <div><dt><?= e($t['method']) ?></dt><dd><?= e($selectedMeta['name']) ?></dd></div>
            <?php endif; ?>
            <?php if (!empty($payment['trx_id'])): ?>
              <div><dt>TrxID</dt><dd class="mono"><?= e($payment['trx_id']) ?></dd></div>
            <?php endif; ?>
          </dl>
          <?php if ($status === 'verified' && $redirectUrl !== null): ?>
            <p class="redirect-note" role="status">
              <span data-redirect-count><?= e(sprintf($t['redirecting'], $redirectSeconds)) ?></span>
            </p>
            <div class="redirect-track" aria-hidden="true"><span data-redirect-bar></span></div>
            <a class="btn btn-primary btn-block pay-submit" href="<?= e($redirectUrl) ?>"><?= e($t['go_now']) ?> <?= sp_icon('arrow') ?></a>
          <?php elseif ($status === 'expired' && !empty($payment['cancel_url'])
              && SsrfGuard::validateRedirectUrl((string) $payment['cancel_url']) === null): ?>
            <a class="btn btn-ghost btn-block pay-submit" href="<?= e($payment['cancel_url']) ?>"><?= e($t['return']) ?></a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <?php if ($status === 'submitted'): ?>
          <div class="alert alert-info" role="status"><?= sp_icon('clock') ?><div><?= e($t['submitted']) ?><br><span class="small"><?= e($t['do_not_close']) ?></span></div></div>
        <?php endif; ?>

        <?php if (empty($methods)): ?>
          <div class="alert alert-warn"><?= sp_icon('alert') ?><div><?= e($t['no_method']) ?></div></div>
        <?php else: ?>
          <div class="checkout-section-title"><span class="sec-num">1</span><?= e($t['choose']) ?></div>
          <div class="method-list" role="list">
            <?php foreach ($methods as $entry): ?>
              <?php $meta = $entry['meta']; $isSel = $selected === $meta['id']; ?>
              <a class="method-row <?= $isSel ? 'selected' : '' ?>" role="listitem"
                 <?= $isSel ? 'aria-current="true"' : '' ?>
                 style="--mcolor:<?= e($meta['color'] ?? '#2563eb') ?>"
                 href="/pay/<?= e($publicId) ?>?lang=<?= e($lang) ?>&method=<?= e($meta['id']) ?>">
                <span class="m-logo"><img src="/assets/<?= e($meta['logo']) ?>" alt="<?= e($meta['name']) ?>" width="64" style="max-width:64px;height:auto"></span>
                <span class="m-text">
                  <span class="m-name"><?= e($meta['name']) ?></span>
                  <span class="m-sub"><?= e($t['send_money']) ?> · <?= e(taka((int) $payment['amount_paisa'])) ?></span>
                </span>
                <span class="m-radio" aria-hidden="true"><?= $isSel ? sp_icon('check') : '' ?></span>
              </a>
            <?php endforeach; ?>
          </div>

          <?php if ($account !== null): ?>
            <div class="checkout-section-title" style="margin-top:1.5rem"><span class="sec-num">2</span><?= e($t['step_send']) ?></div>
            <div class="send-panel" style="--mcolor:<?= e($selectedMeta['color'] ?? '#2563eb') ?>">
              <div class="send-label"><?= e($t['send_to']) ?><?= $selectedMeta ? ' · ' . e($selectedMeta['name']) : '' ?></div>
              <div class="copy-row pay-copy">
                <span class="pay-number"><?= e($account['account_number']) ?></span>
                <button class="btn btn-soft btn-sm" type="button" data-copy="<?= e($account['account_number']) ?>" data-copied="<?= e($t['copied']) ?>"><?= sp_icon('copy') ?> <?= e($t['copy']) ?></button>
              </div>
              <?php if (!empty($account['account_name'])): ?>
                <div class="account-name"><?= e($t['account_name']) ?>: <strong><?= e($account['account_name']) ?></strong></div>
              <?php endif; ?>
              <div class="copy-row pay-copy amount-copy">
                <span class="pay-amount"><?= e(taka((int) $payment['amount_paisa'])) ?></span>
                <button class="btn btn-soft btn-sm" type="button" data-copy="<?= e($amountRaw) ?>" data-copied="<?= e($t['copied']) ?>"><?= sp_icon('copy') ?> <?= e($t['copy']) ?></button>
              </div>
              <p class="exact-note"><?= sp_icon('alert') ?>
                <span><?= e($t['exact']) ?>: <?= e(taka((int) $payment['amount_paisa'])) ?></span></p>
              <?php if (!empty($account['instructions'])): ?>
                <p class="muted small" style="margin:.55rem 0 0"><?= e($account['instructions']) ?></p>
              <?php endif; ?>
            </div>

            <div class="how-box">
              <div class="how-title"><?= sp_icon('info') ?><?= e($t['how']) ?></div>
              <ol>
                <li><?= e(sprintf($t['how_1'], taka((int) $payment['amount_paisa']))) ?></li>
                <li><?= e($t['how_2']) ?></li>
                <li><?= e($t['how_3']) ?></li>
              </ol>
            </div>

            <form method="post" action="/pay/<?= e($publicId) ?>/submit" style="margin-top:1.5rem">
              <?= Session::csrfField() ?>
              <div class="checkout-section-title"><span class="sec-num">3</span><?= e($t['step_verify']) ?></div>
              <input type="hidden" name="method" value="<?= e($selected) ?>">
              <input type="hidden" name="lang" value="<?= e($lang) ?>">
              <label class="label" for="trx_id"><?= e($t['trx']) ?></label>
              <input class="input mono trx-input" id="trx_id" name="trx_id" required maxlength="40"
                     autocomplete="off" autocapitalize="characters" spellcheck="false"
                     placeholder="ABC123XYZ"
                     value="<?= e($payment['trx_id'] ?? '') ?>">
              <div class="field-hint"><?= e($t['trx_hint']) ?></div>
              <button class="btn btn-primary btn-block pay-submit" type="submit">
                <?= sp_icon('shield') ?> <?= e($t['submit']) ?>
              </button>
            </form>
          <?php else: ?>
            <p class="waiting-note"><?= e($t['waiting']) ?></p>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <p class="secure-note"><?= sp_icon('lock') ?><span><?= e($t['secure']) ?> · <?= e($siteName ?? 'Syntax Pay') ?></span></p>
  <p class="checkout-footer"><?= e(sprintf($t['footer'], $siteName ?? 'Syntax Pay')) ?></p>
</div>
<script src="<?= asset_url('js/app.js') ?>"></script>
</body>
</html>
