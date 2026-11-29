/**
 * HamersFix — work gallery ("Recent repairs" strip, template-parts/work-gallery.php).
 *
 *  - arrows scroll the strip, appliance chips filter it;
 *  - a card opens the full-screen viewer (<dialog>): previous / next, arrow keys, swipe,
 *    Esc or the browser's Back button to close. The viewer walks through the cards that are
 *    visible under the current filter;
 *  - videos are loaded only when opened.
 *
 * Without this script (or without <dialog>) every card stays a plain link to its file.
 * Clicks are reported by track.js like any other button on the site (area "work").
 */
(function () {
  'use strict';

  var root = document.querySelector('.pfolio');
  if (!root) return;
  var track = root.querySelector('.pfolio__track');
  if (!track) return;

  var cells  = Array.prototype.slice.call(root.querySelectorAll('.pfolio__cell'));
  var chips  = Array.prototype.slice.call(root.querySelectorAll('[data-pf-filter]'));
  var arrows = Array.prototype.slice.call(root.querySelectorAll('[data-pf-dir]'));
  var status = root.querySelector('[data-pf-status]');
  var reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

  function visibleItems() {
    var out = [];
    cells.forEach(function (c) { if (!c.hidden) { var a = c.querySelector('.pfolio__item'); if (a) out.push(a); } });
    return out;
  }

  /* ---------------- strip arrows ---------------- */
  function syncArrows() {
    var max = track.scrollWidth - track.clientWidth - 2;
    arrows.forEach(function (b) {
      b.disabled = Number(b.getAttribute('data-pf-dir')) < 0 ? track.scrollLeft <= 2 : track.scrollLeft >= max;
    });
  }
  var raf = 0;
  track.addEventListener('scroll', function () {
    if (raf) return;
    raf = window.requestAnimationFrame(function () { raf = 0; syncArrows(); });
  }, { passive: true });
  window.addEventListener('resize', syncArrows);
  arrows.forEach(function (b) {
    b.addEventListener('click', function () {
      var step = Number(b.getAttribute('data-pf-dir')) * Math.max(260, track.clientWidth * 0.8);
      track.scrollBy({ left: step, behavior: reduce ? 'auto' : 'smooth' });
    });
  });
  syncArrows();

  /* ---------------- filter chips ---------------- */
  function setFilter(key) {
    var shown = 0;
    cells.forEach(function (c) {
      var on = key === 'all' || (' ' + (c.getAttribute('data-pf-cats') || '') + ' ').indexOf(' ' + key + ' ') !== -1;
      c.hidden = !on;
      if (on) shown++;
    });
    chips.forEach(function (ch) {
      var on = ch.getAttribute('data-pf-filter') === key;
      ch.classList.toggle('is-on', on);
      ch.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    track.scrollLeft = 0;
    syncArrows();
    if (status) status.textContent = (status.getAttribute('data-pf-status') || '%d').replace('%d', String(shown));
  }
  chips.forEach(function (ch) {
    ch.addEventListener('click', function () { setFilter(ch.getAttribute('data-pf-filter') || 'all'); });
  });

  /* ---------------- viewer ---------------- */
  var box = root.querySelector('.pfbox');
  if (!box || typeof box.showModal !== 'function') return;

  var img     = box.querySelector('[data-pf-img]');
  var video   = box.querySelector('[data-pf-video]');
  var spin    = box.querySelector('[data-pf-spin]');
  var stage   = box.querySelector('[data-pf-stage]');
  var countEl = box.querySelector('[data-pf-count]');
  var titleEl = box.querySelector('[data-pf-title]');
  var tagEl   = box.querySelector('[data-pf-tag]');
  if (!img || !video || !stage) return;

  var list = [], idx = 0, seq = 0, pushed = false;

  // A viewer left open before a reload leaves its history entry behind — drop it.
  try { if (window.history.state && window.history.state.hfWork) window.history.back(); } catch (e) {}

  function stopVideo() {
    try { video.pause(); } catch (e) {}
    if (video.getAttribute('src')) { video.removeAttribute('src'); video.removeAttribute('poster'); video.load(); }
  }

  function show(i) {
    if (!list.length) return;
    idx = (i % list.length + list.length) % list.length;
    var a = list[idx];
    var isVideo = a.getAttribute('data-pf-type') === 'video';
    var w = Number(a.getAttribute('data-pf-w')) || 0, h = Number(a.getAttribute('data-pf-h')) || 0;
    var thumb = a.querySelector('img');
    var token = ++seq;

    img.classList.remove('is-in');
    video.classList.remove('is-in');
    stopVideo();

    if (isVideo) {
      img.hidden = true;
      img.removeAttribute('src');
      video.hidden = false;
      if (w && h) { video.width = w; video.height = h; }
      video.setAttribute('aria-label', thumb ? thumb.alt : '');
      video.poster = a.getAttribute('data-pf-poster') || '';
      video.src = a.href;
      video.classList.add('is-in'); // the poster is there at once
      if (spin) spin.hidden = true;
      var p = video.play();
      if (p && p.catch) p.catch(function () {});
    } else {
      video.hidden = true;
      img.hidden = false;
      if (spin) spin.hidden = false;
      if (w && h) { img.width = w; img.height = h; }
      img.alt = thumb ? thumb.alt : '';
      var done = function () { if (token !== seq) return; img.classList.add('is-in'); if (spin) spin.hidden = true; };
      img.onload = done;
      img.onerror = done;
      img.src = a.href;
      if (img.complete && img.naturalWidth) done();
    }

    if (countEl) countEl.textContent = (idx + 1) + ' / ' + list.length;
    if (titleEl) titleEl.textContent = a.getAttribute('data-pf-title') || '';
    if (tagEl) { var tag = a.getAttribute('data-pf-tag') || ''; tagEl.textContent = tag; tagEl.hidden = !tag; }

    // Warm up the neighbours so stepping feels instant (photos only).
    [idx + 1, idx - 1].forEach(function (n) {
      var b = list[(n % list.length + list.length) % list.length];
      if (b && b !== a && b.getAttribute('data-pf-type') !== 'video') { var im = new Image(); im.src = b.href; }
    });
  }

  function open(a) {
    list = visibleItems();
    var at = list.indexOf(a);
    if (at < 0) return;
    if (!box.open) {
      box.showModal();
      document.documentElement.classList.add('pfbox-on');
      try { window.history.pushState({ hfWork: 1 }, ''); pushed = true; } catch (e) { pushed = false; }
    }
    show(at);
  }

  function shut() {
    pushed = false;
    seq++;
    stopVideo();
    img.removeAttribute('src');
    if (box.open) box.close();
    document.documentElement.classList.remove('pfbox-on');
    var cur = list[idx];
    if (cur) { // leave the strip on the item that was being viewed
      var cell = cur.parentNode;
      track.scrollLeft = Math.max(0, cell.offsetLeft - (track.clientWidth - cell.offsetWidth) / 2);
      try { cur.focus({ preventScroll: true }); } catch (e) { cur.focus(); }
    }
  }
  // Closing goes through history so the phone's Back button closes the viewer instead of leaving the page.
  function close() { if (pushed) window.history.back(); else shut(); }

  window.addEventListener('popstate', function () { if (box.open) shut(); });
  box.addEventListener('cancel', function (e) { e.preventDefault(); close(); }); // Esc

  track.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('.pfolio__item') : null;
    if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) return;
    e.preventDefault();
    open(a);
  });

  box.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest) return;
    if (t.closest('[data-pf-close]')) { close(); return; }
    var step = t.closest('[data-pf-step]');
    if (step) { show(idx + Number(step.getAttribute('data-pf-step'))); return; }
    if (t === box || t === stage || t.classList.contains('pfbox__fig')) close(); // empty area around the picture
  });

  box.addEventListener('keydown', function (e) {
    if (e.target === video) return; // the player uses the arrow keys itself
    if (e.key === 'ArrowRight') { e.preventDefault(); show(idx + 1); }
    else if (e.key === 'ArrowLeft') { e.preventDefault(); show(idx - 1); }
  });

  // Swipe left / right. A swipe that starts on the player's control bar is left to the player.
  var sx = 0, sy = 0, swiping = false;
  stage.addEventListener('touchstart', function (e) {
    swiping = e.touches.length === 1;
    if (!swiping) return;
    sx = e.touches[0].clientX; sy = e.touches[0].clientY;
    if (e.target === video && sy > video.getBoundingClientRect().bottom - 64) swiping = false;
  }, { passive: true });
  stage.addEventListener('touchend', function (e) {
    if (!swiping) return;
    swiping = false;
    var t = e.changedTouches[0], dx = t.clientX - sx, dy = t.clientY - sy;
    if (Math.abs(dx) > 48 && Math.abs(dx) > Math.abs(dy) * 1.4) show(idx + (dx < 0 ? 1 : -1));
  }, { passive: true });
})();
