<?php
use SyntaxPay\Core\Session;
/** Expects: $accounts, $plugins (meta list), $editing (?array) */
$editing = $editing ?? null;
?>
<div class="stack">
  <div class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= $editing ? 'Edit gateway account' : 'Add gateway account' ?></h2>
        <p class="section-sub">Customers send money to these numbers on the checkout page.</p>
      </div>
    </div>
    <form method="post" action="<?= $editing ? '/admin/accounts/' . (int) $editing['id'] . '/update' : '/admin/accounts' ?>">
      <?= Session::csrfField() ?>
      <div class="form-grid cols-3">
        <div><label class="label" for="method">Method</label>
          <select class="input" id="method" name="method" required>
            <?php foreach ($plugins as $meta): ?>
              <option value="<?= e($meta['id']) ?>" <?= ($editing['method'] ?? '') === $meta['id'] ? 'selected' : '' ?>>
                <?= e($meta['name']) ?>
              </option>
            <?php endforeach; ?>
          </select></div>
        <div><label class="label" for="account_number">Account number</label>
          <input class="input num" id="account_number" name="account_number" required maxlength="30"
                 value="<?= e($editing['account_number'] ?? '') ?>" placeholder="01XXXXXXXXX"></div>
        <div><label class="label" for="account_name">Account name</label>
          <input class="input" id="account_name" name="account_name" maxlength="120" value="<?= e($editing['account_name'] ?? '') ?>"></div>
        <div><label class="label" for="account_type">Type</label>
          <select class="input" id="account_type" name="account_type">
            <?php foreach (['personal', 'agent', 'merchant'] as $type): ?>
              <option value="<?= $type ?>" <?= ($editing['account_type'] ?? 'personal') === $type ? 'selected' : '' ?>>
                <?= ucfirst($type) ?>
              </option>
            <?php endforeach; ?>
          </select></div>
        <div><label class="label" for="sort_order">Sort order</label>
          <input class="input num" id="sort_order" name="sort_order" type="number" value="<?= e((string) ($editing['sort_order'] ?? 0)) ?>"></div>
        <div><label class="label" for="is_active">Active</label>
          <select class="input" id="is_active" name="is_active">
            <option value="1" <?= (int) ($editing['is_active'] ?? 1) === 1 ? 'selected' : '' ?>>Yes</option>
            <option value="0" <?= (int) ($editing['is_active'] ?? 1) === 0 ? 'selected' : '' ?>>No</option>
          </select></div>
      </div>
      <div style="margin-top:1rem"><label class="label" for="instructions">Instructions for customer (optional)</label>
        <input class="input" id="instructions" name="instructions" maxlength="255" value="<?= e($editing['instructions'] ?? '') ?>"
               placeholder="e.g. Send Money করুন, Cash Out নয়"></div>
      <div style="margin-top:1.3rem;display:flex;gap:.6rem;flex-wrap:wrap">
        <button class="btn btn-primary" type="submit"><?= $editing ? sp_icon('check') . ' Save changes' : sp_icon('plus') . ' Add account' ?></button>
        <?php if ($editing): ?><a class="btn btn-ghost" href="/admin/accounts">Cancel</a><?php endif; ?>
      </div>
    </form>
  </div>
  <div class="card card-pad">
    <?php if (empty($accounts)): ?>
      <div class="empty-state"><?= sp_icon('accounts') ?><p>No gateway accounts yet. Add your bKash/Nagad number above.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-accounts">
      <thead><tr><th>Method</th><th>Number</th><th>Name</th><th>Type</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($accounts as $a): ?>
        <tr>
          <td data-label="Method">
            <?php if (in_array($a['method'], ['bkash', 'nagad', 'rocket', 'upay'], true)): ?>
              <span class="method-chip"><img width="28" style="max-width:28px;height:auto" src="/assets/img/gateways/<?= e($a['method']) ?>.jpg" alt=""><?= e($a['method']) ?></span>
            <?php else: ?><strong><?= e($a['method']) ?></strong><?php endif; ?>
          </td>
          <td class="mono nowrap" data-label="Number"><?= e($a['account_number']) ?></td>
          <td data-label="Name"><?= e($a['account_name'] ?? '-') ?></td>
          <td style="text-transform:capitalize" data-label="Type"><?= e($a['account_type']) ?></td>
          <td data-label="Status"><span class="badge <?= (int) $a['is_active'] === 1 ? 'badge-active' : 'badge-expired' ?>">
            <?= (int) $a['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
          <td class="actions-cell" data-label=""><div class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/admin/accounts?edit=<?= (int) $a['id'] ?>"><?= sp_icon('edit') ?> Edit</a>
            <form method="post" action="/admin/accounts/<?= (int) $a['id'] ?>/delete">
              <?= Session::csrfField() ?>
              <button class="btn btn-danger btn-sm" type="submit"
                      data-modal-title="Delete this gateway account?"
                      data-modal-body="Customers will no longer see this number on the checkout page. Existing payments keep their history, and phones trusted for this number will lose that link. This cannot be undone."
                      data-modal-details="<?= e(ucfirst($a['method'])) ?> · <?= e($a['account_number']) ?><?= !empty($a['account_name']) ? ' · ' . e($a['account_name']) : '' ?> · <?= e(ucfirst($a['account_type'])) ?>"
                      data-modal-confirm="Delete account" data-modal-tone="danger" data-modal-icon="trash"><?= sp_icon('trash') ?> Delete</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>
