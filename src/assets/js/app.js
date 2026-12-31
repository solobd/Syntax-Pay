// Syntax Pay small helpers: copy buttons, action modal, checkout polling.
function showCopyToast(message) {
  var oldToast = document.querySelector('[data-copy-toast]');
  if (oldToast) oldToast.remove();
  var toast = document.createElement('div');
  toast.className = 'toast copy-toast';
  toast.setAttribute('data-copy-toast', '');
  toast.setAttribute('role', 'status');
  toast.setAttribute('aria-live', 'polite');
  toast.innerHTML = '<span class="toast-ic" aria-hidden="true">'
    + '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
    + 'stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">'
    + '<path d="M20 6 9 17l-5-5"/></svg></span>'
    + '<span class="toast-text"></span>';
  toast.querySelector('.toast-text').textContent = message || 'Copied to clipboard';
  document.body.appendChild(toast);
  setTimeout(function () {
    toast.classList.add('hide');
    setTimeout(function () { toast.remove(); }, 300);
  }, 2600);
}

document.addEventListener('click', function (event) {
  var copyBtn = event.target.closest('[data-copy]');
  if (copyBtn) {
    var text = copyBtn.getAttribute('data-copy');
    function done() {
      var old = copyBtn.innerHTML;
      copyBtn.textContent = copyBtn.getAttribute('data-copied') || 'Copied';
      showCopyToast(copyBtn.getAttribute('data-copy-message'));
      setTimeout(function () { copyBtn.innerHTML = old; }, 1500);
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done).catch(function () { fallback(); });
    } else {
      fallback();
    }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (e) { /* leave as-is */ }
      document.body.removeChild(ta);
    }
  }
});

// Checkout: expiry countdown + live status polling.
(function () {
  var box = document.querySelector('[data-checkout]');
  if (!box) return;
  var expiresAt = parseInt(box.getAttribute('data-expires-at'), 10) * 1000;
  var createdAt = parseInt(box.getAttribute('data-created-at'), 10) * 1000;
  var timerEl = document.querySelector('[data-countdown]');
  var pillEl = document.querySelector('[data-countdown-pill]');
  var barEl = document.querySelector('[data-countdown-bar]');
  function tick() {
    if (!timerEl) return;
    var left = Math.max(0, Math.floor((expiresAt - Date.now()) / 1000));
    var m = Math.floor(left / 60), s = left % 60;
    timerEl.textContent = m + ':' + (s < 10 ? '0' : '') + s;
    if (pillEl) pillEl.classList.toggle('urgent', left <= 60);
    if (barEl && createdAt && expiresAt > createdAt) {
      var pct = Math.max(0, Math.min(100, (expiresAt - Date.now()) / (expiresAt - createdAt) * 100));
      barEl.style.width = pct + '%';
    }
  }
  tick();
  setInterval(tick, 1000);

  // Verified: show the success state briefly, then redirect automatically
  // (merchant success URL, or home page when none was given).
  var redirectUrl = box.getAttribute('data-redirect-url');
  if (redirectUrl) {
    var safe = redirectUrl === '/' || /^https?:\/\//i.test(redirectUrl);
    if (safe) {
      var total = parseInt(box.getAttribute('data-redirect-seconds'), 10) || 4;
      var countEl = document.querySelector('[data-redirect-count]');
      var barEl2 = document.querySelector('[data-redirect-bar]');
      var template = countEl ? countEl.textContent : '';
      var started = Date.now();
      var go = function () { window.location.assign(redirectUrl); };
      var timer = setInterval(function () {
        var leftMs = total * 1000 - (Date.now() - started);
        if (leftMs <= 0) { clearInterval(timer); go(); return; }
        var left = Math.ceil(leftMs / 1000);
        if (countEl) countEl.textContent = template.replace(/\d+/, String(left));
        if (barEl2) barEl2.style.width = Math.min(100, (Date.now() - started) / (total * 1000) * 100) + '%';
      }, 100);
      setTimeout(go, total * 1000 + 400);
    }
  }

  var statusUrl = box.getAttribute('data-status-url');
  var current = box.getAttribute('data-status');
  if (!statusUrl || current === 'verified' || current === 'rejected') return;
  setInterval(function () {
    fetch(statusUrl, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.status && data.status !== current) {
          window.location.reload();
        }
      })
      .catch(function () { /* keep polling */ });
  }, 5000);
})();

// Admin mobile sidebar drawer.
(function () {
  var toggle = document.querySelector('[data-menu-toggle]');
  var sidebar = document.querySelector('[data-sidebar]');
  var backdrop = document.querySelector('[data-menu-backdrop]');
  if (!toggle || !sidebar || !backdrop) return;
  function close() {
    sidebar.classList.remove('open');
    backdrop.classList.remove('show');
    document.body.classList.remove('drawer-open');
    toggle.setAttribute('aria-expanded', 'false');
  }
  toggle.setAttribute('aria-expanded', 'false');
  toggle.addEventListener('click', function () {
    var open = sidebar.classList.toggle('open');
    backdrop.classList.toggle('show', open);
    document.body.classList.toggle('drawer-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') close();
  });
  backdrop.addEventListener('click', close);
  sidebar.querySelectorAll('a').forEach(function (link) {
    link.addEventListener('click', close);
  });
})();

