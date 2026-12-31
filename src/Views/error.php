<?php require __DIR__ . '/partials_icons.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head><?php $title = $heading ?? 'Error'; require __DIR__ . '/partials_head.php'; ?></head>
<body>
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1.2rem">
  <div class="card" style="width:100%;max-width:460px;padding:2.2rem 1.8rem;text-align:center;box-shadow:var(--shadow)">
    <img class="logo-center" src="<?= asset_url('img/logo-transparent.png') ?>" alt="Syntax Pay" width="200"
         style="width:200px;max-width:75%">
    <div class="status-ic warn" style="margin-top:1.4rem"><?= sp_icon('alert') ?></div>
    <h1 style="font-size:1.35rem;font-weight:800;color:var(--navy);margin:0 0 .45rem"><?= e($heading ?? 'Error') ?></h1>
    <p style="color:var(--text-2);margin:0"><?= e($message ?? '') ?></p>
  </div>
</div>
</body>
</html>
