<?php
/** Expects: $siteName, $message, $lang ('bn'|'en') */
require dirname(__DIR__) . '/partials_icons.php';
$bn = ($lang ?? 'bn') === 'bn';
?>
<!DOCTYPE html>
<html lang="<?= $bn ? 'bn' : 'en' ?>">
<head><?php $title = $bn ? 'আপডেট চলছে' : 'Maintenance'; require dirname(__DIR__) . '/partials_head.php'; ?></head>
<body class="checkout-page">
<div class="checkout-shell">
  <div class="checkout-top">
    <img class="checkout-logo" src="<?= asset_url('img/logo-transparent.png') ?>"
         alt="<?= e($siteName ?? 'Syntax Pay') ?>" width="170" style="max-width:170px;height:auto">
  </div>
  <div class="card checkout-card">
    <div class="amount-hero">
      <span class="secure-badge"><?= sp_icon('settings') ?><?= $bn ? 'আপডেট চলছে' : 'Maintenance' ?></span>
      <div class="amount-label" style="margin-top:.9rem"><?= e($siteName ?? 'Syntax Pay') ?></div>
    </div>
    <div class="checkout-body">
      <div class="status-hero">
        <div class="status-ic warn"><?= sp_icon('clock') ?></div>
        <p><?= e($message) ?></p>
        <p class="muted small" style="margin:0">
          <?= $bn
            ? 'আপনার টাকা কাটা হয়নি। কিছুক্ষণ পরে একই পেমেন্ট লিংক থেকে আবার চেষ্টা করুন।'
            : 'No money has been taken. Please try the same payment link again shortly.' ?>
        </p>
      </div>
    </div>
  </div>
  <p class="secure-note"><?= sp_icon('lock') ?><span><?= $bn ? 'নিরাপদ পেমেন্ট' : 'Secure payment' ?> · <?= e($siteName ?? 'Syntax Pay') ?></span></p>
</div>
</body>
</html>
