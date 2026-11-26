<?php
/**
 * HamersFix — helpers.
 *
 * Every getter returns the ACF value when ACF Pro is active and the field is
 * filled, otherwise the matching design default from hf_defaults(). This is
 * what lets the theme render identically to the mock with zero data entered,
 * while remaining 100% editable once content is added.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

/* ----------------------------------------------------------------
 * Low-level getters
 * ---------------------------------------------------------------- */

/** Options-page field with default fallback. */
function hf_opt($key, $default = '') {
  if (function_exists('get_field')) {
    $v = get_field($key, 'option');
    if ($v !== null && $v !== '' && $v !== false && $v !== []) return $v;
  }
  return $default;
}

/** Post field (current post by default) with default fallback. */
function hf_field($key, $default = '', $post_id = false) {
  if (function_exists('get_field')) {
    $v = get_field($key, $post_id);
    if ($v !== null && $v !== '' && $v !== false && $v !== []) return $v;
  }
  return $default;
}

/** Quick reach into the defaults tree: hf_d('contact','email'). */
function hf_d($group, $key = null) {
  $d = hf_defaults();
  if (!isset($d[$group])) return $key === null ? null : '';
  if ($key === null) return $d[$group];
  return isset($d[$group][$key]) ? $d[$group][$key] : '';
}

/* ----------------------------------------------------------------
 * Identity / contact
 * ---------------------------------------------------------------- */

function hf_site_title()   { return hf_opt('site_title', hf_d('identity', 'site_title')); }
function hf_site_tagline() { return hf_opt('site_tagline', hf_d('identity', 'site_tagline')); }
function hf_logo_mark()    { return hf_opt('logo_mark_text', hf_d('identity', 'logo_mark_text')); }
function hf_license_text() { return hf_opt('license_text', hf_d('identity', 'license_text')); }
function hf_serving_area() { return hf_opt('serving_area', hf_d('identity', 'serving_area')); }
function hf_email()        { return hf_opt('email', hf_d('contact', 'email')); }

/* ----------------------------------------------------------------
 * Offers — veteran/senior discount, diagnostic pricing, warranty
 * (editable in Theme Settings → Offers; fall back to design defaults)
 * ---------------------------------------------------------------- */

/** Short discount line for the topline. */
function hf_discount_text() { return hf_opt('discount_text', hf_d('offers', 'discount_text')); }

/** Longer discount line for the home hero. */
function hf_discount_text_long() { return hf_opt('discount_text_long', hf_d('offers', 'discount_text_long')); }

/** Our HamersFix repair warranty (e.g. "3-month parts & labor warranty"). */
function hf_warranty_text() { return hf_opt('warranty_text', hf_d('offers', 'warranty_text')); }

/** Base diagnostic price (e.g. "$89"). */
function hf_diag_price()       { return hf_opt('diag_price', hf_d('offers', 'diag_price')); }
/** Combo diagnostic price (e.g. "$139"). */
function hf_diag_combo_price() { return hf_opt('diag_combo_price', hf_d('offers', 'diag_combo_price')); }

/**
 * Combo diagnostic label for a given appliance slug, or '' if none.
 * Per the price sheet: Stackable Washer/Dryer (washer, dryer) and
 * Microwave/Oven (oven) carry the higher combo diagnostic fee.
 */
function hf_diag_combo_label($slug) {
  $map = [
    'washer' => 'Stackable Washer/Dryer combo',
    'dryer'  => 'Stackable Washer/Dryer combo',
    'oven'   => 'Microwave/Oven combo',
  ];
  return isset($map[$slug]) ? $map[$slug] : '';
}

/**
 * Diagnostic-pricing lines for a service hero, keyed by appliance slug.
 * Returns ['base' => 'Diagnostic $89 — waived when you repair', 'combo' => '...' | '']
 */
