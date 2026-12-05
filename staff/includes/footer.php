</div><!-- /.wrap -->
<footer style="border-top: 1px solid var(--sp-border); padding: 24px 32px; color: var(--sp-text-muted); font-size: 12.5px; background: #FFFFFF; margin-top: 48px;">
  <div style="max-width: 1240px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
    <a href="<?php echo htmlspecialchars(staff_default_desk_url($u ?? null)); ?>" class="logo" title="Vasudha Operations Portal">
      <div class="logo-hex-wrap">
        <div class="logo-hex-body">
          <img src="../assets/vasudha-logo-transparent.png" alt="Vasudha Pharma Chem Limited" class="logo-img">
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
<button type="button" id="staffBackToTop" aria-label="Scroll to top" title="Back to top" style="position:fixed; right:24px; bottom:24px; width:44px; height:44px; border-radius:50%; border:none; background:linear-gradient(135deg, #0E8F6C 0%, #1DB88A 55%, #2F7DE1 100%); color:#ffffff; box-shadow:0 6px 18px rgba(14,143,108,0.32); display:flex; align-items:center; justify-content:center; cursor:pointer; z-index:9990; opacity:0; visibility:hidden; transform:translateY(10px); transition:opacity 0.22s ease, transform 0.22s ease, visibility 0.22s ease;">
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
</body>
</html>
