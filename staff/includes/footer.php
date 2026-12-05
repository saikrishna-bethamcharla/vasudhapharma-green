</div><!-- /.wrap -->
<footer style="border-top: 1px solid var(--sp-border); padding: 24px 32px; color: var(--sp-text-muted); font-size: 12.5px; background: #FFFFFF; margin-top: 48px;">
  <div style="max-width: 1240px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
    <a href="<?php echo htmlspecialchars(staff_default_desk_url($u ?? null)); ?>" class="logo" title="Vasudha Operations Portal">
      <div class="logo-hex-wrap">
        <div class="logo-hex-body">
          <img src="../assets/vasudha-logo-transparent.webp" alt="Vasudha Pharma Chem Limited" class="logo-img">
        </div>
      </div>
      <div class="logo-text">
        <strong>VASUDHA PHARMA CHEM LIMITED</strong>
        <span>Contributing to affordable health care...</span>
      </div>
    </a>
    <div style="color: #64748B; text-align: right; font-size: 12px; line-height: 1.5;">
      <div style="font-weight:600; color:var(--sp-text-main);">&copy; <?php echo date('Y'); ?> Vasudha Pharma Chem Limited &bull; Operations Portal</div>
      <div style="font-size: 11px; color:#94A3B8; margin-top: 2px;">Strictly Confidential &bull; Authorized Personnel Only &bull; TLS 1.3 Encrypted</div>
    </div>
  </div>
</footer>
<button type="button" id="staffBackToTop" aria-label="Scroll to top" title="Back to top" style="position:fixed; right:24px; bottom:24px; width:44px; height:44px; border-radius:50%; border:none; background:linear-gradient(135deg, #006039 0%, #10B981 55%, #0088AA 100%); color:#ffffff; box-shadow:0 6px 18px rgba(14,143,108,0.32); display:flex; align-items:center; justify-content:center; cursor:pointer; z-index:9990; opacity:0; visibility:hidden; transform:translateY(10px); transition:opacity 0.22s ease, transform 0.22s ease, visibility 0.22s ease;">
  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="19" x2="12" y2="5"></line><polyline points="5 12 12 5 19 12"></polyline></svg>
</button>
<script>
// Staff Portal Scroll-to-Top Button
(function() {
  var btn = document.getElementById('staffBackToTop');
  if (!btn) return;
  function toggleBtn() {
    var y = window.scrollY || document.documentElement.scrollTop || 0;
    if (y > 260) {
      btn.style.opacity = '1';
      btn.style.visibility = 'visible';
      btn.style.transform = 'translateY(0)';
    } else {
      btn.style.opacity = '0';
      btn.style.visibility = 'hidden';
      btn.style.transform = 'translateY(10px)';
    }
  }
  window.addEventListener('scroll', toggleBtn, { passive: true });
  toggleBtn();
  btn.addEventListener('click', function() {
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
  });
})();

// Table Live Search
document.querySelectorAll('[data-search-target]').forEach(input => {
  input.addEventListener('input', function() {
    const term = this.value.toLowerCase().trim();
    const table = document.querySelector(this.dataset.searchTarget);
    if (!table) return;
    const rows = table.querySelectorAll('tbody tr');
    let visible = 0;
    rows.forEach(r => {
      // Ignore empty placeholder rows
      if (r.querySelector('td[colspan]')) return;
      const text = r.textContent.toLowerCase();
      if (text.includes(term)) {
        r.style.display = '';
        visible++;
      } else {
        r.style.display = 'none';
      }
    });
    const emptyRow = table.querySelector('.search-no-results');
    if (visible === 0 && rows.length > 0 && term !== '') {
      if (!emptyRow) {
        const tr = document.createElement('tr');
        tr.className = 'search-no-results';
        tr.innerHTML = `<td colspan="10" style="text-align:center;padding:32px;color:#94A3B8;font-size:13px;">No records found matching "<strong>${term}</strong>"</td>`;
        table.querySelector('tbody').appendChild(tr);
      }
    } else if (emptyRow) {
      emptyRow.remove();
    }
  });
});

// Auto-fade success alert
setTimeout(() => {
  document.querySelectorAll('.ok').forEach(el => {
    el.style.transition = 'opacity 0.6s ease';
    el.style.opacity = '0.35';
  });
}, 5000);
</script>

