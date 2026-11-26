/* HamersFix — lead form, attribution, phone-click tracking, today's hours.
   Data comes from window.HF_LEADS (localized in inc/leads/leads-front.php).

   1. Attribution: remembers where the visitor came from (UTM tags, Google Ads
      click IDs, referrer, landing page) for 90 days in localStorage, so a
      lead submitted on a later page still knows its source.
   2. "Request service" forms ([data-hf-lead-form]): validation, live ZIP
      coverage hint, AJAX submit, success state, Google Ads / GA4 / GTM events.
   3. Every tel: link click → beacon to the Leads "Calls" stats + ad events.
   4. [data-hf-hours="today"] → today's opening hours in the business timezone
      (pages are cached for days, so this can't be done in PHP). */
(function () {
  'use strict';

  var C = window.HF_LEADS || {};
  var AJAX = C.ajaxUrl || '/wp-admin/admin-ajax.php';
  var T0 = Date.now();
  var ATTR_KEY = 'hf_attr';
  var ATTR_TTL = 90 * 24 * 3600 * 1000;
  var CLICK_IDS = ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid'];
  var UTMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

  window.dataLayer = window.dataLayer || [];

  /* ---------------- helpers ---------------- */
  function store(key, val) { try { localStorage.setItem(key, JSON.stringify(val)); } catch (e) {} }
  function load(key) { try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { return null; } }
  function cleanUrl(u) { return String(u || '').split('#')[0].slice(0, 255); }
  function deviceHint() {
    var ua = navigator.userAgent || '';
    return (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1) ? 'tablet' : '';
  }
  function gtagEvent(name, params) {
    if (typeof window.gtag === 'function') window.gtag('event', name, params || {});
  }
  function adsConversion(label, extra) {
    if (!C.adsId || !label || typeof window.gtag !== 'function') return;
    var p = { send_to: C.adsId + '/' + label };
    if (extra) for (var k in extra) if (Object.prototype.hasOwnProperty.call(extra, k)) p[k] = extra[k];
    window.gtag('event', 'conversion', p);
  }

  /* ---------------- 1. attribution ---------------- */
  var attr = (function () {
    var now = Date.now();
    var stored = load(ATTR_KEY);
    if (stored && (!stored.ts || now - stored.ts > ATTR_TTL)) stored = null;

    var params;
    try { params = new URLSearchParams(window.location.search); } catch (e) { params = null; }
    var touch = { ts: now, landing_page: cleanUrl(window.location.href), referrer: '' };
    var tagged = false;

    if (params) {
      UTMS.forEach(function (k) { var v = params.get(k); if (v) { touch[k] = v.slice(0, 191); tagged = true; } });
      for (var i = 0; i < CLICK_IDS.length; i++) {
        var v = params.get(CLICK_IDS[i]);
        if (v) { touch.click_id = v.slice(0, 191); touch.click_id_type = CLICK_IDS[i]; tagged = true; break; }
      }
    }

    var ref = document.referrer || '';
    var external = false;
    try { external = !!ref && new URL(ref).host !== window.location.host; } catch (e) {}
    if (external) touch.referrer = ref.slice(0, 255);

    var storedIsCampaign = !!(stored && (stored.click_id || stored.utm_source));
    if (tagged) {
      store(ATTR_KEY, touch);                       // new campaign click always wins
      return touch;
    }
    if (external && !storedIsCampaign) {
      store(ATTR_KEY, touch);                       // organic / referral visit
      return touch;
    }
    if (!stored) {
      store(ATTR_KEY, touch);                       // first, direct visit
      return touch;
    }
    return stored;                                  // keep the earlier source
  })();

  function attrPayload() {
    var out = {};
    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'click_id', 'click_id_type', 'referrer', 'landing_page']
      .forEach(function (k) { out[k] = attr && attr[k] ? String(attr[k]) : ''; });
    return JSON.stringify(out);
  }

  /* ---------------- 4. today's hours ---------------- */
  (function () {
    var dayIdx;
    try {
      var wd = new Intl.DateTimeFormat('en-US', { weekday: 'short', timeZone: C.tz || undefined }).format(new Date());
      dayIdx = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(wd);
    } catch (e) { dayIdx = new Date().getDay(); }
    if (dayIdx < 0) return;

    // Contact page hours table: highlight today's row.
    Array.prototype.forEach.call(document.querySelectorAll('[data-hf-days]'), function (row) {
      var days = (row.getAttribute('data-hf-days') || '').split(',');
      if (days.indexOf(String(dayIdx)) === -1) return;
      row.classList.add('--today');
      var day = row.querySelector('.day');
      if (day) day.appendChild(document.createTextNode(' · ' + ((C.i18n && C.i18n.today) || 'Today')));
    });

    var els = document.querySelectorAll('[data-hf-hours="today"]');
    if (!els.length || !Array.isArray(C.hours) || !C.hours.length) return;
    var row = null;
    C.hours.forEach(function (r) { if (!row && r.days && r.days.indexOf(dayIdx) !== -1) row = r; });
    var text;
    if (!row || row.closed || !row.open || !row.close) text = C.i18n && C.i18n.closedToday ? C.i18n.closedToday : 'Closed today';
    else text = (C.i18n && C.i18n.openToday ? C.i18n.openToday : 'Open today') + ' · ' + row.open + ' – ' + row.close;
    Array.prototype.forEach.call(els, function (el) { el.textContent = text; });
  })();

  /* ---------------- 3. phone clicks ---------------- */
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[href^="tel:"]') : null;
    if (!a) return;
    var holder = a.closest('[data-call-tracking]');
    var loc = (holder && holder.getAttribute('data-call-tracking')) || 'other';

    window.dataLayer.push({ event: 'hf_phone_click', click_location: loc, page_path: window.location.pathname });
    gtagEvent('phone_click', { click_location: loc });
    adsConversion(C.adsCallLabel);

    try {
      var fd = new FormData();
      fd.append('action', 'hf_track_call');
      fd.append('location', loc);
      fd.append('page_url', cleanUrl(window.location.href));
      fd.append('page_title', document.title.slice(0, 191));
      fd.append('attr', attrPayload());
      fd.append('device_hint', deviceHint());
      if (navigator.sendBeacon) navigator.sendBeacon(AJAX, fd);
      else fetch(AJAX, { method: 'POST', body: fd, keepalive: true, credentials: 'same-origin' });
    } catch (err) {}
  }, true);

  /* ---------------- "#request" links focus the form ---------------- */
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[href$="#request"]') : null;
    if (!a) return;
    var url;
    try { url = new URL(a.href, window.location.href); } catch (err) { return; }
    if (url.pathname !== window.location.pathname) return;
    // Prefer the hero form when the page has one (it's higher up).
    var target = document.getElementById('request-now') || document.getElementById('request');
    if (!target) return;
    e.preventDefault();
    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    var first = target.querySelector('input[name="name"]');
    if (first) setTimeout(function () { try { first.focus({ preventScroll: true }); } catch (x) { first.focus(); } }, 450);
  });

  /* ---------------- 2. forms ---------------- */
  var ZIPS = C.zipMap || {};
  var S = C.i18n || {};

  function zipFrom(text) {
    var m = String(text || '').match(/\b\d{5}\b/g);
    return m ? m[m.length - 1] : '';
  }
  function digits(s) { return String(s || '').replace(/\D+/g, ''); }
  function formatPhone(s) {
    var d = digits(s);
    if (d.length === 11 && d.charAt(0) === '1') d = d.slice(1);
    if (d.length !== 10) return s;
    return '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6);
  }

  function setError(form, name, msg) {
    var input = form.querySelector('[name="' + name + '"]');
    if (!input) return;
    var err = document.getElementById(input.id + '-err');
    if (msg) {
      input.classList.add('input--err');
      input.setAttribute('aria-invalid', 'true');
      if (err) { err.textContent = msg; err.hidden = false; input.setAttribute('aria-describedby', err.id); }
    } else {
      input.classList.remove('input--err');
      input.removeAttribute('aria-invalid');
      if (err) { err.textContent = ''; err.hidden = true; input.removeAttribute('aria-describedby'); }
    }
  }

  function validate(form) {
    var v = function (n) { var el = form.querySelector('[name="' + n + '"]'); return el ? String(el.value || '').trim() : ''; };
    var errors = {};
    if (v('name').length < 2) errors.name = S.errName || 'Please enter your name.';
    var ph = digits(v('phone'));
    if (ph.length === 11 && ph.charAt(0) === '1') ph = ph.slice(1);
    if (ph.length !== 10) errors.phone = S.errPhone || 'Please enter a valid 10-digit phone number.';
    if (v('address').length < 3) errors.address = S.errAddress || 'Please enter your address or ZIP code.';
    if (!v('service')) errors.service = S.errService || 'Please choose an appliance.';
    if (v('message').length < 3) errors.message = S.errMessage || 'Please describe the issue.';
    return errors;
  }

  function initForm(form) {
    var status = form.querySelector('.lf__status');
    var btn = form.querySelector('.lf__submit');
    var fields = form.querySelector('.lf__fields');
    var done = form.querySelector('.lf__done');
    var zipNote = form.querySelector('.lf__zip');
    var addr = form.querySelector('[name="address"]');
    var phone = form.querySelector('[name="phone"]');
    var busy = false;

    if (phone) phone.addEventListener('blur', function () { phone.value = formatPhone(phone.value); });

    if (addr && zipNote) {
      var showZip = function () {
        var z = zipFrom(addr.value);
        zipNote.className = 'lf__zip';
        if (!z) { zipNote.hidden = true; zipNote.textContent = ''; return; }
        zipNote.hidden = false;
        if (Object.prototype.hasOwnProperty.call(ZIPS, z)) {
          zipNote.classList.add('is-ok');
          zipNote.textContent = (S.zipOk || '✓ Great — we serve %s.').replace('%s', ZIPS[z] || z);
        } else {
          zipNote.classList.add('is-warn');
          zipNote.textContent = S.zipOut || 'Outside our usual area — send the request anyway and we’ll check.';
        }
      };
      addr.addEventListener('input', showZip);
      addr.addEventListener('blur', showZip);
    }

    // Clear a field's error as soon as it's edited.
    form.addEventListener('input', function (e) {
      if (e.target && e.target.name && e.target.classList.contains('input--err')) setError(form, e.target.name, '');
    });
    form.addEventListener('change', function (e) {
      if (e.target && e.target.name && e.target.classList.contains('input--err')) setError(form, e.target.name, '');
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (busy) return;
      status.textContent = '';
      status.className = 'lf__status';

      var errors = validate(form);
      ['name', 'phone', 'address', 'service', 'message'].forEach(function (n) { setError(form, n, errors[n] || ''); });
      var firstBad = Object.keys(errors)[0];
      if (firstBad) {
        var el = form.querySelector('[name="' + firstBad + '"]');
        if (el) el.focus();
        return;
      }

      busy = true;
      btn.disabled = true;
      form.classList.add('is-busy');

      var fd = new FormData(form);
      fd.append('action', 'hf_submit_lead');
      fd.append('form_location', form.getAttribute('data-location') || 'footer');
      fd.append('page_url', cleanUrl(window.location.href));
      fd.append('page_title', document.title.slice(0, 191));
      fd.append('attr', attrPayload());
      fd.append('hf_js', '1');
      fd.append('hf_t', String(Date.now() - T0));
      fd.append('device_hint', deviceHint());

      fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
        .then(function (res) {
          if (res && res.success) {
            var service = (fd.get('service') || '') + '';
            var where = form.getAttribute('data-location') || 'footer';
            window.dataLayer.push({ event: 'hf_lead_submit', form_location: where, lead_service: service });
            gtagEvent('generate_lead', { form_location: where, lead_service: service });
            adsConversion(C.adsLeadLabel);

            done.querySelector('.lf__done-text').textContent = (res.data && res.data.message) || S.success || '';
            fields.hidden = true;
            var head = form.querySelector('.lf__head');
            if (head) head.hidden = true;
            done.hidden = false;
            try { done.focus({ preventScroll: true }); } catch (x) { done.focus(); }
            return;
          }
          var data = (res && res.data) || {};
          if (data.fields) Object.keys(data.fields).forEach(function (n) { setError(form, n, data.fields[n]); });
          status.textContent = data.message || S.errGeneric || 'Something went wrong. Please call us.';
          status.classList.add('is-err');
        })
        .catch(function () {
          status.textContent = S.errNetwork || 'Connection problem. Please try again or call us.';
          status.classList.add('is-err');
        })
        .then(function () {
          busy = false;
          btn.disabled = false;
          form.classList.remove('is-busy');
        });
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-hf-lead-form]'), initForm);
})();
