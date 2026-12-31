<?php /** Expects: $errors (array), $old (array), $checks (array of [label, ok]) */ ?>
<?php require __DIR__ . '/partials_icons.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head><?php $title = 'Install'; require __DIR__ . '/partials_head.php'; ?></head>
<body>
<div class="auth-shell">
  <div class="auth-card">
    <div class="auth-brand">
      <img class="brand-icon" src="<?= asset_url('img/icon-transparent.png') ?>" alt="Syntax Pay" width="96" height="96" style="max-width:96px;height:auto">
      <h1>Syntax Pay</h1>
      <p class="tagline">Self-hosted payment verification gateway by Syntax Studio BD</p>
      <ul class="auth-points">
        <li><?= sp_icon('shield') ?><span>bKash, Nagad, Rocket and Upay payments verified automatically from SMS</span></li>
        <li><?= sp_icon('zap') ?><span>HMAC-signed webhooks notify your site the moment a payment matches</span></li>
        <li><?= sp_icon('lock') ?><span>Your server, your data — open source under the MIT license</span></li>
      </ul>
    </div>
    <div class="auth-main">
      <h2>Install Syntax Pay</h2>
      <p class="lead">Set up the database and your admin account. This takes about a minute.</p>

      <?php foreach (($errors ?? []) as $error): ?>
        <div class="alert alert-bad"><?= sp_icon('alert') ?><div><?= e($error) ?></div></div>
      <?php endforeach; ?>

      <div class="form-section">
        <h3><span class="step-num">1</span> Server requirements</h3>
        <div class="req-list">
          <?php foreach (($checks ?? []) as [$label, $ok]): ?>
            <div class="req-row">
              <span class="req-ic <?= $ok ? 'req-ok' : 'req-bad' ?>"><?= sp_icon($ok ? 'check' : 'x') ?></span>
              <span class="req-name"><?= e($label) ?></span>
              <span class="badge <?= $ok ? 'badge-verified' : 'badge-rejected' ?>"><?= $ok ? 'OK' : 'Missing' ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <form method="post" action="/install">
        <div class="form-section">
          <h3><span class="step-num">2</span> Database</h3>
          <div class="form-grid host-port">
            <div><label class="label" for="db_host">DB Host</label>
              <input class="input" id="db_host" name="db_host" required value="<?= e($old['db_host'] ?? 'localhost') ?>"></div>
            <div><label class="label" for="db_port">Port</label>
              <input class="input" id="db_port" name="db_port" type="number" required value="<?= e($old['db_port'] ?? '3306') ?>"></div>
          </div>
          <div style="margin-top:1rem"><label class="label" for="db_name">Database Name</label>
            <input class="input" id="db_name" name="db_name" required value="<?= e($old['db_name'] ?? '') ?>"></div>
          <div class="form-grid cols-2" style="margin-top:1rem">
            <div><label class="label" for="db_user">DB User</label>
              <input class="input" id="db_user" name="db_user" required value="<?= e($old['db_user'] ?? '') ?>"></div>
            <div><label class="label" for="db_pass">DB Password</label>
              <input class="input" id="db_pass" name="db_pass" type="password" value=""></div>
          </div>
        </div>

        <div class="form-section">
          <h3><span class="step-num">3</span> Site &amp; Admin</h3>
          <div class="form-grid cols-2">
            <div><label class="label" for="app_name">Site Name</label>
              <input class="input" id="app_name" name="app_name" required value="<?= e($old['app_name'] ?? 'Syntax Pay') ?>"></div>
            <div><label class="label" for="base_url">Base URL (https://...)</label>
              <input class="input" id="base_url" name="base_url" required value="<?= e($old['base_url'] ?? '') ?>"></div>
            <div><label class="label" for="admin_name">Admin Name</label>
              <input class="input" id="admin_name" name="admin_name" required value="<?= e($old['admin_name'] ?? '') ?>"></div>
            <div><label class="label" for="admin_email">Admin Email</label>
              <input class="input" id="admin_email" name="admin_email" type="email" required value="<?= e($old['admin_email'] ?? '') ?>"></div>
          </div>
          <div style="margin-top:1rem"><label class="label" for="admin_password">Admin Password</label>
            <input class="input" id="admin_password" name="admin_password" type="password" required minlength="10">
            <div class="field-hint">Minimum 10 characters.</div></div>
        </div>

        <button class="btn btn-primary btn-block" type="submit" style="margin-top:1.6rem">
          <?= sp_icon('zap') ?> Install Syntax Pay
        </button>
        <p class="secure-note"><?= sp_icon('lock') ?>
          <span>The installer creates the tables and admin account, writes config/config.php and then locks itself.</span></p>
      </form>
    </div>
  </div>
</div>
</body>
</html>