<!-- Global Staff Portal Confirmation Modal for Save & Delete Actions -->
<div id="vpConfirmModal" role="dialog" aria-modal="true" aria-labelledby="vpConfirmTitle" style="display:none; position:fixed; inset:0; z-index:99999; background:rgba(15,23,42,0.55); backdrop-filter:blur(4px); align-items:center; justify-content:center; padding:16px;">
  <div id="vpConfirmCard" style="background:#FFFFFF; border-radius:16px; max-width:440px; width:100%; padding:24px; box-shadow:0 24px 60px rgba(15,23,42,0.24); border:1px solid #E2E8F0; animation:vpModalPop 0.16s ease-out;">
    <div style="display:flex; align-items:flex-start; gap:14px; margin-bottom:14px;">
      <div id="vpConfirmIcon" style="width:42px; height:42px; border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0;"></div>
      <div style="flex:1; min-width:0;">
        <h3 id="vpConfirmTitle" style="margin:0 0 6px; font-size:17px; font-weight:800; color:#0F172A;">Confirm Action</h3>
        <p id="vpConfirmMsg" style="margin:0; font-size:13.5px; line-height:1.55; color:#475569;"></p>
      </div>
    </div>
    <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px; padding-top:16px; border-top:1px solid #F1F5F9;">
      <button type="button" id="vpConfirmCancel" style="background:#F8FAFC; color:#475569; border:1px solid #CBD5E1; border-radius:9px; padding:9px 16px; font-size:13px; font-weight:600; cursor:pointer;">Cancel</button>
      <button type="button" id="vpConfirmOk" style="background:#006039; color:#FFFFFF; border:none; border-radius:9px; padding:9px 18px; font-size:13px; font-weight:700; cursor:pointer; box-shadow:0 4px 12px rgba(14,143,108,0.22);">Confirm</button>
    </div>
  </div>
</div>
<style>
  @keyframes vpModalPop {
    from { opacity: 0; transform: scale(0.95) translateY(6px); }
    to   { opacity: 1; transform: scale(1) translateY(0); }
  }