function hf_diagnostic_lines($slug = '') {
  $price = hf_diag_price();
  $note  = hf_opt('diag_note', hf_d('offers', 'diag_note')); // contains a %s for the price
  // str_replace, not sprintf: an admin typing "50%" (or two %s) in the note
  // would make sprintf throw on PHP 8 and take down every repair page.
  $base  = trim(str_replace('%s', (string) $price, (string) $note));
  $combo = '';
  $combo_label = hf_diag_combo_label($slug);
  if ($combo_label) {
    $combo = sprintf(
      /* translators: 1: combo name, 2: combo price */
      __('%1$s diagnostic %2$s.', 'hamersfix'),
      $combo_label,
      hf_diag_combo_price()
    );
  }
  return ['base' => $base, 'combo' => $combo];
}

function hf_phone_display() { return hf_opt('phone_display', hf_d('contact', 'phone_display')); }

/** tel: target — explicit option, then default, then derived from display. */
function hf_phone_link() {
  $l = hf_opt('phone_link', '');
  if ($l) return $l;
  $l = hf_d('contact', 'phone_link');
  if ($l) return $l;
  return hf_tel(hf_phone_display());
}

/** Turn a display phone into an E.164-ish tel string (+1XXXXXXXXXX). */
function hf_tel($display) {
  $digits = preg_replace('/\D+/', '', (string) $display);
  if (strlen($digits) === 10) $digits = '1' . $digits;
  return $digits !== '' ? '+' . $digits : '';
}

/**
 * "Book online" target: the external booking URL when one is configured,
 * otherwise the on-page "Request service" form (#request, rendered before the
 * footer on every page) — so no booking button is ever a dead '#' link.
 */
function hf_booking_url() {
  $u = hf_opt('booking_url', hf_d('contact', 'booking_url'));
  return ($u && $u !== '#') ? $u : '#request';
}

/** True when "Book online" points to an external booking service. */
function hf_booking_is_external() {
  $u = hf_booking_url();
  return $u !== '' && $u[0] !== '#';
}

/* ----------------------------------------------------------------
 * Google rating badge (Theme Settings → Google rating & Request form)
 * Hidden until BOTH real numbers are entered — never fabricated.
 * ---------------------------------------------------------------- */
function hf_google_rating() {
  $rating = (float) str_replace(',', '.', (string) hf_opt('google_rating', ''));
  $count  = (int) preg_replace('/\D+/', '', (string) hf_opt('google_review_count', ''));
  if ($rating < 1 || $rating > 5 || $count < 1) return null;
  return ['rating' => $rating, 'count' => $count, 'url' => (string) hf_opt('google_reviews_url', '')];
}

/** @return string Badge HTML ('' when not configured). */
function hf_google_badge($context = 'hero') {
  $g = hf_google_rating();
  if (!$g) return '';
  $value = number_format($g['rating'], 1);
  $pct   = max(0, min(100, $g['rating'] / 5 * 100));
  $label = sprintf(
    /* translators: 1: rating, 2: review count */
    _n('Rated %1$s out of 5 on Google from %2$s review', 'Rated %1$s out of 5 on Google from %2$s reviews', $g['count'], 'hamersfix'),
    $value,
    number_format_i18n($g['count'])
  );
  $tag   = $g['url'] ? 'a' : 'div';
  $attrs = $g['url'] ? ' href="' . esc_url($g['url']) . '" target="_blank" rel="noopener"' : '';
  $g_svg = '<svg class="gbadge__g" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.6-.4-3.9z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/></svg>';

  return '<' . $tag . ' class="gbadge gbadge--' . esc_attr($context) . '"' . $attrs . ' aria-label="' . esc_attr($label) . '">'
    . $g_svg
    . '<span class="gbadge__score">' . esc_html($value) . '</span>'
    . '<span class="gbadge__stars" aria-hidden="true"><span class="gbadge__stars-on" style="width:' . esc_attr($pct) . '%">★★★★★</span>★★★★★</span>'
    . '<span class="gbadge__count">' . esc_html(sprintf(_n('%s Google review', '%s Google reviews', $g['count'], 'hamersfix'), number_format_i18n($g['count']))) . '</span>'
    . '</' . $tag . '>';
}

