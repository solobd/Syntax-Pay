<?php use SyntaxPay\Core\Session; ?>
<?php require __DIR__ . '/partials_icons.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head><?php $title = 'Admin Login'; require __DIR__ . '/partials_head.php'; ?></head>
<body>
<div class="auth-shell">
  <div class="auth-card" style="max-width:920px">
    <div class="auth-brand">
      <img class="brand-icon" src="<?= asset_url('img/icon-transparent.png') ?>" alt="Syntax Pay" width="96" height="96" style="max-width:96px;height:auto">
      <h1>Syntax Pay</h1>
      <p class="tagline">Self-hosted payment verification gateway</p>
      <ul class="auth-points">
        <li><?= sp_icon('shield') ?><span>Every payment matched by method, account, TrxID and amount</span></li>
        <li><?= sp_icon('zap') ?><span>Instant signed webhooks to your website or app</span></li>
        <li><?= sp_icon('lock') ?><span>Admin access is protected and rate limited</span></li>
      </ul>
    </div>
    <div class="auth-main" style="display:flex;flex-direction:column;justify-content:center">
      <h2 style="text-align:center">Welcome back</h2>
      <p class="lead" style="text-align:center">Sign in to the admin panel</p>
      <?php if (!empty($error)): ?>
        <div class="alert alert-bad"><?= sp_icon('alert') ?><div><?= e($error) ?></div></div>
      <?php endif; ?>
      <form method="post" action="/admin/login">
        <?= Session::csrfField() ?>
        <label class="label" for="email">Email</label>
        <input class="input" id="email" name="email" type="email" required autocomplete="username"
               placeholder="admin@example.com"
               value="<?= e($email ?? '') ?>" style="margin-bottom:1rem">
        <label class="label" for="password">Password</label>
        <input class="input" id="password" name="password" type="password" required
               autocomplete="current-password" placeholder="Your password" style="margin-bottom:1.3rem">
        <button class="btn btn-primary btn-block" type="submit"><?= sp_icon('lock') ?> Login</button>
      </form>
      <p class="secure-note"><?= sp_icon('shield') ?><span>Syntax Pay · Syntax Studio BD</span></p>
    </div>
  </div>
</div>
</body>
</html>
