<?php
use SyntaxPay\Core\Session;
/** Expects: $plugins, $webhooks, $created (?array with checkout_url) */
?>
<?php if (!empty($created)): ?>
  <div class="alert alert-ok"><?= sp_icon('check') ?>
    <div><strong>Payment link created.</strong> Share it with your customer:
      <div class="copy-row" style="margin-top:.6rem;background:#fff">
        <span class="mono"><?= e($created['checkout_url']) ?></span>
        <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($created['checkout_url']) ?>"><?= sp_icon('copy') ?> Copy</button>
      </div>
    </div>
  </div>
<?php endif; ?>
<div class="card card-pad" style="max-width:720px">
  <div class="card-head">
    <div>
      <h2 class="section-title">Create a payment link</h2>
      <p class="section-sub">The customer pays by mobile banking and submits the TrxID for verification.</p>
    </div>
  </div>
  <form method="post" action="/admin/payments/new">
    <?= Session::csrfField() ?>
    <div class="form-grid cols-2">
      <div><label class="label" for="amount_taka">Amount (taka)</label>
        <input class="input num" id="amount_taka" name="amount_taka" required placeholder="100.00"></div>
      <div><label class="label" for="order_id">Order ID (optional)</label>
        <input class="input" id="order_id" name="order_id" maxlength="120" placeholder="INV-1001"></div>
      <div><label class="label" for="method">Method (optional)</label>
        <select class="input" id="method" name="method">
          <option value="">Customer chooses</option>
          <?php foreach ($plugins as $meta): ?>
            <option value="<?= e($meta['id']) ?>"><?= e($meta['name']) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div><label class="label" for="expiry_minutes">Expiry (minutes)</label>
        <input class="input num" id="expiry_minutes" name="expiry_minutes" type="number" value="<?= (int) ($expiryDefault ?? 30) ?>" min="5" max="1440"></div>
      <div><label class="label" for="customer_name">Customer name</label>
        <input class="input" id="customer_name" name="customer_name" maxlength="120"></div>
      <div><label class="label" for="customer_phone">Customer phone</label>
        <input class="input" id="customer_phone" name="customer_phone" maxlength="30"></div>
    </div>
    <div style="margin-top:1rem"><label class="label" for="description">Description</label>
      <input class="input" id="description" name="description" maxlength="255"></div>
    <div style="margin-top:1rem"><label class="label" for="success_url">Redirect URL after success (optional)</label>
      <input class="input" id="success_url" name="success_url" type="url" maxlength="500"
             placeholder="https://example.com/thanks" autocomplete="off">
      <div class="field-hint">After a verified payment the customer is sent here automatically.
        Leave empty to send them to the home page.</div></div>
    <div style="margin-top:1rem"><label class="label" for="cancel_url">Cancel URL (optional)</label>
      <input class="input" id="cancel_url" name="cancel_url" type="url" maxlength="500"
             placeholder="https://example.com/cart" autocomplete="off">
      <div class="field-hint">Shown as a return link if the payment expires unpaid.</div></div>
    <div style="margin-top:1rem"><label class="label" for="webhook_id">Webhook (optional)</label>
      <select class="input" id="webhook_id" name="webhook_id">
        <option value="">None</option>
        <?php foreach ($webhooks as $w): ?>
          <option value="<?= (int) $w['id'] ?>"><?= e($w['name']) ?> — <?= e($w['url']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <button class="btn btn-primary" type="submit" style="margin-top:1.4rem"><?= sp_icon('plus') ?> Create payment link</button>
  </form>
</div>
