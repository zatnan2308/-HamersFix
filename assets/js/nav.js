/* HamersFix — navigation: mega-menu, mobile drawer, header shadow.
   Extracted verbatim (behavior-preserving) from mocks/Home-desktop.html. */
(function () {
  'use strict';

  /* ---- Mega-menu: hover + click + ESC + focus management ---- */
  (function () {
    var items = document.querySelectorAll('.nav-item[data-menu]');
    var closeT;

    function closeAll(except) {
      items.forEach(function (it) {
        if (it !== except) {
          it.classList.remove('is-open');
          var btn = it.querySelector('.nav-item__link');
          if (btn) btn.setAttribute('aria-expanded', 'false');
        }
      });
    }

    items.forEach(function (item) {
      var btn = item.querySelector('.nav-item__link');
      var mega = item.querySelector('.mega');
      if (!btn || !mega) return;

      var open = function () {
        clearTimeout(closeT);
        closeAll(item);
        item.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');
      };
      var close = function () {
        item.classList.remove('is-open');
        btn.setAttribute('aria-expanded', 'false');
      };
      var closeWithDelay = function () { closeT = setTimeout(close, 150); };

      item.addEventListener('mouseenter', open);
      item.addEventListener('mouseleave', closeWithDelay);
      btn.addEventListener('click', function (e) {
        var href = btn.getAttribute('href');
        // Anchor parent with a real href navigates (to the Services landing);
        // a button parent toggles the mega instead.
        if (btn.tagName === 'A' && href && href !== '#') return;
        e.preventDefault();
        item.classList.contains('is-open') ? close() : open();
      });
      btn.addEventListener('focus', open);
      // Close when keyboard focus leaves the item (Tab past the panel).
      item.addEventListener('focusout', function (e) {
        if (!e.relatedTarget || !item.contains(e.relatedTarget)) close();
      });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeAll();
    });
    document.addEventListener('click', function (e) {
      if (!e.target.closest('.nav-item')) closeAll();
    });
  })();

  /* ---- Mobile drawer ---- */
  (function () {
    var burger = document.getElementById('burger');
    var drawer = document.getElementById('drawer');
    var scrim = document.getElementById('drawerScrim');
    var closeBtn = document.getElementById('drawerClose');
    if (!burger || !drawer || !scrim) return;

    var open = function () {
      drawer.classList.add('is-open');
      scrim.classList.add('is-open');
      burger.setAttribute('aria-expanded', 'true');
      drawer.setAttribute('aria-hidden', 'false');
      drawer.removeAttribute('inert');
      document.body.classList.add('drawer-locked');
      // Move focus into the drawer (close button first).
      var first = closeBtn || drawer.querySelector('a, button, summary');
      if (first) setTimeout(function () { try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); } }, 60);
    };
    var close = function () {
      var wasOpen = drawer.classList.contains('is-open');
      drawer.classList.remove('is-open');
      scrim.classList.remove('is-open');
      burger.setAttribute('aria-expanded', 'false');
      drawer.setAttribute('aria-hidden', 'true');
      drawer.setAttribute('inert', '');
      document.body.classList.remove('drawer-locked');
      if (wasOpen && drawer.contains(document.activeElement)) burger.focus();
    };
    drawer.setAttribute('inert', ''); // closed on load: not focusable

    // Keep Tab inside the open drawer.
    drawer.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab' || !drawer.classList.contains('is-open')) return;
      var f = Array.prototype.filter.call(
        drawer.querySelectorAll('a[href], button:not([disabled]), summary, input, select, textarea'),
        function (el) { return el.offsetParent !== null; }
      );
      if (!f.length) return;
      var firstEl = f[0], lastEl = f[f.length - 1];
      if (e.shiftKey && document.activeElement === firstEl) { e.preventDefault(); lastEl.focus(); }
      else if (!e.shiftKey && document.activeElement === lastEl) { e.preventDefault(); firstEl.focus(); }
    });

    burger.addEventListener('click', function () {
      drawer.classList.contains('is-open') ? close() : open();
    });
    scrim.addEventListener('click', close);
    if (closeBtn) closeBtn.addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

    // Close on internal link click
    drawer.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () { setTimeout(close, 80); });
    });
  })();

  /* ---- Header shadow on scroll ---- */
  (function () {
    var hd = document.getElementById('siteHeader');
    if (!hd) return;
    var update = function () {
      if (window.scrollY > 4) hd.classList.add('is-scrolled');
      else hd.classList.remove('is-scrolled');
    };
    update();
    window.addEventListener('scroll', update, { passive: true });
  })();
})();
