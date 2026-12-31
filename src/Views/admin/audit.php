<?php
/** Expects: $logs */

$auditDetailLabel = static function (string $key): string {
    $labels = [
        'trx_id' => 'TrxID',
        'sms_id' => 'SMS ID',
        'payment_id' => 'Payment ID',
        'order_id' => 'Order ID',
        'public_id' => 'Public ID',
        'key_prefix' => 'Key prefix',
        'amount_paisa' => 'Amount',
        'previous_status' => 'Previous status',
        'review_reason' => 'Review reason',
        'parsed_type' => 'Parsed type',
        'account_number' => 'Account number',
        'account_name' => 'Account name',
        'pending_cancelled' => 'Pending cancelled',
        'webhook_delivered' => 'Webhook delivered',
        'was_active' => 'Was active',
    ];
    return $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
};

$auditDetailValue = static function (string $key, mixed $value): string {
    if ($value === null || $value === '') {
        return '-';
    }
    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }
    if ($key === 'amount_paisa' && is_numeric($value)) {
        return '৳' . number_format(((int) $value) / 100, 2);
    }
    if (is_array($value)) {
        $parts = [];
        foreach ($value as $itemKey => $itemValue) {
            if (is_array($itemValue)) {
                $itemValue = json_encode($itemValue, JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($itemValue)) {
                $itemValue = $itemValue ? 'Yes' : 'No';
            }
            $itemValue = is_string($itemValue) ? str_replace('_', ' ', $itemValue) : $itemValue;
            $parts[] = is_string($itemKey)
                ? ucfirst(str_replace('_', ' ', $itemKey)) . ': ' . (string) $itemValue
                : (string) $itemValue;
        }
        return implode(', ', $parts);
    }
    $text = (string) $value;
    if (in_array($key, ['method', 'status', 'previous_status', 'parsed_type', 'reason', 'review_reason'], true)) {
        $text = ucfirst(str_replace('_', ' ', $text));
    }
    return $text;
};

$auditDetailTone = static function (string $key, mixed $value): string {
    if (!is_scalar($value)) {
        return '';
    }
    $text = strtolower((string) $value);
    if ($key === 'method') {
        return ' audit-chip-method';
    }
    if (in_array($text, ['verified', 'matched', 'success', 'delivered', 'active'], true)) {
        return ' audit-chip-ok';
    }
    if (in_array($text, ['review', 'pending', 'submitted', 'ignored', 'duplicate'], true)) {
        return ' audit-chip-warn';
    }
    if (in_array($text, ['failed', 'rejected', 'expired', 'revoked', 'dismissed'], true)) {
        return ' audit-chip-danger';
    }
    return '';
};
?>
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
    <colgroup><col style="width:17%"><col style="width:13%"><col style="width:20%"><col style="width:12%"><col style="width:25%"><col style="width:13%"></colgroup>
    <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $log): ?>
      <?php
        $details = null;
        if (!empty($log['details'])) {
            $decoded = json_decode((string) $log['details'], true);
            $details = is_array($decoded) ? $decoded : null;
        }
      ?>
      <tr>
        <td class="nowrap muted small" data-label="Time"><?= e(fmt_dt($log['created_at'] ?? null)) ?></td>
        <td class="audit-actor" data-label="Actor">
          <span class="audit-actor-type"><?= e($log['actor_type']) ?></span><?php if (!empty($log['actor_id'])): ?><span class="audit-actor-id">#<?= e($log['actor_id']) ?></span><?php endif; ?>
        </td>
        <td class="mono audit-action" data-label="Action"><?= e($log['action']) ?></td>
        <td class="audit-entity" data-label="Entity">
          <span><?= e($log['entity_type'] ?? '-') ?></span><?php if (!empty($log['entity_id'])): ?><span class="audit-entity-id">#<?= e($log['entity_id']) ?></span><?php endif; ?>
        </td>
        <td class="audit-details" data-label="Details">
          <?php if ($details): ?>
            <span class="audit-chips">
              <?php foreach ($details as $key => $value): ?>
                <span class="audit-chip<?= $auditDetailTone((string) $key, $value) ?>">
                  <span class="audit-chip-key"><?= e($auditDetailLabel((string) $key)) ?></span>
                  <span class="audit-chip-value"><?= e($auditDetailValue((string) $key, $value)) ?></span>
                </span>
              <?php endforeach; ?>
            </span>
          <?php elseif (!empty($log['details'])): ?>
            <span class="audit-detail-text"><?= e($log['details']) ?></span>
          <?php else: ?>
            <span class="muted">-</span>
          <?php endif; ?>
        </td>
        <td class="nowrap muted small audit-ip" data-label="IP"><?= e($log['ip_address'] ?? '-') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
