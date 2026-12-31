<?php
use SyntaxPay\Core\Session;
/** Expects: $devices, $accounts, $deviceAccounts (deviceId => [accountIds]), $pairingCode (?string), $baseUrl */
$serverUrl = rtrim((string) ($baseUrl ?? ''), '/');
$pairingBundle = "Server: {$serverUrl}\nPairing code: {$pairingCode}";
?>
<?php if (!empty($pairingCode)): ?>
  <div class="key-banner pairing-banner">
    <div class="pairing-banner-head">
      <div>
        <h3><?= sp_icon('key') ?> Pairing code ready</h3>
        <p>Valid 10 minutes, single use. Enter the server address and code in the Syntax Pay companion app.</p>
      </div>
      <span class="pairing-expiry"><?= sp_icon('clock') ?> 10 min</span>
    </div>
    <div class="pairing-fields">
      <div class="pairing-field">
        <span class="pairing-field-label"><?= sp_icon('globe') ?> Server address</span>
        <div class="copy-row">
          <span class="mono pairing-server"><?= e($serverUrl) ?></span>
          <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($serverUrl) ?>"
                  data-copy-message="Server address copied"><?= sp_icon('copy') ?> Copy link</button>
        </div>
      </div>
      <div class="pairing-field">
        <span class="pairing-field-label"><?= sp_icon('key') ?> Pairing code</span>
        <div class="copy-row">
          <span class="mono pairing-code"><?= e($pairingCode) ?></span>
          <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($pairingCode) ?>"
                  data-copy-message="Pairing code copied"><?= sp_icon('copy') ?> Copy code</button>
        </div>
      </div>
    </div>
    <div class="pairing-banner-foot">
      <p>Copy both together if you want to paste or send them as one block.</p>
      <button class="btn btn-primary btn-sm" type="button" data-copy="<?= e($pairingBundle) ?>"
              data-copy-message="Server address and pairing code copied"><?= sp_icon('copy') ?> Copy both</button>
    </div>
  </div>
<?php endif; ?>
<div class="stack">
  <div class="card card-pad">
    <div class="card-head" style="margin-bottom:0">
      <div>
        <h2 class="section-title">Pair a phone</h2>
        <p class="section-sub">The companion app forwards payment SMS from the merchant phone.
          Generate a code, then enter it in the app.</p>
      </div>
      <form method="post" action="/admin/devices/pairing-code">
        <?= Session::csrfField() ?>
        <button class="btn btn-primary" type="submit"><?= sp_icon('plus') ?> Generate pairing code</button>
      </form>
    </div>
  </div>
  <?php foreach ($devices as $d): ?>
    <div class="card card-pad">
      <div class="device-head">
        <span class="stat-ic violet" style="width:40px;height:40px"><?= sp_icon('devices') ?></span>
        <div style="min-width:0">
          <strong style="color:var(--navy)"><?= e($d['name']) ?></strong>
          <span class="sub tiny mono"><?= e($d['public_id']) ?></span>
        </div>
        <span class="badge <?= (int) $d['is_active'] === 1 ? 'badge-active' : 'badge-revoked' ?>">
          <?= (int) $d['is_active'] === 1 ? 'Active' : 'Revoked' ?></span>
        <span class="muted small nowrap">Last seen: <?= e(fmt_dt($d['last_seen_at'] ?? null)) ?></span>
        <div class="row-actions spacer">
          <?php if ((int) $d['is_active'] === 1): ?>
          <form method="post" action="/admin/devices/<?= (int) $d['id'] ?>/revoke">
            <?= Session::csrfField() ?>
            <button class="btn btn-warn-soft btn-sm" type="submit"
                    data-modal-title="Revoke this device?"
                    data-modal-body="This phone will immediately stop forwarding SMS and its secret will no longer work. You can pair it again later with a new code."
                    data-modal-details="<?= e($d['name']) ?> · <?= e($d['public_id']) ?>"
                    data-modal-confirm="Revoke device" data-modal-tone="warning" data-modal-icon="devices">Revoke</button>
          </form>
          <?php endif; ?>
          <form method="post" action="/admin/devices/<?= (int) $d['id'] ?>/delete">
            <?= Session::csrfField() ?>
            <button class="btn btn-danger btn-sm" type="submit"
                    data-modal-title="Delete this device permanently?"
                    data-modal-body="This phone will be removed and can no longer forward SMS. Its SMS history stays, but the trusted-account links are deleted. Pair it again if you need it back. This cannot be undone."
                    data-modal-details="<?= e($d['name']) ?> · <?= e($d['public_id']) ?> · <?= (int) $d['is_active'] === 1 ? 'Active' : 'Revoked' ?>"
                    data-modal-confirm="Delete device" data-modal-tone="danger" data-modal-icon="trash"><?= sp_icon('trash') ?> Delete</button>
          </form>
        </div>
      </div>
      <form method="post" action="/admin/devices/<?= (int) $d['id'] ?>/accounts" style="margin-top:1.1rem">
        <?= Session::csrfField() ?>
        <div class="label">Trusted gateway accounts for this phone
          <span style="font-weight:400;color:var(--text-3)">(SMS from this phone counts as received on these numbers)</span>
        </div>
        <div style="display:flex;gap:.6rem;flex-wrap:wrap">
          <?php foreach ($accounts as $a): ?>
            <label class="check-row">
              <input type="checkbox" name="account_ids[]" value="<?= (int) $a['id'] ?>"
                <?= in_array((int) $a['id'], $deviceAccounts[(int) $d['id']] ?? [], true) ? 'checked' : '' ?>>
              <span><strong><?= e($a['method']) ?></strong> · <span class="num"><?= e($a['account_number']) ?></span></span>
            </label>
          <?php endforeach; ?>
          <?php if (empty($accounts)): ?>
            <span class="muted small">Add a gateway account first.</span>
          <?php endif; ?>
        </div>
        <button class="btn btn-soft btn-sm" type="submit" style="margin-top:.9rem"><?= sp_icon('check') ?> Save accounts</button>
      </form>
    </div>
  <?php endforeach; ?>
  <?php if (empty($devices)): ?>
    <div class="card"><div class="empty-state"><?= sp_icon('devices') ?><p>No devices paired yet.</p></div></div>
  <?php endif; ?>
</div>
