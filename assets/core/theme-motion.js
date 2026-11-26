/**
 * Shared theme motion for Nexis public pages.
 *
 * Flags on <body> (from Admin → Theme → Effekte):
 *   data-motion-reveals="on|off"
 *   data-motion-hover="on|off"          (CSS)
 *   data-motion-scrolled="on|off"
 *   data-motion-smooth="on|off"
 *   data-motion-header-glass="on|off"   (CSS)
 *   data-motion-nav-underline="on|off"  (CSS)
 *   data-motion-hero="on|off"
 *   data-motion-progress="on|off"
 * Classes:
 *   .theme-shell--back-top
 *   .theme-shell--footer-reveal
 *
 * Global opt-out: data-theme-motion="off" on <html> or <body>
 * Skip a subtree: data-motion-skip on an ancestor
 */
(function () {
  'use strict';

  function motionRoot() {
    return document.body || document.documentElement;
  }

  function flag(name, fallback) {
    var root = motionRoot();
    if (!root) {
      return fallback;
    }
    var value = root.getAttribute(name);
    if (value === 'on') {
      return true;
    }
    if (value === 'off') {
      return false;
    }
    return fallback;
  }

  function motionEnabled() {
    var root = motionRoot();
    var html = document.documentElement;
    if (html.getAttribute('data-theme-motion') === 'off') {
      return false;
    }
    if (root && root.getAttribute('data-theme-motion') === 'off') {
      return false;
    }
    return !!document.querySelector('.theme-shell, .theme-header, .theme-main');
  }

  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  var scrollQueued = false;
  var readingProgressEl = null;

  function updateScrollState() {
    if (!flag('data-motion-scrolled', true)) {
      document.documentElement.removeAttribute('data-scrolled');
      scrollQueued = false;
      return;
    }
    document.documentElement.toggleAttribute('data-scrolled', window.scrollY > 150);
    scrollQueued = false;
  }

  function onScroll() {
    if (scrollQueued) {
      return;
    }
    scrollQueued = true;
    requestAnimationFrame(function () {
      updateScrollState();
      updateReadingProgress(readingProgressEl);
    });
  }

  function headerOffset() {
    var header = document.querySelector('.theme-header');
    if (!header) {
      return 24;
    }
    return Math.ceil(header.getBoundingClientRect().height) + 16;
  }

  function scrollBehavior() {
    if (reducedMotion.matches || !flag('data-motion-smooth', true)) {
      return 'auto';
    }
    return 'smooth';
  }

  function scrollToId(id, behavior) {
    if (!id) {
      return false;
    }
    var target = document.getElementById(id);
    if (!target) {
      return false;
    }
    if (target._nxRevealAnimation) {
      try {
        target._nxRevealAnimation.finish();
      } catch (e) {}
    }
    var top = target.getBoundingClientRect().top + window.scrollY - headerOffset();
    window.scrollTo({
      top: Math.max(0, top),
      behavior: behavior || scrollBehavior(),
    });
    return true;
  }

  function bindAnchorNav() {
    document.addEventListener('click', function (event) {
      var link = event.target.closest('a[href]');
      if (!link || event.defaultPrevented || event.button !== 0) {
        return;
      }
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }
      var href = link.getAttribute('href');
      if (!href || (href.charAt(0) === '#' && href.length === 1)) {
        return;
      }
      var url;
      try {
        url = new URL(href, window.location.href);
      } catch (e) {
        return;
      }
      if (url.origin !== window.location.origin) {
        return;
      }
      if (url.pathname !== window.location.pathname) {
        return;
      }
      var id = (url.hash || '').replace(/^#/, '');
      if (!id || !document.getElementById(id)) {
        return;
      }
      event.preventDefault();
      if (window.location.hash !== '#' + id) {
        history.pushState(null, '', '#' + id);
      }
      scrollToId(id);
    });

    window.addEventListener('hashchange', function () {
      var id = (window.location.hash || '').replace(/^#/, '');
      if (id) {
        scrollToId(id);
      }
    });
  }

  var revealAnimations = new Set();
  var revealObserver = 'IntersectionObserver' in window
    ? new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) {
          return;
        }
        var animation = entry.target._nxRevealAnimation;
        if (animation) {
          animation.play();
        }
        revealObserver.unobserve(entry.target);
      });
    }, { threshold: 0.08, rootMargin: '0px 0px -24px 0px' })
    : null;

  function initializeReveals(scope) {
    if (!flag('data-motion-reveals', true) || reducedMotion.matches || !revealObserver || !scope) {
      return;
    }

    // Columns plus images, gallery tiles, FAQ items, and explicit opt-in nodes.
    var nodes = scope.querySelectorAll(
      [
        '.theme-main article .bk-columns > .bk-column',
        '.theme-main article .bk-image',
        '.theme-main article .bk-gallery__item',
        '.theme-main article .nx-faq__item',
        '.theme-main .theme-motion-reveal',
      ].join(', ')
    );

    var index = 0;
    nodes.forEach(function (element) {
      if (element.dataset.nxRevealReady) {
        return;
      }
      if (element.closest('[data-motion-skip]')) {
        return;
      }
      // Hero entrance owns the first block — avoid a second entrance animation.
      if (element.classList.contains('theme-motion-hero') || element.dataset.nxHeroReady) {
        return;
      }
      element.dataset.nxRevealReady = 'true';
      var animation = element.animate(
        [
          { opacity: 0, transform: 'translateY(38px)' },
          { opacity: 1, transform: 'translateY(0)' },
        ],
        {
          duration: 850,
          delay: (index % 4) * 75,
          easing: 'cubic-bezier(0.2, 0.75, 0.2, 1)',
          fill: 'backwards',
        }
      );
      animation.pause();
      element._nxRevealAnimation = animation;
      revealAnimations.add(animation);
      animation.finished
        .then(function () {
          revealAnimations.delete(animation);
          delete element._nxRevealAnimation;
        })
        .catch(function () {});
      revealObserver.observe(element);
      index += 1;
    });
  }

  function initializeHeroEntrance() {
    if (!flag('data-motion-hero', true) || reducedMotion.matches) {
      return;
    }
    var article = document.querySelector('.theme-main article') || document.querySelector('.theme-main');
    if (!article) {
      return;
    }
    var hero =
      article.querySelector('.theme-motion-hero') ||
      article.querySelector('.bk-section') ||
      article.querySelector('h1, .theme-page-title');
    if (!hero || hero.closest('[data-motion-skip]') || hero.dataset.nxHeroReady) {
      return;
    }
    hero.dataset.nxHeroReady = 'true';
    hero.classList.add('theme-motion-hero');
  }

  function ensureReadingProgress() {
    if (!flag('data-motion-progress', false)) {
      var existing = document.querySelector('.theme-read-progress');
      if (existing) {
        existing.remove();
      }
      return null;
    }
    var bar = document.querySelector('.theme-read-progress');
    if (bar) {
      return bar;
    }
    bar = document.createElement('div');
    bar.className = 'theme-read-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);
    return bar;
  }

  function updateReadingProgress(el) {
    if (!el) {
      return;
    }
    var max = document.documentElement.scrollHeight - window.innerHeight;
    var p = max > 0 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;
    el.style.transform = 'scaleX(' + p + ')';
  }

  function syncRevealFooter() {
    var main = document.querySelector('.theme-main');
    var shell = document.querySelector('.theme-shell--footer-reveal');
    if (!main) {
      syncBackTopClearance();
      return;
    }
    if (!shell) {
      main.style.marginBottom = '';
      syncBackTopClearance();
      return;
    }
    var footer = shell.querySelector('.theme-footer');
    if (!footer) {
      main.style.marginBottom = '';
      syncBackTopClearance();
      return;
    }
    // Scroll room ≈ footer height so the content plane sits flush above it when fully revealed.
    main.style.marginBottom = footer.offsetHeight + 'px';
    syncBackTopClearance();
  }

  function syncBackTopClearance() {
    if (!document.querySelector('.theme-shell--back-top')) {
      document.documentElement.style.removeProperty('--nx-back-top-clearance');
      return;
    }
    var footer = document.querySelector('.theme-footer');
    if (!footer) {
      document.documentElement.style.removeProperty('--nx-back-top-clearance');
      return;
    }
    var clearance = 0;
    if (document.querySelector('.theme-shell--footer-reveal')) {
      // Fixed reveal footer always occupies the bottom of the viewport.
      clearance = footer.offsetHeight;
    } else {
      // Lift only while the in-flow footer overlaps the bottom of the viewport
      // so the control does not cover footer meta (right-aligned on most themes).
      var overlap = window.innerHeight - footer.getBoundingClientRect().top;
      if (overlap > 0) {
        clearance = Math.min(footer.offsetHeight, overlap);
      }
    }
    document.documentElement.style.setProperty(
      '--nx-back-top-clearance',
      Math.round(clearance) + 'px'
    );
  }

  function ensureBackTop() {
    var root = motionRoot();
    if (!root) {
      return null;
    }
    if (!document.querySelector('.theme-shell--back-top')) {
      return null;
    }
    var existing = document.querySelector('.theme-back-top');
    if (existing) {
      return existing;
    }
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-back-top';
    btn.setAttribute('aria-label', 'Back to top');
    btn.hidden = true;
    btn.addEventListener('click', function () {
      window.scrollTo({
        top: 0,
        behavior: scrollBehavior(),
      });
    });
    document.body.appendChild(btn);
    return btn;
  }

  function updateBackTop(btn) {
    if (!btn) {
      return;
    }
    var show = window.scrollY > 400;
    btn.hidden = !show;
    btn.classList.toggle('is-visible', show);
    syncBackTopClearance();
  }

  function applySmoothScrollClass() {
    document.documentElement.classList.toggle(
      'nx-smooth-scroll',
      flag('data-motion-smooth', true) && !reducedMotion.matches
    );
  }

  function normalizePathname(href) {
    try {
      var path = new URL(href, window.location.href).pathname.replace(/\/+$/, '');
      return path === '' ? '/' : path;
    } catch (e) {
      return '';
    }
  }

  function markActiveNav() {
    if (!flag('data-motion-nav-underline', true)) {
      return;
    }
    var current = normalizePathname(window.location.pathname);
    var homeLink = document.querySelector('.theme-brand[href], .theme-nav-logo[href]');
    var homePath = homeLink ? normalizePathname(homeLink.getAttribute('href') || '') : '';
    var links = document.querySelectorAll(
      '.theme-nav:not(.theme-nav--locales) a[href]:not(.theme-nav-logo)'
    );
    // Prefer the most specific match so /account does not stay active on /account/orders.
    var best = null;
    var bestScore = -1;
    links.forEach(function (link) {
      var href = link.getAttribute('href') || '';
      if (!href || href.charAt(0) === '#') {
        return;
      }
      var path = normalizePathname(href);
      if (!path) {
        return;
      }
      var exact = path === current;
      var nested =
        path !== homePath && path !== '/' && current.indexOf(path + '/') === 0;
      if (!exact && !nested) {
        return;
      }
      var score = path.length + (exact ? 10000 : 0);
      if (score > bestScore) {
        bestScore = score;
        best = { link: link, exact: exact };
      }
    });
    if (!best) {
      return;
    }
    best.link.classList.add('is-active');
    if (best.exact) {
      best.link.setAttribute('aria-current', 'page');
    }
    var parent = best.link.closest('.theme-nav-item');
    if (parent) {
      var parentLink = parent.querySelector(
        ':scope > .theme-nav-parent, :scope > a.theme-nav-parent'
      );
      if (parentLink && parentLink !== best.link) {
        parentLink.classList.add('is-active');
      }
    }
  }

  function bindReducedMotionKill() {
    if (!reducedMotion.addEventListener) {
      return;
    }
    reducedMotion.addEventListener('change', function () {
      applySmoothScrollClass();
      if (!reducedMotion.matches) {
        return;
      }
      if (revealObserver) {
        revealObserver.disconnect();
      }
      revealAnimations.forEach(function (animation) {
        animation.cancel();
      });
      revealAnimations.clear();
    });
  }

  function boot() {
    if (!motionEnabled()) {
      return;
    }

    applySmoothScrollClass();
    markActiveNav();
    window.addEventListener('scroll', onScroll, { passive: true });
    updateScrollState();
    bindAnchorNav();
    initializeHeroEntrance();
    initializeReveals(document);
    syncRevealFooter();
    bindReducedMotionKill();

    readingProgressEl = ensureReadingProgress();
    updateReadingProgress(readingProgressEl);

    var backTop = ensureBackTop();
    if (backTop) {
      updateBackTop(backTop);
      window.addEventListener('scroll', function () {
        updateBackTop(backTop);
      }, { passive: true });
    }

    window.addEventListener('resize', function () {
      syncRevealFooter();
      updateReadingProgress(readingProgressEl);
    });

    var initialHash = (window.location.hash || '').replace(/^#/, '');
    if (initialHash) {
      requestAnimationFrame(function () {
        scrollToId(initialHash, 'auto');
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
