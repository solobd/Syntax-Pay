<?php
use SyntaxPay\Core\Session;
/** Expects: $keys, $webhooks, $newKey (?string, shown once) */
?>
<?php if (!empty($newKey)): ?>
  <div class="key-banner">
    <h3><?= sp_icon('key') ?> Copy this API key now. It will not be shown again.</h3>
    <div class="copy-row">
      <span class="mono"><?= e($newKey) ?></span>
      <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($newKey) ?>"><?= sp_icon('copy') ?> Copy</button>
    </div>
  </div>
<?php endif; ?>
<div class="stack">
  <div class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title">Create API key</h2>
        <p class="section-sub">Connect any website or app to Syntax Pay with the REST API.</p>
      </div>
    </div>
    <form method="post" action="/admin/api-keys" class="filter-bar">
      <?= Session::csrfField() ?>
      <div class="grow"><label class="label" for="name">Name (your site / app)</label>
        <input class="input" id="name" name="name" required maxlength="120" placeholder="My Shop"></div>
      <div class="grow"><label class="label" for="default_webhook_id">Default webhook</label>
        <select class="input" id="default_webhook_id" name="default_webhook_id">
          <option value="">None</option>
          <?php foreach ($webhooks as $w): ?>
            <option value="<?= (int) $w['id'] ?>"><?= e($w['name']) ?></option>
          <?php endforeach; ?>
        </select></div>
      <button class="btn btn-primary" type="submit"><?= sp_icon('plus') ?> Create key</button>
    </form>
    <p class="tiny" style="margin-top:.9rem">
      Use it as <span class="mono">Authorization: Bearer &lt;key&gt;</span> on
      <span class="mono">POST /api/v1/payments</span>. Keys are stored hashed.
    </p>
  </div>
  <div class="card card-pad">
    <?php if (empty($keys)): ?>
      <div class="empty-state"><?= sp_icon('key') ?><p>No API keys yet.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-apikeys">
      <thead><tr><th>Name</th><th>Key</th><th>Status</th><th>Last used</th><th>Created</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($keys as $k): ?>
        <tr>
          <td data-label="Name"><strong style="color:var(--navy)"><?= e($k['name']) ?></strong></td>
          <td class="mono nowrap" data-label="Key"><?= e($k['key_prefix']) ?>…</td>
          <td data-label="Status"><span class="badge <?= (int) $k['is_active'] === 1 ? 'badge-active' : 'badge-revoked' ?>">
            <?= (int) $k['is_active'] === 1 ? 'Active' : 'Disabled' ?></span></td>
          <td class="muted small" data-label="Last used"><?php if (!empty($k['last_used_at'])): ?><span class="nowrap"><?= e(substr((string) $k['last_used_at'], 0, 10)) ?></span> <span class="nowrap"><?= e(substr((string) $k['last_used_at'], 11)) ?></span><?php else: ?>-<?php endif; ?></td>
          <td class="muted small" data-label="Created"><span class="nowrap"><?= e(substr((string) $k['created_at'], 0, 10)) ?></span> <span class="nowrap"><?= e(substr((string) $k['created_at'], 11)) ?></span></td>
          <td class="actions-cell" data-label=""><div class="row-actions">
            <form method="post" action="/admin/api-keys/<?= (int) $k['id'] ?>/toggle">
              <?= Session::csrfField() ?>
              <?php if ((int) $k['is_active'] === 1): ?>
              <button class="btn btn-warn-soft btn-sm" type="submit"
                      data-modal-title="Disable this API key?"
                      data-modal-body="The connected site or app will immediately stop creating and checking payments with this key. You can enable it again later."
                      data-modal-details="<?= e($k['name']) ?> · <?= e($k['key_prefix']) ?>…"
                      data-modal-confirm="Disable key" data-modal-tone="warning" data-modal-icon="key">Disable</button>
              <?php else: ?>
              <button class="btn btn-success-soft btn-sm" type="submit"
                      data-modal-title="Enable this API key?"
                      data-modal-body="The connected site or app will be able to create and check payments with this key again."
                      data-modal-details="<?= e($k['name']) ?> · <?= e($k['key_prefix']) ?>…"
                      data-modal-confirm="Enable key" data-modal-tone="success" data-modal-icon="key">Enable</button>
              <?php endif; ?>
            </form>
            <form method="post" action="/admin/api-keys/<?= (int) $k['id'] ?>/delete">
              <?= Session::csrfField() ?>
              <button class="btn btn-danger btn-sm" type="submit"
                      data-modal-title="Delete this API key permanently?"
                      data-modal-body="The connected site or app will stop working with this key forever. Existing payments keep their history. This cannot be undone — create a new key if you need one again."
                      data-modal-details="<?= e($k['name']) ?> · <?= e($k['key_prefix']) ?>… · <?= (int) $k['is_active'] === 1 ? 'Active' : 'Disabled' ?>"
                      data-modal-confirm="Delete key" data-modal-tone="danger" data-modal-icon="trash"><?= sp_icon('trash') ?> Delete</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>