// Admin action confirmation modal (custom popup dialog).
// Buttons carry data-modal-* text; confirming submits the original POST
// form, so admin login + CSRF checks on the server still apply.
(function () {
  var backdrop = document.querySelector('[data-action-modal]');
  if (!backdrop) return;
  var card = backdrop.querySelector('.modal-card');
  var iconBox = backdrop.querySelector('[data-modal-icon]');
  var titleEl = backdrop.querySelector('[data-modal-title-el]');
  var bodyEl = backdrop.querySelector('[data-modal-body]');
  var detailsEl = backdrop.querySelector('[data-modal-details]');
  var noteEl = backdrop.querySelector('[data-modal-note]');
  var noteText = backdrop.querySelector('[data-modal-note-text]');
  var confirmBtn = backdrop.querySelector('[data-modal-confirm]');
  var confirmLabel = backdrop.querySelector('[data-modal-confirm-label]');
  var cancelBtns = backdrop.querySelectorAll('[data-modal-cancel]');
  var pendingForm = null;
  var pendingSubmitter = null;
  var opener = null;
  var submitting = false;

  function open(btn) {
    var form = btn.closest('form');
    if (!form) return;
    pendingForm = form;
    pendingSubmitter = btn;
    opener = btn;
    submitting = false;
    var tone = btn.getAttribute('data-modal-tone') || 'danger';
    titleEl.textContent = btn.getAttribute('data-modal-title') || 'Are you sure?';
    bodyEl.textContent = btn.getAttribute('data-modal-body') || '';
    var details = btn.getAttribute('data-modal-details') || '';
    detailsEl.textContent = details;
    detailsEl.hidden = details === '';
    var note = btn.getAttribute('data-modal-note') || '';
    noteText.textContent = note;
    noteEl.hidden = note === '';
    confirmLabel.textContent = btn.getAttribute('data-modal-confirm') || 'Confirm';
    confirmBtn.className = 'btn modal-confirm ' + (
      tone === 'success' ? 'btn-success-solid' :
      tone === 'warning' ? 'btn-warning-solid' :
      tone === 'primary' ? 'btn-primary' : 'btn-danger-solid');
    confirmBtn.disabled = false;
    confirmBtn.classList.remove('is-loading');
    iconBox.className = 'modal-icon tone-' + tone;
    var iconName = btn.getAttribute('data-modal-icon') || 'alert';
    var tpl = document.querySelector('[data-modal-icon-template="' + iconName + '"]')
      || document.querySelector('[data-modal-icon-template="alert"]');
    iconBox.innerHTML = tpl ? tpl.innerHTML : '';
    backdrop.hidden = false;
    document.body.classList.add('modal-open');
    requestAnimationFrame(function () { backdrop.classList.add('show'); });
    // Safe default: focus Cancel for destructive actions.
    var focusTarget = tone === 'danger' || tone === 'warning'
      ? backdrop.querySelector('.modal-cancel') : confirmBtn;
    setTimeout(function () { focusTarget.focus(); }, 60);
  }

  function close() {
    if (submitting) return;
    backdrop.classList.remove('show');
    document.body.classList.remove('modal-open');
    pendingForm = null;
    pendingSubmitter = null;
    setTimeout(function () { backdrop.hidden = true; }, 200);
    if (opener && document.contains(opener)) opener.focus();
    opener = null;
  }

  document.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-modal-title]');
    if (!btn) return;
    event.preventDefault();
    open(btn);
  });
  cancelBtns.forEach(function (btn) { btn.addEventListener('click', close); });
  backdrop.addEventListener('click', function (event) {
    if (event.target === backdrop) close();
  });
  document.addEventListener('keydown', function (event) {
    if (backdrop.hidden) return;
    if (event.key === 'Escape') { close(); return; }
    if (event.key !== 'Tab') return;
    var focusable = Array.prototype.filter.call(
      card.querySelectorAll('button:not([disabled])'),
      function (el) { return el.offsetParent !== null; });
    if (!focusable.length) return;
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault(); last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault(); first.focus();
    }
  });
  confirmBtn.addEventListener('click', function () {
    if (!pendingForm || submitting) return;
    submitting = true;
    confirmBtn.disabled = true;
    confirmBtn.classList.add('is-loading');
    confirmLabel.textContent = 'Working…';
    cancelBtns.forEach(function (btn) { btn.disabled = true; });
    // Preserve formaction buttons (e.g. Dismiss / Delete SMS inside the
    // assign form); requestSubmit keeps the submitter semantics.
    if (pendingSubmitter && pendingSubmitter.formAction
        && pendingSubmitter.getAttribute('formaction')) {
      pendingForm.action = pendingSubmitter.formAction;
    }
    pendingForm.submit();
  });
})();

// Success toast popup (admin flash messages).
(function () {
  var toast = document.querySelector('[data-toast]');
  if (!toast) return;
  function hide() {
    toast.classList.add('hide');
    setTimeout(function () { toast.remove(); }, 300);
  }
  var closeBtn = toast.querySelector('[data-toast-close]');
  if (closeBtn) closeBtn.addEventListener('click', hide);
  setTimeout(hide, 5000);
})();