/** Theme Settings copy for the Request form / block, with design defaults. */
function hf_request_copy($key) {
  return hf_opt('request_' . $key, hf_d('request', $key));
}

/* ----------------------------------------------------------------
 * Logo block (image, or HF mark + name fallback — matches the mock)
 * ---------------------------------------------------------------- */
function hf_logo_html($context = 'header') {
  $logo = hf_opt('logo', null);
  $url = '';
  if (is_array($logo) && !empty($logo['url'])) {
    $url = $logo['url'];
  } elseif (is_numeric($logo)) {
    $url = wp_get_attachment_image_url((int) $logo, 'full');
  } elseif (is_string($logo) && $logo) {
    $url = $logo;
  }
  if ($url) {
    return '<img src="' . esc_url($url) . '" alt="' . esc_attr(hf_site_title()) . '" style="height:40px;width:auto;display:block">';
  }
  // Text logo fallback (mock style).
  $mark = '<span class="mark">' . esc_html(hf_logo_mark()) . '</span>';
  if ($context === 'drawer') {
    return $mark . esc_html(hf_site_title());
  }
  return $mark . '<span>' . esc_html(hf_site_title()) . '<small>' . esc_html(hf_site_tagline()) . '</small></span>';
}

/* ----------------------------------------------------------------
 * Headings with limited inline HTML (<em> accent in the hero H1)
 * ---------------------------------------------------------------- */
function hf_kses_inline($html) {
  return wp_kses($html, [
    'em'     => [],
    'strong' => [],
    'b'      => [],
    'br'     => [],
    'span'   => ['class' => true],
  ]);
}

/* ----------------------------------------------------------------
 * Icons
 * ---------------------------------------------------------------- */

/**
 * Icon/illustration markup typed into an admin field → SVG shapes only.
 * Strips <script>, event handlers, <foreignObject>, links etc., so an editor
 * without unfiltered_html can't store XSS through an "icon" textarea.
 */
function hf_kses_svg($markup) {
  static $allowed = null;
  if ($allowed === null) {
    $attrs = array_fill_keys([
      'xmlns', 'class', 'id', 'width', 'height', 'viewbox', 'preserveaspectratio', 'role', 'aria-hidden', 'aria-label', 'focusable',
      'fill', 'fill-opacity', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray',
      'stroke-dashoffset', 'stroke-opacity', 'stroke-miterlimit', 'opacity', 'transform', 'd', 'x', 'y', 'x1', 'y1', 'x2', 'y2',
      'cx', 'cy', 'r', 'rx', 'ry', 'points', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform',
      'font-size', 'font-weight', 'font-family', 'text-anchor', 'dominant-baseline', 'letter-spacing',
    ], true);
    $allowed = array_fill_keys([
      'svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'title',
      'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask',
    ], $attrs);
  }
  $out = wp_kses((string) $markup, $allowed);
  // kses lowercases attribute names; SVG needs these camel-cased.
  return str_replace(
    [' viewbox=', ' preserveaspectratio=', ' gradientunits=', ' gradienttransform=', '<lineargradient', '</lineargradient>', '<radialgradient', '</radialgradient>', '<clippath', '</clippath>'],
    [' viewBox=', ' preserveAspectRatio=', ' gradientUnits=', ' gradientTransform=', '<linearGradient', '</linearGradient>', '<radialGradient', '</radialGradient>', '<clipPath', '</clipPath>'],
    $out
  );
}
/** Return inline SVG for a known appliance slug, or pass through custom SVG. */
function hf_icon($slug) {
  if (!$slug) return '';
  if (strpos((string) $slug, '<svg') !== false) return hf_kses_svg($slug); // custom markup field
  $icons = hf_defaults()['icons'];
  return isset($icons[$slug]) ? $icons[$slug] : '';
}

