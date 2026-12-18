(function() {
  'use strict';
  var STORAGE_KEY = 'vp_cookie_consent_v1';

  function init() {
    const footer = document.querySelector('footer') || document.body;
    const settings = document.createElement('button');
    settings.type = 'button';
    settings.className = 'vp-preferences';
    settings.textContent = 'Cookie preferences';
    const bottomCenter = footer.querySelector('.footer-bottom-center');
    const bottomBar = footer.querySelector('.footer-bottom-bar');
    if (bottomCenter) {
      bottomCenter.append(settings);
    } else if (bottomBar) {
      bottomBar.append(settings);
    } else {
      footer.append(settings);
    }
    let choice;
    try {
      choice = localStorage.getItem(STORAGE_KEY);
      ['vp_user_application','vp_bot_leads','vasudha_bot_rfqs'].forEach(key => localStorage.removeItem(key));
    } catch {}
    function enableAssistant() {
      if (document.documentElement.dataset.preview) return;
      if (!document.querySelector('link[href*="vasudha-bot.css"]') || document.querySelector('script[src*="vasudha-bot.js"]')) return;
      const script = document.createElement('script');
      script.src = 'assets/js/vasudha-bot.js';
      document.head.append(script);
    }
    if (choice === 'accepted_all') enableAssistant();
    settings.onclick = () => {
      if (!document.getElementById('vpCookieBanner')) show();
      document.getElementById('vpEssentialCookies')?.focus();
    };
    if (!choice) show();
    function show() {



    var banner = document.createElement('div');
    banner.id = 'vpCookieBanner';
    banner.setAttribute('role', 'region');
    banner.setAttribute('aria-label', 'Cookie consent');
    banner.innerHTML = [
      '<div class="vp-cb-inner">',
      '  <div class="vp-cb-content">',
      '    <p class="vp-cb-title">We value your privacy</p>',
      '    <p class="vp-cb-text">Essential storage keeps your preferences. Accept all to enable the optional chat assistant. Read our <a href="cookies.html" class="vp-cb-link">Cookie Policy</a>.</p>',
      '  </div>',
      '  <div class="vp-cb-actions">',
      '    <button type="button" class="vp-cb-btn vp-cb-accept" id="vpAcceptCookies">Accept All</button>',
      '    <button type="button" class="vp-cb-btn vp-cb-essential" id="vpEssentialCookies">Essential Only</button>',
      '  </div>',
      '</div>'
    ].join('');

    var style = document.createElement('style');
    style.textContent = [
      '#vpCookieBanner {',
      '  position: fixed; bottom: 20px; left: 20px; right: 20px; max-width: 520px; margin: 0 auto 0 0;',
      '  background: rgba(255, 255, 255, 0.94);',
      '  backdrop-filter: blur(16px) saturate(180%);',
      '  -webkit-backdrop-filter: blur(16px) saturate(180%);',
      '  border: 1px solid rgba(226, 232, 240, 0.9);',
      '  border-radius: 16px;',
      '  box-shadow: 0 20px 40px -15px rgba(15, 23, 42, 0.18), 0 0 0 1px rgba(15, 23, 42, 0.04);',
      '  padding: 18px 22px;',
      '  z-index: 99999;',
      '  font-family: "Inter", -apple-system, BlinkMacSystemFont, sans-serif;',
      '  animation: vpSlideInUp 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards;',
      '}',
      '@keyframes vpSlideInUp {',
      '  from { opacity: 0; transform: translateY(20px); }',
      '  to { opacity: 1; transform: translateY(0); }',
      '}',
      '.vp-cb-title { font-size: 14px; font-weight: 700; color: #0F172A; margin: 0 0 4px; letter-spacing: -0.01em; }',
      '.vp-cb-text { font-size: 12.5px; color: #475569; line-height: 1.5; margin: 0 0 14px; }',
      '.vp-cb-link { color: #047052; text-decoration: underline; text-underline-offset: 2px; }',
      '.vp-cb-actions { display: flex; gap: 10px; flex-wrap: wrap; }',
      '.vp-cb-btn { font-size: 12px; font-weight: 600; padding: 7px 14px; border-radius: 8px; cursor: pointer; transition: all 0.2s ease; border: 0; }',
      '.vp-cb-accept { background: #047052; color: #fff; box-shadow: 0 2px 8px rgba(29, 184, 138, 0.25); }',
      '.vp-cb-accept:hover { background: #006039; transform: translateY(-1px); }',
      '.vp-cb-essential { background: #F1F5F9; color: #334155; }',
      '.vp-cb-essential:hover { background: #E2E8F0; }',
      '@media (max-width: 640px) {',
      '  #vpCookieBanner { left: 14px; right: 14px; bottom: 14px; max-width: none; }',
      '}'
    ].join('\n');

    if (!document.getElementById('vp-consent-style')) {
      style.id = 'vp-consent-style';
      document.head.appendChild(style);
    }
    if (document.documentElement.dataset.preview) {
      banner.querySelector('.vp-cb-text').textContent = 'This preview uses essential storage only. Chat and submissions are disabled.';
      banner.querySelector('#vpAcceptCookies').remove();
    }
    document.body.appendChild(banner);

    function close(type) {
      let saved = false;
      try { localStorage.setItem(STORAGE_KEY, type); saved = true; } catch {}
      if (type === 'accepted_all') enableAssistant();
      if (choice === 'accepted_all' && type === 'essential_only') {
        if (saved) return location.reload();
        document.querySelectorAll('#vp-bot-window,#vp-bot-launcher,#vp-bot-teaser').forEach(node => node.remove());
      }
      choice = type;
      banner.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
      banner.style.opacity = '0';
      banner.style.transform = 'translateY(16px)';
      setTimeout(function() {
        if (banner.parentNode) banner.parentNode.removeChild(banner);
      }, 300);
    }

    var acc = document.getElementById('vpAcceptCookies');
    var ess = document.getElementById('vpEssentialCookies');
    if (acc) acc.addEventListener('click', function() { close('accepted_all'); });
    if (ess) ess.addEventListener('click', function() { close('essential_only'); });
  }

  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
