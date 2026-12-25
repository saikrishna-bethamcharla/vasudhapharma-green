/* HyperFrames Scroll-Driven Background Controller (79 WebP Frames - Pharma Logo Reveal) */
(function () {
  function initHyperframeBg() {
    if (!document.body) return;
    if (document.getElementById('vfHyperframeBg')) return;

    var wrap = document.getElementById('vpHyperframeBgWrap');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'vpHyperframeBgWrap';
      wrap.setAttribute('data-composition-id', 'vp-pharma-bg');
      wrap.setAttribute('aria-hidden', 'true');
      var c = document.createElement('canvas');
      c.id = 'vpHyperframeBg';
      wrap.appendChild(c);
      document.body.insertBefore(wrap, document.body.firstChild);
    }

    var canvas = document.getElementById('vpHyperframeBg');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    if (!ctx) return;

    var TOTAL_FRAMES = 79;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var frames = new Array(TOTAL_FRAMES);
    var loaded = new Array(TOTAL_FRAMES);
    var targetFrame = reduce ? TOTAL_FRAMES - 1 : 0;
    var currentFrame = targetFrame;
    var lastDrawn = -1;
    var w = 0, h = 0, dpr = 1;

    function frameUrl(idx) {
      var n = String(idx + 1).padStart(3, '0');
      return 'assets/pharma-reveal/frame_' + n + '.webp?v=1';
    }

    function resize() {
      dpr = w <= 768 ? 1 : Math.min(window.devicePixelRatio || 1, 1.5);
      w = window.innerWidth || 1280;
      h = window.innerHeight || 800;
      if (w <= 768) dpr = 1;
      canvas.width = Math.floor(w * dpr);
      canvas.height = Math.floor(h * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      lastDrawn = -1;
      drawFrame(Math.round(currentFrame));
    }

    function drawFrame(idx) {
      idx = Math.max(0, Math.min(TOTAL_FRAMES - 1, idx));
      var img = frames[idx];
      if (!img || !loaded[idx]) {
        for (var d = 1; d < TOTAL_FRAMES; d++) {
          if (idx - d >= 0 && loaded[idx - d]) { img = frames[idx - d]; break; }
          if (idx + d < TOTAL_FRAMES && loaded[idx + d]) { img = frames[idx + d]; break; }
        }
      }
      if (!img) return;
      ctx.clearRect(0, 0, w, h);
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, w, h);

      var iw = img.naturalWidth || 960;
      var ih = img.naturalHeight || 540;
      var scale = Math.min(w / iw, h / ih) * (w <= 768 ? 1.85 : 1);
      var dw = iw * scale;
      var dh = ih * scale;
      var dx = (w - dw) / 2;
      var dy = (h - dh) / 2;

      ctx.save();
      ctx.globalAlpha = 0.56;
      ctx.drawImage(img, dx, dy, dw, dh);
      ctx.restore();
      lastDrawn = idx;
    }

    function preload(idx) {
      if (idx < 0 || idx >= TOTAL_FRAMES || frames[idx]) return;
      var img = new Image();
      img.decoding = 'async';
      img.onload = function () {
        loaded[idx] = true;
        if (Math.round(currentFrame) === idx || lastDrawn === -1) {
          drawFrame(Math.round(currentFrame));
        }
      };
      img.src = frameUrl(idx);
      frames[idx] = img;
    }

    function startBackgroundPreload() {
      if (reduce) {
        preload(TOTAL_FRAMES - 1);
        return;
      }
      var nextLoad = 0;
      preload(0);
      function pumpLoads() {
        var batch = window.innerWidth <= 768 ? 3 : 6;
        for (var b = 0; b < batch && nextLoad < TOTAL_FRAMES; b++, nextLoad++) {
          preload(nextLoad);
        }
        if (nextLoad < TOTAL_FRAMES) {
          setTimeout(pumpLoads, window.innerWidth <= 768 ? 90 : 40);
        }
      }
      setTimeout(pumpLoads, 400);
    }

    if (document.readyState === 'complete') {
      startBackgroundPreload();
    } else {
      window.addEventListener('load', startBackgroundPreload, { once: true });
    }

    var rafPending = false;
    function scheduleTick() {
      if (rafPending || reduce) return;
      rafPending = true;
      requestAnimationFrame(tick);
    }

    function updateTargetFromScroll() {
      if (reduce) return;
      var doc = document.documentElement;
      var maxScroll = Math.max(1, (doc.scrollHeight || document.body.scrollHeight) - window.innerHeight);
      var progress = Math.min(1, Math.max(0, (window.scrollY || 0) / maxScroll));
      targetFrame = progress * (TOTAL_FRAMES - 1);
      scheduleTick();
    }

    window.addEventListener('scroll', updateTargetFromScroll, { passive: true });
    window.addEventListener('resize', resize, { passive: true });
    resize();
    updateTargetFromScroll();

    function tick() {
      rafPending = false;
      var diff = targetFrame - currentFrame;
      if (Math.abs(diff) > 0.05) {
        currentFrame += diff * 0.22;
        var idx = Math.round(currentFrame);
        if (idx !== lastDrawn) drawFrame(idx);
        scheduleTick();
      } else if (lastDrawn !== Math.round(targetFrame)) {
        currentFrame = targetFrame;
        drawFrame(Math.round(currentFrame));
      }
    }
  }

  function initEmptyStateResets() {
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.vp-catalog-reset-btn') : null;
      if (!btn) return;
      var sec = btn.closest('section, .container') || document;
      var inputs = sec.querySelectorAll('input[type="search"], input[type="text"], .api-search-input');
      for (var i = 0; i < inputs.length; i++) {
        if (inputs[i].value) {
          inputs[i].value = '';
          inputs[i].dispatchEvent(new Event('input', { bubbles: true }));
        }
      }
      var allChip = sec.querySelector('[data-filter="all"], [data-cat="all"], .filter-btn.first');
      if (allChip) allChip.click();
    });
  }

  function initQualityHeaderLink() {
    var qaLink = document.querySelector('#navItemQuality > a.nav-link, a.nav-link[data-section="quality"]');
    if (qaLink && (!qaLink.getAttribute('href') || qaLink.getAttribute('href').indexOf('javascript:') === 0)) {
      qaLink.setAttribute('href', 'quality.html');
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initHyperframeBg();
      initEmptyStateResets();
      initQualityHeaderLink();
    });
  } else {
    initHyperframeBg();
    initEmptyStateResets();
    initQualityHeaderLink();
  }
})();
