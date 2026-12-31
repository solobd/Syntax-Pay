<?php
use SyntaxPay\Core\Session;
/** Expects: $title, $page, $content_template, $user, plus page data. */
require dirname(__DIR__) . '/partials_icons.php';
$links = [
    'dashboard' => ['/admin', 'Dashboard', 'dashboard'],
    'payments' => ['/admin/payments', 'Payments', 'payments'],
    'review' => ['/admin/review', 'Review Queue', 'review'],
    'paste' => ['/admin/paste-sms', 'Paste SMS', 'message'],
    'accounts' => ['/admin/accounts', 'Gateway Accounts', 'accounts'],
    'devices' => ['/admin/devices', 'Devices', 'devices'],
    'apikeys' => ['/admin/api-keys', 'API Keys', 'key'],
    'webhooks' => ['/admin/webhooks', 'Webhooks', 'webhook'],
    'audit' => ['/admin/audit', 'Audit Logs', 'audit'],
    'docs' => ['/admin/docs', 'Documentation', 'book'],
    'settings' => ['/admin/settings', 'Settings', 'settings'],
];
$flashOk = Session::flash('ok');
$flashBad = Session::flash('error');
$initial = strtoupper(substr(trim((string) ($user['name'] ?? 'A')), 0, 1)) ?: 'A';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php require dirname(__DIR__) . '/partials_head.php'; ?></head>
<body>
<div class="mobile-topbar">
  <button class="menu-btn" type="button" data-menu-toggle aria-label="Open menu"><?= sp_icon('menu') ?></button>
  <img src="<?= asset_url('img/icon-transparent.png') ?>" alt="" width="34" height="34" style="max-width:34px;height:auto">
  <span class="brand-name"><?= e($siteName ?? 'Syntax Pay') ?></span>
</div>
<div class="side-backdrop" data-menu-backdrop></div>
<div class="admin-shell">
  <aside class="admin-side" data-sidebar>
    <div class="brand-row">
      <img src="<?= asset_url('img/icon-transparent.png') ?>" alt="Syntax Pay" width="42" height="42" style="max-width:42px;height:auto">
      <div style="min-width:0">
        <div class="brand-name"><?= e($siteName ?? 'Syntax Pay') ?></div>
        <div class="brand-sub">Admin Panel</div>
      </div>
    </div>
    <nav aria-label="Admin">
      <div class="nav-label">Menu</div>
      <?php foreach ($links as $key => [$href, $label, $icon]): ?>
        <a class="sidebar-link <?= ($page ?? '') === $key ? 'active' : '' ?>" href="<?= e($href) ?>">
          <?= sp_icon($icon) ?><span><?= e($label) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="side-user">
      <div class="side-user-card">
        <span class="avatar" aria-hidden="true"><?= e($initial) ?></span>
        <div style="min-width:0">
          <div class="u-name"><?= e($user['name'] ?? '') ?></div>
          <div class="u-email"><?= e($user['email'] ?? '') ?></div>
        </div>
      </div>
      <form method="post" action="/admin/logout">
        <?= Session::csrfField() ?>
        <button class="btn btn-logout btn-sm" type="submit"
                data-modal-title="Log out of Syntax Pay?"
                data-modal-body="You will need to sign in again to open the admin panel. Payments and webhook deliveries keep running in the background."
                data-modal-confirm="Log out" data-modal-tone="primary" data-modal-icon="logout"><?= sp_icon('logout') ?> Logout</button>
      </form>
    </div>
  </aside>
  <main class="admin-main">
    <div class="admin-inner">
      <div class="page-head">
        <div>
          <div class="crumb"><?= e($siteName ?? 'Syntax Pay') ?></div>
          <h1><?= e($title ?? '') ?></h1>
        </div>
      </div>
      <?php if (!empty($maintenanceMode)): ?>
        <div class="alert alert-bad maintenance-banner"><?= sp_icon('alert') ?><div><strong>Maintenance mode is ON.</strong>
          Checkout payment is closed for everyone, including signed-in admins. <a href="/admin/settings">Manage in Settings</a></div></div>
      <?php endif; ?>
      <?php if ($flashBad): ?>
        <div class="alert alert-bad"><?= sp_icon('alert') ?><div><?= e($flashBad) ?></div></div>
      <?php endif; ?>
      <?php require dirname(__DIR__) . '/' . $content_template . '.php'; ?>
    </div>
  </main>
</div>
<?php if ($flashOk): ?>
  <div class="toast" role="status" data-toast>
    <span class="toast-ic"><?= sp_icon('check') ?></span>
    <span class="toast-text"><?= e($flashOk) ?></span>
    <button class="toast-close" type="button" data-toast-close aria-label="Close"><?= sp_icon('x') ?></button>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/partials_action_modal.php'; ?>
<script src="<?= asset_url('js/app.js') ?>"></script>
</body>
</html>
