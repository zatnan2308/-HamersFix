<?php
/**
 * HamersFix — Leads admin: Behavior and Funnel tabs (site-activity events).
 *
 * Both read {prefix}hf_lead_events, which holds every site-behaviour event
 * (see hf_event_types()). Contract with assets/js/track.js relied on here:
 *   - page_view        one row per page load · location = page type ('404' for not-found) · label = title
 *   - page_engagement  label = 'pv:<page-view id>', value = CUMULATIVE engaged seconds; several rows per
 *                      page view → time per page view = MAX(value) per label
 *   - scroll_depth     value 25/50/75/100, at most one row per mark per page view (100 implies 75)
 *   - section_view     location = section id; 'request' = pre-footer form block, 'request-now' = hero form,
 *                      'contact-form' = Contact page form (these three = "saw a request form")
 *   - form_start / service_select / form_error / form_abandon / lead_submit  location = hero|footer|contact
 *   - form_error       label = comma list of field names, optionally prefixed 'server:'
 *   - zip_check        location = covered|not_covered|invalid · label = what was typed
 *   - form_zip         location = in_area|out_of_area · label = ZIP
 *   - visitor_id / session_id are empty only on phone-click rows recorded before v3.
 *
 * Performance: every query filters on type (+ created_at range) first so it can
 * use KEY type_created; per-session facts come from ONE GROUP BY session_id
 * derived table per report, never from per-row subqueries. Page URLs are
 * grouped without query string / fragment by a hard-coded SQL expression.
 *
 * Times are stored in UTC; weekday / hour buckets are converted to the site
 * timezone in PHP from UTC hour buckets (exact for whole-hour offsets).
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

/* ================================================================
 * SQL helpers (events)
 * ================================================================ */

/** Hard-coded SQL: page URL without query string / fragment. */
function hf_la_ev_purl_sql() {
  return "SUBSTRING_INDEX(SUBSTRING_INDEX(page_url, '#', 1), '?', 1)";
}

/** Columns of the events table that may appear in SELECT / GROUP BY. */
function hf_la_ev_columns() {
  return ['location', 'label', 'page_url', 'page_title', 'page_type', 'channel', 'device', 'os', 'browser', 'utm_source', 'utm_campaign', 'click_id_type'];
}

/** Keep only known event types (callers pass hard-coded lists). */
function hf_la_ev_types(array $types) {
  $known = hf_event_types();
  $out   = [];
  foreach ($types as $t) {
    if (isset($known[$t])) $out[] = $t;
  }
  return array_values(array_unique($out));
}

/**
 * Events of the given types in a range: [conditions, params].
 * Type comes first so MySQL can use KEY type_created (type, created_at).
 */
function hf_la_ev_where(array $range, array $types, $prev = false) {
  list($w, $p) = hf_la_range_sql($range, $prev);
  $types = hf_la_ev_types($types);
  if (!$types) $types = ['page_view'];
  array_unshift($w, count($types) === 1 ? 'type = %s' : 'type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ')');
  return [$w, array_merge($types, $p)];
}

/** Append hard-coded [sql fragment, params] pairs to $w / $p. */
function hf_la_ev_add_where(array &$w, array &$p, array $frags) {
  foreach ($frags as $f) {
    $w[] = $f[0];
    foreach ((array) $f[1] as $v) $p[] = $v;
  }
}

/** COUNT(*) of events of the given types in a range. */
function hf_la_ev_count(array $types, array $range, array $where = []) {
  global $wpdb;
  hf_la_ready();
  list($w, $p) = hf_la_ev_where($range, $types);
  hf_la_ev_add_where($w, $p, $where);
  return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . hf_events_table() . ' WHERE ' . implode(' AND ', $w), $p));
}

/**
 * Grouped event counts.
 *
 * @param array $types event types (hard-coded by the caller)
 * @param array $cols  group columns — must be in hf_la_ev_columns()
 * @param array $o     limit, where (hard-coded fragments), nonempty (every col <> ''),
 *                     max (cols → MAX(col) AS col), last (MAX(created_at) AS last_at),
 *                     sessions (COUNT DISTINCT session_id AS s), visitors (… visitor_id AS vis)
 * @return array rows (ARRAY_A) with the group columns + n
 */
function hf_la_ev_group(array $types, array $cols, array $range, array $o = []) {
  global $wpdb;
  hf_la_ready();
  $wl = hf_la_ev_columns();
  if (!$cols || !hf_la_ev_types($types)) return [];
  foreach ($cols as $c) {
    if (!in_array($c, $wl, true)) return [];
  }
  $o = array_merge(['limit' => 25, 'where' => [], 'nonempty' => false, 'max' => [], 'last' => false, 'sessions' => false, 'visitors' => false], $o);

  list($w, $p) = hf_la_ev_where($range, $types);
  if ($o['nonempty']) {
    foreach ($cols as $c) { $w[] = "{$c} <> %s"; $p[] = ''; }
  }
  hf_la_ev_add_where($w, $p, (array) $o['where']);

  $select = $cols;
  foreach ((array) $o['max'] as $m) {
    if (in_array($m, $wl, true) && !in_array($m, $cols, true)) $select[] = "MAX({$m}) AS {$m}";
  }
  if ($o['last'])     $select[] = 'MAX(created_at) AS last_at';
  if ($o['sessions']) $select[] = "COUNT(DISTINCT NULLIF(session_id, '')) AS s";
  if ($o['visitors']) $select[] = "COUNT(DISTINCT NULLIF(visitor_id, '')) AS vis";
  $select[] = 'COUNT(*) AS n';
  $group = implode(', ', $cols);
  $sql   = 'SELECT ' . implode(', ', $select) . ' FROM ' . hf_events_table() . ' WHERE ' . implode(' AND ', $w)
         . " GROUP BY {$group} ORDER BY n DESC, {$group} LIMIT %d";
  $p[]   = max(1, (int) $o['limit']);
  $rows  = $wpdb->get_results($wpdb->prepare($sql, $p), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/** Page views, sessions and unique visitors in a range (null for the previous period of All time). */
function hf_la_ev_traffic(array $range, $prev = false) {
  global $wpdb;
  hf_la_ready();
  if ($prev && $range['prev_start_utc'] === null) return null;
  list($w, $p) = hf_la_ev_where($range, ['page_view'], $prev);
  $row = $wpdb->get_row($wpdb->prepare(
    "SELECT COUNT(*) AS pv, COUNT(DISTINCT NULLIF(session_id, '')) AS sessions, COUNT(DISTINCT NULLIF(visitor_id, '')) AS visitors FROM "
      . hf_events_table() . ' WHERE ' . implode(' AND ', $w),
    $p
  ), ARRAY_A);
  return [
    'pv'       => isset($row['pv']) ? (int) $row['pv'] : 0,
    'sessions' => isset($row['sessions']) ? (int) $row['sessions'] : 0,
    'visitors' => isset($row['visitors']) ? (int) $row['visitors'] : 0,
  ];
}

/** Sessions with at least one scroll_depth ≥ 75 %. */
function hf_la_ev_scroll_sessions(array $range) {
  global $wpdb;
  hf_la_ready();
  list($w, $p) = hf_la_ev_where($range, ['scroll_depth']);
  $w[] = 'value >= %d';
  $p[] = 75;
  $w[] = "session_id <> ''";
  return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT session_id) FROM ' . hf_events_table() . ' WHERE ' . implode(' AND ', $w), $p));
}

/**
 * Engaged seconds per page (URL without query): MAX(value) per page view
 * (label 'pv:…', cumulative values), capped at 1 h, summed per page.
 * @return array purl => seconds
 */
function hf_la_ev_engagement_by_page(array $range) {
  global $wpdb;
  hf_la_ready();
  $u = hf_la_ev_purl_sql();
  list($w, $p) = hf_la_ev_where($range, ['page_engagement']);
  $w[] = "label <> ''";
  $w[] = 'value IS NOT NULL';
  $sql = "SELECT x.purl, SUM(x.v) AS secs FROM (
      SELECT MAX({$u}) AS purl, LEAST(GREATEST(MAX(value), 0), 3600) AS v
      FROM " . hf_events_table() . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY label
    ) x GROUP BY x.purl LIMIT %d';
  $p[]  = 20000;
  $out  = [];
  foreach ((array) $wpdb->get_results($wpdb->prepare($sql, $p), ARRAY_A) as $r) {
    $out[(string) $r['purl']] = (int) $r['secs'];
  }
  return $out;
}

