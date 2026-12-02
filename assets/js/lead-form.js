/* HamersFix — lead form + today's hours.
   Data comes from window.HF_LEADS (localized in inc/leads/leads-front.php).
   Attribution, phone clicks and all other behaviour events live in track.js
   (window.hfTrack), which loads first.

   1. "Request service" forms ([data-hf-lead-form]): validation, live ZIP
      coverage hint, AJAX submit, form_error / form_zip / lead_submit events.
      A successful request goes to the "Thank you" page (HF_LEADS.thanksUrl);
      without that page the form shows its inline "received" state instead.
   2. Lead conversion (GA4 generate_lead + Google Ads conversion + lead_thanks):
      fired ONCE per request — on the Thank-you page when there is one, right
      after the submit otherwise. Reloading / revisiting the page never counts
      a second time (a marker in sessionStorage carries the request there).
   3. [data-hf-hours="today"] → today's opening hours in the business timezone
      (pages are cached for days, so this can't be done in PHP). */
(function () {
  'use strict';

  var C = window.HF_LEADS || {};
  var AJAX = C.ajaxUrl || '/wp-admin/admin-ajax.php';
  var T0 = Date.now();

  window.dataLayer = window.dataLayer || [];

  /* ---------------- helpers ---------------- */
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

  /* ---------------- 1. attribution (owned by track.js) ---------------- */
  // If track.js did not load (blocked by a browser extension), the form still works and
  // still reports where the visit came from: the stored attribution when there is one,
  // otherwise whatever this page's URL and referrer say.
  function fallbackAttr() {
    var out = { utm_source: '', utm_medium: '', utm_campaign: '', utm_term: '', utm_content: '', click_id: '', click_id_type: '', referrer: '', landing_page: '' };
    try {
      var stored = JSON.parse(localStorage.getItem('hf_attr') || 'null');
      if (stored && stored.ts && Date.now() - stored.ts < 90 * 864e5) {
        Object.keys(out).forEach(function (k) { if (stored[k]) out[k] = String(stored[k]); });
        return JSON.stringify(out);
      }
    } catch (e) {}
    try {
      var p = new URLSearchParams(window.location.search);
      ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'].forEach(function (k) { out[k] = (p.get(k) || '').slice(0, 191); });
      ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid'].some(function (k) {
        var v = p.get(k);
        if (!v) return false;
        out.click_id = v.slice(0, 191);
        out.click_id_type = k;
        return true;
      });
      var ref = document.referrer || '';
      if (ref && new URL(ref).host !== window.location.host) out.referrer = ref.slice(0, 255);
      out.landing_page = cleanUrl(window.location.href);
    } catch (e) {}
    return JSON.stringify(out);
  }
  var T = window.hfTrack || { push: function () {}, flush: function () {}, attrPayload: fallbackAttr, ids: function () { return { vid: '', sid: '' }; } };
  function attrPayload() { return T.attrPayload(); }

  /* ---------------- 2. lead conversion (once per request) ---------------- */
  var DONE_KEY = 'hf_lead_done';   // sessionStorage: the request that was just sent
  var SENT_KEY = 'hf_lead_conv';   // localStorage: ids already reported as a conversion
  function ssGet(k) { try { return JSON.parse(sessionStorage.getItem(k) || 'null'); } catch (e) { return null; } }
  function ssSet(k, v) { try { sessionStorage.setItem(k, JSON.stringify(v)); return true; } catch (e) { return false; } }
  function ssDel(k) { try { sessionStorage.removeItem(k); } catch (e) {} }
  function convSent(id) {
    try { return (JSON.parse(localStorage.getItem(SENT_KEY) || '[]') || []).indexOf(String(id)) !== -1; } catch (e) { return false; }
  }
  function convRemember(id) {
    try {
      var a = JSON.parse(localStorage.getItem(SENT_KEY) || '[]') || [];
      a.push(String(id));
      localStorage.setItem(SENT_KEY, JSON.stringify(a.slice(-30)));
    } catch (e) {}
  }
  /** GA4 generate_lead + Google Ads conversion + own lead_thanks event, at most once per lead id. */
  function fireConversion(lead) {
    var id = lead && lead.id ? String(lead.id) : '';
    if (id && convSent(id)) return false;
    if (id) convRemember(id);
    var service = (lead && lead.service) || '';
    var where = (lead && lead.location) || 'footer';
    T.push('lead_thanks', where, service, id ? Number(id) : null, { now: true });
    gtagEvent('generate_lead', { form_location: where, lead_service: service, transaction_id: id || undefined });
    adsConversion(C.adsLeadLabel, id ? { transaction_id: id } : null);
    return true;
  }

  // On the Thank-you page: count the request that brought the visitor here, then fill in the summary.
  if (Number(C.isThanks)) {
    var sent = ssGet(DONE_KEY);
    var fresh = sent && sent.ts && Date.now() - sent.ts < 30 * 60e3;
    if (fresh) fireConversion(sent);
    var box = document.querySelector('[data-hf-thanks]');
    if (box && fresh) {
      var svc = (C.services && C.services[sent.service]) || '';
      var set = function (sel, text) {
        var el = box.querySelector(sel);
        if (el && text) { el.textContent = text; el.hidden = false; }
      };
      set('[data-hf-thanks-service]', svc);
      set('[data-hf-thanks-id]', sent.id ? '#' + sent.id : '');
      box.hidden = false;
    }
    // Keep the marker (a reload must still show the summary) — the id list above stops double counting.
  }

  /* ---------------- 3. today's hours ---------------- */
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

  /* ---------------- phone clicks: recorded by track.js (call_click) ---------------- */

  /* ---------------- "#request" links focus the form ---------------- */
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[href$="#request"]') : null;
    if (!a) return;
    var url;
    try { url = new URL(a.href, window.location.href); } catch (err) { return; }
    if (url.pathname !== window.location.pathname) return;
    // Prefer the hero form when the page has one (it's higher up).
    var target = document.getElementById('request-now') || document.getElementById('request');
    if (!target) {
      // Pages without the request block (Thank-you, 404): go to the form on the home page.
      if (C.homeUrl) { e.preventDefault(); window.location.assign(String(C.homeUrl).split('#')[0] + '#request'); }
      return;
    }
    e.preventDefault();
    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    var first = target.querySelector('input[name="first_name"]');
    // offsetParent is null once the form has been sent and its fields are hidden.
    if (first && first.offsetParent !== null) setTimeout(function () { try { first.focus({ preventScroll: true }); } catch (x) { first.focus(); } }, 450);
  });

  /* ---------------- 4. forms ---------------- */
  var ZIPS = C.zipMap || {};
  var S = C.i18n || {};
  var STREET = /\b(st|street|rd|road|ave|avenue|blvd|boulevard|dr|drive|ln|lane|hwy|highway|way|ct|court|pkwy|parkway|cir|circle|trl|trail|pl|place|ter|terrace|loop|run|pass|xing|crossing)\b/i;

  // Same rules as hf_leads_resolve_location() in PHP: a served ZIP wins; otherwise the last
  // 5-digit group, unless it is the house number that opens a street address
  // ("12345 Peachtree Blvd") — that is not a ZIP and must not show the "outside our area" hint.
  function zipFrom(text) {
    text = String(text || '');
    var m = text.match(/(^|[^\d-])\d{5}(?!\d)/g);
    if (!m) return '';
    var groups = m.map(function (g) { return g.slice(-5); });
    for (var i = groups.length - 1; i >= 0; i--) {
      if (Object.prototype.hasOwnProperty.call(ZIPS, groups[i])) return groups[i];
    }
    var zip = groups[groups.length - 1];
    if (groups.length === 1 && new RegExp('^\\s*' + zip + '\\s+[A-Za-z]').test(text) && STREET.test(text)) return '';
    return zip;
  }
  function digits(s) { return String(s || '').replace(/\D+/g, ''); }
  function formatPhone(s) {
    var d = digits(s);
    if (d.length === 11 && d.charAt(0) === '1') d = d.slice(1);
    if (d.length !== 10) return s;
    return '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6);
  }

  // Today's date (YYYY-MM-DD) in the business time zone — the page itself may be days old in the cache.
  function todayISO(plusDays) {
    var d = new Date(Date.now() + (plusDays || 0) * 864e5);
    try { return new Intl.DateTimeFormat('en-CA', { timeZone: C.tz || undefined, year: 'numeric', month: '2-digit', day: '2-digit' }).format(d); }
    catch (e) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  }

  var FIELDS = ['first_name', 'last_name', 'phone', 'zip', 'address', 'service', 'pref_date', 'message'];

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
    if (v('first_name').length < 2) errors.first_name = S.errFirst || 'Please enter your first name.';
    if (v('last_name').length < 2) errors.last_name = S.errLast || 'Please enter your last name.';
    var ph = digits(v('phone'));
    if (ph.length === 11 && ph.charAt(0) === '1') ph = ph.slice(1);
    if (ph.length !== 10) errors.phone = S.errPhone || 'Please enter a valid 10-digit phone number.';
    if (!/^\d{5}(-?\d{4})?$/.test(v('zip'))) errors.zip = S.errZip || 'Please enter your 5-digit ZIP code.';
    if (v('address').length < 5) errors.address = S.errAddress || 'Please enter your street address.';
    if (!v('service')) errors.service = S.errService || 'Please choose an appliance.';
    // Preferred day is optional; a typed date before today is a slip of the finger.
    var day = v('pref_date');
    if (day && (!/^\d{4}-\d{2}-\d{2}$/.test(day) || day < todayISO())) errors.pref_date = S.errDate || 'Please pick a day from today onwards.';
    if (v('message').length < 3) errors.message = S.errMessage || 'Please describe the issue.';
    return errors;
  }

  function initForm(form) {
    var status = form.querySelector('.lf__status');
    var btn = form.querySelector('.lf__submit');
    var fields = form.querySelector('.lf__fields');
    var done = form.querySelector('.lf__done');
    var zipNote = form.querySelector('.lf__zip');
    var addr = form.querySelector('[name="zip"]');
    var phone = form.querySelector('[name="phone"]');
    var day = form.querySelector('[name="pref_date"]');
    if (day) { day.min = todayISO(); day.max = todayISO(90); }
    var busy = false;
    var lastZip = '';
    var loc = form.getAttribute('data-location') || 'footer';

    if (phone) phone.addEventListener('blur', function () { phone.value = formatPhone(phone.value); });

    // Back from the thank-you page (page restored from the browser's back/forward cache):
    // the form was left "sending" on purpose during the redirect — make it usable again.
    window.addEventListener('pageshow', function (e) {
      if (!e.persisted) return;
      busy = false;
      if (btn) btn.disabled = false;
      form.classList.remove('is-busy');
    });

    if (addr && zipNote) {
      var showZip = function () {
        var z = (String(addr.value || '').match(/^\s*(\d{5})/) || [])[1] || '';
        zipNote.className = 'lf__zip';
        if (!z) { zipNote.hidden = true; zipNote.textContent = ''; return; }
        zipNote.hidden = false;
        var inArea = Object.prototype.hasOwnProperty.call(ZIPS, z);
        if (z !== lastZip) { lastZip = z; T.push('form_zip', inArea ? 'in_area' : 'out_of_area', z); }
        if (inArea) {
          zipNote.classList.add('is-ok');
          zipNote.textContent = (S.zipOk || '✓ Great — we serve %s.').replace('%s', ZIPS[z] || z);
        } else {
          zipNote.classList.add('is-warn');
          zipNote.textContent = S.zipOut || 'Outside our usual area — send the request anyway and we’ll check.';
        }
      };
      addr.addEventListener('input', showZip);
      addr.addEventListener('blur', showZip);
      addr.addEventListener('change', showZip); // browser autofill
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
      FIELDS.forEach(function (n) { setError(form, n, errors[n] || ''); });
      var firstBad = FIELDS.filter(function (n) { return errors[n]; })[0];
      if (firstBad) {
        T.push('form_error', loc, Object.keys(errors).join(','));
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
      var ids = T.ids();
      fd.append('vid', ids.vid || '');
      fd.append('sid', ids.sid || '');

      // Give up after 25 s instead of leaving the button disabled forever on a dead connection.
      var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
      var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 25000) : 0;
      var redirecting = false;

      fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined })
        .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
        .then(function (res) {
          if (res && res.success) {
            var data = res.data || {};
            var service = (fd.get('service') || '') + '';
            var where = form.getAttribute('data-location') || 'footer';
            var lead = { id: data.lead && data.lead.id ? data.lead.id : 0, service: service, location: where, ts: Date.now() };
            // lead_submit → own stats (+ dataLayer hf_lead_submit, Clarity). A repeated identical
            // request (the server answers "duplicate") is not a second lead.
            if (!data.duplicate) T.push('lead_submit', where, service, null, { now: true });
            try { form.dispatchEvent(new CustomEvent('hf:submitted')); } catch (x) {}

            // Thank-you page: the conversion is counted there. The marker must be stored first —
            // if the browser refuses storage, count it here and still go.
            var thanks = data.redirect || C.thanksUrl || '';
            if (thanks) {
              if (!ssSet(DONE_KEY, lead)) fireConversion(lead);
              T.flush();
              redirecting = true;
              window.location.assign(thanks);
              return;
            }

            // No thank-you page: inline "received" state, conversion counted now.
            fireConversion(lead);
            done.querySelector('.lf__done-text').textContent = data.message || S.success || '';
            fields.hidden = true;
            var head = form.querySelector('.lf__head');
            if (head) head.hidden = true;
            done.hidden = false;
            try { done.focus({ preventScroll: true }); } catch (x) { done.focus(); }
            return;
          }
          var data = (res && res.data) || {};
          if (data.fields) {
            Object.keys(data.fields).forEach(function (n) { setError(form, n, data.fields[n]); });
            T.push('form_error', loc, 'server:' + Object.keys(data.fields).join(','));
          }
          status.textContent = data.message || S.errGeneric || 'Something went wrong. Please call us.';
          status.classList.add('is-err');
        })
        .catch(function () {
          status.textContent = S.errNetwork || 'Connection problem. Please try again or call us.';
          status.classList.add('is-err');
        })
        .then(function () {
          clearTimeout(timer);
          if (redirecting) return; // keep the button busy while the thank-you page loads
          busy = false;
          btn.disabled = false;
          form.classList.remove('is-busy');
        });
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-hf-lead-form]'), initForm);
})();
