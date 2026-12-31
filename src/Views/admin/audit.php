<?php /** Expects: $logs */ ?>
<div class="card card-pad">
  <div class="card-head">
    <div>
      <h2 class="section-title">Audit trail</h2>
      <p class="section-sub">Who did what, and when</p>
    </div>
  </div>
  <?php if (empty($logs)): ?>
    <div class="empty-state"><?= sp_icon('audit') ?><p>No audit logs yet.</p></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl tbl-audit">
    <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $log): ?>
      <tr>
        <td class="nowrap muted small" data-label="Time"><?= e($log['created_at']) ?></td>
        <td class="nowrap" data-label="Actor"><?= e($log['actor_type']) ?><?= $log['actor_id'] ? ' #' . e($log['actor_id']) : '' ?></td>
        <td class="mono" data-label="Action"><?= e($log['action']) ?></td>
        <td class="nowrap" data-label="Entity"><?= e($log['entity_type'] ?? '-') ?><?= $log['entity_id'] ? ' #' . e($log['entity_id']) : '' ?></td>
        <td class="mono" data-label="Details"><?= e($log['details'] ?? '-') ?></td>
        <td class="nowrap muted small" data-label="IP"><?= e($log['ip_address'] ?? '-') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