/* ----------------------------------------------------------------
 * ZIP coverage (single source of truth: service_zips repeater)
 * ---------------------------------------------------------------- */
function hf_get_service_zips() {
  if (function_exists('get_field')) {
    $acf = get_field('service_zips', 'option');
    if (is_array($acf) && !empty($acf)) {
      $rows = [];
      foreach ($acf as $r) {
        $rows[] = [
          'city' => isset($r['city']) ? $r['city'] : '',
          'zips' => isset($r['zips']) ? $r['zips'] : '',
        ];
      }
      return $rows;
    }
  }
  return hf_defaults()['service_zips'];
}

/** Flat, de-duplicated list of valid 5-digit ZIPs. */
function hf_get_flat_service_zips() {
  // Collect ZIPs as STRING VALUES (not array keys): PHP casts a numeric string
  // key like "30666" to int 30666, which JSON then emits as a number and breaks
  // the JS strict indexOf() match — so every ZIP would read as "not covered".
  $flat = [];
  $seen = [];
  foreach (hf_get_service_zips() as $row) {
    foreach (preg_split('/[,\s]+/', (string) $row['zips']) as $p) {
      $p = trim($p);
      if (preg_match('/^\d{5}$/', $p) && empty($seen[$p])) {
        $seen[$p] = true;
        $flat[] = $p;
      }
    }
  }
  return $flat;
}

function hf_count_cities() {
  $override = (int) hf_opt('stat_cities', 0); // Theme Settings → Service Area: "Stat: cities"
  if ($override > 0) return $override;
  $c = 0;
  foreach (hf_get_service_zips() as $row) {
    if (trim((string) $row['city']) !== '') $c++;
  }
  return $c;
}
function hf_count_zips() {
  $override = (int) hf_opt('stat_zips', 0); // Theme Settings → Service Area: "Stat: ZIPs"
  return $override > 0 ? $override : count(hf_get_flat_service_zips());
}

/** Computed ZIP-checker hint (uses city count when the field is empty). */
function hf_zip_hint() {
  $hint = hf_opt('zip_hint', hf_d('zip_copy', 'zip_hint'));
  if ($hint) return $hint;
  return sprintf(
    /* translators: %d = number of cities served */
    _n('We service %d city across the Gwinnett, Barrow & Athens area.', 'We service %d cities across the Gwinnett, Barrow & Athens area.', hf_count_cities(), 'hamersfix'),
    hf_count_cities()
  );
}

/* ----------------------------------------------------------------
 * Hours
 * ---------------------------------------------------------------- */
function hf_get_hours() {
  if (function_exists('get_field')) {
    $acf = get_field('hours', 'option');
    if (is_array($acf) && !empty($acf)) return $acf;
  }
  return hf_defaults()['hours'];
}

/**
 * Short hours string ("Open today · 7 AM – 9 PM"). This is the server-side
 * fallback: pages are page-cached for days, so assets/js/lead-form.js rewrites
 * every [data-hf-hours="today"] element in the visitor's browser with TODAY's
 * hours from the Hours rows (Sat/Sun differ from weekdays).
 */
function hf_hours_short() {
  return hf_opt('hours_short', hf_defaults()['hours_short']);
}

/** <span> carrying the hours text, marked for the client-side "today" update. */
function hf_hours_short_html() {
  return '<span data-hf-hours="today">' . esc_html(hf_hours_short()) . '</span>';
}

/**
 * Hours rows normalised for JS: [{days:[0-6], open:'7 AM', close:'9 PM'}]
 * (0 = Sunday). Day ranges like "Monday – Friday" expand to every day between.
 */
