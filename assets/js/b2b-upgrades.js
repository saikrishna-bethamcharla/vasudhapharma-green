/**
 * Vasudha Pharma — B2B Procurement & Scientific Experience Upgrades
 * Enhanced with Astryx Design System Motion Engine & Stepper Architecture
 * 1. 1-Click Copy CAS Number with Micro-Tooltip
 * 2. Multi-Product RFQ Cart (4-Step Guided Wizard + Astryx Toast Engine + Zoho CRM Integration)
 * 3. Product Specification PDF Export
 * 4. Contact Page Sourcing Basket Synchronizer
 */

(function () {
  'use strict';

  var STORAGE_KEY = 'vasudha_rfq_cart';

  function getCart() {
    try {
      var raw = localStorage.getItem(STORAGE_KEY) || sessionStorage.getItem(STORAGE_KEY);
      return raw ? JSON.parse(raw) : [];
    } catch (e) {
      return [];
    }
  }

  function saveCart(cart) {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
    } catch (e) {}
    updateRfqBadge();
    if (typeof checkContactPageCartBanner === 'function') {
      checkContactPageCartBanner();
    }
  }

  // ==========================================
  // 1. Astryx Spring Toast Notification Engine
  // ==========================================
  window.astryxToast = function (opts) {
    var title = opts.title || 'Notification';
    var msg = opts.message || '';
    var actionText = opts.actionText || '';
    var onAction = opts.onAction || null;
    var duration = opts.duration || 3200;

    var container = document.getElementById('astryxToastContainer');
    if (!container) {
      container = document.createElement('div');
      container.id = 'astryxToastContainer';
      container.className = 'astryx-toast-container';
      document.body.appendChild(container);
    }

    var toast = document.createElement('div');
    toast.className = 'astryx-toast';
    toast.innerHTML = [
      '<div class="astryx-toast-icon">&#10003;</div>',
      '<div class="astryx-toast-body">',
      '  <div class="astryx-toast-title">' + title + '</div>',
      msg ? '  <div class="astryx-toast-desc">' + msg + '</div>' : '',
      '</div>',
      actionText ? '<button type="button" class="astryx-toast-action">' + actionText + '</button>' : '',
      '<div class="astryx-toast-progress" style="animation-duration:' + duration + 'ms;"></div>'
    ].join('');

    function dismiss() {
      if (toast.classList.contains('astryx-toast-hiding')) return;
      toast.classList.remove('astryx-toast-visible');
      toast.classList.add('astryx-toast-hiding');
      setTimeout(function () {
        if (toast.parentNode) toast.parentNode.removeChild(toast);
      }, 300);
    }

    if (actionText && onAction) {
      var actBtn = toast.querySelector('.astryx-toast-action');
      if (actBtn) {
        actBtn.onclick = function (e) {
          e.stopPropagation();
          onAction();
          dismiss();
        };
      }
    }

    toast.onclick = dismiss;
    container.appendChild(toast);

    requestAnimationFrame(function () {
      toast.classList.add('astryx-toast-visible');
    });

    var timer = setTimeout(dismiss, duration);
    toast.onmouseenter = function () { clearTimeout(timer); };
    toast.onmouseleave = function () { timer = setTimeout(dismiss, 1200); };
  };

  // ==========================================
  // 2. 1-Click Copy CAS Number
  // ==========================================
  window.vpCopyCas = function (chip, cas, e) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    var text = cas || (chip ? chip.getAttribute('data-cas') : '');
    if (!text && chip) {
      var numEl = chip.querySelector('.vp-cas-num');
      if (numEl) text = numEl.textContent.trim();
    }
    if (!text) return;

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text);
    } else {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (err) {}
      document.body.removeChild(ta);
    }

    if (chip) {
      chip.classList.add('is-copied');
      setTimeout(function () {
        chip.classList.remove('is-copied');
      }, 1800);
    }

    if (window.astryxToast) {
      window.astryxToast({
        title: 'CAS Copied',
        message: text + ' copied to clipboard'
      });
    }
  };

  function enhanceCasCells() {
    var rows = document.querySelectorAll('.api-row, .udev-row');
    rows.forEach(function (row) {
      var cas = (row.getAttribute('data-cas') || '').trim();
      var cells = row.querySelectorAll('.api-cell');

      cells.forEach(function (cell) {
        if (cell.classList.contains('api-action') || cell.classList.contains('api-name')) return;
        if (cell.querySelector('.vp-cas-chip')) return;

        var text = cell.textContent.trim();
        if (/^\d{2,7}-\d{2}-\d$/.test(text)) {
          if (!cas) cas = text;
          cell.innerHTML = [
            '<span class="vp-cas-chip" data-cas="' + text + '" onclick="window.vpCopyCas(this, \'' + text + '\', event)" title="Click to copy CAS #">',
            '  <span class="vp-cas-num">' + text + '</span>',
            '  <span class="vp-cas-copy-icon">',
            '    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>',
            '  </span>',
            '  <span class="vp-cas-tip">Copied!</span>',
            '</span>'
          ].join('');
        }
      });

      var detailGrid = row.querySelector('.api-detail-grid');
      if (detailGrid) {
        detailGrid.querySelectorAll('div').forEach(function (div) {
          var lbl = div.querySelector('.adl');
          var val = div.querySelector('.adv');
          if (lbl && val && lbl.textContent.indexOf('CAS') >= 0 && !val.querySelector('.vp-cas-chip')) {
            var vText = val.textContent.trim();
            if (/^\d{2,7}-\d{2}-\d$/.test(vText)) {
              val.innerHTML = [
                '<span class="vp-cas-chip" data-cas="' + vText + '" onclick="window.vpCopyCas(this, \'' + vText + '\', event)" title="Click to copy CAS #">',
                '  <span class="vp-cas-num">' + vText + '</span>',
                '  <span class="vp-cas-copy-icon">',
                '    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>',
                '  </span>',
                '  <span class="vp-cas-tip">Copied!</span>',
                '</span>'
              ].join('');
            }
          }
        });
      }
    });
  }

  // ==========================================
  // 3. Multi-Product RFQ Cart
  // ==========================================
  function extractProductData(row) {
    if (!row) return null;
    var name = (row.getAttribute('data-name') || '').trim();
    if (!name) {
      var s = row.querySelector('.api-name strong') || row.querySelector('strong');
      if (s) name = s.textContent.trim();
    }
    var cas = (row.getAttribute('data-cas') || '').trim();
    if (!cas) {
      var chip = row.querySelector('.vp-cas-chip');
      if (chip) cas = chip.getAttribute('data-cas');
    }
    var spec = (row.getAttribute('data-spec') || '').trim();
    var ther = (row.getAttribute('data-cat') || row.getAttribute('data-ther') || '').trim();

    var detail = row.querySelector('.api-detail');
    if (detail) {
      detail.querySelectorAll('.api-detail-grid > div').forEach(function (d) {
        var k = ((d.querySelector('.adl') || {}).textContent || '').toLowerCase();
        var v = ((d.querySelector('.adv') || {}).textContent || '').trim();
        if (k.indexOf('product') >= 0 && !name) name = v;
        if (k.indexOf('spec') >= 0 && !spec) spec = v;
        if (k.indexOf('cas') >= 0 && !cas) cas = v;
        if (k.indexOf('therap') >= 0 && !ther) ther = v;
      });
    }

    var path = (location.pathname || '').toLowerCase();
    var cat = 'APIs';
    if (path.indexOf('pellet') >= 0) cat = 'Pellets & MUPS';
    else if (path.indexOf('intermediate') >= 0) cat = 'Intermediates';
    else if (path.indexOf('piperidone') >= 0) cat = 'Piperidone Derivatives';
    else if (path.indexOf('under-development') >= 0) cat = 'Under Development APIs';

    return {
      name: name || 'Pharmaceutical Compound',
      cas: cas || 'In-House',
      spec: spec || 'IP / USP / BP / In-House',
      category: cat,
      qty: '100 kg'
    };
  }

  window.vpToggleRfq = function (btn, e) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    var row = btn ? (btn.closest('.api-row') || btn.closest('.udev-row') || btn.closest('tr')) : null;
    if (!row) return;

    var prod = extractProductData(row);
    if (!prod || !prod.name) return;

    var cart = getCart();
    var existingIndex = cart.findIndex(function (item) {
      return item.name.toLowerCase() === prod.name.toLowerCase();
    });

    if (existingIndex >= 0) {
      // Remove from cart
      cart.splice(existingIndex, 1);
      btn.classList.remove('is-added');
      btn.innerHTML = '+ RFQ';
      btn.title = 'Add to RFQ Cart';
      if (window.astryxToast) {
        window.astryxToast({
          title: 'Removed from RFQ Cart',
          message: prod.name,
          actionText: cart.length > 0 ? 'View Cart (' + cart.length + ')' : '',
          onAction: function () { window.vpOpenRfqDrawer(); }
        });
      }
    } else {
      // Add to cart
      cart.push(prod);
      btn.classList.add('is-added');
      btn.innerHTML = '✓ Added';
      btn.title = 'In RFQ Cart (Click to remove)';
      if (window.astryxToast) {
        window.astryxToast({
          title: 'Added to RFQ Cart',
          message: prod.name + ' (' + (prod.cas || 'In-House') + ')',
          actionText: 'View Cart (' + cart.length + ')',
          onAction: function () { window.vpOpenRfqDrawer(); }
        });
      }
    }
    saveCart(cart);
  };

  function updateRfqButtons() {
    var cart = getCart();
    var rows = document.querySelectorAll('.api-row, .udev-row');
    rows.forEach(function (row) {
      var blueBtn = row.querySelector('.api-rfq-btn');
      if (blueBtn) blueBtn.remove();

      var btn = row.querySelector('.api-view-btn');
      if (btn) {
        btn.setAttribute('type', 'button');
        btn.onclick = function (e) { return window.vpToggleRfq(btn, e); };

        var prod = extractProductData(row);
        var inCart = prod && cart.some(function (item) {
          return item.name.toLowerCase() === prod.name.toLowerCase();
        });
        if (inCart) {
          btn.classList.add('is-added');
          btn.innerHTML = '✓ Added';
          btn.title = 'In RFQ Cart (Click to remove)';
        } else {
          btn.classList.remove('is-added');
          btn.innerHTML = '+ RFQ';
          btn.title = 'Add to RFQ Cart';
        }
      }
    });
  }

  // Astryx Chip Helpers
  window.astryxToggleChip = function (btn) {
    btn.classList.toggle('active');
  };

  window.astryxSelectSingleChip = function (btn, groupSelector) {
    var group = document.querySelector(groupSelector);
    if (group) {
      group.querySelectorAll('.astryx-chip-item').forEach(function (c) {
        c.classList.remove('active');
      });
    }
    btn.classList.add('active');
  };

  // Astryx Stepper Navigation
  window.astryxGoToRfqStep = function (step) {
    var cart = getCart();
    if (step > 1 && cart.length === 0) {
      if (window.astryxToast) {
        window.astryxToast({
          title: 'Basket Empty',
          message: 'Please add at least one molecule to continue.'
        });
      } else {
        alert('Please add at least one product to your RFQ list.');
      }
      return;
    }

    for (var i = 1; i <= 4; i++) {
      var pill = document.getElementById('astryxStepPill' + i);
      var line = document.getElementById('astryxStepLine' + (i - 1));
      var pane = document.getElementById('astryxRfqPane' + i);

      if (pill) {
        pill.classList.remove('active', 'completed');
        if (i < step) pill.classList.add('completed');
        else if (i === step) pill.classList.add('active');
      }
      if (line) {
        if (i <= step) line.classList.add('completed');
        else line.classList.remove('completed');
      }
      if (pane) {
        if (i === step) pane.classList.add('active');
        else pane.classList.remove('active');
      }
    }

    if (step === 4) {
      updateRfqSummaryCard();
    }
  };

  function updateRfqSummaryCard() {
    var summaryBox = document.getElementById('astryxRfqSummaryContent');
    if (!summaryBox) return;
    var cart = getCart();

    var grades = [];
    document.querySelectorAll('#astryxGradeChips .astryx-chip-item.active').forEach(function (el) {
      grades.push(el.getAttribute('data-val'));
    });

    var timeline = (document.querySelector('#astryxTimelineChips .astryx-chip-item.active') || {}).getAttribute('data-val') || 'Q1 2027 Production';

    var docs = [];
    document.querySelectorAll('#astryxDocChips .astryx-chip-item.active').forEach(function (el) {
      docs.push(el.getAttribute('data-val'));
    });

    summaryBox.innerHTML = [
      '<div style="display:flex; justify-content:space-between; margin-bottom:6px;">',
      '  <span style="color:#64748b; font-size:12px;">Molecules (' + cart.length + '):</span>',
      '  <span style="color:#0f172a; font-weight:700; font-size:12px; text-align:right; max-width:60%;">' + cart.map(function(c){ return c.name; }).join(', ') + '</span>',
      '</div>',
      '<div style="display:flex; justify-content:space-between; margin-bottom:6px;">',
      '  <span style="color:#64748b; font-size:12px;">Standards:</span>',
      '  <span style="color:#0f172a; font-weight:600; font-size:12px;">' + (grades.length ? grades.join(', ') : 'IP / USP / BP / In-House') + '</span>',
      '</div>',
      '<div style="display:flex; justify-content:space-between; margin-bottom:6px;">',
      '  <span style="color:#64748b; font-size:12px;">Commercial Batch:</span>',
      '  <span style="color:#0f172a; font-weight:600; font-size:12px;">' + timeline + '</span>',
      '</div>',
      '<div style="display:flex; justify-content:space-between;">',
      '  <span style="color:#64748b; font-size:12px;">Dossier / Docs:</span>',
      '  <span style="color:#0f172a; font-weight:600; font-size:12px; text-align:right; max-width:60%;">' + (docs.length ? docs.join(', ') : 'Standard CoA & Specifications') + '</span>',
      '</div>'
    ].join('');
  }

  function ensureRfqFloatAndDrawer() {
    // 1. Floating Badge
    var floatEl = document.getElementById('vpRfqFloat');
    if (!floatEl) {
      floatEl = document.createElement('div');
      floatEl.id = 'vpRfqFloat';
      floatEl.className = 'vp-rfq-float';
      floatEl.style.display = 'none';
      floatEl.setAttribute('onclick', 'window.vpOpenRfqDrawer()');
      floatEl.innerHTML = [
        '<div class="vp-rfq-float-inner">',
        '  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect></svg>',
        '  <span>RFQ Cart</span>',
        '  <span class="vp-rfq-badge-count" id="vpRfqCount">0</span>',
        '</div>'
      ].join('');
      document.body.appendChild(floatEl);
    }

    // 2. Slide-out Drawer with Astryx Stepper
    var drawerOverlay = document.getElementById('vpRfqDrawerOverlay');
    if (!drawerOverlay) {
      drawerOverlay = document.createElement('div');
      drawerOverlay.id = 'vpRfqDrawerOverlay';
      drawerOverlay.className = 'vp-rfq-drawer-overlay';
      drawerOverlay.setAttribute('aria-hidden', 'true');
      drawerOverlay.addEventListener('click', function (e) {
        if (e.target === drawerOverlay) window.vpCloseRfqDrawer();
      });

      drawerOverlay.innerHTML = [
        '<div class="vp-rfq-drawer" role="dialog" aria-labelledby="vpRfqTitle">',
        '  <div class="vp-rfq-head">',
        '    <div class="vp-rfq-head-text">',
        '      <div class="vp-rfq-head-icon-title">',
        '        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">',
        '          <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>',
        '          <line x1="3" y1="6" x2="21" y2="6"></line>',
        '          <path d="M16 10a4 4 0 0 1-8 0"></path>',
        '        </svg>',
        '        <h3 id="vpRfqTitle">Multi-Product RFQ Cart</h3>',
        '      </div>',
        '      <p>Consolidated procurement inquiry for sourcing managers</p>',
        '    </div>',
        '    <button type="button" class="vp-rfq-close" onclick="window.vpCloseRfqDrawer()" aria-label="Close dialog">&times;</button>',
        '  </div>',
        '',
        '  <!-- Astryx 4-Step Stepper Navigation -->',
        '  <div class="astryx-stepper-nav" id="astryxRfqStepperNav">',
        '    <button type="button" class="astryx-step-pill active" id="astryxStepPill1" onclick="window.astryxGoToRfqStep(1)">',
        '      <span class="astryx-step-circle">1</span>',
        '      <span class="astryx-step-label">Molecules</span>',
        '    </button>',
        '    <div class="astryx-step-line" id="astryxStepLine1"></div>',
        '    <button type="button" class="astryx-step-pill" id="astryxStepPill2" onclick="window.astryxGoToRfqStep(2)">',
        '      <span class="astryx-step-circle">2</span>',
        '      <span class="astryx-step-label">Volume &amp; Grade</span>',
        '    </button>',
        '    <div class="astryx-step-line" id="astryxStepLine2"></div>',
        '    <button type="button" class="astryx-step-pill" id="astryxStepPill3" onclick="window.astryxGoToRfqStep(3)">',
        '      <span class="astryx-step-circle">3</span>',
        '      <span class="astryx-step-label">Compliance</span>',
        '    </button>',
        '    <div class="astryx-step-line" id="astryxStepLine3"></div>',
        '    <button type="button" class="astryx-step-pill" id="astryxStepPill4" onclick="window.astryxGoToRfqStep(4)">',
        '      <span class="astryx-step-circle">4</span>',
        '      <span class="astryx-step-label">Dispatch</span>',
        '    </button>',
        '  </div>',
        '',
        '  <div class="vp-rfq-body">',
        '    <!-- PANE 1: Molecule Basket -->',
        '    <div class="astryx-step-pane active" id="astryxRfqPane1">',
        '      <div class="vp-rfq-table-wrap">',
        '        <table class="vp-rfq-table">',
        '          <thead>',
        '            <tr>',
        '              <th>Product</th>',
        '              <th>CAS No.</th>',
        '              <th>Target Quantity</th>',
        '              <th style="width: 44px; text-align:center;"></th>',
        '            </tr>',
        '          </thead>',
        '          <tbody id="vpRfqTableBody"></tbody>',
        '        </table>',
        '      </div>',
        '      <div class="astryx-rfq-step-actions">',
        '        <button type="button" class="vp-rfq-btn-clear" onclick="window.vpClearRfq()">Clear List</button>',
        '        <button type="button" class="vp-rfq-btn-submit" onclick="window.astryxGoToRfqStep(2)">',
        '          <span>Next: Volume &amp; Grade &rarr;</span>',
        '        </button>',
        '      </div>',
        '    </div>',
        '',
        '    <!-- PANE 2: Volume & Pharmacopoeia -->',
        '    <div class="astryx-step-pane" id="astryxRfqPane2">',
        '      <div style="margin-bottom: 20px;">',
        '        <label style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:4px;">',
        '          Pharmacopoeial Standard Requirement <span style="font-size:11.5px; color:#64748b; font-weight:400;">(Select all that apply)</span>',
        '        </label>',
        '        <div class="astryx-chip-group" id="astryxGradeChips">',
        '          <button type="button" class="astryx-chip-item active" data-val="USP" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> USP (US Pharmacopeia)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item active" data-val="EP" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> EP / Ph. Eur. (European)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="IP" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> IP (Indian Pharmacopoeia)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="BP" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> BP (British Pharmacopoeia)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="JP" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> JP (Japanese Pharmacopoeia)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="In-House" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> In-House High-Purity Spec',
        '          </button>',
        '        </div>',
        '      </div>',
        '',
        '      <div style="margin-bottom: 20px;">',
        '        <label style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:4px;">',
        '          Target Commercial Timeline',
        '        </label>',
        '        <div class="astryx-chip-group" id="astryxTimelineChips">',
        '          <button type="button" class="astryx-chip-item active" data-val="Immediate Sample / Pilot (1-5 kg)" onclick="window.astryxSelectSingleChip(this, \'#astryxTimelineChips\')">',
        '            Immediate Evaluation Sample (1-5 kg)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Commercial Batch (25-100 kg)" onclick="window.astryxSelectSingleChip(this, \'#astryxTimelineChips\')">',
        '            Commercial Pilot (25-100 kg)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Q1 2027 Production Batch" onclick="window.astryxSelectSingleChip(this, \'#astryxTimelineChips\')">',
        '            Q1 2027 Production Batch',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Annual Contract / Tender" onclick="window.astryxSelectSingleChip(this, \'#astryxTimelineChips\')">',
        '            Annual Recurring Supply Contract',
        '          </button>',
        '        </div>',
        '      </div>',
        '',
        '      <div style="margin-bottom: 20px;">',
        '        <label style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:4px;">',
        '          Packaging Specification',
        '        </label>',
        '        <div class="astryx-chip-group" id="astryxPackagingChips">',
        '          <button type="button" class="astryx-chip-item active" data-val="Fiber Drums (25 kg / 50 kg)" onclick="window.astryxSelectSingleChip(this, \'#astryxPackagingChips\')">',
        '            Fiber Drum (25 kg / 50 kg)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="HDPE Drums with Dual Poly Liners" onclick="window.astryxSelectSingleChip(this, \'#astryxPackagingChips\')">',
        '            HDPE Drums with Dual Poly Liners',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Custom Tamper-Evident Bulk" onclick="window.astryxSelectSingleChip(this, \'#astryxPackagingChips\')">',
        '            Custom Tamper-Evident Bulk',
        '          </button>',
        '        </div>',
        '      </div>',
        '',
        '      <div class="astryx-rfq-step-actions">',
        '        <button type="button" class="vp-rfq-btn-clear" onclick="window.astryxGoToRfqStep(1)">&larr; Back to Basket</button>',
        '        <button type="button" class="vp-rfq-btn-submit" onclick="window.astryxGoToRfqStep(3)">',
        '          <span>Next: Compliance &rarr;</span>',
        '        </button>',
        '      </div>',
        '    </div>',
        '',
        '    <!-- PANE 3: Regulatory Compliance -->',
        '    <div class="astryx-step-pane" id="astryxRfqPane3">',
        '      <div style="margin-bottom: 20px;">',
        '        <label style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:4px;">',
        '          Required Regulatory Dossier &amp; Certificates <span style="font-size:11.5px; color:#64748b; font-weight:400;">(Select all needed)</span>',
        '        </label>',
        '        <div class="astryx-chip-group" id="astryxDocChips">',
        '          <button type="button" class="astryx-chip-item active" data-val="CoA" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> Certificate of Analysis (CoA)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item active" data-val="Open Part DMF" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> Open Part DMF',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Letter of Access (LoA)" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> Letter of Access (LoA / CEP / US-DMF)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Nitrosamine Risk Assessment" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> Nitrosamine Impurity Risk Assessment',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Elemental Impurities (ICH Q3D)" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> Elemental Impurities (ICH Q3D)',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="TSE/BSE Declaration" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> TSE / BSE Free Declaration',
        '          </button>',
        '          <button type="button" class="astryx-chip-item" data-val="Method of Analysis (MoA)" onclick="window.astryxToggleChip(this)">',
        '            <span class="astryx-chip-check">&#10003;</span> Method of Analysis (MoA)',
        '          </button>',
        '        </div>',
        '      </div>',
        '',
        '      <div class="vp-rfq-field full" style="margin-bottom: 20px;">',
        '        <label for="rfqDestination">Destination Port / Target Market</label>',
        '        <input type="text" id="rfqDestination" placeholder="e.g. Rotterdam, New Jersey, Tokyo, Nhava Sheva">',
        '      </div>',
        '',
        '      <div class="astryx-rfq-step-actions">',
        '        <button type="button" class="vp-rfq-btn-clear" onclick="window.astryxGoToRfqStep(2)">&larr; Back to Volume</button>',
        '        <button type="button" class="vp-rfq-btn-submit" onclick="window.astryxGoToRfqStep(4)">',
        '          <span>Next: Procurement Details &rarr;</span>',
        '        </button>',
        '      </div>',
        '    </div>',
        '',
        '    <!-- PANE 4: Corporate Dispatch -->',
        '    <div class="astryx-step-pane" id="astryxRfqPane4">',
        '      <div class="astryx-rfq-summary-card">',
        '        <div style="font-size:12px; font-weight:800; color:#006039; margin-bottom:8px; text-transform:uppercase; letter-spacing:0.04em;">Procurement Request Summary</div>',
        '        <div id="astryxRfqSummaryContent"></div>',
        '      </div>',
        '',
        '      <form id="vpRfqForm" onsubmit="return window.vpSubmitRfq(event);">',
        '        <div class="vp-rfq-grid">',
        '          <div class="vp-rfq-field">',
        '            <label for="rfqName">Your Name <span class="vp-rfq-req">*</span></label>',
        '            <input type="text" id="rfqName" required placeholder="Full name">',
        '          </div>',
        '          <div class="vp-rfq-field">',
        '            <label for="rfqEmail">Corporate Email <span class="vp-rfq-req">*</span></label>',
        '            <input type="email" id="rfqEmail" required placeholder="name@pharmaco.com">',
        '          </div>',
        '          <div class="vp-rfq-field">',
        '            <label for="rfqCompany">Company / Organization <span class="vp-rfq-req">*</span></label>',
        '            <input type="text" id="rfqCompany" required placeholder="Company Name">',
        '          </div>',
        '          <div class="vp-rfq-field">',
        '            <label for="rfqPhone">Phone / WhatsApp</label>',
        '            <input type="tel" id="rfqPhone" placeholder="+91 XXXXX XXXXX">',
        '          </div>',
        '          <div class="vp-rfq-field full">',
        '            <label for="rfqRemarks">Additional Specifications / Special DMF Requirements</label>',
        '            <textarea id="rfqRemarks" rows="2" placeholder="Custom particle size, specific impurity limits, shipping conditions..."></textarea>',
        '          </div>',
        '        </div>',
        '',
        '        <div class="astryx-rfq-step-actions">',
        '          <button type="button" class="vp-rfq-btn-clear" onclick="window.astryxGoToRfqStep(3)">&larr; Back to Compliance</button>',
        '          <button type="submit" class="vp-rfq-btn-submit" id="rfqSubmitBtn">',
        '            <span>Submit Consolidated RFQ</span>',
        '            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">',
        '              <line x1="22" y1="2" x2="11" y2="13"></line>',
        '              <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>',
        '            </svg>',
        '          </button>',
        '        </div>',
        '      </form>',
        '    </div>',
        '',
        '    <!-- SUCCESS CELEBRATION PANE -->',
        '    <div class="vp-rfq-success" id="vpRfqSuccess" style="display:none;">',
        '      <div class="vp-rfq-success-icon">&#10003;</div>',
        '      <h4>Consolidated RFQ Submitted Successfully</h4>',
        '      <div style="margin: 12px 0 16px; padding: 10px 16px; background: #ecfdf5; border: 1.5px solid #a7f3d0; border-radius: 10px; font-family: ui-monospace, monospace; font-size: 14px; font-weight: 700; color: #00482B;" id="astryxSuccessRefId">',
        '        REF: VP-RFQ-2026-XXXX',
        '      </div>',
        '      <p>Thank you for submitting your multi-product procurement request. Our Commercial &amp; Regulatory teams will review your required quantities and send a formal commercial offer within 24-48 business hours.</p>',
        '      <button type="button" class="vp-rfq-btn-submit" onclick="window.vpCloseRfqDrawer()">Done</button>',
        '    </div>',
        '  </div>',
        '</div>'
      ].join('');
      document.body.appendChild(drawerOverlay);
    }
  }

  function updateRfqBadge() {
    var cart = getCart();
    var floatEl = document.getElementById('vpRfqFloat');
    var countEl = document.getElementById('vpRfqCount');
    if (countEl) {
      countEl.textContent = cart.length;
      countEl.classList.remove('bump');
      void countEl.offsetWidth;
      countEl.classList.add('bump');
    }

    if (floatEl) {
      if (cart.length > 0) {
        floatEl.style.display = 'block';
      } else {
        floatEl.style.display = 'none';
      }
    }
  }

  window.vpOpenRfqDrawer = function () {
    ensureRfqFloatAndDrawer();
    var cart = getCart();
    var overlay = document.getElementById('vpRfqDrawerOverlay');
    var tbody = document.getElementById('vpRfqTableBody');
    var successBox = document.getElementById('vpRfqSuccess');

    if (successBox) successBox.style.display = 'none';
    window.astryxGoToRfqStep(1);

    if (tbody) {
      if (cart.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:36px 20px; color:#475569;"><div class="vp-empty-icon" style="margin-bottom:12px;"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6"/><path d="M10 3v6l-4.5 8A2 2 0 0 0 7.2 20h9.6a2 2 0 0 0 1.7-3L14 9V3"/></svg></div><div class="vp-empty-title" style="font-size:15.5px;">Your RFQ shortlist is empty</div><p class="vp-empty-desc" style="font-size:13px; margin-bottom:14px;">Click <strong>+ RFQ</strong> on any API, intermediate, or pellet row to add molecules for bulk quotation.</p><a href="apis.html#apis" class="vp-empty-btn" style="padding:8px 18px; font-size:12.5px;">Browse Product Catalog</a></td></tr>';
      } else {
        tbody.innerHTML = cart.map(function (item, idx) {
          var catClass = 'vp-rfq-cat-api';
          var catLower = (item.category || '').toLowerCase();
          if (catLower.indexOf('pellet') !== -1) catClass = 'vp-rfq-cat-pellet';
          else if (catLower.indexOf('intermediate') !== -1) catClass = 'vp-rfq-cat-inter';
          else if (catLower.indexOf('piperidone') !== -1) catClass = 'vp-rfq-cat-pipe';

          return [
            '<tr class="vp-rfq-row">',
            '  <td>',
            '    <div class="vp-rfq-prod-name">' + item.name + '</div>',
            '    <span class="vp-rfq-cat-badge ' + catClass + '">' + (item.category || 'API') + '</span>',
            '  </td>',
            '  <td><span class="vp-rfq-cas-badge">' + (item.cas || 'N/A') + '</span></td>',
            '  <td>',
            '    <div class="vp-rfq-qty-wrap">',
            '      <input type="text" class="vp-rfq-qty-input" value="' + (item.qty || '100 kg') + '" onchange="window.vpUpdateRfqQty(' + idx + ', this.value)" aria-label="Target quantity for ' + item.name + '">',
            '    </div>',
            '  </td>',
            '  <td style="text-align:center;">',
            '    <button type="button" class="vp-rfq-remove-btn" onclick="window.vpRemoveRfqItem(' + idx + ')" title="Remove ' + item.name + '" aria-label="Remove ' + item.name + '">',
            '      <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">',
            '        <line x1="18" y1="6" x2="6" y2="18"></line>',
            '        <line x1="6" y1="6" x2="18" y2="18"></line>',
            '      </svg>',
            '    </button>',
            '  </td>',
            '</tr>'
          ].join('');
        }).join('');
      }
    }

    if (overlay) {
      overlay.classList.add('is-open');
      overlay.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    }
  };

  window.vpCloseRfqDrawer = function () {
    var overlay = document.getElementById('vpRfqDrawerOverlay');
    if (overlay) {
      overlay.classList.remove('is-open');
      overlay.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    }
  };

  window.vpUpdateRfqQty = function (idx, val) {
    var cart = getCart();
    if (cart[idx]) {
      cart[idx].qty = val.trim() || '100 kg';
      saveCart(cart);
    }
  };

  window.vpRemoveRfqItem = function (idx) {
    var cart = getCart();
    if (cart[idx]) {
      var removed = cart.splice(idx, 1)[0];
      saveCart(cart);
      updateRfqButtons();
      window.vpOpenRfqDrawer();
      if (window.astryxToast && removed) {
        window.astryxToast({
          title: 'Removed from Cart',
          message: removed.name
        });
      }
    }
  };

  window.vpClearRfq = function () {
    saveCart([]);
    updateRfqButtons();
    window.vpOpenRfqDrawer();
    if (window.astryxToast) {
      window.astryxToast({
        title: 'Cart Cleared',
        message: 'All items removed from your RFQ list.'
      });
    }
  };

  window.vpSubmitRfq = function (e) {
    if (e) e.preventDefault();
    var cart = getCart();
    if (cart.length === 0) {
      alert('Please add at least one product to your RFQ list.');
      return false;
    }

    var name = ((document.getElementById('rfqName') || {}).value || '').trim();
    var email = ((document.getElementById('rfqEmail') || {}).value || '').trim();
    var company = ((document.getElementById('rfqCompany') || {}).value || '').trim();
    var phone = ((document.getElementById('rfqPhone') || {}).value || '').trim();
    var dest = ((document.getElementById('rfqDestination') || {}).value || '').trim();
    var remarks = ((document.getElementById('rfqRemarks') || {}).value || '').trim();

    if (!name || !email || !company) {
      alert('Please fill in your name, corporate email, and company name.');
      return false;
    }

    // Collect Step 2 & 3 selections
    var grades = [];
    document.querySelectorAll('#astryxGradeChips .astryx-chip-item.active').forEach(function (el) {
      grades.push(el.getAttribute('data-val'));
    });

    var timeline = (document.querySelector('#astryxTimelineChips .astryx-chip-item.active') || {}).getAttribute('data-val') || 'Q1 2027 Production';
    var packaging = (document.querySelector('#astryxPackagingChips .astryx-chip-item.active') || {}).getAttribute('data-val') || 'Standard Fiber Drums';

    var docs = [];
    document.querySelectorAll('#astryxDocChips .astryx-chip-item.active').forEach(function (el) {
      docs.push(el.getAttribute('data-val'));
    });

    var productSummary = cart.map(function (it, idx) {
      return (idx + 1) + '. ' + it.name + ' (CAS: ' + it.cas + ') | Qty: ' + it.qty + ' | Category: ' + it.category;
    }).join('\n');

    var refId = 'VP-RFQ-2026-' + Math.floor(100000 + Math.random() * 900000).toString(16).toUpperCase();

    var description = [
      'CONSOLIDATED MULTI-PRODUCT PROCUREMENT RFQ (' + cart.length + ' PRODUCTS):',
      'Reference ID: ' + refId,
      '',
      productSummary,
      '',
      'Target Pharmacopoeial Standards: ' + (grades.length ? grades.join(', ') : 'IP / USP / BP / In-House'),
      'Commercial Batch Timeline: ' + timeline,
      'Packaging Specification: ' + packaging,
      'Required Regulatory Dossier / Docs: ' + (docs.length ? docs.join(', ') : 'Standard CoA & Specifications'),
      'Destination Port / Market: ' + (dest || 'Not specified'),
      'Additional Technical Remarks: ' + (remarks || 'Standard commercial supply')
    ].join('\n');

    try {
      fetch('enquiry.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          lastName: name,
          email: email,
          phone: phone,
          company: company,
          description: description,
          leadSource: 'Website Multi-Product RFQ Cart',
          enquiryType: 'Consolidated RFQ',
          productCategory: 'Multi-Product Sourcing',
          productName: cart.map(function (c) { return c.name; }).join(', '),
          quantityRequired: cart.map(function (c) { return c.qty; }).join('; '),
          items: cart,
          standards: grades,
          timeline: timeline,
          regulatoryDocs: docs,
          destination: dest,
          refId: refId
        })
      }).then(function (r) { return r.json(); })
        .then(function (d) { console.log('RFQ Cart routed:', d); })
        .catch(function (err) { console.warn('RFQ Cart note:', err); });

      if (typeof window.__vpPostEnquiryToZoho === 'function') {
        window.__vpPostEnquiryToZoho({
          lastName: name,
          email: email,
          phone: phone,
          company: company,
          description: description,
          leadSource: 'Website Multi-Product RFQ Cart',
          enquiryType: 'Consolidated RFQ',
          productCategory: 'Multi-Product Sourcing',
          productName: cart.map(function (c) { return c.name; }).join(', '),
          quantityRequired: cart.map(function (c) { return c.qty; }).join('; ')
        });
      }
    } catch (err) {}

    // Show success & reference ID
    for (var i = 1; i <= 4; i++) {
      var pane = document.getElementById('astryxRfqPane' + i);
      if (pane) pane.classList.remove('active');
    }
    var nav = document.getElementById('astryxRfqStepperNav');
    if (nav) nav.style.display = 'none';

    var refEl = document.getElementById('astryxSuccessRefId');
    if (refEl) refEl.textContent = 'REF ID: ' + refId;

    var successBox = document.getElementById('vpRfqSuccess');
    if (successBox) successBox.style.display = 'block';

    saveCart([]);
    updateRfqButtons();
    return false;
  };

  // ==========================================
  // 4. Contact Page Sourcing Basket Synchronizer
  // ==========================================
  function checkContactPageCartBanner() {
    var contactForm = document.getElementById('contactForm');
    if (!contactForm) return;
    var cart = getCart();
    var existing = document.getElementById('astryxContactBanner');
    if (!cart || cart.length === 0) {
      if (existing) existing.remove();
      return;
    }
    if (!existing) {
      existing = document.createElement('div');
      existing.id = 'astryxContactBanner';
      existing.className = 'astryx-rfq-cart-banner';
      contactForm.parentNode.insertBefore(existing, contactForm);
    }
    existing.innerHTML = [
      '<div class="astryx-rfq-cart-banner-info">',
      '  <span class="astryx-rfq-cart-banner-icon">&#128230;</span>',
      '  <div>',
      '    <strong>' + cart.length + ' Molecule(s) in your RFQ Cart</strong>',
      '    <p>Include your selected molecules directly in this enquiry message?</p>',
      '  </div>',
      '</div>',
      '<div class="astryx-rfq-cart-banner-actions">',
      '  <button type="button" class="astryx-btn-sm btn-primary" onclick="window.astryxImportCartToContact()">Import into Form</button>',
      '  <button type="button" class="astryx-btn-sm btn-outline" onclick="window.vpOpenRfqDrawer()">View RFQ Cart</button>',
      '</div>'
    ].join('');
  }

  window.astryxImportCartToContact = function () {
    var cart = getCart();
    if (cart.length === 0) return;
    var deptSel = document.getElementById('cDepartment');
    if (deptSel) {
      deptSel.value = 'Marketing';
      deptSel.dispatchEvent(new Event('change'));
    }
    var catSel = document.getElementById('cProductCategory');
    if (catSel) {
      catSel.value = 'Multi-Product Sourcing';
      catSel.dispatchEvent(new Event('change'));
    }
    var prodInput = document.getElementById('cProduct');
    if (prodInput) {
      prodInput.value = cart.map(function (c) { return c.name; }).join(', ');
    }
    var qtyInput = document.getElementById('cQuantity');
    if (qtyInput) {
      qtyInput.value = cart.map(function (c) { return c.name + ' (' + (c.qty || '100 kg') + ')'; }).join('; ');
    }
    var msgInput = document.getElementById('cMessage');
    if (msgInput) {
      var summary = cart.map(function (it, idx) {
        return (idx + 1) + '. ' + it.name + ' (CAS: ' + it.cas + ') | Target: ' + it.qty + ' | Spec: ' + it.spec;
      }).join('\n');
      msgInput.value = 'Consolidated Multi-Product Sourcing Inquiry:\n\n' + summary + '\n\nPlease provide formal commercial quotation, DMF status, and CoA.';
    }
    if (window.astryxToast) {
      window.astryxToast({
        title: 'Molecules Imported',
        message: cart.length + ' molecule(s) populated into the contact form.'
      });
    }
  };

  // ==========================================
  // 5. Product Specification PDF Export
  // ==========================================
  window.vpDownloadProductPdf = function () {
    var pName = ((document.getElementById('enqPName') || {}).textContent || 'Pharmaceutical Product').trim();
    var pSpec = ((document.getElementById('enqPSpec') || {}).textContent || 'IP / USP / BP / In-House').trim();
    var pReg = ((document.getElementById('enqPReg') || {}).textContent || 'USDMF / CEP / WHO-GMP Available').trim();
    var pTher = ((document.getElementById('enqPTher') || {}).textContent || 'Therapeutic Active').trim();
    var pCas = ((document.getElementById('enqPCas') || {}).textContent || 'In-House Standard').trim();

    var dateStr = new Date().toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });

    var printContent = [
      '<!DOCTYPE html>',
      '<html><head><meta charset="utf-8">',
      '<title>Vasudha Pharma — Product Specification Brief — ' + pName + '</title>',
      '<style>',
      '  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; color: #0f172a; margin: 0; padding: 40px; }',
      '  .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #006039; padding-bottom: 20px; margin-bottom: 30px; }',
      '  .brand h1 { margin: 0; font-size: 22px; color: #006039; text-transform: uppercase; letter-spacing: 0.5px; }',
      '  .brand p { margin: 4px 0 0; font-style: italic; font-size: 13px; color: #0088AA; }',
      '  .badge { background: #f8fafc; border: 1px solid #cbd5e1; padding: 6px 12px; border-radius: 6px; font-size: 12px; text-align: right; }',
      '  .doc-title { font-size: 18px; font-weight: 700; color: #1e293b; margin: 0 0 8px; }',
      '  .doc-sub { font-size: 13px; color: #64748b; margin-bottom: 24px; }',
      '  table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }',
      '  th, td { padding: 12px 16px; border: 1px solid #e2e8f0; font-size: 14px; text-align: left; }',
      '  th { background: #f8fafc; color: #334155; width: 35%; }',
      '  td { color: #0f172a; font-weight: 500; }',
      '  .cas-box { font-family: monospace; font-size: 15px; font-weight: 700; color: #0d6efd; }',
      '  .quality-note { background: #f0fdf4; border-left: 4px solid #16a34a; padding: 14px 18px; font-size: 13px; color: #166534; line-height: 1.6; margin-bottom: 30px; }',
      '  .footer { border-top: 1px solid #e2e8f0; padding-top: 20px; font-size: 12px; color: #64748b; display: flex; justify-content: space-between; align-items: center; }',
      '  @media print { body { padding: 20px; } button { display: none; } }',
      '</style>',
      '</head><body>',
      '  <div class="header">',
      '    <div class="brand">',
      '      <h1>VASUDHA PHARMA CHEM LIMITED</h1>',
      '      <p>Contributing to affordable health care... Since 1994</p>',
      '    </div>',
      '    <div class="badge">',
      '      <strong>Commercial Product Brief</strong><br>Generated: ' + dateStr,
      '    </div>',
      '  </div>',
      '  <div class="doc-title">Product Technical Specification &amp; Regulatory Overview</div>',
      '  <div class="doc-sub">Official Commercial Dossier Extract for Regulatory &amp; Sourcing Evaluation</div>',
      '  <table>',
      '    <tr><th>Product Name</th><td><strong>' + pName + '</strong></td></tr>',
      '    <tr><th>Chemical CAS Number</th><td><span class="cas-box">' + pCas + '</span></td></tr>',
      '    <tr><th>Pharmacopeial Specification</th><td>' + pSpec + '</td></tr>',
      '    <tr><th>Regulatory Filings / DMF Status</th><td>' + pReg + '</td></tr>',
      '    <tr><th>Therapeutic Category</th><td>' + pTher + '</td></tr>',
      '    <tr><th>Manufacturing Standards</th><td>cGMP Compliant / US FDA &amp; WHO-GMP Audited Facilities</td></tr>',
      '    <tr><th>Packaging &amp; Supply</th><td>Custom multi-layer drum packaging available upon request</td></tr>',
      '  </table>',
      '  <div class="quality-note">',
      '    <strong>Quality &amp; Regulatory Commitment:</strong> Vasudha Pharma Chem Limited manufactures all active substances under strict cGMP protocols aligned with ICH Q7 guidelines. Complete open-part DMFs, Certificates of Analysis (CoA), and impurity profiles are available under mutual CDA.',
      '  </div>',
      '  <div class="footer">',
      '    <div>Vasudha Pharma Chem Limited &bull; Hyderabad &amp; Visakhapatnam, India<br>Web: www.vasudhapharma.com &bull; Email: ai.vasudhapharma@gmail.com</div>',
      '    <div style="text-align:right;">Confidential Commercial Document<br>Page 1 of 1</div>',
      '  </div>',
      '  <script>window.onload = function() { window.print(); };<\/script>',
      '</body></html>'
    ].join('\n');

    var printWin = window.open('', '_blank', 'width=840,height=900');
    if (printWin) {
      printWin.document.open();
      printWin.document.write(printContent);
      printWin.document.close();
    } else {
      alert('Please allow popups to generate and download the specification sheet.');
    }
  };

  function addPdfExportButtonToEnquiry() {
    var overlay = document.getElementById('enqOverlay');
    if (!overlay) return;
    var actions = overlay.querySelector('.enq-actions');
    if (actions && !document.getElementById('enqDownloadPdf')) {
      var pdfBtn = document.createElement('button');
      pdfBtn.type = 'button';
      pdfBtn.id = 'enqDownloadPdf';
      pdfBtn.className = 'enq-btn enq-btn-pdf';
      pdfBtn.innerHTML = '&#128196; Download Spec Sheet (PDF)';
      pdfBtn.title = 'Generate branded printable specification brief';
      pdfBtn.setAttribute('onclick', 'window.vpDownloadProductPdf()');
      actions.insertBefore(pdfBtn, actions.firstChild);
    }
  }

  // ==========================================
  // 6. Initialization
  // ==========================================
  function init() {
    enhanceCasCells();
    ensureRfqFloatAndDrawer();
    updateRfqButtons();
    updateRfqBadge();
    addPdfExportButtonToEnquiry();
    checkContactPageCartBanner();

    // Re-run on search input changes
    var searchInputs = document.querySelectorAll('input[type="search"]');
    searchInputs.forEach(function (inp) {
      inp.addEventListener('input', function () {
        setTimeout(enhanceCasCells, 50);
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
