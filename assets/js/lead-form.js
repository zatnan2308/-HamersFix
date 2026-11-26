/* HamersFix — lead form + today's hours.
   Data comes from window.HF_LEADS (localized in inc/leads/leads-front.php).
   Attribution, phone clicks and all other behaviour events live in track.js
   (window.hfTrack), which loads first.

   1. "Request service" forms ([data-hf-lead-form]): validation, live ZIP
      coverage hint, AJAX submit, success state, Google Ads / GA4 events,
      form_error / form_zip / lead_submit events.
   2. [data-hf-hours="today"] → today's opening hours in the business timezone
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
  var T = window.hfTrack || { push: function () {}, flush: function () {}, attrPayload: function () { return '{}'; }, ids: function () { return { vid: '', sid: '' }; } };
  function attrPayload() { return T.attrPayload(); }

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

  /* ---------------- 3. phone clicks: recorded by track.js (call_click) ---------------- */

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
    var lastZip = '';
    var loc = form.getAttribute('data-location') || 'footer';

    if (phone) phone.addEventListener('blur', function () { phone.value = formatPhone(phone.value); });

    if (addr && zipNote) {
      var showZip = function () {
        var z = zipFrom(addr.value);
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

      fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
        .then(function (res) {
          if (res && res.success) {
            var service = (fd.get('service') || '') + '';
            var where = form.getAttribute('data-location') || 'footer';
            // lead_submit → own stats + dataLayer (hf_lead_submit) + Clarity; GA4 gets the
            // recommended generate_lead event; Google Ads gets the conversion.
            T.push('lead_submit', where, service, null, { now: true });
            gtagEvent('generate_lead', { form_location: where, lead_service: service });
            adsConversion(C.adsLeadLabel);
            try { form.dispatchEvent(new CustomEvent('hf:submitted')); } catch (x) {}

            done.querySelector('.lf__done-text').textContent = (res.data && res.data.message) || S.success || '';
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
          busy = false;
          btn.disabled = false;
          form.classList.remove('is-busy');
        });
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-hf-lead-form]'), initForm);
})();
