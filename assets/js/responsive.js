(() => {
  const preview = location.hostname.endsWith('.github.io') || location.hostname.endsWith('.mytemp.website');
  if (preview) {
    document.documentElement.dataset.preview = 'true';
    const robots = document.querySelector('meta[name=robots]') || document.createElement('meta');
    robots.name = 'robots';
    robots.content = 'noindex,nofollow';
    document.head.append(robots);
    for (const form of document.querySelectorAll('form:not([role=search])')) {
      const notice = document.createElement('p');
      notice.className = 'preview-warning';
      notice.textContent = 'Preview only. Submissions are disabled on this site.';
      form.prepend(notice);
      form.querySelectorAll('input,textarea,select,button[type=submit]').forEach(el => el.disabled = true);
      form.addEventListener('submit', e => { e.preventDefault(); e.stopImmediatePropagation(); }, true);
    }
  }

  const header = document.querySelector('header .header-inner');
  const nav = header?.querySelector('#mainNav');
  const toggle = document.createElement('button');
  toggle.type = 'button';
  toggle.id = 'compact-toggle';
  toggle.textContent = 'Menu';
  toggle.setAttribute('aria-controls','compact-links');
  const panel = document.createElement('nav');
  panel.id = 'compact-links';
  panel.setAttribute('aria-label','Main navigation');

  const topToggle = document.createElement('button');
  topToggle.type = 'button';
  topToggle.id = 'compact-top-toggle';
  topToggle.setAttribute('aria-controls', 'compact-top-drawer');
  topToggle.setAttribute('aria-expanded', 'false');
  topToggle.setAttribute('aria-label', 'Open corporate quick links');
  topToggle.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg>';

  const topBackdrop = document.createElement('div');
  topBackdrop.id = 'compact-top-backdrop';
  topBackdrop.hidden = true;

  const topDrawer = document.createElement('aside');
  topDrawer.id = 'compact-top-drawer';
  topDrawer.setAttribute('aria-label', 'Corporate and governance menu');
  topDrawer.hidden = true;
  topDrawer.innerHTML = '<div class="compact-drawer-head"><div class="compact-drawer-brand"><strong>Quick Links</strong><span>Corporate &amp; Governance</span></div><button type="button" class="compact-drawer-close" aria-label="Close quick links"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/></svg></button></div><div class="compact-drawer-body"></div>';
  const topBody = topDrawer.querySelector('.compact-drawer-body');

  function link(parent, href, label) {
    if (!href || href.startsWith('javascript:') || [...parent.querySelectorAll('a')].some(a => a.getAttribute('href') === href)) return;
    const a = document.createElement('a');
    a.href = href;
    a.textContent = label.trim();
    if (href === '#sustainability-report') a.dataset.sustainabilityGate = '1';
    parent.append(a);

  }
  if (nav) {
    for (const item of nav.querySelectorAll('.nav-item')) {
      const main = item.querySelector('.nav-link');
      if (!main) continue;
      const name = main.dataset.section;
      const label = {rnd:'R&D',founder:'Foundation'}[name] || main.textContent.trim();
      const sub = item.querySelectorAll('a .mm-label');
      if (!sub.length) { link(panel,main.getAttribute('href'),label); continue; }
      const group = document.createElement('details');
      const title = document.createElement('summary');
      title.textContent = label;
      group.append(title);
      link(group,main.getAttribute('href'),label + ' overview');
      for (const el of sub) link(group,el.closest('a').getAttribute('href'),el.textContent);
      if (group.childElementCount > 1) panel.append(group);
    }
  } else {
    link(panel,'index.html','Home');
    link(panel,'about-us.html','About Us');
    link(panel,'products.html','Products');
    link(panel,'manufacturing.html','Manufacturing');
    link(panel,'quality.html','Quality');
    link(panel,'ehs.html','EHS');
    link(panel,'rnd.html','R&D');
    link(panel,'founder.html','Foundation');
  }
  link(panel,'manufacturing.html#manufacturing-footprint','Manufacturing footprint in India');

  link(topBody,'index.html#news-events','News & Events');
  link(topBody,'#sustainability-report','Sustainability Report');
  const topMenu = document.querySelector('.top-bar .top-bar-dd-menu');
  if (topMenu) {
    const govGroup = document.createElement('details');
    govGroup.open = true;
    const govSum = document.createElement('summary');
    govSum.textContent = 'Corporate Governance';
    govGroup.append(govSum);
    for (const child of topMenu.children) {
      if (child.matches('a.top-bar-dd-item')) {
        link(govGroup, child.getAttribute('href'), child.textContent);
      } else if (child.classList.contains('top-bar-dd-sub')) {
        const subTitle = child.querySelector('.top-bar-dd-sub-toggle')?.textContent.trim();
        const subLinks = child.querySelectorAll('.top-bar-dd-submenu a.top-bar-dd-item');
        if (subTitle && subLinks.length) {
          const group = document.createElement('details');
          const summary = document.createElement('summary');
          summary.textContent = subTitle;
          group.append(summary);
          for (const a of subLinks) link(group, a.getAttribute('href'), a.textContent);
          if (group.childElementCount > 1) govGroup.append(group);
        }
      }
    }
    if (govGroup.childElementCount > 1) topBody.append(govGroup);
  } else {
    for (const a of document.querySelectorAll('.top-bar a.top-bar-dd-item')) link(topBody,a.getAttribute('href'),a.textContent);
  }
  link(topBody,'careers.html','Careers');
  link(topBody,'contact.html','Contact Us');
  const language = document.querySelector('#vpLangBtn');
  if (language) {
    const picker = document.createElement('button');
    picker.type = 'button';
    picker.textContent = 'Country & Language';
    picker.className = 'vp-preferences';
    picker.onclick = () => { expandTop(false); language.click(); };
    topBody.append(picker);
  }
  const menuIcon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>';
  const closeIcon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/></svg>';
  const bar = document.createElement('div');
  bar.id = 'compact-bar';
  bar.innerHTML = '<a href="index.html" class="compact-capsule-logo"><span class="logo-hex-wrap" aria-hidden="true"><span class="logo-hex-body"><img alt="" width="34" height="34" src="assets/vasudha-logo.webp" class="logo-img"></span></span><span class="logo-text"><strong>VASUDHA PHARMA CHEM LIMITED</strong><span>Contributing to affordable health care...</span></span></a>';
  const annivBadge = document.querySelector('.anniv-badge-wrap');
  if (annivBadge) {
    const mobileAnniv = annivBadge.cloneNode(true);
    mobileAnniv.style.removeProperty('display');
    const innerAnniv = mobileAnniv.querySelector('.anniv-badge');
    if (innerAnniv) innerAnniv.style.removeProperty('display');
    mobileAnniv.classList.add('compact-anniv-badge');
    bar.append(mobileAnniv);
  } else {
    const fallbackAnniv = document.createElement('div');
    fallbackAnniv.className = 'anniv-badge-wrap compact-anniv-badge';
    fallbackAnniv.title = '31 Years of Excellence — Since 1994';
    fallbackAnniv.innerHTML = '<div class="anniv-badge" aria-label="31 years of excellence since 1994"><div class="anniv-ring" aria-hidden="true"></div><div class="anniv-ring anniv-ring--2" aria-hidden="true"></div><div class="anniv-core"><span class="anniv-num">31</span><span class="anniv-lbl">YEARS</span></div></div><span class="anniv-since">Since 1994</span>';
    bar.append(fallbackAnniv);
  }
  bar.prepend(topToggle);
  bar.append(toggle,panel);
  document.body.prepend(bar);
  document.body.append(topBackdrop, topDrawer);
  if (header) header.closest('header').classList.add('wide-header');
  function expandTop(open) {
    if (open) expand(false);
    topDrawer.hidden = !open;
    topBackdrop.hidden = !open;
    requestAnimationFrame(() => {
      topDrawer.classList.toggle('is-open', open);
      topBackdrop.classList.toggle('is-open', open);
    });
    topToggle.setAttribute('aria-expanded', String(open));
  }
  function expand(open) {
    if (open && !topDrawer.hidden) expandTop(false);
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded',String(open));
    toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    toggle.innerHTML = open ? closeIcon : menuIcon;
  }
  expand(false);
  topToggle.onclick = e => { e.stopPropagation(); expandTop(topDrawer.hidden); };
  topDrawer.querySelector('.compact-drawer-close').onclick = () => expandTop(false);
  topBackdrop.onclick = () => expandTop(false);
  toggle.onclick = e => { e.stopPropagation(); expand(panel.hidden); };
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      if (!panel.hidden) { expand(false); toggle.focus(); }
      if (!topDrawer.hidden) { expandTop(false); topToggle.focus(); }
    }
  });
  document.addEventListener('click', e => {
    if (!toggle.contains(e.target) && (!panel.contains(e.target) || e.target.closest('a'))) expand(false);
    if (!topToggle.contains(e.target) && (!topDrawer.contains(e.target) || e.target.closest('a'))) expandTop(false);
  });
  matchMedia('(max-width: 1240px)').addEventListener('change', () => { expand(false); expandTop(false); });
})();
