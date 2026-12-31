<?php
use SyntaxPay\Core\Session;
/** Expects: $webhooks, $logs, $editing (?array), $newSecret (?string) */
$editing = $editing ?? null;
?>
<?php if (!empty($newSecret)): ?>
  <div class="key-banner">
    <h3><?= sp_icon('key') ?> Webhook secret — shown once, store it in your site config</h3>
    <div class="copy-row">
      <span class="mono"><?= e($newSecret) ?></span>
      <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($newSecret) ?>"><?= sp_icon('copy') ?> Copy</button>
    </div>
  </div>
<?php endif; ?>
<div class="stack">
  <div class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= $editing ? 'Edit webhook' : 'Add webhook' ?></h2>
        <p class="section-sub">Your site is notified instantly when a payment is verified.</p>
      </div>
    </div>
    <form method="post" action="<?= $editing ? '/admin/webhooks/' . (int) $editing['id'] . '/update' : '/admin/webhooks' ?>">
      <?= Session::csrfField() ?>
      <div class="form-grid cols-3">
        <div><label class="label" for="name">Name</label>
          <input class="input" id="name" name="name" required maxlength="120" value="<?= e($editing['name'] ?? '') ?>"
                 placeholder="My Shop"></div>
        <div><label class="label" for="url">URL (HTTPS)</label>
          <input class="input" id="url" name="url" required maxlength="500" value="<?= e($editing['url'] ?? '') ?>"
                 placeholder="https://example.com/syntaxpay-webhook"></div>
        <div><label class="label" for="secret">Secret <?= $editing ? '(leave empty to keep)' : '(empty = generate)' ?></label>
          <input class="input mono" id="secret" name="secret" maxlength="200" placeholder="whsec_..."></div>
        <?php if ($editing): ?>
        <div><label class="label" for="is_active">Active</label>
          <select class="input" id="is_active" name="is_active">
            <option value="1" <?= (int) $editing['is_active'] === 1 ? 'selected' : '' ?>>Yes</option>
            <option value="0" <?= (int) $editing['is_active'] === 0 ? 'selected' : '' ?>>No</option>
          </select></div>
        <?php endif; ?>
      </div>
      <div style="margin-top:1.3rem;display:flex;gap:.6rem;flex-wrap:wrap">
        <button class="btn btn-primary" type="submit"><?= $editing ? sp_icon('check') . ' Save changes' : sp_icon('plus') . ' Add webhook' ?></button>
        <?php if ($editing): ?><a class="btn btn-ghost" href="/admin/webhooks">Cancel</a><?php endif; ?>
      </div>
    </form>
    <p class="tiny" style="margin-top:.9rem">
      On verification Syntax Pay POSTs JSON with
      <span class="mono">X-SyntaxPay-Signature: sha256=HMAC(secret, timestamp + "." + body)</span>.
      See <span class="mono">examples/webhook-receiver.php</span>.
    </p>
  </div>
  <div class="card card-pad">
    <?php if (empty($webhooks)): ?>
      <div class="empty-state"><?= sp_icon('webhook') ?><p>No webhooks yet.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-webhooks">
      <thead><tr><th>Name</th><th>URL</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($webhooks as $w): ?>
        <tr>
          <td data-label="Name"><strong style="color:var(--navy)"><?= e($w['name']) ?></strong></td>
          <td class="mono" data-label="URL"><?= e($w['url']) ?></td>
          <td data-label="Status"><span class="badge <?= (int) $w['is_active'] === 1 ? 'badge-active' : 'badge-expired' ?>">
            <?= (int) $w['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
          <td class="actions-cell" data-label=""><div class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/admin/webhooks?edit=<?= (int) $w['id'] ?>"><?= sp_icon('edit') ?> Edit</a>
            <form method="post" action="/admin/webhooks/<?= (int) $w['id'] ?>/delete">
              <?= Session::csrfField() ?>
              <button class="btn btn-danger btn-sm" type="submit"
                      data-modal-title="Delete this webhook permanently?"
                      data-modal-body="Your site will no longer be notified when payments are verified, and any queued deliveries for this webhook will be cancelled. Delivery history stays. This cannot be undone."
                      data-modal-details="<?= e($w['name']) ?> · <?= e($w['url']) ?>"
                      data-modal-confirm="Delete webhook" data-modal-tone="danger" data-modal-icon="trash"><?= sp_icon('trash') ?> Delete</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title">Delivery logs</h2>
        <p class="section-sub">Recent webhook attempts and their results</p>
      </div>
    </div>
    <?php if (empty($logs)): ?>
      <div class="empty-state"><?= sp_icon('inbox') ?><p>No webhook deliveries yet.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-webhook-logs">
      <colgroup><col style="width:18%"><col style="width:8%"><col style="width:25%"><col style="width:11%"><col style="width:9%"><col style="width:7%"><col style="width:8%"><col style="width:14%"></colgroup>
      <thead><tr><th>Event</th><th>Payment</th><th>URL</th><th>Status</th><th>Attempts</th><th>HTTP</th><th>Error</th><th>Created</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $log): ?>
        <tr>
          <td class="mono" data-label="Event"><?= e($log['event_id']) ?></td>
          <td class="nowrap" data-label="Payment"><?= $log['payment_id'] ? '#' . (int) $log['payment_id'] : '-' ?></td>
          <td class="mono" data-label="URL"><?= e($log['url']) ?></td>
          <td data-label="Status"><span class="badge badge-<?= e($log['status']) ?>"><?= e($log['status']) ?></span></td>
          <td class="num" data-label="Attempts"><?= (int) $log['attempts'] ?></td>
          <td class="num" data-label="HTTP"><?= e((string) ($log['last_http_code'] ?? '-')) ?></td>
          <td data-label="Error"><?= e($log['last_error'] ?? '-') ?></td>
          <td class="nowrap muted small" data-label="Created"><?= e(fmt_dt($log['created_at'] ?? null)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>
