/* HamersFix — site-behaviour tracker.
   Records what visitors do (page views, clicks, scroll depth, time on page,
   sections seen, FAQ, menus, forms, ZIP checks, copy) into the theme's own
   Leads → Behavior / Funnel reports, and mirrors every event to dataLayer
   (GTM), gtag (GA4) and Microsoft Clarity when those are installed.

   Privacy: anonymous random ids only (visitor id in localStorage for 1 year,
   session id reset after 30 min of inactivity). No form contents are sent.

   Public API (used by lead-form.js / zip-checker.js):
     hfTrack.push(type, location, label, value, {now: true})
     hfTrack.attrPayload()  → JSON string with the visit's source
     hfTrack.ids()          → {vid, sid} */
(function () {
  'use strict';

  var C = window.HF_TRACK || {};
  var AJAX = C.ajaxUrl || '/wp-admin/admin-ajax.php';
  // "enabled" arrives as '1' / '0' (wp_localize_script casts scalars to strings).
  // When it is off nothing is recorded except phone clicks, which feed the Calls tab.
  var ON = !(C.enabled === false || C.enabled === 0 || C.enabled === '0' || C.enabled === '');
  var LIVE = document.visibilityState !== 'prerender';
  var ENABLED = ON && LIVE;
  var MAX_LABEL = 120;

  window.dataLayer = window.dataLayer || [];

  /* ---------------- storage helpers ---------------- */
  function lsGet(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } }
  function lsSet(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  function rid() {
    var a = new Uint8Array(12);
    try { crypto.getRandomValues(a); } catch (e) { for (var i = 0; i < a.length; i++) a[i] = Math.floor(Math.random() * 256); }
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }
  function cleanUrl(u) { return String(u || '').split('#')[0].slice(0, 255); }
  function txt(el) {
    if (!el) return '';
    var t = el.getAttribute && (el.getAttribute('aria-label') || '');
    if (!t) t = (el.innerText || el.textContent || '');
    return t.replace(/\s+/g, ' ').trim().slice(0, MAX_LABEL);
  }
  function deviceHint() {
    var ua = navigator.userAgent || '';
    return (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1) ? 'tablet' : '';
  }

  /* ---------------- visitor + session ids ---------------- */
  var now = Date.now();
  var vid = lsGet('hf_vid');
  if (!vid || !vid.id || now - (vid.ts || 0) > 365 * 864e5) { vid = { id: rid(), ts: now }; lsSet('hf_vid', vid); }
  var sess = lsGet('hf_sess');
  if (!sess || !sess.id || now - (sess.last || 0) > 30 * 60e3) sess = { id: rid(), start: now, n: 0 };
  sess.last = now;
  sess.n = (sess.n || 0) + 1;
  lsSet('hf_sess', sess);
  function touchSession() { sess.last = Date.now(); lsSet('hf_sess', sess); }

  /* ---------------- attribution (90 days) ---------------- */
  var ATTR_KEY = 'hf_attr', ATTR_TTL = 90 * 864e5;
  var CLICK_IDS = ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid'];
  var UTMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
  var attr = (function () {
    var stored = lsGet(ATTR_KEY);
    if (stored && (!stored.ts || now - stored.ts > ATTR_TTL)) stored = null;
    var params; try { params = new URLSearchParams(window.location.search); } catch (e) { params = null; }
    var touch = { ts: now, landing_page: cleanUrl(window.location.href), referrer: '' };
    var tagged = false;
    if (params) {
      UTMS.forEach(function (k) { var v = params.get(k); if (v) { touch[k] = v.slice(0, 191); tagged = true; } });
      for (var i = 0; i < CLICK_IDS.length; i++) {
        var v = params.get(CLICK_IDS[i]);
        if (v) { touch.click_id = v.slice(0, 191); touch.click_id_type = CLICK_IDS[i]; tagged = true; break; }
      }
    }
    var ref = document.referrer || '', external = false;
    try { external = !!ref && new URL(ref).host !== window.location.host; } catch (e) {}
    if (external) touch.referrer = ref.slice(0, 255);
    var storedIsCampaign = !!(stored && (stored.click_id || stored.utm_source));
    if (tagged || (external && !storedIsCampaign) || !stored) { lsSet(ATTR_KEY, touch); return touch; }
    return stored;
  })();
  function attrPayload() {
    var out = {};
    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'click_id', 'click_id_type', 'referrer', 'landing_page']
      .forEach(function (k) { out[k] = attr && attr[k] ? String(attr[k]) : ''; });
    return JSON.stringify(out);
  }

  /* ---------------- queue + sending ---------------- */
  var queue = [];
  var KEY_EVENTS = { call_click: 1, email_click: 1, lead_submit: 1, lead_thanks: 1, form_start: 1, form_abandon: 1, zip_check: 1, outbound_click: 1, form_error: 1 };

  function mirror(type, loc, label, value) {
    var dl = { event: 'hf_' + type, hf_location: loc || '', hf_label: label || '' };
    if (value !== null && value !== undefined) dl.hf_value = value;
    window.dataLayer.push(dl);
    // GA4 measures page views / scroll itself; send the rest as custom events.
    if (typeof window.gtag === 'function' && type !== 'page_view' && type !== 'page_engagement') {
      window.gtag('event', type, { event_location: loc || '', event_label: label || '', value: value || undefined });
    }
    if (typeof window.clarity === 'function' && KEY_EVENTS[type]) {
      try { window.clarity('event', type); } catch (e) {}
    }
    // Google Ads conversion for phone clicks (form leads are sent by lead-form.js).
    if (type === 'call_click' && C.adsId && C.adsCallLabel && typeof window.gtag === 'function') {
      window.gtag('event', 'conversion', { send_to: C.adsId + '/' + C.adsCallLabel });
    }
  }

  function send(batch) {
    if (!LIVE || !batch.length) return;
    var fd = new FormData();
    fd.append('action', 'hf_track');
    fd.append('events', JSON.stringify(batch));
    fd.append('vid', ON ? vid.id : '');
    fd.append('sid', ON ? sess.id : '');
    fd.append('page_url', cleanUrl(window.location.href));
    fd.append('page_title', document.title.slice(0, 191));
    fd.append('page_type', C.pageType || '');
    fd.append('attr', attrPayload());
    fd.append('device_hint', deviceHint());
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(AJAX, fd)) return;
    } catch (e) {}
    try { fetch(AJAX, { method: 'POST', body: fd, keepalive: true, credentials: 'same-origin' }); } catch (e) {}
  }

  function flush() {
    if (!queue.length) return;
    var stamp = Date.now();
    var batch = queue.splice(0, queue.length).map(function (e) {
      return { t: e.t, l: e.l, b: e.b, v: e.v, a: stamp - e.ts };
    });
    for (var i = 0; i < batch.length; i += 50) send(batch.slice(i, i + 50));
  }

  function push(type, loc, label, value, opts) {
    loc = loc ? String(loc).toLowerCase().replace(/[^a-z0-9_-]+/g, '-').slice(0, 40) : '';
    label = label ? String(label).slice(0, MAX_LABEL) : '';
    value = (value === null || value === undefined || value === '') ? null : Math.round(Number(value));
    if (value !== null && !isFinite(value)) value = null;
    mirror(type, loc, label, value);
    if (!LIVE || (!ON && type !== 'call_click')) return;
    queue.push({ t: type, l: loc, b: label, v: value, ts: Date.now() });
    touchSession();
    if ((opts && opts.now) || queue.length >= 40) flush();
  }

  window.hfTrack = {
    push: push,
    flush: flush,
    attrPayload: attrPayload,
    ids: function () { return ON ? { vid: vid.id, sid: sess.id } : { vid: '', sid: '' }; }
  };
  if (typeof window.clarity === 'function') {
    try {
      window.clarity('set', 'visitor_session', String(sess.n));
      if (attr && attr.utm_source) window.clarity('set', 'utm_source', attr.utm_source);
      if (attr && attr.click_id_type) window.clarity('set', 'ad_click', attr.click_id_type);
    } catch (e) {}
  }

  /* ---------------- page view ---------------- */
  var pvId = rid().slice(0, 12);
  push('page_view', C.pageType || 'page', document.title);
  setTimeout(flush, 4000); // first batch: the page view (+ anything in the first seconds)

  /* ---------------- time on page (engaged = visible + recently active) ---------------- */
  var engagedMs = 0, lastTick = Date.now(), lastActive = Date.now();
  ['mousemove', 'keydown', 'scroll', 'touchstart', 'click'].forEach(function (ev) {
    window.addEventListener(ev, function () { lastActive = Date.now(); }, { passive: true });
  });
  setInterval(function () {
    var t = Date.now();
    if (document.visibilityState === 'visible' && t - lastActive < 30000) engagedMs += t - lastTick;
    lastTick = t;
  }, 1000);
  var lastSentEngaged = -1;
  function sendEngagement() {
    var s = Math.min(3600, Math.round(engagedMs / 1000));
    if (s > 0 && s !== lastSentEngaged) {
      lastSentEngaged = s;
      // label = page-view id; value is CUMULATIVE — take MAX(value) per label.
      push('page_engagement', C.pageType || 'page', 'pv:' + pvId, s);
    }
  }

  /* ---------------- scroll depth ---------------- */
  var marks = [25, 50, 75, 100], hit = {};
  function onScroll() {
    var h = document.documentElement;
    var room = (h.scrollHeight || document.body.scrollHeight) - window.innerHeight;
    // A page that fits on one screen has been "read" in full.
    var pct = room <= 4 ? 100 : Math.min(100, Math.round((window.scrollY || h.scrollTop) / room * 100));
    marks.forEach(function (m) {
      if (pct >= (m === 100 ? 98 : m) && !hit[m]) { hit[m] = 1; push('scroll_depth', C.pageType || 'page', '', m); }
    });
  }
  window.addEventListener('scroll', function () { if (!onScroll.t) onScroll.t = setTimeout(function () { onScroll.t = 0; onScroll(); }, 250); }, { passive: true });
  setTimeout(onScroll, 2000); // short pages / pages opened mid-way (anchor links)

  /* ---------------- sections seen ---------------- */
  if ('IntersectionObserver' in window) {
    var seen = {};
    // "Seen" = 35% of the section is on screen, or — for sections taller than the
    // screen (long card grids on phones can never show 35% of themselves) — the
    // section fills at least half of the viewport.
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        var el = en.target;
        var vh = window.innerHeight || document.documentElement.clientHeight || 0;
        if (en.intersectionRatio < 0.35 && en.intersectionRect.height < vh * 0.5) return;
        var key = el.id || el.getAttribute('aria-labelledby') || '';
        if (!key || seen[key]) return;
        seen[key] = 1;
        io.unobserve(el);
        var h = el.querySelector('h1, h2');
        push('section_view', key, h ? txt(h) : '');
      });
    }, { threshold: [0.02, 0.05, 0.1, 0.15, 0.2, 0.25, 0.3, 0.35, 0.5] });
    Array.prototype.forEach.call(document.querySelectorAll('main section[id], main section[aria-labelledby], #work, #request, #request-now'), function (el) { io.observe(el); });
  }

  /* ---------------- clicks ---------------- */
  function area(el) {
    var t = el.closest('[data-track]');
    if (t) return t.getAttribute('data-track');
    var c = el.closest('[data-call-tracking]');
    if (c) return c.getAttribute('data-call-tracking');
    var map = [
      ['.topline', 'topline'], ['.mega', 'mega'], ['.site-hd', 'header'], ['#drawer', 'drawer'], ['.mb-bar', 'mobile-bar'],
      ['.foot', 'footer'], ['.crumbs', 'breadcrumb'], ['.lf-hero', 'hero-form'], ['.req', 'request-block'],
      ['.hero, .svc-hero', 'hero'], ['.faq-list', 'faq'], ['#hf-zipbox', 'zip-checker']
    ];
    for (var i = 0; i < map.length; i++) if (el.closest(map[i][0])) return map[i][1];
    var s = el.closest('section[id], section[aria-labelledby]');
    return s ? (s.id || s.getAttribute('aria-labelledby')) : 'content';
  }
  var NAV_AREAS = { header: 1, mega: 1, drawer: 1, footer: 1, breadcrumb: 1, topline: 1 };

  document.addEventListener('click', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('a, button, summary') : null;
    if (!el) return;

    // FAQ / accordions (<details><summary>)
    if (el.tagName === 'SUMMARY') {
      var d = el.parentElement;
      if (d && !d.open) { // about to open
        if (el.closest('#drawer')) push('menu_open', 'drawer', txt(el));
        else push('faq_open', area(el), txt(el));
      }
      return;
    }
    if (el.id === 'burger') { if (el.getAttribute('aria-expanded') !== 'true') push('menu_open', 'header', 'drawer'); return; }
    if (el.classList.contains('scroll-top') || el.closest('.scroll-top')) { push('cta_click', 'scroll-top', 'Back to top'); return; }
    if (el.tagName === 'BUTTON') {
      if (el.type === 'submit' && el.closest('form')) return; // forms report their own events
      push('cta_click', area(el), txt(el));
      return;
    }

    var href = el.getAttribute('href') || '';
    var loc = area(el);
    if (/^tel:/i.test(href)) { push('call_click', loc, '', null, { now: true }); return; }
    if (/^mailto:/i.test(href)) { push('email_click', loc, '', null, { now: true }); return; }
    var url; try { url = new URL(el.href, window.location.href); } catch (x) { return; }
    if (url.host && url.host !== window.location.host) {
      push('outbound_click', loc, (url.host + url.pathname).slice(0, MAX_LABEL), null, { now: true });
      return;
    }
    var isButtonish = el.classList.contains('btn') || /(^|\s)(btn-cta|book|prob|type-card|brand-card|prem|cta-btn|mega__all|lf-hero|req__band-cta|pfolio__item)(\s|$)/.test(el.className || '');
    if (url.pathname === window.location.pathname && url.hash) { push('cta_click', loc, txt(el) || url.hash); return; }
    if (NAV_AREAS[loc] && !isButtonish) push('nav_click', loc, txt(el));
    else push(isButtonish ? 'cta_click' : 'nav_click', loc, txt(el));
  }, true);

  /* ---------------- mega menus opened ---------------- */
  var openedMenus = {};
  Array.prototype.forEach.call(document.querySelectorAll('.nav-item[data-menu]'), function (item) {
    var name = item.getAttribute('data-menu');
    var t;
    var hover = function () {
      clearTimeout(t);
      t = setTimeout(function () { if (!openedMenus[name]) { openedMenus[name] = 1; push('menu_open', 'header', name); } }, 400);
    };
    item.addEventListener('mouseenter', hover);
    item.addEventListener('mouseleave', function () { clearTimeout(t); });
    item.addEventListener('focusin', hover);
  });

  /* ---------------- copy (e.g. the phone number) ---------------- */
  document.addEventListener('copy', function () {
    var s = String(window.getSelection ? window.getSelection() : '').trim();
    if (!s) return;
    var kind = /@/.test(s) ? 'email' : (s.replace(/\D/g, '').length >= 10 ? 'phone' : 'text');
    push('copy', area(document.activeElement || document.body), kind);
  });

  /* ---------------- lead forms: start, appliance, abandon ---------------- */
  var forms = [];
  Array.prototype.forEach.call(document.querySelectorAll('[data-hf-lead-form]'), function (form) {
    var st = { form: form, loc: form.getAttribute('data-location') || 'footer', started: false, submitted: false, last: '' };
    forms.push(st);
    form.addEventListener('focusin', function (e) {
      var n = e.target && e.target.name;
      if (!n || n === 'hf_hp') return;
      st.last = n;
      if (!st.started) {
        st.started = true;
        var sel = form.querySelector('[name="service"]');
        push('form_start', st.loc, sel && sel.value ? sel.value : '', null, { now: true });
      }
    });
    form.addEventListener('change', function (e) {
      if (e.target && e.target.name === 'service' && e.target.value) push('service_select', st.loc, e.target.value);
    });
    form.addEventListener('hf:submitted', function () { st.submitted = true; });
  });
  function reportAbandons() {
    forms.forEach(function (st) {
      if (!st.started || st.submitted || st.reported) return;
      var filled = 0;
      ['name', 'phone', 'address', 'service', 'message'].forEach(function (n) {
        var el = st.form.querySelector('[name="' + n + '"]');
        if (el && String(el.value || '').trim()) filled++;
      });
      st.reported = true;
      push('form_abandon', st.loc, st.last, filled);
    });
  }

  /* ---------------- leaving the page ---------------- */
  var left = false;
  function onLeave(final) {
    sendEngagement();
    if (final && !left) { left = true; reportAbandons(); }
    flush();
  }
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') onLeave(false); });
  window.addEventListener('pagehide', function () { onLeave(true); });
})();
