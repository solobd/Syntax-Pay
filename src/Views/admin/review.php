<?php
use SyntaxPay\Core\Session;
/** Expects: $payments (review), $smsList (review queue), $plugins */
?>
<div class="stack">
  <div class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title">Payments in review</h2>
        <p class="section-sub">Mismatched or suspicious payments waiting for your decision</p>
      </div>
    </div>
    <?php if (empty($payments)): ?>
      <div class="empty-state"><?= sp_icon('check') ?><p>No payments waiting for review.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-wide tbl-review-payments tbl-pay-review">
      <thead><tr><th>ID</th><th>Order</th><th>Amount</th><th>Method</th><th>TrxID</th><th>Reason</th><th class="actions-head">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($payments as $p): ?>
        <tr>
          <td class="nowrap" data-label="ID">#<?= (int) $p['id'] ?></td>
          <td data-label="Order"><?= e($p['order_id'] ?? '-') ?></td>
          <td class="amount" data-label="Amount"><?= e(taka((int) $p['amount_paisa'])) ?></td>
          <td data-label="Method">
            <?php if (!empty($p['method']) && in_array($p['method'], ['bkash', 'nagad', 'rocket', 'upay'], true)): ?>
              <span class="method-chip"><img width="28" style="max-width:28px;height:auto" src="/assets/img/gateways/<?= e($p['method']) ?>.jpg" alt=""><?= e($p['method']) ?></span>
            <?php else: ?><?= e($p['method'] ?? '-') ?><?php endif; ?>
          </td>
          <td class="mono" data-label="TrxID"><?= e($p['trx_id'] ?? '-') ?></td>
          <td data-label="Reason"><?= e($p['review_reason'] ?? '-') ?></td>
          <td class="actions-cell" data-label=""><?php $returnTo = 'review'; require __DIR__ . '/partials_payment_actions.php'; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>

  <div>
    <h2 class="section-title" style="margin-bottom:.35rem">Unmatched / unparsed SMS</h2>
    <p class="muted small" style="margin:0 0 1rem">
      These SMS could not be matched automatically. Check the parsed
      method, TrxID and amount, correct them if needed, and the normal
      matching rules will run. New SMS can also be added from
      <a href="/admin/paste-sms">Paste SMS</a>.
    </p>
    <div class="stack">
    <?php foreach ($smsList as $sms): ?>
      <div class="card card-pad">
        <div class="meta-row" style="margin-bottom:.8rem">
          <strong style="color:var(--navy)">#<?= (int) $sms['id'] ?></strong>
          <span class="badge badge-<?= e($sms['status']) ?>"><?= e($sms['status']) ?></span>
          <span class="muted small">From: <strong><?= e($sms['sender']) ?></strong> · <?= e(fmt_dt($sms['created_at'] ?? null)) ?></span>
          <?php if (!empty($sms['review_reason'])): ?>
            <span class="small" style="color:var(--warn);font-weight:700"><?= e($sms['review_reason']) ?></span>
          <?php endif; ?>
        </div>
        <div class="sms-body mono"><?= e($sms['body']) ?></div>
        <form method="post" action="/admin/review/sms/<?= (int) $sms['id'] ?>/assign" class="filter-bar">
          <?= Session::csrfField() ?>
          <div><label class="label">Method</label>
            <select class="input" name="method" required>
              <?php foreach ($plugins as $meta): ?>
                <option value="<?= e($meta['id']) ?>" <?= ($sms['method'] ?? '') === $meta['id'] ? 'selected' : '' ?>>
                  <?= e($meta['name']) ?>
                </option>
              <?php endforeach; ?>
            </select></div>
          <div><label class="label">TrxID</label>
            <input class="input mono" name="trx_id" required maxlength="40" value="<?= e($sms['trx_id'] ?? '') ?>"></div>
          <div><label class="label">Amount (taka)</label>
            <input class="input num" name="amount_taka" required
                   value="<?= $sms['amount_paisa'] !== null ? e(number_format(((int) $sms['amount_paisa']) / 100, 2, '.', '')) : '' ?>"></div>
          <div><label class="label">Merchant number</label>
            <input class="input num" name="merchant_number" maxlength="30" value="<?= e($sms['merchant_number'] ?? '') ?>"></div>
          <label class="check-row">
            <input type="checkbox" name="account_confirmed" value="1"> Account confirmed by me
          </label>
          <button class="btn btn-primary" type="submit"><?= sp_icon('check') ?> Match SMS</button>
          <button class="btn btn-warn-soft" type="submit"
                  formaction="/admin/review/sms/<?= (int) $sms['id'] ?>/dismiss"
                  data-modal-title="Dismiss this SMS?"
                  data-modal-body="This SMS will leave the review queue without verifying any payment. It stays in the SMS history and cannot match later unless you paste it again."
                  data-modal-details="SMS #<?= (int) $sms['id'] ?> · From <?= e($sms['sender']) ?><?= !empty($sms['trx_id']) ? ' · TrxID ' . e($sms['trx_id']) : '' ?>"
                  data-modal-confirm="Dismiss SMS" data-modal-tone="warning" data-modal-icon="x">Dismiss</button>
          <button class="btn btn-danger" type="submit"
                  formaction="/admin/sms/<?= (int) $sms['id'] ?>/delete"
                  data-modal-title="Delete this SMS permanently?"
                  data-modal-body="This SMS record will be removed forever and can never verify a payment. This cannot be undone. The action will be written to the audit log."
                  data-modal-details="SMS #<?= (int) $sms['id'] ?> · From <?= e($sms['sender']) ?><?= !empty($sms['trx_id']) ? ' · TrxID ' . e($sms['trx_id']) : '' ?>"
                  data-modal-confirm="Delete SMS" data-modal-tone="danger" data-modal-icon="trash"><?= sp_icon('trash') ?> Delete SMS</button>
        </form>
      </div>
    <?php endforeach; ?>
    <?php if (empty($smsList)): ?>
      <div class="card"><div class="empty-state"><?= sp_icon('message') ?><p>No SMS waiting for review.</p></div></div>
    <?php endif; ?>
    </div>
  </div>
</div>