/** Per-page metrics in one scan (views, visitors, 75 % scrolls, calls, form starts, lead submits). */
function hf_la_ev_top_pages(array $range, $limit = 500) {
  global $wpdb;
  hf_la_ready();
  $u = hf_la_ev_purl_sql();
  list($w, $p) = hf_la_ev_where($range, ['page_view', 'scroll_depth', 'call_click', 'form_start', 'lead_submit']);
  $w[] = "page_url <> ''";
  $sql = "SELECT {$u} AS purl, MAX(page_title) AS title,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS views,
      COUNT(DISTINCT CASE WHEN type = %s AND visitor_id <> '' THEN visitor_id END) AS visitors,
      SUM(CASE WHEN type = %s AND value = %d THEN 1 ELSE 0 END) AS s75,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS calls,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS starts,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS leads
    FROM " . hf_events_table() . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY purl ORDER BY views DESC, purl LIMIT %d';
  $params = array_merge(['page_view', 'page_view', 'scroll_depth', 75, 'call_click', 'form_start', 'lead_submit'], $p, [max(1, (int) $limit)]);
  $rows   = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/**
 * Per-session derived table shared by the session reports: first page view
 * (time + URL) and whether the session converted (lead_submit or call_click).
 * @return array [sql, params]
 */
function hf_la_ev_session_sub(array $range) {
  $u = hf_la_ev_purl_sql();
  list($w, $p) = hf_la_ev_where($range, ['page_view', 'lead_submit', 'call_click']);
  $w[] = "session_id <> ''";
  $sql = "SELECT MIN(CASE WHEN type = %s THEN created_at END) AS first_at,
      MIN(CASE WHEN type = %s THEN CONCAT(created_at, {$u}) END) AS first_pv,
      MAX(CASE WHEN type IN (%s, %s) THEN 1 ELSE 0 END) AS conv
    FROM " . hf_events_table() . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY session_id';
  return [$sql, array_merge(['page_view', 'page_view', 'lead_submit', 'call_click'], $p)];
}

/** Entry pages: sessions per first page + converted sessions. */
function hf_la_ev_entry_pages(array $range, $limit = 25) {
  global $wpdb;
  hf_la_ready();
  list($sub, $p) = hf_la_ev_session_sub($range);
  // first_pv = 'YYYY-MM-DD HH:MM:SS' (19 chars) + URL → URL starts at character 20.
  $sql  = "SELECT SUBSTRING(s.first_pv, 20) AS entry, COUNT(*) AS sessions, SUM(s.conv) AS conv
    FROM ({$sub}) s WHERE s.first_pv IS NOT NULL GROUP BY entry ORDER BY sessions DESC, entry LIMIT %d";
  $p[]  = max(1, (int) $limit);
  $rows = $wpdb->get_results($wpdb->prepare($sql, $p), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/**
 * Sessions (+ converted) by weekday and hour in site time, from UTC hour buckets.
 * @return array [weekday 1–7 => [n, c], hour 0–23 => [n, c]]
 */
function hf_la_ev_week_hour(array $range) {
  global $wpdb;
  hf_la_ready();
  list($sub, $p) = hf_la_ev_session_sub($range);
  $sql  = "SELECT LEFT(s.first_at, 13) AS h, COUNT(*) AS n, SUM(s.conv) AS c
    FROM ({$sub}) s WHERE s.first_at IS NOT NULL GROUP BY h LIMIT %d";
  $p[]  = 200000;
  $rows = $wpdb->get_results($wpdb->prepare($sql, $p), ARRAY_A);

  $wd  = array_fill(1, 7, ['n' => 0, 'c' => 0]);
  $hr  = array_fill(0, 24, ['n' => 0, 'c' => 0]);
  $utc = new DateTimeZone('UTC');
  $tz  = wp_timezone();
  foreach ((array) $rows as $r) {
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $r['h'] . ':00:00', $utc);
    if (!$d) continue;
    $d->setTimezone($tz);
    $wday = (int) $d->format('N');
    $hour = (int) $d->format('G');
    $wd[$wday]['n'] += (int) $r['n'];
    $wd[$wday]['c'] += (int) $r['c'];
    $hr[$hour]['n'] += (int) $r['n'];
    $hr[$hour]['c'] += (int) $r['c'];
  }
  return [$wd, $hr];
}

/**
 * One row per (channel, device) with per-session funnel facts:
 * n sessions, saw (request block / hero form seen, or a form started / sent),
 * st (form started or sent), sub (lead_submit), ty (thank-you page reached after a
 * request — lead_thanks), cal (call_click), conv (sub or cal).
 * Channel = channel of the session's first page view.
 */
function hf_la_ev_session_matrix(array $range) {
  global $wpdb;
  hf_la_ready();
  list($w, $p) = hf_la_ev_where($range, ['page_view', 'section_view', 'form_start', 'lead_submit', 'lead_thanks', 'call_click']);
  $w[] = "session_id <> ''";
  // Only the form sections matter — skip the (many) other section_view rows early.
  $w[] = '(type <> %s OR location IN (%s, %s, %s))';
  array_push($p, 'section_view', 'request', 'request-now', 'contact-form');

  $inner = "SELECT MAX(CASE WHEN type = %s THEN 1 ELSE 0 END) AS pv,
      SUBSTRING(MIN(CASE WHEN type = %s THEN CONCAT(created_at, channel) END), 20) AS ch,
      MAX(device) AS dev,
      MAX(CASE WHEN type IN (%s, %s, %s) THEN 1 ELSE 0 END) AS saw,
      MAX(CASE WHEN type IN (%s, %s) THEN 1 ELSE 0 END) AS st,
      MAX(CASE WHEN type = %s THEN 1 ELSE 0 END) AS sub,
      MAX(CASE WHEN type = %s THEN 1 ELSE 0 END) AS ty,
      MAX(CASE WHEN type = %s THEN 1 ELSE 0 END) AS cal
    FROM " . hf_events_table() . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY session_id';
  $sel = ['page_view', 'page_view', 'section_view', 'form_start', 'lead_submit', 'form_start', 'lead_submit', 'lead_submit', 'lead_thanks', 'call_click'];

  $sql = "SELECT s.ch, s.dev, COUNT(*) AS n, SUM(s.saw) AS saw, SUM(s.st) AS st, SUM(s.sub) AS sub, SUM(s.ty) AS ty, SUM(s.cal) AS cal,
      SUM(CASE WHEN s.sub = 1 OR s.cal = 1 THEN 1 ELSE 0 END) AS conv
    FROM ({$inner}) s WHERE s.pv = 1 GROUP BY s.ch, s.dev";
  $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($sel, $p)), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/** Form events per form location (hero / footer / contact). */
function hf_la_ev_forms(array $range) {
  global $wpdb;
  hf_la_ready();
  list($w, $p) = hf_la_ev_where($range, ['form_start', 'lead_submit', 'form_abandon', 'form_error']);
  $sql = 'SELECT location,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS starts,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS submits,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS abandons,
      SUM(CASE WHEN type = %s THEN COALESCE(value, 0) ELSE 0 END) AS filled,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS errors
    FROM ' . hf_events_table() . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY location ORDER BY starts DESC, location LIMIT %d';
  $params = array_merge(['form_start', 'lead_submit', 'form_abandon', 'form_abandon', 'form_error'], $p, [20]);
  $rows   = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/** Appliance interest: chosen in the dropdown, preselected at form start, submitted. */
function hf_la_ev_appliances(array $range) {
  global $wpdb;
  hf_la_ready();
  list($w, $p) = hf_la_ev_where($range, ['service_select', 'form_start', 'lead_submit']);
  $w[] = "label <> ''";
  $sql = "SELECT label,
      COUNT(DISTINCT CASE WHEN type IN (%s, %s) AND session_id <> '' THEN session_id END) AS considered,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS chosen,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS preset,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS submitted
    FROM " . hf_events_table() . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY label ORDER BY considered DESC, submitted DESC, label LIMIT %d';
  $params = array_merge(['service_select', 'form_start', 'service_select', 'form_start', 'lead_submit'], $p, [30]);
  $rows   = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/** ZIPs people asked about that are not served (ZIP checker "not covered" + typed in the form "out of area"). */
function hf_la_ev_expansion_zips(array $range, $limit = 25) {
  global $wpdb;
  hf_la_ready();
  list($w, $p) = hf_la_ev_where($range, ['zip_check', 'form_zip']);
  $w[] = 'location IN (%s, %s)';
  array_push($p, 'not_covered', 'out_of_area');
  $w[] = "label <> ''";
  $sql = "SELECT label,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS checks,
      SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS typed,
      COUNT(DISTINCT NULLIF(visitor_id, '')) AS vis,
      MAX(created_at) AS last_at
    FROM " . hf_events_table() . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY label ORDER BY vis DESC, label LIMIT %d';
  $params = array_merge(['zip_check', 'form_zip'], $p, [max(1, (int) $limit)]);
  $rows   = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/* ================================================================
 * Labels and formatting
 * ================================================================ */

/** 72 → "1m 12s", 3725 → "1h 2m" (plain text). */
function hf_la_duration($sec) {
  $sec = max(0, (int) round((float) $sec));
  if ($sec < 60) return sprintf(__('%ds', 'hamersfix'), $sec);
  if ($sec < 3600) {
    $s = $sec % 60;
    return $s ? sprintf(__('%1$dm %2$ds', 'hamersfix'), floor($sec / 60), $s) : sprintf(__('%dm', 'hamersfix'), floor($sec / 60));
  }
  return sprintf(__('%1$dh %2$dm', 'hamersfix'), floor($sec / 3600), floor(($sec % 3600) / 60));
}

/** Where on the page a click happened (location of nav / cta / copy / email events). */
function hf_la_area_label($slug) {
  $map = [
    'header'        => __('Header', 'hamersfix'),
    'topline'       => __('Top info bar', 'hamersfix'),
    'mega'          => __('Mega menu', 'hamersfix'),
    'drawer'        => __('Mobile menu', 'hamersfix'),
    'mobile-bar'    => __('Mobile bottom bar', 'hamersfix'),
    'mb-sticky'     => __('Mobile sticky bar', 'hamersfix'),
    'footer'        => __('Footer', 'hamersfix'),
    'breadcrumb'    => __('Breadcrumbs', 'hamersfix'),
    'hero'          => __('Hero', 'hamersfix'),
    'hero-form'     => __('Hero form', 'hamersfix'),
    'request-block' => __('Request block', 'hamersfix'),
    'request-band'  => __('Request band', 'hamersfix'),
    'request'       => __('Request form (pre-footer)', 'hamersfix'),
    'request-now'   => __('Hero request form', 'hamersfix'),
    'contact-form'  => __('Contact page form', 'hamersfix'),
    'work'          => __('Work gallery', 'hamersfix'),
    'faq'           => __('FAQ', 'hamersfix'),
    'faq-h'         => __('FAQ', 'hamersfix'),
    'zip-checker'   => __('ZIP checker', 'hamersfix'),
    'scroll-top'    => __('Back-to-top button', 'hamersfix'),
    'content'       => __('Page content', 'hamersfix'),
    'form-success'  => __('Form success message', 'hamersfix'),
    'hero-h'        => __('Hero', 'hamersfix'),
    'svc-h'         => __('Services section', 'hamersfix'),
    'how-h'         => __('How it works', 'hamersfix'),
    'rev-h'         => __('Reviews', 'hamersfix'),
    'reviews'       => __('Reviews', 'hamersfix'),
    'brands-h'      => __('Brands', 'hamersfix'),
    'areas-h'       => __('Service areas', 'hamersfix'),
    'why-h'         => __('Why us', 'hamersfix'),
    'trust-h'       => __('Trust badges', 'hamersfix'),
    'com-h'         => __('Commercial', 'hamersfix'),
    'prob-h'        => __('Common problems', 'hamersfix'),
    'price-h'       => __('Prices', 'hamersfix'),
  ];
  $slug = (string) $slug;
  if (isset($map[$slug])) return $map[$slug];
  if (substr($slug, -5) === '-hero') return hf_la_call_location_label($slug); // svc-hero, dc-hero …
  if ($slug === '') return __('(not set)', 'hamersfix');
  return ucwords(str_replace(['-', '_'], ' ', preg_replace('/-h$/', '', $slug)));
}

function hf_la_page_type_label($t) {
  $map = [
    'home'          => __('Home page', 'hamersfix'),
    'service'       => __('Service page', 'hamersfix'),
    'deep-cleaning' => __('Deep cleaning', 'hamersfix'),
    'air-vent'      => __('Air vent cleaning', 'hamersfix'),
    'commercial'    => __('Commercial', 'hamersfix'),
    'about'         => __('About', 'hamersfix'),
    'brands'        => __('Brands', 'hamersfix'),
    'contact'       => __('Contact', 'hamersfix'),
    'service-areas' => __('Service areas', 'hamersfix'),
    'services'      => __('Services', 'hamersfix'),
    'reviews'       => __('Reviews', 'hamersfix'),
    'thank-you'     => __('Thank-you page', 'hamersfix'),
    '404'           => __('Not found (404)', 'hamersfix'),
    'page'          => __('Page', 'hamersfix'),
    'other'         => __('Other', 'hamersfix'),
  ];
  $t = (string) $t;
  return isset($map[$t]) ? $map[$t] : ($t !== '' ? ucwords(str_replace(['-', '_'], ' ', $t)) : __('(not set)', 'hamersfix'));
}

/** menu_open label (+ location) → readable menu name. */
function hf_la_menu_label($label, $loc = '') {
  $map = [
    'services'    => __('Services (mega menu)', 'hamersfix'),
    'maintenance' => __('Maintenance (mega menu)', 'hamersfix'),
    'about'       => __('About (menu)', 'hamersfix'),
    'drawer'      => __('Mobile menu (burger button)', 'hamersfix'),
  ];
  $label = (string) $label;
  if (isset($map[$label])) return $map[$label];
  if ($label === '') return __('(not set)', 'hamersfix');
  return $loc === 'drawer' ? sprintf(__('Mobile menu: %s', 'hamersfix'), $label) : $label;
}

/** Form field name → label. */
function hf_la_field_label($f) {
  $map = [
    'name'    => __('Name', 'hamersfix'),
    'phone'   => __('Phone', 'hamersfix'),
    'address' => __('Address / ZIP', 'hamersfix'),
    'service' => __('Appliance', 'hamersfix'),
    'message' => __('Issue description', 'hamersfix'),
  ];
  $f = (string) $f;
  return isset($map[$f]) ? $map[$f] : ($f !== '' ? ucwords(str_replace(['-', '_'], ' ', $f)) : __('(none)', 'hamersfix'));
}

/** zip_check / form_zip location → result label. */
function hf_la_zip_result_label($loc) {
  $map = [
    'covered'     => __('Covered — we serve it', 'hamersfix'),
    'not_covered' => __('Not covered', 'hamersfix'),
    'invalid'     => __('Not a valid ZIP', 'hamersfix'),
    'in_area'     => __('In service area', 'hamersfix'),
    'out_of_area' => __('Outside service area', 'hamersfix'),
  ];
  $loc = (string) $loc;
  return isset($map[$loc]) ? $map[$loc] : ($loc !== '' ? ucwords(str_replace(['-', '_'], ' ', $loc)) : __('(not set)', 'hamersfix'));
}

/** copy label → what was copied. */
function hf_la_copy_label($kind) {
  $map = [
    'phone' => __('Phone number', 'hamersfix'),
    'email' => __('Email address', 'hamersfix'),
    'text'  => __('Other text', 'hamersfix'),
  ];
  $kind = (string) $kind;
  return isset($map[$kind]) ? $map[$kind] : ($kind !== '' ? $kind : __('(not set)', 'hamersfix'));
}

/** Share cell for a .hf-table__share column (escaped HTML). */
function hf_la_share_html($n, $max, $total, $mod = '') {
  return hf_la_bar($n, $max, $mod) . '<span>' . esc_html(hf_la_pct($n, $total)) . '</span>';
}

/** Rate (plain text) with "—" for nothing to divide by; numbers in a muted bracket (escaped HTML). */
function hf_la_rate_html($part, $whole, $show_part = true) {
  $out = '<strong>' . esc_html(hf_la_rate($part, $whole)) . '</strong>';
  if ($show_part) $out .= ' <span class="hf-muted">(' . esc_html(hf_la_num($part)) . ')</span>';
  return $out;
}

/**
 * Generic metrics table.
 * @param array $heads list of [text, td => ''|num|share, abbr, href (sort link), on (sorted)]
 * @param array $rows  list of [cells => list of escaped HTML, class => '']
 * @param array $o     empty (message), foot (list of escaped HTML cells), class, id
 */
function hf_la_mtable(array $heads, array $rows, array $o = []) {
  $o = array_merge(['empty' => '', 'foot' => [], 'class' => '', 'id' => ''], $o);
  if (!$rows) {
    hf_la_empty($o['empty']);
    return;
  }
  $tds = [];
  printf(
    '<div class="hf-table-wrap"%1$s><table class="hf-table%2$s"><thead><tr>',
    $o['id'] !== '' ? ' id="' . esc_attr($o['id']) . '"' : '',
    $o['class'] !== '' ? ' ' . esc_attr($o['class']) : ''
  );
  foreach (array_values($heads) as $i => $h) {
    $h     = array_merge(['text' => '', 'td' => '', 'abbr' => '', 'href' => '', 'on' => false], $h);
    $tds[] = $h['td'] === 'num' ? 'num' : ($h['td'] === 'share' ? 'hf-table__share' : ($i === 0 ? 'hf-table__label' : ''));
    $txt   = $h['abbr'] !== ''
      ? sprintf('<abbr title="%1$s">%2$s</abbr>', esc_attr($h['abbr']), esc_html($h['text']))
      : esc_html($h['text']);
    if ($h['href'] !== '') {
      $txt = sprintf('<a class="hf-sort%1$s" href="%2$s">%3$s%4$s</a>', $h['on'] ? ' is-on' : '', esc_url($h['href']), $txt, $h['on'] ? ' <span aria-hidden="true">▾</span>' : '');
    }
    $cls = $h['td'] === 'num' ? 'num' : ($h['td'] === 'share' ? 'hf-table__sharehead' : '');
    printf('<th scope="col"%1$s%2$s>%3$s</th>', $cls !== '' ? ' class="' . $cls . '"' : '', $h['on'] ? ' aria-sort="descending"' : '', $txt);
  }
  echo '</tr></thead><tbody>';
  foreach ($rows as $r) {
    printf('<tr%s>', !empty($r['class']) ? ' class="' . esc_attr($r['class']) . '"' : '');
    foreach (array_values((array) $r['cells']) as $i => $c) {
      $cls = isset($tds[$i]) ? $tds[$i] : '';
      printf('<td%1$s>%2$s</td>', $cls !== '' ? ' class="' . $cls . '"' : '', $c);
    }
    echo '</tr>';
  }
  echo '</tbody>';
  if ($o['foot']) {
    echo '<tfoot><tr>';
    foreach (array_values($o['foot']) as $i => $c) {
      $cls = isset($tds[$i]) ? $tds[$i] : '';
      printf('<td%1$s>%2$s</td>', $cls !== '' ? ' class="' . $cls . '"' : '', $c);
    }
    echo '</tr></tfoot>';
  }
  echo '</table></div>';
}

/** Whole-tab empty state for the activity tabs. */
function hf_la_empty_activity($tab, array $range) {
  echo '<div class="hf-card hf-card--empty"><div class="hf-card__body">';
  echo '<p class="hf-empty__title">' . esc_html__('No site activity recorded in this period', 'hamersfix') . '</p>';
  echo '<p>' . esc_html__('Page views, clicks, scroll depth and form events are recorded automatically for visitors who are not logged in (editors and bots are skipped).', 'hamersfix');
  if ($range['key'] !== 'all') {
    printf(' <a href="%1$s">%2$s</a>', esc_url(hf_la_url(['tab' => $tab, 'range' => 'all'])), esc_html__('Show all time →', 'hamersfix'));
  }
  echo '</p></div></div>';
}

/** Warning when tracking is switched off in Settings. */
function hf_la_tracking_off_note() {
  if (hf_leads_settings('track_enabled')) return;
  $msg = __('Site activity tracking is turned off: page views, clicks and form steps are not being recorded. Phone clicks (the Calls tab) are still counted.', 'hamersfix');
  if (current_user_can(hf_la_admin_cap())) {
    printf('<p class="hf-note">%1$s <a href="%2$s">%3$s</a></p>', esc_html($msg), esc_url(hf_la_settings_url()), esc_html__('Turn it on in Settings →', 'hamersfix'));
  } else {
    echo '<p class="hf-note">' . esc_html($msg) . '</p>';
  }
}

/** Weekday + hour cards (sessions, site time) for ad scheduling. */
function hf_la_render_week_hour(array $wd, array $hr, $total) {
  $short = hf_la_weekday_names(true);
  $long  = hf_la_weekday_names(false);

  echo '<h2 class="hf-section-title">' . esc_html__('When people visit — for ad scheduling (Google Ads)', 'hamersfix') . '</h2>';
  printf(
    '<p class="hf-note">%s</p>',
    esc_html(sprintf(
      __('Sessions by the time they started, in site time (%s). Hover a bar to see the share of those sessions that sent a form or tapped the phone number. Use it for Google Ads → Campaign → Ad schedule: raise bids when visitors convert best, lower them in quiet hours.', 'hamersfix'),
      hf_la_tz_label()
    ))
  );

  echo '<div class="hf-grid hf-grid--2">';
  $items = [];
  $best_d = 1;
  foreach ($wd as $d => $v) {
    $items[] = ['label' => $short[$d], 'long' => sprintf(__('%1$s · %2$s converted', 'hamersfix'), $long[$d], hf_la_rate($v['c'], $v['n'])), 'v' => $v['n']];
    if ($v['n'] > $wd[$best_d]['n']) $best_d = $d;
  }
  hf_la_card_open(__('Sessions by weekday', 'hamersfix'), sprintf(__('Busiest day: %1$s (%2$s of sessions)', 'hamersfix'), $long[$best_d], hf_la_pct($wd[$best_d]['n'], $total)));
  hf_la_vchart($items, ['every' => 1, 'height' => 160, 'unit' => __('sessions', 'hamersfix'), 'unit1' => __('session', 'hamersfix')]);
  hf_la_card_close();

  $items  = [];
  $best_h = 0;
  $best_v = -1;
  for ($h = 0; $h < 24; $h++) {
    $lbl     = $h === 0 ? '12a' : ($h < 12 ? $h . 'a' : ($h === 12 ? '12p' : ($h - 12) . 'p'));
    $items[] = ['label' => $lbl, 'long' => sprintf(__('%1$s · %2$s converted', 'hamersfix'), hf_la_hour_name($h) . ' – ' . hf_la_hour_name($h + 1), hf_la_rate($hr[$h]['c'], $hr[$h]['n'])), 'v' => $hr[$h]['n']];
    if ($h <= 21) {
      $v = $hr[$h]['n'] + $hr[$h + 1]['n'] + $hr[$h + 2]['n'];
      if ($v > $best_v) { $best_v = $v; $best_h = $h; }
    }
  }
  hf_la_card_open(
    __('Sessions by hour of day', 'hamersfix'),
    sprintf(__('Busiest 3 hours: %1$s – %2$s (%3$s of sessions)', 'hamersfix'), hf_la_hour_name($best_h), hf_la_hour_name($best_h + 3), hf_la_pct(max(0, $best_v), $total))
  );
  hf_la_vchart($items, ['every' => 3, 'height' => 160, 'unit' => __('sessions', 'hamersfix'), 'unit1' => __('session', 'hamersfix')]);
  hf_la_card_close();
  echo '</div>';
}

/* ================================================================
 * Behavior
 * ================================================================ */

/** Sortable columns of the Top pages table (request key → row key). */
function hf_la_top_page_sorts() {
  return [
    'views'    => 'views',
    'visitors' => 'visitors',
    'time'     => 'avg',
    'scroll'   => 'sp',
    'calls'    => 'calls',
    'starts'   => 'starts',
    'leads'    => 'leads',
  ];
}

function hf_la_tab_behavior(array $range) {
  hf_la_tracking_off_note();

  $tr   = hf_la_ev_traffic($range);
  $prev = hf_la_ev_traffic($range, true);
  $pv   = $tr['pv'];
  $ses  = $tr['sessions'];

  $eng       = $pv ? hf_la_ev_engagement_by_page($range) : [];
  $eng_total = array_sum($eng);
  $scroll    = $pv ? hf_la_ev_scroll_sessions($range) : 0;

  echo '<div class="hf-kpis">';
  hf_la_kpi(__('Unique visitors', 'hamersfix'), hf_la_num($tr['visitors']), hf_la_delta($tr['visitors'], $prev ? $prev['visitors'] : null, $range), 'accent');
  hf_la_kpi(__('Sessions', 'hamersfix'), hf_la_num($ses), hf_la_delta($ses, $prev ? $prev['sessions'] : null, $range), 'blue');
  hf_la_kpi(__('Page views', 'hamersfix'), hf_la_num($pv), hf_la_delta($pv, $prev ? $prev['pv'] : null, $range));
  hf_la_kpi(
    __('Pages per session', 'hamersfix'),
    $ses ? number_format_i18n($pv / $ses, 1) : '—',
    esc_html(sprintf(__('%s sessions per visitor', 'hamersfix'), $tr['visitors'] ? number_format_i18n($ses / $tr['visitors'], 1) : '—'))
  );
  hf_la_kpi(
    __('Engaged time per page view', 'hamersfix'),
    $pv ? hf_la_duration($eng_total / $pv) : '—',
    esc_html__('Tab visible and the visitor active (total engaged time ÷ page views)', 'hamersfix')
  );
  hf_la_kpi(
    __('Sessions scrolled 75%+', 'hamersfix'),
    hf_la_rate($scroll, $ses),
    esc_html(sprintf(_n('%s session reached ¾ of at least one page', '%s sessions reached ¾ of at least one page', $scroll, 'hamersfix'), hf_la_num($scroll))),
    'green'
  );
  echo '</div>';

  if (!$pv) {
    hf_la_empty_activity('behavior', $range);
    return;
  }

  /* ---- Top pages ---- */
  $titles = [];
  $pages  = [];
  foreach (hf_la_ev_top_pages($range) as $r) {
    $k      = (string) $r['purl'];
    $views  = (int) $r['views'];
    $secs   = isset($eng[$k]) ? (int) $eng[$k] : 0;
    $titles[$k] = (string) $r['title'];
    $pages[] = [
      'purl'     => $k,
      'title'    => (string) $r['title'],
      'views'    => $views,
      'visitors' => (int) $r['visitors'],
      'avg'      => $views ? $secs / $views : -1,
      'sp'       => $views ? min(1, (int) $r['s75'] / $views) : -1,
      's75'      => (int) $r['s75'],
      'calls'    => (int) $r['calls'],
      'starts'   => (int) $r['starts'],
      'leads'    => (int) $r['leads'],
    ];
  }
  $sorts = hf_la_top_page_sorts();
  $sort  = sanitize_key(hf_la_get('sort', 10));
  if (!isset($sorts[$sort])) $sort = 'views';
  $sk = $sorts[$sort];
  usort($pages, function ($a, $b) use ($sk) {
    if ($a[$sk] == $b[$sk]) {
      if ($a['views'] === $b['views']) return strcmp($a['purl'], $b['purl']);
      return $a['views'] < $b['views'] ? 1 : -1;
    }
    return $a[$sk] < $b[$sk] ? 1 : -1;
  });
  $pages = array_slice($pages, 0, 50);

  $base  = array_merge(['tab' => 'behavior'], hf_la_range_args($range));
  $head  = function ($key, $text, $abbr = '') use ($base, $sort) {
    return [
      'text' => $text,
      'td'   => 'num',
      'abbr' => $abbr,
      'href' => hf_la_url(array_merge($base, ['sort' => $key === 'views' ? '' : $key])) . '#hf-top-pages',
      'on'   => $sort === $key,
    ];
  };
  $rows = [];
  foreach ($pages as $r) {
    $rows[] = ['cells' => [
      hf_la_page_link($r['purl'], $r['title']),
      '<strong>' . esc_html(hf_la_num($r['views'])) . '</strong>',
      esc_html(hf_la_num($r['visitors'])),
      $r['views'] ? esc_html(hf_la_duration($r['avg'])) : '<span class="hf-muted">—</span>',
      esc_html(hf_la_rate($r['s75'], $r['views'])),
      $r['calls'] ? '<strong>' . esc_html(hf_la_num($r['calls'])) . '</strong>' : '<span class="hf-muted">0</span>',
      $r['starts'] ? esc_html(hf_la_num($r['starts'])) : '<span class="hf-muted">0</span>',
      $r['leads'] ? '<strong>' . esc_html(hf_la_num($r['leads'])) . '</strong>' : '<span class="hf-muted">0</span>',
    ]];
  }
  hf_la_card_open(__('Top pages', 'hamersfix'), __('Query strings removed. Click a column heading to sort. Phone clicks, form starts and leads are events on that page.', 'hamersfix'));
  hf_la_mtable([
    ['text' => __('Page', 'hamersfix')],
    $head('views', __('Views', 'hamersfix')),
    $head('visitors', __('Visitors', 'hamersfix'), __('Unique visitors who viewed the page', 'hamersfix')),
    $head('time', __('Avg engaged', 'hamersfix'), __('Engaged time on the page ÷ views', 'hamersfix')),
    $head('scroll', __('Reached 75%', 'hamersfix'), __('Share of views that scrolled at least 75% of the page', 'hamersfix')),
    $head('calls', __('Phone clicks', 'hamersfix')),
    $head('starts', __('Form starts', 'hamersfix')),
    $head('leads', __('Leads', 'hamersfix'), __('Forms submitted on this page (tracker events, spam not filtered)', 'hamersfix')),
  ], $rows, ['id' => 'hf-top-pages', 'class' => 'hf-table--metrics', 'empty' => __('No page views in this period.', 'hamersfix')]);
  hf_la_card_close();

  /* ---- Entry pages + time of day ---- */
  $entry = hf_la_ev_entry_pages($range, 25);
  $max   = 0;
  foreach ($entry as $r) $max = max($max, (int) $r['sessions']);
  $rows = [];
  foreach ($entry as $r) {
    $u = (string) $r['entry'];
    $n = (int) $r['sessions'];
    $rows[] = ['cells' => [
      hf_la_page_link($u, isset($titles[$u]) ? $titles[$u] : ''),
      '<strong>' . esc_html(hf_la_num($n)) . '</strong>',
      hf_la_share_html($n, $max, $ses),
      hf_la_rate_html((int) $r['conv'], $n),
    ]];
  }
  hf_la_card_open(__('Entry pages', 'hamersfix'), __('The first page of each session, and how many of those sessions sent a form or tapped the phone number.', 'hamersfix'));
  hf_la_mtable([
    ['text' => __('Entry page', 'hamersfix')],
    ['text' => __('Sessions', 'hamersfix'), 'td' => 'num'],
    ['text' => __('Share', 'hamersfix'), 'td' => 'share'],
    ['text' => __('Conversion', 'hamersfix'), 'td' => 'num', 'abbr' => __('Sessions with a form lead or a phone click ÷ sessions', 'hamersfix')],
  ], $rows, ['empty' => __('No sessions in this period.', 'hamersfix')]);
  hf_la_card_close();

  list($wd, $hr) = hf_la_ev_week_hour($range);
  hf_la_render_week_hour($wd, $hr, $ses);

  /* ---- Clicks ---- */
  echo '<h2 class="hf-section-title">' . esc_html__('Clicks and interactions', 'hamersfix') . '</h2>';
  echo '<div class="hf-grid hf-grid--2">';

  $cta_total = hf_la_ev_count(['cta_click'], $range);
  hf_la_card_open(__('Top button clicks', 'hamersfix'), __('Buttons and button-style links (Book, Call-to-action cards, in-page jumps).', 'hamersfix'));
  $rows = [];
  foreach (hf_la_ev_group(['cta_click'], ['location', 'label'], $range, ['limit' => 25]) as $r) {
    $rows[] = [
      'label' => hf_la_label_or_unset(hf_la_excerpt($r['label'], 70)),
      'n'     => (int) $r['n'],
      'extra' => ['<span class="hf-muted">' . esc_html(hf_la_area_label($r['location'])) . '</span>'],
    ];
  }
  hf_la_table($rows, $cta_total, [
    'label'       => __('Button', 'hamersfix'),
    'unit'        => __('Clicks', 'hamersfix'),
    'won'         => false,
    'extra_heads' => [__('Where', 'hamersfix')],
    'empty'       => __('No button clicks in this period.', 'hamersfix'),
  ]);
  hf_la_card_close();

  // Navigation: exact totals per area + top links per area.
  $nav_areas = ['header', 'mega', 'drawer', 'footer', 'breadcrumb', 'topline', 'mobile-bar'];
  $areas     = [];
  foreach (hf_la_ev_group(['nav_click'], ['location'], $range, ['limit' => 500]) as $r) {
    $a = in_array($r['location'], $nav_areas, true) ? (string) $r['location'] : 'content';
    if (!isset($areas[$a])) $areas[$a] = ['n' => 0, 'links' => []];
    $areas[$a]['n'] += (int) $r['n'];
  }
  foreach (hf_la_ev_group(['nav_click'], ['location', 'label'], $range, ['limit' => 3000]) as $r) {
    $a = in_array($r['location'], $nav_areas, true) ? (string) $r['location'] : 'content';
    if (!isset($areas[$a])) continue;
    $l = trim((string) $r['label']);
    if ($l === '') $l = '—';
    if (!isset($areas[$a]['links'][$l])) $areas[$a]['links'][$l] = 0;
    $areas[$a]['links'][$l] += (int) $r['n'];
  }
  uasort($areas, function ($a, $b) { return $a['n'] === $b['n'] ? 0 : ($a['n'] < $b['n'] ? 1 : -1); });
  $nav_total = 0;
  foreach ($areas as $a) $nav_total += $a['n'];
  $rows = [];
  foreach ($areas as $slug => $a) {
    arsort($a['links']);
    $top = [];
    foreach (array_slice($a['links'], 0, 6, true) as $l => $n) {
      $top[] = esc_html(hf_la_excerpt($l, 40)) . ' <span class="hf-muted">' . esc_html(hf_la_num($n)) . '</span>';
    }
    $rows[] = [
      'label' => '<strong>' . esc_html(hf_la_area_label($slug)) . '</strong>' . ($slug === 'content' ? '<span class="hf-sub">' . esc_html__('Links inside the page body', 'hamersfix') . '</span>' : ''),
      'n'     => $a['n'],
      'after' => ['<span class="hf-links">' . implode(' · ', $top) . '</span>'],
    ];
  }
  hf_la_card_open(__('Navigation clicks', 'hamersfix'), __('Menu and text-link clicks by where they are on the page, with the most clicked links.', 'hamersfix'));
  hf_la_table($rows, $nav_total, [
    'label'       => __('Area', 'hamersfix'),
    'unit'        => __('Clicks', 'hamersfix'),
    'won'         => false,
    'after_heads' => [__('Top links', 'hamersfix')],
    'empty'       => __('No navigation clicks in this period.', 'hamersfix'),
  ]);
  hf_la_card_close();

  echo '</div>';

  echo '<div class="hf-grid hf-grid--3">';

  $menu_total = hf_la_ev_count(['menu_open'], $range);
  hf_la_card_open(__('Menus opened', 'hamersfix'), __('Mega menus (hover ≥ 0.4 s) and the mobile menu.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_ev_group(['menu_open'], ['label'], $range, ['limit' => 15, 'max' => ['location']]), function ($r) {
    return esc_html(hf_la_menu_label($r['label'], $r['location']));
  }), $menu_total, ['label' => __('Menu', 'hamersfix'), 'unit' => __('Opens', 'hamersfix'), 'won' => false, 'empty' => __('No menus opened in this period.', 'hamersfix')]);
  hf_la_card_close();

  $faq_total = hf_la_ev_count(['faq_open'], $range);
  hf_la_card_open(__('FAQ questions opened', 'hamersfix'), __('Top 20 — good candidates for page copy and ads.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_ev_group(['faq_open'], ['label'], $range, ['limit' => 20]), function ($r) {
    return hf_la_label_or_unset(hf_la_excerpt($r['label'], 110));
  }), $faq_total, ['label' => __('Question', 'hamersfix'), 'unit' => __('Opens', 'hamersfix'), 'won' => false, 'empty' => __('No FAQ questions opened in this period.', 'hamersfix')]);
  hf_la_card_close();

  $copy_total = hf_la_ev_count(['copy'], $range);
  hf_la_card_open(__('Text copied', 'hamersfix'), __('Copying the phone number usually means a call from another phone.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_ev_group(['copy'], ['label'], $range, ['limit' => 10]), function ($r) {
    return esc_html(hf_la_copy_label($r['label']));
  }), $copy_total, ['label' => __('Copied', 'hamersfix'), 'unit' => __('Times', 'hamersfix'), 'won' => false, 'empty' => __('Nothing copied in this period.', 'hamersfix')]);
  hf_la_card_close();

  echo '</div>';

  echo '<div class="hf-grid hf-grid--2">';

  hf_la_card_open(__('Sections seen', 'hamersfix'), __('How often each page section scrolled into view (35% visible), as a share of all page views.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_ev_group(['section_view'], ['location'], $range, ['limit' => 30, 'max' => ['label']]), function ($r) {
    $h = trim((string) $r['label']);
    return ($h !== '' ? esc_html(hf_la_excerpt($h, 70)) : esc_html(hf_la_area_label($r['location'])))
      . ' <span class="hf-muted">#' . esc_html($r['location']) . '</span>';
  }), $pv, ['label' => __('Section', 'hamersfix'), 'unit' => __('Seen', 'hamersfix'), 'share' => __('Of page views', 'hamersfix'), 'won' => false, 'empty' => __('No sections recorded in this period.', 'hamersfix')]);
  hf_la_card_close();

  $out_total = hf_la_ev_count(['outbound_click'], $range);
  hf_la_card_open(__('External link clicks', 'hamersfix'), __('Links that leave the site (Google reviews, maps, social…).', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_ev_group(['outbound_click'], ['label'], $range, ['limit' => 20]), function ($r) {
    return hf_la_label_or_unset(hf_la_excerpt($r['label'], 80));
  }), $out_total, ['label' => __('Link', 'hamersfix'), 'unit' => __('Clicks', 'hamersfix'), 'won' => false, 'empty' => __('No external link clicks in this period.', 'hamersfix')]);
  hf_la_card_close();

  echo '</div>';

  $nf_total = hf_la_ev_count(['page_view'], $range, [['location = %s', ['404']]]);
  hf_la_card_open(__('Pages not found (404)', 'hamersfix'), __('Broken links or old URLs visitors landed on — redirect the frequent ones.', 'hamersfix'));
  $rows = [];
  foreach (hf_la_ev_group(['page_view'], ['page_url'], $range, ['limit' => 25, 'last' => true, 'where' => [['location = %s', ['404']]]]) as $r) {
    $rows[] = [
      'label' => '<code class="hf-path">' . esc_html(hf_la_short_url($r['page_url'], 90)) . '</code>',
      'n'     => (int) $r['n'],
      'after' => [esc_html($r['last_at'] ? hf_leads_local_time($r['last_at'], 'M j, g:i A') : '')],
    ];
  }
  hf_la_table($rows, $nf_total, [
    'label'       => __('URL', 'hamersfix'),
    'unit'        => __('Hits', 'hamersfix'),
    'won'         => false,
    'after_heads' => [__('Last hit', 'hamersfix')],
    'empty'       => __('No 404 pages in this period.', 'hamersfix'),
  ]);
  hf_la_card_close();
}

/* ================================================================
 * Funnel
 * ================================================================ */

/** Funnel steps: list of [name, n, note]; bars relative to $base. */
function hf_la_render_flow(array $steps, $base) {
  echo '<ol class="hf-flow">';
  $prev = null;
  foreach ($steps as $i => $s) {
    $n    = (int) $s['n'];
    $w    = $base > 0 ? min(100, $n / $base * 100) : 0;
    $step = ($prev !== null)
      ? sprintf(__('%s of the previous step', 'hamersfix'), hf_la_rate($n, $prev))
      : '';
    printf(
      '<li class="hf-flow__step%1$s"><div class="hf-flow__name">%2$s%3$s</div><div class="hf-flow__bar" aria-hidden="true"><span style="width:%4$s%%"></span></div><div class="hf-flow__n"><strong>%5$s</strong> <span class="hf-muted">%6$s</span>%7$s</div></li>',
      !empty($s['mod']) ? ' hf-flow__step--' . esc_attr($s['mod']) : '',
      esc_html($s['name']),
      $s['note'] !== '' ? '<small>' . esc_html($s['note']) . '</small>' : '',
      sprintf('%.1F', $w),
      esc_html(hf_la_num($n)),
      esc_html(hf_la_pct($n, $base)),
      $step !== '' ? '<small>' . esc_html($step) . '</small>' : ''
    );
    if (empty($s['side'])) $prev = $n;
  }
  echo '</ol>';
}

/**
 * Conversion table (channel / device). Rows: label (escaped HTML), n, sub, cal, conv, class.
 */
function hf_la_conv_table(array $rows, $label, $empty = '') {
  if (!$rows) {
    hf_la_empty($empty);
    return;
  }
  $tot  = ['n' => 0, 'sub' => 0, 'cal' => 0, 'conv' => 0];
  $maxn = 0;
  $maxr = 0;
  foreach ($rows as $r) {
    foreach ($tot as $k => $v) $tot[$k] += (int) $r[$k];
    $maxn = max($maxn, (int) $r['n']);
    if ((int) $r['n'] > 0) $maxr = max($maxr, (int) $r['conv'] / (int) $r['n']);
  }
  $out = [];
  foreach ($rows as $r) {
    $n    = (int) $r['n'];
    $rate = $n ? (int) $r['conv'] / $n : 0;
    $out[] = [
      'class' => isset($r['class']) ? $r['class'] : '',
      'cells' => [
        $r['label'],
        '<strong>' . esc_html(hf_la_num($n)) . '</strong>',
        hf_la_share_html($n, $maxn, $tot['n']),
        esc_html(hf_la_num($r['sub'])),
        esc_html(hf_la_num($r['cal'])),
        esc_html(hf_la_num($r['conv'])),
        '<span class="hf-rate">' . hf_la_bar($rate, $maxr, 'orange') . '<strong>' . esc_html(hf_la_rate($r['conv'], $n)) . '</strong></span>',
      ],
    ];
  }
  hf_la_mtable([
    ['text' => $label],
    ['text' => __('Sessions', 'hamersfix'), 'td' => 'num'],
    ['text' => __('Share', 'hamersfix'), 'td' => 'share'],
    ['text' => __('Form leads', 'hamersfix'), 'td' => 'num', 'abbr' => __('Sessions that submitted a form (lead_submit)', 'hamersfix')],
    ['text' => __('Phone clicks', 'hamersfix'), 'td' => 'num', 'abbr' => __('Sessions that clicked a phone number (call_click)', 'hamersfix')],
    ['text' => __('Converted', 'hamersfix'), 'td' => 'num', 'abbr' => __('Sessions with a form lead or a phone click (counted once)', 'hamersfix')],
    ['text' => __('Conversion rate', 'hamersfix'), 'td' => 'num', 'abbr' => __('Converted sessions ÷ sessions', 'hamersfix')],
  ], $out, [
    'class' => 'hf-table--conv',
    'foot'  => [
      '<strong>' . esc_html__('Total', 'hamersfix') . '</strong>',
      '<strong>' . esc_html(hf_la_num($tot['n'])) . '</strong>',
      '',
      esc_html(hf_la_num($tot['sub'])),
      esc_html(hf_la_num($tot['cal'])),
      esc_html(hf_la_num($tot['conv'])),
      '<strong>' . esc_html(hf_la_rate($tot['conv'], $tot['n'])) . '</strong>',
    ],
  ]);
}

function hf_la_tab_funnel(array $range) {
  hf_la_tracking_off_note();

  // One per-session scan → totals, by channel, by device.
  $zero   = ['n' => 0, 'saw' => 0, 'st' => 0, 'sub' => 0, 'ty' => 0, 'cal' => 0, 'conv' => 0];
  $tot    = $zero;
  $by_ch  = [];
  $by_dev = [];
  foreach (hf_la_ev_session_matrix($range) as $r) {
    $ch  = (string) $r['ch'];
    $dev = (string) $r['dev'];
    if (!isset($by_ch[$ch]))   $by_ch[$ch]   = $zero;
    if (!isset($by_dev[$dev])) $by_dev[$dev] = $zero;
    foreach ($tot as $k => $v) {
      $tot[$k]          += (int) $r[$k];
      $by_ch[$ch][$k]   += (int) $r[$k];
      $by_dev[$dev][$k] += (int) $r[$k];
    }
  }
  $sort = function ($a, $b) { return $a['n'] === $b['n'] ? 0 : ($a['n'] < $b['n'] ? 1 : -1); };
  uasort($by_ch, $sort);
  uasort($by_dev, $sort);

  $gads  = isset($by_ch['google_ads']) ? $by_ch['google_ads'] : ['n' => 0, 'conv' => 0];
  $leads = hf_la_count('leads', $range);

  echo '<div class="hf-kpis">';
  hf_la_kpi(__('Sessions', 'hamersfix'), hf_la_num($tot['n']), esc_html(sprintf(__('%s saw a request form', 'hamersfix'), hf_la_rate($tot['saw'], $tot['n']))));
  hf_la_kpi(
    __('Conversion rate', 'hamersfix'),
    hf_la_rate($tot['conv'], $tot['n']),
    esc_html(sprintf(_n('%s session sent a form or tapped the phone', '%s sessions sent a form or tapped the phone', $tot['conv'], 'hamersfix'), hf_la_num($tot['conv']))),
    'accent'
  );
  hf_la_kpi(
    __('Google Ads conversion', 'hamersfix'),
    hf_la_rate($gads['conv'], $gads['n']),
    esc_html(sprintf(_n('%1$s of %2$s Google Ads session', '%1$s of %2$s Google Ads sessions', $gads['n'], 'hamersfix'), hf_la_num($gads['conv']), hf_la_num($gads['n']))),
    'blue'
  );
  hf_la_kpi(
    __('Sessions with a form lead', 'hamersfix'),
    hf_la_num($tot['sub']),
    esc_html(sprintf(__('Leads tab: %s in this period (spam excluded)', 'hamersfix'), hf_la_num($leads))),
    'green'
  );
  hf_la_kpi(__('Sessions with a phone click', 'hamersfix'), hf_la_num($tot['cal']), esc_html(sprintf(__('%s of sessions', 'hamersfix'), hf_la_rate($tot['cal'], $tot['n']))), 'orange');
  echo '</div>';

  if (!$tot['n']) {
    hf_la_empty_activity('funnel', $range);
    return;
  }

  /* ---- By channel (the Google Ads table) ---- */
  $rows = [];
  foreach ($by_ch as $ch => $r) {
    $rows[] = array_merge($r, [
      'label' => ($ch === 'google_ads' ? '<strong>' : '') . esc_html(hf_lead_label('channels', $ch)) . ($ch === 'google_ads' ? '</strong>' : ''),
      'class' => $ch === 'google_ads' ? 'hf-row--hl' : '',
    ]);
  }
  hf_la_card_open(
    __('Conversion by channel', 'hamersfix'),
    __('Sessions from each traffic source and how many of them sent a form or tapped a phone number. Compare Google Ads against the other channels before changing budgets or bids.', 'hamersfix'),
    'accent'
  );
  hf_la_conv_table($rows, __('Channel', 'hamersfix'));
  echo '<p class="hf-tip">' . esc_html__('Channel = how the visit was attributed (click ID, UTM tags or referrer, remembered for 90 days). A phone click is a tap on a phone link, not necessarily an answered call. Sessions are counted once even with several leads or clicks.', 'hamersfix') . '</p>';
  hf_la_card_close();

  echo '<div class="hf-grid hf-grid--2">';

  /* ---- Main funnel ---- */
  hf_la_card_open(__('Lead funnel', 'hamersfix'), __('Each step also counts the sessions that reached a later step.', 'hamersfix'));
  $steps = [
    ['name' => __('Sessions', 'hamersfix'), 'n' => $tot['n'], 'note' => __('Visits with at least one page view', 'hamersfix')],
    ['name' => __('Saw a request form', 'hamersfix'), 'n' => $tot['saw'], 'note' => __('Hero, pre-footer or Contact page form scrolled into view', 'hamersfix')],
    ['name' => __('Started a form', 'hamersfix'), 'n' => $tot['st'], 'note' => __('Clicked into a form field', 'hamersfix')],
    ['name' => __('Submitted a form', 'hamersfix'), 'n' => $tot['sub'], 'note' => __('Form lead sent', 'hamersfix'), 'mod' => 'ok'],
  ];
  if ($tot['ty'] > 0 || (function_exists('hf_thanks_url') && hf_thanks_url() !== '')) {
    $steps[] = ['name' => __('Reached the thank-you page', 'hamersfix'), 'n' => $tot['ty'], 'note' => __('The conversion Google Ads and GA4 count', 'hamersfix'), 'mod' => 'ok'];
  }
  hf_la_render_flow($steps, $tot['n']);
  echo '<ol class="hf-flow hf-flow--side">';
  printf(
    '<li class="hf-flow__step hf-flow__step--alt"><div class="hf-flow__name">%1$s<small>%2$s</small></div><div class="hf-flow__bar" aria-hidden="true"><span style="width:%3$s%%"></span></div><div class="hf-flow__n"><strong>%4$s</strong> <span class="hf-muted">%5$s</span></div></li>',
    esc_html__('Phone click', 'hamersfix'),
    esc_html__('Tapped a phone number (beside the form path)', 'hamersfix'),
    sprintf('%.1F', $tot['n'] ? min(100, $tot['cal'] / $tot['n'] * 100) : 0),
    esc_html(hf_la_num($tot['cal'])),
    esc_html(hf_la_pct($tot['cal'], $tot['n']))
  );
  printf(
    '<li class="hf-flow__step hf-flow__step--ok"><div class="hf-flow__name">%1$s<small>%2$s</small></div><div class="hf-flow__bar" aria-hidden="true"><span style="width:%3$s%%"></span></div><div class="hf-flow__n"><strong>%4$s</strong> <span class="hf-muted">%5$s</span></div></li>',
    esc_html__('Form lead or phone click', 'hamersfix'),
    esc_html__('Converted sessions', 'hamersfix'),
    sprintf('%.1F', $tot['n'] ? min(100, $tot['conv'] / $tot['n'] * 100) : 0),
    esc_html(hf_la_num($tot['conv'])),
    esc_html(hf_la_pct($tot['conv'], $tot['n']))
  );
  echo '</ol>';
  hf_la_card_close();

  /* ---- By device ---- */
  $rows = [];
  foreach ($by_dev as $dev => $r) {
    $rows[] = array_merge($r, [
      'label' => sprintf('<span class="dashicons %1$s hf-dev-ico" aria-hidden="true"></span> %2$s', esc_attr(hf_la_device_icon($dev)), esc_html(hf_la_device_label($dev))),
    ]);
  }
  hf_la_card_open(__('Conversion by device', 'hamersfix'), __('Useful for Google Ads device bid adjustments.', 'hamersfix'));
  hf_la_conv_table($rows, __('Device', 'hamersfix'));
  hf_la_card_close();

  echo '</div>';

  /* ---- Forms ---- */
  echo '<h2 class="hf-section-title">' . esc_html__('Forms', 'hamersfix') . '</h2>';
  echo '<div class="hf-grid hf-grid--2">';

  $forms = hf_la_ev_forms($range);
  $rows  = [];
  foreach ($forms as $r) {
    $ab = (int) $r['abandons'];
    $rows[] = ['cells' => [
      '<strong>' . esc_html(hf_lead_label('form_locations', (string) $r['location'])) . '</strong>',
      esc_html(hf_la_num($r['starts'])),
      '<strong>' . esc_html(hf_la_num($r['submits'])) . '</strong>',
      '<strong>' . esc_html(hf_la_rate($r['submits'], $r['starts'])) . '</strong>',
      esc_html(hf_la_num($ab)) . ($ab ? ' <span class="hf-muted">' . esc_html(sprintf(__('avg %s/5 filled', 'hamersfix'), number_format_i18n((int) $r['filled'] / $ab, 1))) . '</span>' : ''),
      esc_html(hf_la_num($r['errors'])),
    ]];
  }
  hf_la_card_open(__('Forms by location', 'hamersfix'), __('Hero form, pre-footer form and the Contact page form.', 'hamersfix'));
  hf_la_mtable([
    ['text' => __('Form', 'hamersfix')],
    ['text' => __('Starts', 'hamersfix'), 'td' => 'num'],
    ['text' => __('Submits', 'hamersfix'), 'td' => 'num'],
    ['text' => __('Completion', 'hamersfix'), 'td' => 'num', 'abbr' => __('Submits ÷ starts', 'hamersfix')],
    ['text' => __('Abandoned', 'hamersfix'), 'td' => 'num', 'abbr' => __('Started but the page was closed without sending', 'hamersfix')],
    ['text' => __('Error attempts', 'hamersfix'), 'td' => 'num', 'abbr' => __('Submit attempts stopped by a validation error', 'hamersfix')],
  ], $rows, ['empty' => __('No form activity in this period.', 'hamersfix')]);
  hf_la_card_close();

  // Errors by field: label = "name,phone" or "server:phone" → split and count.
  $fields   = [];
  $err_locs = [];
  $err_n    = 0;
  foreach (hf_la_ev_group(['form_error'], ['location', 'label'], $range, ['limit' => 2000]) as $r) {
    $n   = (int) $r['n'];
    $loc = (string) $r['location'];
    $err_n += $n;
    $err_locs[$loc] = true;
    $raw = preg_replace('/^server:/', '', (string) $r['label']);
    foreach (array_unique(array_filter(array_map('sanitize_key', explode(',', $raw)))) as $f) {
      if (!isset($fields[$f])) $fields[$f] = ['n' => 0, 'loc' => []];
      $fields[$f]['n'] += $n;
      $fields[$f]['loc'][$loc] = (isset($fields[$f]['loc'][$loc]) ? $fields[$f]['loc'][$loc] : 0) + $n;
    }
  }
  uasort($fields, function ($a, $b) { return $a['n'] === $b['n'] ? 0 : ($a['n'] < $b['n'] ? 1 : -1); });
  $rows = [];
  foreach ($fields as $f => $d) {
    $per = [];
    arsort($d['loc']);
    foreach ($d['loc'] as $loc => $n) $per[] = esc_html(hf_lead_label('form_locations', (string) $loc)) . ' <span class="hf-muted">' . esc_html(hf_la_num($n)) . '</span>';
    $rows[] = ['label' => '<strong>' . esc_html(hf_la_field_label($f)) . '</strong>', 'n' => $d['n'], 'after' => ['<span class="hf-links">' . implode(' · ', $per) . '</span>']];
  }
  hf_la_card_open(__('Form errors by field', 'hamersfix'), __('Fields that blocked a submit. Share = of all error attempts (one attempt can flag several fields).', 'hamersfix'));
  hf_la_table($rows, $err_n, [
    'label'       => __('Field', 'hamersfix'),
    'unit'        => __('Errors', 'hamersfix'),
    'won'         => false,
    'after_heads' => [__('By form', 'hamersfix')],
    'empty'       => __('No form errors in this period.', 'hamersfix'),
  ]);
  hf_la_card_close();

  $ab_total = 0;
  foreach ($forms as $r) $ab_total += (int) $r['abandons'];
  hf_la_card_open(__('Where people give up', 'hamersfix'), __('Last field touched before leaving a started form unsent.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_ev_group(['form_abandon'], ['label'], $range, ['limit' => 10]), function ($r) {
    return esc_html(hf_la_field_label($r['label']));
  }), $ab_total, ['label' => __('Last field', 'hamersfix'), 'unit' => __('Abandons', 'hamersfix'), 'won' => false, 'empty' => __('No abandoned forms in this period.', 'hamersfix')]);
  hf_la_card_close();

  // Appliance chosen vs submitted.
  $rows = [];
  foreach (hf_la_ev_appliances($range) as $r) {
    $rows[] = ['cells' => [
      '<strong>' . esc_html(hf_lead_label('services', (string) $r['label'])) . '</strong>',
      esc_html(hf_la_num($r['chosen'])),
      esc_html(hf_la_num($r['preset'])),
      '<strong>' . esc_html(hf_la_num($r['submitted'])) . '</strong>',
      esc_html(hf_la_rate(min((int) $r['submitted'], (int) $r['considered']), $r['considered'])),
    ]];
  }
  hf_la_card_open(__('Appliance chosen vs submitted', 'hamersfix'), __('Which appliance people pick in the form, and how many of them send it.', 'hamersfix'));
  hf_la_mtable([
    ['text' => __('Appliance', 'hamersfix')],
    ['text' => __('Chosen', 'hamersfix'), 'td' => 'num', 'abbr' => __('Picked from the appliance list (service_select)', 'hamersfix')],
    ['text' => __('Preselected', 'hamersfix'), 'td' => 'num', 'abbr' => __('Form started with this appliance already set (service pages)', 'hamersfix')],
    ['text' => __('Submitted', 'hamersfix'), 'td' => 'num', 'abbr' => __('Leads sent with this appliance (lead_submit)', 'hamersfix')],
    ['text' => __('Submit rate', 'hamersfix'), 'td' => 'num', 'abbr' => __('Submitted ÷ sessions that chose or had this appliance preselected', 'hamersfix')],
  ], $rows, ['empty' => __('No appliance choices in this period.', 'hamersfix')]);
  hf_la_card_close();

  echo '</div>';

  /* ---- ZIP checks ---- */
  echo '<h2 class="hf-section-title">' . esc_html__('ZIP codes', 'hamersfix') . '</h2>';
  echo '<div class="hf-grid hf-grid--3">';

  $zc       = hf_la_ev_group(['zip_check'], ['location'], $range, ['limit' => 10, 'sessions' => true]);
  $zc_total = 0;
  foreach ($zc as $r) $zc_total += (int) $r['n'];
  hf_la_card_open(__('ZIP checker results', 'hamersfix'), __('The “Do you serve my area?” box.', 'hamersfix'));
  hf_la_table(array_map(function ($r) {
    $mod = $r['location'] === 'covered' ? 'booked' : ($r['location'] === 'not_covered' ? 'orange' : 'lost');
    return ['label' => esc_html(hf_la_zip_result_label($r['location'])), 'n' => (int) $r['n'], 'mod' => $mod, 'after' => [esc_html(hf_la_num($r['s']))]];
  }, $zc), $zc_total, ['label' => __('Result', 'hamersfix'), 'unit' => __('Checks', 'hamersfix'), 'won' => false, 'after_heads' => [__('Sessions', 'hamersfix')], 'empty' => __('No ZIP checks in this period.', 'hamersfix')]);
  hf_la_card_close();

  $fz       = hf_la_ev_group(['form_zip'], ['location'], $range, ['limit' => 10, 'sessions' => true]);
  $fz_total = 0;
  foreach ($fz as $r) $fz_total += (int) $r['n'];
  hf_la_card_open(__('ZIP typed in a form', 'hamersfix'), __('Detected in the address field while typing.', 'hamersfix'));
  hf_la_table(array_map(function ($r) {
    return ['label' => esc_html(hf_la_zip_result_label($r['location'])), 'n' => (int) $r['n'], 'mod' => $r['location'] === 'in_area' ? 'booked' : 'orange', 'after' => [esc_html(hf_la_num($r['s']))]];
  }, $fz), $fz_total, ['label' => __('Result', 'hamersfix'), 'unit' => __('Times', 'hamersfix'), 'won' => false, 'after_heads' => [__('Sessions', 'hamersfix')], 'empty' => __('No ZIPs typed in forms in this period.', 'hamersfix')]);
  hf_la_card_close();

  $exp = hf_la_ev_expansion_zips($range, 25);
  $max = 0;
  foreach ($exp as $r) $max = max($max, (int) $r['vis']);
  $rows = [];
  foreach ($exp as $r) {
    $rows[] = ['cells' => [
      '<strong>' . esc_html(hf_la_excerpt($r['label'], 20)) . '</strong>',
      '<strong>' . esc_html(hf_la_num($r['vis'])) . '</strong>',
      esc_html(hf_la_num($r['checks'])),
      esc_html(hf_la_num($r['typed'])),
      esc_html($r['last_at'] ? hf_leads_local_time($r['last_at'], 'M j') : ''),
    ]];
  }
  hf_la_card_open(__('Possible expansion areas', 'hamersfix'), __('ZIPs outside the service area that visitors checked or typed in a form.', 'hamersfix'), 'accent');
  hf_la_mtable([
    ['text' => __('ZIP', 'hamersfix')],
    ['text' => __('Visitors', 'hamersfix'), 'td' => 'num'],
    ['text' => __('Checks', 'hamersfix'), 'td' => 'num', 'abbr' => __('ZIP checker: not covered', 'hamersfix')],
    ['text' => __('In form', 'hamersfix'), 'td' => 'num', 'abbr' => __('Typed in a request form: outside the area', 'hamersfix')],
    ['text' => __('Last', 'hamersfix')],
  ], $rows, ['empty' => __('No out-of-area ZIPs in this period.', 'hamersfix')]);
  if ($rows) {
    $hint = __('To start serving a ZIP, add it in Theme Settings → Service ZIPs.', 'hamersfix');
    if (function_exists('acf_add_options_page') && current_user_can('edit_posts')) {
      printf('<p class="hf-tip">%1$s <a href="%2$s">%3$s</a></p>', esc_html($hint), esc_url(admin_url('admin.php?page=hf-theme-settings')), esc_html__('Open Theme Settings →', 'hamersfix'));
    } else {
      echo '<p class="hf-tip">' . esc_html($hint) . '</p>';
    }
  }
  hf_la_card_close();

  echo '</div>';
}
