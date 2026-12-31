<?php /** Expects: $stats, $recent, $reviewCount, $deviceCount */ ?>
<div class="stat-grid">
  <div class="card stat-card">
    <div class="stat-top"><span class="stat-ic blue"><?= sp_icon('wallet') ?></span>
      <span class="stat-label">Verified today</span></div>
    <div class="stat-value"><?= e(taka((int) $stats['today_verified_paisa'])) ?></div>
    <div class="stat-foot"><?= (int) $stats['today_verified_count'] ?> payments</div>
  </div>
  <div class="card stat-card">
    <div class="stat-top"><span class="stat-ic violet"><?= sp_icon('clock') ?></span>
      <span class="stat-label">Pending / Submitted</span></div>
    <div class="stat-value"><?= (int) (($stats['counts']['pending'] ?? 0) + ($stats['counts']['submitted'] ?? 0)) ?></div>
    <div class="stat-foot"><a href="/admin/payments">View payments <?= sp_icon('arrow') ?></a></div>
  </div>
  <div class="card stat-card">
    <div class="stat-top"><span class="stat-ic amber"><?= sp_icon('review') ?></span>
      <span class="stat-label">Needs review</span></div>
    <div class="stat-value warn"><?= (int) $reviewCount ?></div>
    <div class="stat-foot"><a href="/admin/review">Open review queue <?= sp_icon('arrow') ?></a></div>
  </div>
  <div class="card stat-card">
    <div class="stat-top"><span class="stat-ic green"><?= sp_icon('devices') ?></span>
      <span class="stat-label">Paired devices</span></div>
    <div class="stat-value"><?= (int) $deviceCount ?></div>
    <div class="stat-foot"><a href="/admin/devices">Manage devices <?= sp_icon('arrow') ?></a></div>
  </div>
</div>
<div class="card card-pad">
  <div class="card-head">
    <div>
      <h2 class="section-title">Recent payments</h2>
      <p class="section-sub">Latest payment requests and their status</p>
    </div>
    <a class="btn btn-primary btn-sm" href="/admin/payments/new"><?= sp_icon('plus') ?> New payment link</a>
  </div>
  <?php if (empty($recent)): ?>
    <div class="empty-state"><?= sp_icon('inbox') ?><p>No payments yet. Create a payment link to get started.</p></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl tbl-wide tbl-payments tbl-pay-dash">
    <thead><tr><th>ID</th><th>Order</th><th>Amount</th><th>Method</th><th>TrxID</th><th>Status</th><th>Created</th><th class="actions-head">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $p): ?>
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
        <td data-label="Status"><span class="badge badge-<?= e($p['status']) ?>"><?= e($p['status']) ?></span></td>
        <td class="muted small" data-label="Created"><span class="nowrap"><?= e(substr((string) $p['created_at'], 0, 10)) ?></span> <span class="nowrap"><?= e(substr((string) $p['created_at'], 11)) ?></span></td>
        <td class="actions-cell" data-label=""><?php $returnTo = 'dashboard'; require __DIR__ . '/partials_payment_actions.php'; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