</style>
<script>
(function() {
  var modal = document.getElementById('vpConfirmModal');
  var iconBox = document.getElementById('vpConfirmIcon');
  var titleEl = document.getElementById('vpConfirmTitle');
  var msgEl = document.getElementById('vpConfirmMsg');
  var cancelBtn = document.getElementById('vpConfirmCancel');
  var okBtn = document.getElementById('vpConfirmOk');
  if (!modal) return;

  var pendingCallback = null;

  function openConfirm(opts) {
    var variant = opts.variant === 'danger' ? 'danger' : 'save';
    titleEl.textContent = opts.title || (variant === 'danger' ? 'Confirm Deletion' : 'Confirm Save Changes');
    msgEl.textContent = opts.message || (variant === 'danger'
      ? 'Are you sure you want to delete this item? This action cannot be undone.'
      : 'Are you sure you want to save and apply these changes?');
    okBtn.textContent = opts.confirmText || (variant === 'danger' ? 'Yes, Delete' : 'Confirm & Save');

    if (variant === 'danger') {
      iconBox.style.background = '#FEF2F2';
      iconBox.style.color = '#DC2626';
      iconBox.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>';
      okBtn.style.background = '#DC2626';
      okBtn.style.boxShadow = '0 4px 12px rgba(220,38,38,0.25)';
    } else {
      iconBox.style.background = '#ECFDF5';
      iconBox.style.color = '#006039';
      iconBox.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>';
      okBtn.style.background = '#006039';
      okBtn.style.boxShadow = '0 4px 12px rgba(14,143,108,0.25)';
    }

    pendingCallback = typeof opts.onConfirm === 'function' ? opts.onConfirm : null;
    modal.style.display = 'flex';
    setTimeout(function() { okBtn.focus(); }, 20);
  }

  function closeConfirm() {
    modal.style.display = 'none';
    pendingCallback = null;
  }

  window.vpConfirmModal = openConfirm;

  cancelBtn.addEventListener('click', closeConfirm);
  modal.addEventListener('click', function(e) {
    if (e.target === modal) closeConfirm();
  });
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && modal.style.display === 'flex') closeConfirm();
  });
  okBtn.addEventListener('click', function() {
    var cb = pendingCallback;
    closeConfirm();
    if (cb) cb();
  });

  // Extract message from inline confirm('...') or confirm("...") and neutralize native dialog
  function extractInlineConfirm(attrVal) {
    if (!attrVal) return '';
    var m = attrVal.match(/confirm\(\s*(['"])([\s\S]*?)\1\s*\)/);
    return m ? m[2].replace(/\\'/g, "'").replace(/\\"/g, '"') : '';
  }

  document.querySelectorAll('form[onsubmit*="confirm("]').forEach(function(form) {
    var raw = form.getAttribute('onsubmit') || '';
    var msg = extractInlineConfirm(raw);
    if (msg) form.dataset.vpConfirmMsg = msg;
    form.removeAttribute('onsubmit');
  });

  document.querySelectorAll('[onclick*="confirm("]').forEach(function(el) {
    var raw = el.getAttribute('onclick') || '';
    var msg = extractInlineConfirm(raw);
    if (msg) el.dataset.vpConfirmMsg = msg;
    el.removeAttribute('onclick');
  });

  function classifyButton(btn, form) {
    var text = (btn.textContent || btn.value || btn.getAttribute('aria-label') || '').trim().toLowerCase();
    var cls = (btn.className || '').toLowerCase();
    var name = (btn.getAttribute('name') || '').toLowerCase();
    var val = (btn.getAttribute('value') || '').toLowerCase();
    var formActionInput = form ? form.querySelector('input[name="action"]') : null;
    var formAction = formActionInput ? (formActionInput.value || '').toLowerCase() : '';

    var customMsg = btn.dataset.vpConfirmMsg || (form ? form.dataset.vpConfirmMsg : '') || '';

    var isDelete =
      cls.indexOf('btn-danger') !== -1 ||
      cls.indexOf('btn-action-delete') !== -1 ||
      /\b(delete|remove|purge|revoke|disable)\b/.test(text) ||
      /(delete|remove|purge|revoke)/.test(name) ||
      /(delete|remove|purge|revoke)/.test(val) ||
      /(delete|remove|purge|revoke)/.test(formAction);

    if (isDelete) {
      return {
        variant: 'danger',
        title: 'Confirm Deletion',
        message: customMsg || 'Are you sure you want to delete this item? This action cannot be undone.',
        confirmText: 'Yes, Delete'
      };
    }

    var isSave =
      /\b(save|update|publish|apply to selected|create|add)\b/.test(text) ||
      /(save|update|publish|bulk_action)/.test(formAction) ||
      !!customMsg;

    if (isSave) {
      return {
        variant: 'save',
        title: 'Confirm Save Changes',
        message: customMsg || 'Are you sure you want to save and apply these changes?',
        confirmText: 'Confirm & Save'
      };
    }

    return null;
  }

  document.addEventListener('click', function(e) {
    if (modal.contains(e.target)) return;
    var btn = e.target.closest('button, input[type="submit"]');
    if (!btn) return;

    var type = (btn.getAttribute('type') || (btn.tagName === 'BUTTON' ? 'submit' : '')).toLowerCase();
    if (type !== 'submit') return;

    var form = btn.form || btn.closest('form');
    if (!form) return;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    if (form.dataset.vpConfirmed === '1') return;

    var cfg = classifyButton(btn, form);
    if (!cfg) return;

    e.preventDefault();
    e.stopPropagation();

    if (!btn.hasAttribute('formnovalidate') && !form.hasAttribute('novalidate') && typeof form.checkValidity === 'function') {
      if (!form.checkValidity()) {
        form.reportValidity();
        return;
      }
    }

    openConfirm({
      variant: cfg.variant,
      title: cfg.title,
      message: cfg.message,
      confirmText: cfg.confirmText,
      onConfirm: function() {
        form.dataset.vpConfirmed = '1';
        if (btn.name) {
          var hid = document.createElement('input');
          hid.type = 'hidden';
          hid.name = btn.name;
          hid.value = btn.value || '';
          form.appendChild(hid);
        }
        HTMLFormElement.prototype.submit.call(form);
      }
    });
  }, true);
})();
</script>
</body>
</html>
