<?php
use SyntaxPay\Core\Session;
/** Expects: $settings, $plugins, $sessionDays, $loginAt, $cronCommand,
 *  $cronLastRunAt, $cronResult */
$maintenanceOn = ($settings['maintenance_mode'] ?? '0') === '1';
$cronStale = true;
$cronAge = null;
if (!empty($cronLastRunAt)) {
    $cronAge = time() - strtotime((string) $cronLastRunAt);
    $cronStale = $cronAge > 180;
}
$toggle = static function (string $name, bool $on, string $label, string $hint, string $logo = ''): void {
    ?>
    <label class="toggle-row">
      <span class="toggle-text">
        <?php if ($logo !== ''): ?>
          <img class="toggle-logo" src="/assets/<?= e($logo) ?>" alt="" width="46" height="30">
        <?php endif; ?>
        <span>
          <span class="toggle-label"><?= e($label) ?></span>
          <span class="toggle-hint"><?= e($hint) ?></span>
        </span>
      </span>
      <span class="switch">
        <input type="checkbox" name="<?= e($name) ?>" value="1" <?= $on ? 'checked' : '' ?>
               aria-label="<?= e($label) ?>">
        <span class="switch-track" aria-hidden="true"><span class="switch-thumb"></span></span>
      </span>
    </label>
    <?php
};
?>
<form method="post" action="/admin/settings" class="stack" style="max-width:880px">
  <?= Session::csrfField() ?>

  <section class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= sp_icon('globe') ?> Site</h2>
        <p class="section-sub">নাম ও ঠিকানা — checkout, admin panel আর API লিংকে এই নাম/URL ব্যবহার হবে।</p>
      </div>
    </div>
    <div class="form-grid cols-2">
      <div>
        <label class="label" for="site_name">Site name</label>
        <input class="input" id="site_name" name="site_name" required maxlength="80"
               value="<?= e($settings['site_name'] ?? 'Syntax Pay') ?>">
      </div>
      <div>
        <label class="label" for="site_url">Site URL</label>
        <input class="input" id="site_url" name="site_url" type="url" maxlength="300"
               placeholder="https://pay.example.com"
               value="<?= e($settings['site_url'] ?? '') ?>">
        <div class="field-hint">Checkout লিংক তৈরিতে ব্যবহার হবে। খালি রাখলে installer-এর URL থাকবে।</div>
      </div>
    </div>
  </section>

  <section class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= sp_icon('payments') ?> Checkout</h2>
        <p class="section-sub">Customer পেমেন্ট পেজের default আচরণ।</p>
      </div>
    </div>
    <div class="form-grid cols-2">
      <div>
        <label class="label" for="checkout_expiry_minutes">Payment expiry (minutes)</label>
        <input class="input num" id="checkout_expiry_minutes" name="checkout_expiry_minutes"
               type="number" required min="5" max="1440"
               value="<?= (int) ($settings['checkout_expiry_minutes'] ?? 30) ?>">
        <div class="field-hint">API বা payment link-এ আলাদা সময় না দিলে এই সময়টাই প্রযোজ্য হবে (5–1440 মিনিট)।</div>
      </div>
      <div>
        <label class="label" for="default_language">Default language</label>
        <select class="input" id="default_language" name="default_language">
          <option value="bn" <?= ($settings['default_language'] ?? 'bn') === 'bn' ? 'selected' : '' ?>>বাংলা</option>
          <option value="en" <?= ($settings['default_language'] ?? 'bn') === 'en' ? 'selected' : '' ?>>English</option>
        </select>
        <div class="field-hint">Checkout পেজ প্রথমে এই ভাষায় খুলবে; customer চাইলে বদলাতে পারবে।</div>
      </div>
    </div>
  </section>

  <section class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= sp_icon('wallet') ?> Payment methods</h2>
        <p class="section-sub">বন্ধ মাধ্যম checkout ও API-তে দেখাবে না। আগের পেমেন্টের যাচাই চলতেই থাকবে।</p>
      </div>
    </div>
    <div class="toggle-list">
      <?php foreach ($plugins as $meta): ?>
        <?php $toggle(
            'method_enabled_' . $meta['id'],
            ($settings['method_enabled_' . $meta['id']] ?? '1') === '1',
            (string) $meta['name'],
            'Checkout-এ ' . $meta['name'] . ' দিয়ে পেমেন্ট নেওয়া',
            (string) ($meta['logo'] ?? '')
        ); ?>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card card-pad <?= $maintenanceOn ? 'maintenance-card-on' : '' ?>">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= sp_icon('settings') ?> Maintenance mode</h2>
        <p class="section-sub">
          চালু থাকলে admin login করা থাকলেও checkout-এ পেমেন্ট করা যাবে না এবং API দিয়ে নতুন পেমেন্ট তৈরি বন্ধ থাকবে। Payment status ও webhook চলবে।
          <strong>Admin login ও পুরো admin panel সব সময় খোলা থাকবে।</strong>
        </p>
      </div>
      <?php if ($maintenanceOn): ?>
        <span class="badge badge-expired">ON</span>
      <?php endif; ?>
    </div>
    <div class="toggle-list">
      <?php $toggle('maintenance_mode', $maintenanceOn, 'Maintenance mode',
          'সবার checkout পেমেন্ট ও নতুন API পেমেন্ট সাময়িক বন্ধ রাখুন'); ?>
    </div>
    <div style="margin-top:1rem">
      <label class="label" for="maintenance_message">Customer message</label>
      <textarea class="input" id="maintenance_message" name="maintenance_message" rows="2" maxlength="300"><?= e($settings['maintenance_message'] ?? '') ?></textarea>
      <div class="field-hint">Checkout পেজে সবাই এই বার্তাটাই দেখবে।</div>
    </div>
  </section>

  <div class="settings-savebar">
    <button class="btn btn-primary" type="submit"><?= sp_icon('check') ?> Save settings</button>
    <span class="muted small">সব পরিবর্তন audit log-এ লেখা থাকবে।</span>
  </div>