function hf_hours_for_js() {
  $out = [];
  foreach (hf_get_hours() as $row) {
    $days = hf_hours_parse_days(isset($row["label"]) ? $row["label"] : "");
    if (!$days) continue;
    $out[] = [
      "days"   => $days,
      "open"   => isset($row["open"]) ? (string) $row["open"] : "",
      "close"  => isset($row["close"]) ? (string) $row["close"] : "",
      "closed" => !empty($row["closed"]),
    ];
  }
  return $out;
}

/**
 * Day indexes (0 = Sunday) named by an hours label: "Monday – Friday",
 * "Mon–Fri", "Saturday & Sunday", "Sat – Sun" (wraps), "Daily".
 * @return int[] empty when the label names no day.
 */
function hf_hours_parse_days($label) {
  $order = ["sunday", "monday", "tuesday", "wednesday", "thursday", "friday", "saturday"];
  $label = strtolower((string) $label);
  if (preg_match("/daily|every ?day|7 days/", $label)) return range(0, 6);
  // Day names (full or 3-letter) in the order they appear.
  $found = [];
  foreach ($order as $i => $name) {
    if (preg_match("/\b" . substr($name, 0, 3) . "[a-z]*\b/", $label, $m, PREG_OFFSET_CAPTURE)) $found[$m[0][1]] = $i;
  }
  if (!$found) return [];
  ksort($found);
  $found = array_values($found);
  if (count($found) >= 2 && preg_match("/[–—-]|\bto\b|through/u", $label)) {
    $days = [];
    $last = end($found);
    for ($d = $found[0], $n = 0; $n < 7; $d = ($d + 1) % 7, $n++) {
      $days[] = $d;
      if ($d === $last) break;
    }
    return $days;
  }
  return $found; // a list such as "Saturday, Sunday"
}

/* ----------------------------------------------------------------
 * Services (prefer the `service` CPT, fall back to design defaults)
 * ---------------------------------------------------------------- */
function hf_get_services() {
  if (post_type_exists('service')) {
    $posts = get_posts([
      'post_type'      => 'service',
      'posts_per_page' => -1,
      'orderby'        => ['menu_order' => 'ASC', 'date' => 'ASC'],
      'order'          => 'ASC',
      'no_found_rows'  => true,
    ]);
    if (!empty($posts)) {
      // Per-field fallback to the design defaults (matched by title), so a
      // service post with empty ACF fields still shows the full design content
      // instead of blank cards / a placeholder icon.
      $by_title = [];
      foreach (hf_defaults()['services'] as $def) {
        if (!empty($def['title'])) $by_title[$def['title']] = $def;
      }

      $out = [];
      foreach ($posts as $p) {
        $title = get_the_title($p);
        $def   = isset($by_title[$title]) ? $by_title[$title] : [];

        $icon = hf_field('icon', '', $p->ID);
        if (!$icon) $icon = !empty($def['icon']) ? $def['icon'] : 'fridge';

        $short = hf_field('short_desc', '', $p->ID);
        if (!$short) $short = isset($def['short_desc']) ? $def['short_desc'] : '';

        $long = hf_field('long_desc', '', $p->ID);
        if (!$long) {
          $ex   = wp_strip_all_tags(get_the_excerpt($p));
          $long = $ex !== '' ? $ex : (isset($def['long_desc']) ? $def['long_desc'] : '');
        }

        $price = hf_field('price_note', '', $p->ID);
        if (!$price) $price = isset($def['price_note']) ? $def['price_note'] : '';

        $jobs = hf_field('job_count', '', $p->ID);
        if (!$jobs) $jobs = isset($def['job_count']) ? $def['job_count'] : '';

        $out[] = [
          'title'      => $title,
          'icon'       => $icon,
          'short_desc' => $short,
          'long_desc'  => $long,
          'price_note' => $price,
          'job_count'  => $jobs,
          'url'        => get_permalink($p),
        ];
      }
      return $out;
    }
  }
  return hf_defaults()['services'];
}

/* ----------------------------------------------------------------
 * Homepage content accessors (front page post id, fields, repeaters)
 * ---------------------------------------------------------------- */
