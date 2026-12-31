<?php
/** Shared confirmation modal for admin actions. Filled by app.js from
 *  data-modal-* attributes on the clicked submit button. The original
 *  POST form (with its CSRF field) is submitted on confirmation, so no
 *  action can run without admin login + CSRF on the server. */
?>
<div class="modal-backdrop" data-action-modal hidden>
  <div class="modal-card" role="dialog" aria-modal="true"
       aria-labelledby="sp-modal-title" aria-describedby="sp-modal-body">
    <button class="modal-close" type="button" data-modal-cancel aria-label="Close dialog">
      <?= sp_icon('x') ?>
    </button>
    <div class="modal-icon tone-danger" data-modal-icon aria-hidden="true"></div>
    <h2 class="modal-title" id="sp-modal-title" data-modal-title-el>Are you sure?</h2>
    <p class="modal-body" id="sp-modal-body" data-modal-body></p>
    <div class="modal-details" data-modal-details hidden></div>
    <div class="modal-note" data-modal-note hidden>
      <?= sp_icon('alert') ?><span data-modal-note-text></span>
    </div>
    <div class="modal-actions">
      <button class="btn btn-ghost modal-cancel" type="button" data-modal-cancel>Cancel</button>
      <button class="btn btn-danger-solid modal-confirm" type="button" data-modal-confirm>
        <span class="modal-spinner" aria-hidden="true"></span>
        <span data-modal-confirm-label>Confirm</span>
      </button>
    </div>
  </div>
</div>
<?php foreach (['check', 'x', 'clock', 'trash', 'alert', 'key', 'devices', 'webhook', 'accounts', 'logout', 'shield', 'message'] as $modalIcon): ?>
<template data-modal-icon-template="<?= e($modalIcon) ?>"><?= sp_icon($modalIcon) ?></template>
<?php endforeach; ?>
