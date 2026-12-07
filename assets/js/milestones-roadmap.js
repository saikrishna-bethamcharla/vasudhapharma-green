/**
 * Vasudha Pharma — Milestones & Corporate Journey Roadmap
 * Dynamic Thematic Filtering, Layout Synchronization & Scroll-Driven Spine Fill
 */

(function () {
  'use strict';

  function initMilestonesRoadmap() {
    const wrap = document.getElementById('milestonesRoadmapWrap');
    if (!wrap) return;

    const filterBtns = document.querySelectorAll('.mr-filter-btn');
    const items = Array.from(wrap.querySelectorAll('.mr-item'));

    // Inject GPU-composited scroll progress spine & leading glow bead
    let spine = wrap.querySelector('.mr-spine-progress');
    if (!spine) {
      spine = document.createElement('div');
      spine.className = 'mr-spine-progress';
      spine.setAttribute('aria-hidden', 'true');
      wrap.insertBefore(spine, wrap.firstChild);
    }

    let tip = wrap.querySelector('.mr-spine-tip');
    if (!tip) {
      tip = document.createElement('div');
      tip.className = 'mr-spine-tip';
      tip.setAttribute('aria-hidden', 'true');
      wrap.insertBefore(tip, spine.nextSibling);
    }

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let targetProgress = 0;
    let currentProgress = 0;
    let rafId = null;

    function computeTargetProgress() {
      const rect = wrap.getBoundingClientRect();
      const totalH = Math.max(1, rect.height);
      const playheadY = window.innerHeight * 0.52;
      const raw = (playheadY - rect.top) / totalH;
      targetProgress = Math.min(1, Math.max(0, raw));
    }

    function applyVisualState(progress) {
      wrap.style.setProperty('--mr-progress', progress.toFixed(4));

      const totalH = Math.max(1, wrap.offsetHeight);
      const fillPx = progress * totalH;

      // Update leading tip bead
      if (progress > 0.004 && progress < 0.996) {
        tip.style.top = fillPx.toFixed(1) + 'px';
        tip.style.opacity = '1';
        tip.style.transform = 'translate(-50%, -50%) scale(1)';
      } else {
        tip.style.opacity = '0';
        tip.style.transform = 'translate(-50%, -50%) scale(0.4)';
      }

      // Pop each milestone pin & smoothly fade in each card as the filled spine approaches it
      const fadeWindow = Math.max(160, Math.min(260, window.innerHeight * 0.28));
      let latestReached = null;
      items.forEach(item => {
        if (item.classList.contains('is-hidden')) {
          item.classList.remove('is-reached', 'is-active');
          item.style.removeProperty('--mr-card-reveal');
          return;
        }
        const pin = item.querySelector('.mr-pin');
        const pinOffset = item.offsetTop + (pin ? pin.offsetTop + pin.offsetHeight * 0.5 : 24);
        const rawReveal = (fillPx - (pinOffset - fadeWindow)) / fadeWindow;
        const clamped = Math.min(1, Math.max(0, rawReveal));
        const eased = clamped * clamped * (3 - 2 * clamped);
        item.style.setProperty('--mr-card-reveal', eased.toFixed(4));

        if (fillPx >= pinOffset - 4) {
          item.classList.add('is-reached');
          latestReached = item;
        } else {
          item.classList.remove('is-reached');
        }
        item.classList.remove('is-active');
      });

      if (latestReached) {
        latestReached.classList.add('is-active');
      }

      // Show empty state if a filter has zero visible milestones
      let emptyEl = wrap.querySelector('#mrEmptyState');
      const hasVisible = items.some(item => !item.classList.contains('is-hidden'));
      if (!hasVisible) {
        if (!emptyEl) {
          emptyEl = document.createElement('div');
          emptyEl.id = 'mrEmptyState';
          emptyEl.className = 'vp-empty-state';
          emptyEl.innerHTML =
            '<div class="vp-empty-icon"><i class="fas fa-timeline" aria-hidden="true"></i></div>' +
            '<h4 class="vp-empty-title">No milestones in this category</h4>' +
            '<p class="vp-empty-desc">Try selecting another category or view the complete corporate journey since 1994.</p>' +
            '<div class="vp-empty-actions"><button type="button" class="vp-empty-btn" id="mrResetFilterBtn">Show All Milestones</button></div>';
          wrap.appendChild(emptyEl);
          emptyEl.querySelector('#mrResetFilterBtn').addEventListener('click', function () {
            const allBtn = document.querySelector('.mr-filter-btn[data-filter="all"]');
            if (allBtn) allBtn.click();
          });
        }
        emptyEl.hidden = false;
      } else if (emptyEl) {
        emptyEl.hidden = true;
      }
    }

    function step() {
      rafId = null;
      if (reduceMotion) {
        currentProgress = 1;
        applyVisualState(1);
        return;
      }

      const diff = targetProgress - currentProgress;
      if (Math.abs(diff) > 0.0008) {
        currentProgress += diff * 0.14;
        applyVisualState(currentProgress);
        rafId = window.requestAnimationFrame(step);
      } else {
        currentProgress = targetProgress;
        applyVisualState(currentProgress);
      }
    }

    function requestTick() {
      computeTargetProgress();
      if (!rafId) {
        rafId = window.requestAnimationFrame(step);
      }
    }

    function recomputeAlternation() {
      if (window.innerWidth > 768) {
        let visibleCount = 0;
        items.forEach(item => {
          if (!item.classList.contains('is-hidden')) {
            item.classList.remove('left', 'right');
            if (visibleCount % 2 === 0) {
              item.classList.add('left');
            } else {
              item.classList.add('right');
            }
            visibleCount++;
          }
        });
      }
      requestTick();
    }

    filterBtns.forEach(btn => {
      btn.addEventListener('click', function () {
        const filter = this.getAttribute('data-filter') || 'all';

        filterBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');

        items.forEach(item => {
          const cats = (item.getAttribute('data-category') || '').split(' ');
          if (filter === 'all' || cats.includes(filter)) {
            item.classList.remove('is-hidden');
            item.style.removeProperty('opacity');
            item.style.removeProperty('transform');
            item.style.removeProperty('transition');
          } else {
            item.classList.add('is-hidden');
          }
        });

        recomputeAlternation();
      });
    });

    window.addEventListener('scroll', requestTick, { passive: true });
    window.addEventListener('resize', recomputeAlternation, { passive: true });

    recomputeAlternation();
    requestTick();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initMilestonesRoadmap);
  } else {
    initMilestonesRoadmap();
  }
})();