function hf_home_id() {
  $pid = (int) get_option('page_on_front');
  return $pid > 0 ? $pid : false;
}

/** Scalar homepage field with default. */
function hf_home($key, $default = '') {
  return hf_field($key, $default, hf_home_id());
}

/** Homepage repeater rows or a supplied default array. */
function hf_home_rows($key, array $default_rows) {
  $pid = hf_home_id();
  if ($pid && function_exists('get_field')) {
    $acf = get_field($key, $pid);
    if (is_array($acf) && !empty($acf)) return $acf;
  }
  return $default_rows;
}

/** Options repeater rows or a supplied default array. */
function hf_opt_rows($key, array $default_rows) {
  if (function_exists('get_field')) {
    $acf = get_field($key, 'option');
    if (is_array($acf) && !empty($acf)) return $acf;
  }
  return $default_rows;
}

/** Trust badges (Options). */
function hf_trust() {
  return hf_opt_rows('trust_badges', hf_defaults()['trust']);
}

/** Brand wall names as a flat array (home repeater 'brand_wall' or defaults). */
function hf_brands() {
  $pid = hf_home_id();
  if ($pid && function_exists('get_field')) {
    $acf = get_field('brand_wall', $pid);
    if (is_array($acf) && !empty($acf)) {
      return array_values(array_filter(array_map(function ($r) {
        return is_array($r) ? (isset($r['name']) ? $r['name'] : '') : $r;
      }, $acf)));
    }
  }
  return hf_defaults()['brands'];
}

/** Aggregate review block (home fields, merged over defaults). */
function hf_reviews_agg() {
  $agg = hf_defaults()['reviews_agg'];
  $pid = hf_home_id();
  if ($pid && function_exists('get_field')) {
    $score = get_field('review_score', $pid);
    if ($score) $agg['score'] = $score;
    $title = get_field('review_title', $pid);
    if ($title) $agg['title'] = $title;
    $src = get_field('review_sources', $pid);
    if (is_array($src) && !empty($src)) {
      $agg['sources'] = array_map(function ($r) {
        return ['name' => isset($r['name']) ? $r['name'] : '', 'value' => isset($r['value']) ? $r['value'] : ''];
      }, $src);
    }
  }
  return $agg;
}

/* ----------------------------------------------------------------
 * Misc
 * ---------------------------------------------------------------- */
/** Copyright string with {year} replaced by the current site-time year. */
function hf_copyright() {
  $txt = hf_opt('copyright', hf_defaults()['footer']['copyright']);
  return str_replace('{year}', date_i18n('Y'), $txt);
}

/** Permalink of a page by slug/path, with a safe fallback. */
function hf_page_url($slug, $fallback = '#') {
  $page = get_page_by_path($slug);
  if ($page) return get_permalink($page);
  return $fallback;
}

/* ----------------------------------------------------------------
 * Generic current-page accessors (used by page templates)
 * ---------------------------------------------------------------- */
/** Current page field with default. */
function hf_pg($key, $default = '') {
  return hf_field($key, $default, get_the_ID());
}

/** Coerce a value (array, ACF rows, or comma/newline string) to a flat string list. */
function hf_to_list($v) {
  if (is_string($v)) $v = preg_split('/[\r\n]+/', $v);
  $out = [];
  foreach ((array) $v as $x) {
    $s = is_array($x) ? (isset($x['text']) ? $x['text'] : (isset($x['name']) ? $x['name'] : '')) : $x;
    $s = trim((string) $s);
    if ($s !== '') $out[] = $s;
  }
  return $out;
}

/** Current page repeater rows or a supplied default array. */
function hf_pg_rows($key, array $default_rows) {
  $pid = get_the_ID();
  if ($pid && function_exists('get_field')) {
    $acf = get_field($key, $pid);
    if (is_array($acf) && !empty($acf)) return $acf;
  }
  return $default_rows;
}