</form>

<div class="stack" style="max-width:880px;margin-top:1.2rem">
  <section class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= sp_icon('lock') ?> Session</h2>
        <p class="section-sub">একবার login করলে admin session <?= (int) $sessionDays ?> দিন থাকে।</p>
      </div>
      <span class="badge badge-active"><?= (int) $sessionDays ?> days</span>
    </div>
    <dl class="info-list">
      <div><dt>Session lifetime</dt><dd><?= (int) $sessionDays ?> days from sign-in</dd></div>
      <?php if (!empty($loginAt)): ?>
        <div><dt>This sign-in</dt><dd><?= e(date('d M Y, h:i A', (int) $loginAt)) ?></dd></div>
        <div><dt>Valid until (approx.)</dt>
          <dd><?= e(date('d M Y, h:i A', (int) $loginAt + (int) $sessionDays * 86400)) ?></dd></div>
      <?php endif; ?>
    </dl>
  </section>

  <section class="card card-pad">
    <div class="card-head">
      <div>
        <h2 class="section-title"><?= sp_icon('server') ?> Cron</h2>
        <p class="section-sub">প্রতি মিনিটে চলবে — payment expiry আর webhook retry-এর জন্য জরুরি।</p>
      </div>
      <?php if (!empty($cronLastRunAt) && !$cronStale): ?>
        <span class="badge badge-active">Running</span>
      <?php elseif (!empty($cronLastRunAt)): ?>
        <span class="badge badge-review">Not recent</span>
      <?php else: ?>
        <span class="badge badge-expired">No run recorded</span>
      <?php endif; ?>
    </div>
    <dl class="info-list">
      <div>
        <dt>Last run</dt>
        <dd>
          <?php if (!empty($cronLastRunAt)): ?>
            <?= e(date('d M Y, h:i:s A', strtotime((string) $cronLastRunAt))) ?>
            <span class="muted">(<?= $cronAge !== null && $cronAge < 60
                ? 'just now' : (int) floor(max(0, (int) $cronAge) / 60) . ' min ago' ?>)</span>
          <?php else: ?>
            <span class="muted">এখনো কোনো cron run রেকর্ড হয়নি — hosting panel-এ cron job সেট করুন।</span>
          <?php endif; ?>
        </dd>
      </div>
      <?php if (is_array($cronResult)): ?>
        <div><dt>Last result</dt>
          <dd class="small">Expired payments: <?= (int) ($cronResult['expired_payments'] ?? 0) ?> ·
            Webhooks attempted: <?= (int) ($cronResult['webhooks_attempted'] ?? 0) ?> ·
            Delivered: <?= (int) ($cronResult['webhooks_delivered'] ?? 0) ?></dd></div>
      <?php endif; ?>
    </dl>
    <label class="label" for="cron_command" style="margin-top:1rem">Cron command (every minute)</label>
    <div class="copy-row">
      <span class="mono" id="cron_command"><?= e($cronCommand) ?></span>
      <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($cronCommand) ?>"><?= sp_icon('copy') ?> Copy</button>
    </div>
  </section>
</div>
