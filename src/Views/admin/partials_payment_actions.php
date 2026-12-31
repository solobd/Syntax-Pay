<?php
use SyntaxPay\Core\Session;
/** Expects: $p (payment row), $returnTo ('payments'|'review'|'dashboard') */
$returnTo = $returnTo ?? 'payments';
$paymentLabel = 'Payment #' . (int) $p['id'] . ' · ' . taka((int) $p['amount_paisa'])
    . ' · ' . strtoupper((string) ($p['method'] ?? 'method not chosen'))
    . ' · TrxID ' . ($p['trx_id'] ?? 'not submitted')
    . ' · Status ' . $p['status']
    . (!empty($p['order_id']) ? ' · Order ' . $p['order_id'] : '');
$webhookDelivered = (int) ($p['webhook_delivered_count'] ?? 0);
$webhookPending = (int) ($p['webhook_pending_count'] ?? 0);
$deleteNote = '';
if ($p['status'] === 'verified') {
    $deleteNote = 'This payment is VERIFIED. Deleting only removes this record — '
        . 'it does not undo the money received or any credit already given on your site.';
}
if ($webhookDelivered > 0) {
    $deleteNote .= ($deleteNote !== '' ? ' ' : '')
        . 'The webhook was already delivered ' . $webhookDelivered . ' time(s) and cannot be recalled.';
}
if ($webhookPending > 0) {
    $deleteNote .= ($deleteNote !== '' ? ' ' : '')
        . $webhookPending . ' pending webhook deliver' . ($webhookPending === 1 ? 'y' : 'ies')
        . ' will be cancelled.';
}
$canDecide = in_array($p['status'], ['pending', 'submitted', 'review', 'expired'], true);
?>
<div class="row-actions payment-actions">
  <?php if ($canDecide): ?>
  <form method="post" action="/admin/payments/<?= (int) $p['id'] ?>/verify">
    <?= Session::csrfField() ?>
    <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
    <button class="btn btn-success-soft btn-sm" type="submit"
      data-modal-title="Verify this payment?"
      data-modal-body="Mark this payment as verified by hand. Use this only when you are sure the money arrived on your merchant number. The webhook will be sent to your site if one is configured."
      data-modal-details="<?= e($paymentLabel) ?>"
      <?php if (empty($p['trx_id'])): ?>data-modal-note="No TrxID was submitted for this payment. Double-check the amount and sender before verifying."<?php endif; ?>
      data-modal-confirm="Verify payment" data-modal-tone="success" data-modal-icon="check">
      <?= sp_icon('check') ?> Verify</button>
  </form>
  <form method="post" action="/admin/payments/<?= (int) $p['id'] ?>/reject">
    <?= Session::csrfField() ?>
    <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
    <button class="btn btn-danger btn-sm" type="submit"
      data-modal-title="Reject this payment?"
      data-modal-body="The customer will see this payment as rejected and it can no longer be verified automatically. Only reject when the money did not arrive or the TrxID is wrong."
      data-modal-details="<?= e($paymentLabel) ?>"
      data-modal-confirm="Reject payment" data-modal-tone="danger" data-modal-icon="x">
      <?= sp_icon('x') ?> Reject</button>
  </form>
  <?php if ($p['status'] !== 'expired'): ?>
  <form method="post" action="/admin/payments/<?= (int) $p['id'] ?>/expire">
    <?= Session::csrfField() ?>
    <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
    <button class="btn btn-warn-soft btn-sm" type="submit"
      data-modal-title="Expire this payment?"
      data-modal-body="The checkout link will stop accepting this payment now. If the customer already paid, you can still verify or reject it afterwards from here."
      data-modal-details="<?= e($paymentLabel) ?>"
      data-modal-confirm="Expire payment" data-modal-tone="warning" data-modal-icon="clock">
      <?= sp_icon('clock') ?> Expire</button>
  </form>
  <?php endif; ?>
  <?php endif; ?>
  <form method="post" action="/admin/payments/<?= (int) $p['id'] ?>/delete">
    <?= Session::csrfField() ?>
    <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
    <button class="btn btn-danger btn-sm" type="submit"
      data-modal-title="Delete this payment permanently?"
      data-modal-body="This payment and its checkout link will be removed forever. This cannot be undone. The action will be written to the audit log."
      data-modal-details="<?= e($paymentLabel) ?>"
      <?php if ($deleteNote !== ''): ?>data-modal-note="<?= e($deleteNote) ?>"<?php endif; ?>
      data-modal-confirm="Delete payment" data-modal-tone="danger" data-modal-icon="trash">
      <?= sp_icon('trash') ?> Delete</button>
  </form>
</div>
