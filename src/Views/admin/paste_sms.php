<?php
use SyntaxPay\Core\Session;
/** Expects: $plugins, $result (nullable array), $recent */
$messages = [
    'matched' => ['ok', 'check', 'Payment verified. The SMS matched a payment exactly and the webhook was queued.'],
    'unmatched' => ['info', 'clock', 'SMS parsed and saved. No payment has submitted this TrxID yet — it will verify automatically when the customer submits it.'],
    'review' => ['warn', 'alert', 'SMS parsed but needs review (amount/account mismatch or late). Decide it in the Review Queue.'],
    'ignored' => ['warn', 'alert', 'This is not a money-received SMS (send money, cash out, OTP or promo). Nothing was verified.'],
    'duplicate' => ['info', 'info', 'This SMS / TrxID is already recorded. It cannot verify a payment twice.'],
    'unparsed' => ['warn', 'alert', 'The SMS format was not recognised. It was saved to the Review Queue — fill in method, TrxID and amount there.'],
    'ambiguous' => ['warn', 'alert', 'The payment method could not be detected surely. Choose the method below and paste again, or handle it in the Review Queue.'],
];
?>
<div class="stack">
  <?php if (!empty($result)): ?>
    <?php [$kind, $icon, $text] = $messages[$result['status']] ?? $messages['unparsed']; ?>
    <div class="card card-pad">
      <div class="alert alert-<?= e($kind) ?>" style="margin-bottom:1rem">
        <?= sp_icon($icon) ?><div><?= e($text) ?></div>
      </div>
      <div class="form-grid cols-3">
        <div>
          <span class="label">Method</span>
          <?php if (!empty($result['method'])): ?>
            <span class="method-chip">
              <img width="28" style="max-width:28px;height:auto"
                   src="/assets/img/gateways/<?= e($result['method']) ?>.jpg" alt="">
              <?= e($result['method']) ?>
            </span>
          <?php else: ?><span class="muted">Not detected</span><?php endif; ?>
        </div>
        <div>
          <span class="label">Amount</span>
          <strong class="num"><?= $result['amount_paisa'] !== null ? e(taka((int) $result['amount_paisa'])) : '-' ?></strong>
        </div>
        <div>
          <span class="label">TrxID</span>
          <span class="mono"><?= e($result['trx_id'] ?? '-') ?></span>
        </div>
        <div>
          <span class="label">Sender number</span>
          <span class="num"><?= e($result['sender_number'] ?? '-') ?></span>
        </div>
        <div>
          <span class="label">SMS status</span>
          <span class="badge badge-<?= e($result['status'] === 'matched' ? 'matched' : ($result['status'] === 'review' || $result['status'] === 'unparsed' || $result['status'] === 'ambiguous' ? 'review' : 'pending')) ?>">
            <?= e($result['status']) ?>
          </span>
        </div>
        <div>
          <span class="label">Payment status</span>
          <?php if (!empty($result['payment_status'])): ?>
            <span class="badge badge-<?= e($result['payment_status']) ?>"><?= e($result['payment_status']) ?></span>
          <?php else: ?><span class="muted">-</span><?php endif; ?>
        </div>
      </div>
      <?php if (!empty($result['body'])): ?>
        <div class="sms-body mono" style="margin:1rem 0 0"><?= e($result['body']) ?></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title">Paste a payment SMS</h2>
        <p class="section-sub">
          Paste the full SMS from your merchant phone. It is parsed for method,
          amount and TrxID, then matched with the same rules as a
          device-forwarded SMS. Only money-received SMS can verify a payment.
        </p>
      </div>
    </div>
    <form method="post" action="/admin/paste-sms">
      <?= Session::csrfField() ?>
      <div class="form-grid">
        <div>
          <label class="label" for="sms_body">SMS text</label>
          <textarea class="input mono" id="sms_body" name="sms_body" rows="5" required
                    maxlength="2000"
                    placeholder="You have received Tk 165.00 from 019XXXXXXXX. Fee Tk 0.00. Balance Tk 500.00. TrxID XYZ789ABC1 at 01/01/2026 10:00"></textarea>
          <p class="field-hint">Paste exactly as received, including TrxID / TxnID.</p>
        </div>
        <div class="form-grid cols-2">
          <div>
            <label class="label" for="method">Method</label>
            <select class="input" id="method" name="method">
              <option value="">Auto-detect</option>
              <?php foreach ($plugins as $meta): ?>
                <option value="<?= e($meta['id']) ?>"><?= e($meta['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <span class="label">Merchant account</span>
            <label class="check-row">
              <input type="checkbox" name="account_confirmed" value="1" checked>
              This SMS arrived on my merchant number
            </label>
          </div>
        </div>
        <div>
          <button class="btn btn-primary" type="submit"><?= sp_icon('zap') ?> Parse &amp; Verify</button>
        </div>
      </div>
    </form>
  </div>

  <div class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title">Recent SMS</h2>
        <p class="section-sub">Latest pasted and device-forwarded messages</p>
      </div>
    </div>
    <?php if (empty($recent)): ?>
      <div class="empty-state"><?= sp_icon('message') ?><p>No SMS recorded yet.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-sms">
      <thead><tr><th>ID</th><th>Method</th><th>TrxID</th><th>Amount</th><th>Status</th><th>Source</th><th>Time</th><th class="actions-head">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $sms): ?>
        <tr>
          <td class="nowrap" data-label="ID">#<?= (int) $sms['id'] ?></td>
          <td data-label="Method"><?= e($sms['method'] ?? '-') ?></td>
          <td class="mono" data-label="TrxID"><?= e($sms['trx_id'] ?? '-') ?></td>
          <td class="amount" data-label="Amount"><?= $sms['amount_paisa'] !== null ? e(taka((int) $sms['amount_paisa'])) : '-' ?></td>
          <td data-label="Status"><span class="badge badge-<?= e($sms['status']) ?>"><?= e($sms['status']) ?></span></td>
          <td data-label="Source"><?= e($sms['sender']) ?></td>
          <td class="nowrap" data-label="Time"><?= e(fmt_dt($sms['created_at'] ?? null)) ?></td>
          <td class="actions-cell" data-label=""><div class="row-actions">
            <form method="post" action="/admin/sms/<?= (int) $sms['id'] ?>/delete">
              <?= Session::csrfField() ?>
              <input type="hidden" name="return_to" value="paste">
              <button class="btn btn-danger btn-sm" type="submit"
                      data-modal-title="Delete this SMS permanently?"
                      data-modal-body="This SMS record will be removed forever and can never verify a payment. A payment already verified by it stays verified. This cannot be undone."
                      data-modal-details="SMS #<?= (int) $sms['id'] ?> · <?= e($sms['method'] ?? 'unknown method') ?><?= !empty($sms['trx_id']) ? ' · TrxID ' . e($sms['trx_id']) : '' ?> · <?= e($sms['status']) ?>"
                      data-modal-confirm="Delete SMS" data-modal-tone="danger" data-modal-icon="trash"><?= sp_icon('trash') ?> Delete</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>
