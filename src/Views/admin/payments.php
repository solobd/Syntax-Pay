<?php /** Expects: $payments, $status, $method, $search, $plugins, $baseUrl */ ?>
<div class="stack">
  <div class="card card-pad">
    <form method="get" action="/admin/payments" class="filter-bar">
      <div><label class="label" for="f-status">Status</label>
        <select class="input" id="f-status" name="status">
          <option value="">All</option>
          <?php foreach (['pending', 'submitted', 'verified', 'review', 'expired', 'rejected'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div><label class="label" for="f-method">Method</label>
        <select class="input" id="f-method" name="method">
          <option value="">All</option>
          <?php foreach ($plugins as $meta): ?>
            <option value="<?= e($meta['id']) ?>" <?= $method === $meta['id'] ? 'selected' : '' ?>><?= e($meta['name']) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="grow"><label class="label" for="f-q">Search order / TrxID / phone</label>
        <input class="input" id="f-q" name="q" value="<?= e($search) ?>" placeholder="Search..."></div>
      <button class="btn btn-primary" type="submit"><?= sp_icon('search') ?> Filter</button>
      <a class="btn btn-soft" href="/admin/payments/new"><?= sp_icon('plus') ?> New payment link</a>
    </form>
  </div>
  <div class="card card-pad">
    <?php if (empty($payments)): ?>
      <div class="empty-state"><?= sp_icon('inbox') ?><p>No payments found.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-wide tbl-payments tbl-pay-list">
      <thead><tr><th>ID</th><th>Order</th><th>Amount</th><th>Method</th><th>TrxID</th><th>Status</th><th>Link</th><th class="actions-head">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($payments as $p): ?>
        <tr>
          <td class="nowrap" data-label="ID">#<?= (int) $p['id'] ?></td>
          <td data-label="Order"><?= e($p['order_id'] ?? '-') ?><span class="sub"><span class="nowrap"><?= e(substr((string) $p['created_at'], 0, 10)) ?></span> <span class="nowrap"><?= e(substr((string) $p['created_at'], 11)) ?></span></span></td>
          <td class="amount" data-label="Amount"><?= e(taka((int) $p['amount_paisa'])) ?></td>
          <td data-label="Method">
            <?php if (!empty($p['method']) && in_array($p['method'], ['bkash', 'nagad', 'rocket', 'upay'], true)): ?>
              <span class="method-chip"><img width="28" style="max-width:28px;height:auto" src="/assets/img/gateways/<?= e($p['method']) ?>.jpg" alt=""><?= e($p['method']) ?></span>
            <?php else: ?><?= e($p['method'] ?? '-') ?><?php endif; ?>
          </td>
          <td class="mono" data-label="TrxID"><?= e($p['trx_id'] ?? '-') ?></td>
          <td data-label="Status"><span class="badge badge-<?= e($p['status']) ?>"><?= e($p['status']) ?></span>
            <?php if (!empty($p['review_reason'])): ?>
              <span class="sub"><?= e($p['review_reason']) ?></span>
            <?php endif; ?></td>
          <td data-label="Checkout link"><button class="btn btn-ghost btn-sm" type="button" title="Copy checkout link"
                aria-label="Copy checkout link"
                data-copy="<?= e($baseUrl . '/pay/' . $p['public_id']) ?>"><?= sp_icon('copy') ?></button></td>
          <td class="actions-cell" data-label=""><?php $returnTo = 'payments'; require __DIR__ . '/partials_payment_actions.php'; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>
