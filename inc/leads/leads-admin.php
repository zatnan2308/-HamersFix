<?php
/**
 * HamersFix — Leads: admin area.
 *
 * Top-level "Leads" menu (admin.php?page=hf-leads) with tabs
 *   Leads · Overview · Sources · Locations · Devices · Services · Calls ·
 *   Behavior · Funnel · Settings
 * a single-lead screen (admin.php?page=hf-leads&lead=ID) and a
 * "Leads — last 7 days" Dashboard widget.
 *
 * Files (all in inc/leads/):
 *   leads-admin.php      bootstrap: menu, assets, routing, shared helpers
 *                        (date ranges, URLs, SQL building, formatting)
 *   admin-list.php       Leads tab — WP_List_Table (loaded on demand)
 *   admin-detail.php     single-lead screen (+ visitor journey)
 *   admin-actions.php    admin-post handlers: save lead, set status, delete, CSV
 *   admin-reports.php    Overview / Sources / Locations / Devices / Services / Calls
 *   admin-behavior.php   Behavior / Funnel (site-activity events) + event SQL helpers
 *   admin-settings.php   Settings tab + save / test email / delete-spam / delete-events handlers
 *   admin-dashboard.php  Dashboard widget
 *
 * Security model
 *   - View / update leads: `edit_others_posts`. Settings + "delete all spam":
 *     `manage_options`.
 *   - Every state change goes through admin-post.php (or the list-table bulk
 *     handler on load-{hook}) with a nonce + capability check, then redirects
 *     back with a notice (?hf_notice=…).
 *   - SQL: every value goes through $wpdb->prepare(); column names used in
 *     SELECT / GROUP BY / ORDER BY come from hard-coded whitelists only.
 *   - Stored text is visitor input — everything is escaped on output.
 *
 * Times are stored in UTC; ranges and day / weekday / hour buckets use the site
 * timezone (Settings → General). Spam is excluded from every lead statistic;
 * site-activity events have no status (editors and bots are never stored).
 *
 * Requires leads-core.php (schema, vocabularies, settings) to be loaded first.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;
if (!is_admin()) return;                          // nothing here runs on the front end
if (!function_exists('hf_leads_table')) return;   // leads-core.php not loaded

if (!defined('HF_LEADS_PAGE')) define('HF_LEADS_PAGE', 'hf-leads');

require_once __DIR__ . '/admin-actions.php';
require_once __DIR__ . '/admin-detail.php';
require_once __DIR__ . '/admin-reports.php';
require_once __DIR__ . '/admin-behavior.php';
require_once __DIR__ . '/admin-settings.php';
require_once __DIR__ . '/admin-hcp.php';
require_once __DIR__ . '/admin-dashboard.php';
// admin-list.php needs WP_List_Table — loaded on demand by hf_la_list_table().

/* ================================================================
 * Capabilities, bootstrap
 * ================================================================ */

/** Capability to view and update leads (Editors + Administrators). */
function hf_la_cap() { return 'edit_others_posts'; }

/** Capability for the Settings tab and "delete all" actions. */
function hf_la_admin_cap() { return 'manage_options'; }

function hf_la_require_cap($cap) {
  if (!current_user_can($cap)) {
    wp_die(
      esc_html__('Sorry, you are not allowed to do that.', 'hamersfix'),
      esc_html__('Not allowed', 'hamersfix'),
      ['response' => 403, 'back_link' => true]
    );
  }
}

/** Make sure the tables exist before the first query of the request. */
function hf_la_ready() {
  static $done = false;
  if ($done) return;
  $done = true;
  hf_leads_maybe_install();
}

/**
 * Run $wpdb->prepare() only when there are values to bind. The SQL passed in
 * is always built from table names and whitelisted fragments — never from
 * request data — so the no-params branch is safe.
 */
function hf_la_q($sql, array $params = []) {
  global $wpdb;
  return $params ? $wpdb->prepare($sql, $params) : $sql;
}

/** Sanitized scalar from $_GET ('' when missing / not scalar). */
function hf_la_get($key, $len = 100) {
  if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) return '';
  return hf_leads_clip(sanitize_text_field(wp_unslash((string) $_GET[$key])), $len);
}

function hf_la_detail_id() {
  return (isset($_GET['lead']) && is_scalar($_GET['lead'])) ? absint($_GET['lead']) : 0;
}

function hf_la_tabs() {
  return [
    'leads'     => __('Leads', 'hamersfix'),
    'overview'  => __('Overview', 'hamersfix'),
    'sources'   => __('Sources', 'hamersfix'),
    'locations' => __('Locations', 'hamersfix'),
    'devices'   => __('Devices', 'hamersfix'),
    'services'  => __('Services', 'hamersfix'),
    'calls'     => __('Calls', 'hamersfix'),
    'behavior'  => __('Behavior', 'hamersfix'),
    'funnel'    => __('Funnel', 'hamersfix'),
    'settings'  => __('Settings', 'hamersfix'),
  ];
}

function hf_la_current_tab() {
  $t = sanitize_key(hf_la_get('tab', 20));
  if (!isset(hf_la_tabs()[$t])) $t = 'leads';
  if ($t === 'settings' && !current_user_can(hf_la_admin_cap())) $t = 'leads';
  return $t;
}

/* ================================================================
 * URLs, redirects, notices
 * ================================================================ */

/** admin.php?page=hf-leads&… — empty values are dropped, values URL-encoded. */
function hf_la_url(array $args = []) {
  $q = ['page' => HF_LEADS_PAGE];
  foreach ($args as $k => $v) {
    if ($v === '' || $v === null || $v === false) continue;
    $q[$k] = rawurlencode((string) $v);
  }
  return add_query_arg($q, admin_url('admin.php'));
}

function hf_la_lead_url($id) { return hf_la_url(['lead' => (int) $id]); }

/** admin-post.php?action=…&…&_wpnonce=… (for GET links: row actions, export). */
function hf_la_post_url($action, array $args = [], $nonce_action = '') {
  $q = ['action' => $action];
  foreach ($args as $k => $v) {
    if ($v === '' || $v === null || $v === false) continue;
    $q[$k] = rawurlencode((string) $v);
  }
  if ($nonce_action !== '') $q['_wpnonce'] = wp_create_nonce($nonce_action);
  return add_query_arg($q, admin_url('admin-post.php'));
}

/** Redirect (safe) with an optional notice and stop. */
function hf_la_redirect($url, array $notice = []) {
  $url = remove_query_arg(['hf_notice', 'hf_n', 'hf_st', 'hf_invalid', '_wpnonce', '_wp_http_referer', 'action', 'action2', 'ids', 'filter_action'], $url);
  $q = [];
  foreach ($notice as $k => $v) $q[$k] = rawurlencode((string) $v);
  wp_safe_redirect($q ? add_query_arg($q, $url) : $url);
  exit;
}

/**
 * Where to go back to after an action: the Leads screen the user came from
 * (keeps filters / page), else the plain list.
 */
function hf_la_referer_url($keep_detail = false) {
  $ref = wp_get_referer();
  if ($ref && strpos($ref, 'admin.php') !== false && strpos($ref, 'page=' . HF_LEADS_PAGE) !== false) {
    return $keep_detail ? $ref : remove_query_arg('lead', $ref);
  }
  return hf_la_url();
}

// Let WP strip our notice args from the address bar after display.
add_filter('removable_query_args', function ($args) {
  return array_merge($args, ['hf_notice', 'hf_n', 'hf_st', 'hf_invalid']);
});

function hf_la_render_notices() {
  $key = sanitize_key(hf_la_get('hf_notice', 20));
  if ($key === '') return;
  $n        = isset($_GET['hf_n']) ? absint($_GET['hf_n']) : 0;
  $st       = sanitize_key(hf_la_get('hf_st', 20));
  $statuses = hf_lead_statuses();
  $st_label = isset($statuses[$st]) ? $statuses[$st] : '';
  $type     = 'success';

  switch ($key) {
    case 'updated':
      $msg = __('Lead saved.', 'hamersfix');
      break;
    case 'status':
      /* translators: 1: number of leads, 2: status label */
      $msg = sprintf(_n('%1$s lead set to “%2$s”.', '%1$s leads set to “%2$s”.', $n, 'hamersfix'), number_format_i18n($n), $st_label);
      break;
    case 'deleted':
      $msg = sprintf(_n('%s lead deleted.', '%s leads deleted.', $n, 'hamersfix'), number_format_i18n($n));
      break;
    case 'none':
      $type = 'warning';
      $msg  = __('No leads were selected.', 'hamersfix');
      break;
    case 'notfound':
      $type = 'error';
      $msg  = __('That lead was not found — it may have been deleted.', 'hamersfix');
      break;
    case 'settings':
      $msg = __('Settings saved.', 'hamersfix');
      break;
    case 'test_sent':
      $msg = sprintf(_n('Test email sent to %s recipient. Check the inbox (and the spam folder).', 'Test email sent to %s recipients. Check the inboxes (and spam folders).', $n, 'hamersfix'), number_format_i18n($n));
      break;
    case 'test_failed':
      $type = 'error';
      $msg  = __('The test email could not be sent.', 'hamersfix');
      $tkey = 'hf_la_mail_err_' . get_current_user_id();
      $err  = get_transient($tkey);
      if (is_string($err) && $err !== '') {
        $msg .= ' ' . sprintf(__('Mailer error: %s', 'hamersfix'), $err);
        delete_transient($tkey);
      }
      $msg .= ' ' . __('An SMTP plugin (for example WP Mail SMTP) usually fixes delivery problems.', 'hamersfix');
      break;
    case 'no_recipients':
      $type = 'error';
      $msg  = __('There is no valid recipient address. Enter one under Notifications or set the email in Theme Settings.', 'hamersfix');
      break;
    case 'spam_deleted':
      $msg = sprintf(_n('%s spam lead deleted.', '%s spam leads deleted.', $n, 'hamersfix'), number_format_i18n($n));
      break;
    case 'events_deleted':
      $msg = sprintf(_n('%s site-activity event deleted. Leads were not touched.', '%s site-activity events deleted. Leads were not touched.', $n, 'hamersfix'), number_format_i18n($n));
      break;
    case 'hcp_ok':
    case 'hcp_warn': // done, but something in the answer needs attention
    case 'hcp_fail': // Housecall Pro: the answer of the last check / send (admin-hcp.php)
      $type = $key === 'hcp_ok' ? 'success' : ($key === 'hcp_warn' ? 'warning' : 'error');
      $flash = hf_la_hcp_flash();
      $msg  = ($key === 'hcp_fail' ? __('Housecall Pro — not done:', 'hamersfix') : __('Housecall Pro:', 'hamersfix')) . ' ' . ($flash !== '' ? $flash : __('see the lead for details.', 'hamersfix'));
      break;
    case 'error':
      $type = 'error';
      $msg  = __('Something went wrong. Please try again.', 'hamersfix');
      break;
    default:
      return;
  }
  printf('<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr($type), esc_html($msg));

  if ($key === 'settings') {
    $labels  = hf_la_setting_labels();
    $invalid = array_intersect(array_map('sanitize_key', explode(',', hf_la_get('hf_invalid', 200))), array_keys($labels));
    if ($invalid) {
      $names = [];
      foreach ($invalid as $k) $names[] = $labels[$k];
      printf(
        '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
        esc_html(sprintf(__('Some values were not accepted because the format looks wrong (the previous value was kept; invalid emails were removed): %s.', 'hamersfix'), implode(', ', $names)))
      );
    }
  }
}

/* ================================================================
 * Date ranges (site timezone)
 * ================================================================ */

function hf_la_range_presets() {
  return [
    '7d'  => __('7 days', 'hamersfix'),
    '30d' => __('30 days', 'hamersfix'),
    '90d' => __('90 days', 'hamersfix'),
    '12m' => __('12 months', 'hamersfix'),
    'all' => __('All time', 'hamersfix'),
  ];
}

/** 'Y-m-d' in the site timezone → DateTimeImmutable at local midnight, or null. */
function hf_la_parse_date($s) {
  if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return null;
  $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s, wp_timezone());
  if (!$d || $d->format('Y-m-d') !== $s) return null;
  $y = (int) $d->format('Y');
  return ($y >= 2000 && $y <= 2100) ? $d : null;
}

/** DateTimeImmutable (site tz) → 'Y-m-d H:i:s' UTC, or null. */
function hf_la_utc($d) {
  return $d ? $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
}

/** Whole calendar days between two local dates (DST-safe). */
function hf_la_day_diff($a, $b) {
  $ta = strtotime($a->format('Y-m-d') . ' 00:00:00 UTC');
  $tb = strtotime($b->format('Y-m-d') . ' 00:00:00 UTC');
  return (int) round(($tb - $ta) / DAY_IN_SECONDS);
}

function hf_la_tz_label() {
  $tz = wp_timezone_string();
  return preg_match('/^[+-]\d/', $tz) ? 'UTC' . $tz : $tz;
}

/**
 * Build a date range. Bounds are local midnights; `end` is exclusive.
 *
 * @param string $key 7d|30d|90d|12m|all|custom (internal: today|yesterday)
 * @return array key, label, span, start, end, days, bucket (day|week|month),
 *               start_utc, end_utc, prev_start_utc, prev_end_utc, from, to
 */
function hf_la_build_range($key, $from = '', $to = '') {
  $tz      = wp_timezone();
  $today   = new DateTimeImmutable('today', $tz);
  $end     = $today->modify('+1 day');
  $start   = null;
  $presets = hf_la_range_presets();

  switch ($key) {
    case 'today':
      $start = $today;
      break;
    case 'yesterday':
      $start = $today->modify('-1 day');
      $end   = $today;
      break;
    case '7d':
      $start = $today->modify('-6 days');
      break;
    case '90d':
      $start = $today->modify('-89 days');
      break;
    case '12m':
      $start = $today->modify('-1 year')->modify('+1 day');
      break;
    case 'all':
      $end = null;
      break;
    case 'custom':
      $f = hf_la_parse_date($from);
      $t = hf_la_parse_date($to);
      if (!$f && !$t) {
        $key   = '30d';
        $start = $today->modify('-29 days');
        break;
      }
      if (!$f) $f = $t;
      if (!$t) $t = $today > $f ? $today : $f;
      if ($f > $t) { $x = $f; $f = $t; $t = $x; }
      $start = $f;
      $end   = $t->modify('+1 day');
      break;
    default:
      $key   = '30d';
      $start = $today->modify('-29 days');
  }

  $days = ($start && $end) ? max(1, hf_la_day_diff($start, $end)) : 0;
  if ($key === 'all')  $bucket = 'month';
  elseif ($days <= 92) $bucket = 'day';
  elseif ($days <= 731) $bucket = 'week';
  else                 $bucket = 'month';

  $prev_start = $start ? $start->modify('-' . $days . ' days') : null;
  $last_day   = $end ? $end->modify('-1 day') : null;

  if ($key === 'all') {
    $label = __('All time', 'hamersfix');
    $span  = __('All time', 'hamersfix');
  } else {
    $span = $start->format('Y-m-d') === $last_day->format('Y-m-d')
      ? $start->format('D, M j, Y')
      : sprintf('%s – %s', $start->format('M j, Y'), $last_day->format('M j, Y'));
    if ($key === 'custom')      $label = $span;
    elseif ($key === 'today')   $label = __('Today', 'hamersfix');
    elseif ($key === 'yesterday') $label = __('Yesterday', 'hamersfix');
    else                        $label = sprintf(__('Last %s', 'hamersfix'), $presets[$key]);
  }

  return [
    'key'            => $key,
    'label'          => $label,
    'span'           => $span,
    'start'          => $start,
    'end'            => $end,
    'days'           => $days,
    'bucket'         => $bucket,
    'start_utc'      => hf_la_utc($start),
    'end_utc'        => hf_la_utc($end),
    'prev_start_utc' => hf_la_utc($prev_start),
    'prev_end_utc'   => hf_la_utc($start),
    'from'           => $start ? $start->format('Y-m-d') : '',
    'to'             => $last_day ? $last_day->format('Y-m-d') : '',
  ];
}

/** Range from the request (?range=…&from=…&to=…), default last 30 days. */
function hf_la_range() {
  static $r = null;
  if ($r === null) $r = hf_la_build_range(sanitize_key(hf_la_get('range', 10)), hf_la_get('from', 10), hf_la_get('to', 10));
  return $r;
}

/** Query args that reproduce a range in a URL (default range → none). */
function hf_la_range_args(array $range) {
  if ($range['key'] === 'custom') return ['range' => 'custom', 'from' => $range['from'], 'to' => $range['to']];
  if ($range['key'] === '30d' || !isset(hf_la_range_presets()[$range['key']])) return [];
  return ['range' => $range['key']];
}

/* ================================================================
 * SQL building (whitelisted columns, prepared values)
 * ================================================================ */

/** created_at bounds for a range (or its previous equal period). @return array [conditions, params] */
function hf_la_range_sql(array $range, $prev = false) {
  $s = $prev ? $range['prev_start_utc'] : $range['start_utc'];
  $e = $prev ? $range['prev_end_utc'] : $range['end_utc'];
  $w = [];
  $p = [];
  if ($s !== null) { $w[] = 'created_at >= %s'; $p[] = $s; }
  if ($e !== null) { $w[] = 'created_at < %s';  $p[] = $e; }
  return [$w, $p];
}

/** Leads for statistics: range + spam excluded. */
function hf_la_stats_where(array $range, $prev = false) {
  list($w, $p) = hf_la_range_sql($range, $prev);
  array_unshift($w, 'status <> %s');
  array_unshift($p, 'spam');
  return [$w, $p];
}

/** Phone-click events in a range. */
function hf_la_events_where(array $range, $prev = false) {
  list($w, $p) = hf_la_range_sql($range, $prev);
  array_unshift($w, 'type = %s');
  array_unshift($p, 'call_click');
  return [$w, $p];
}

/** Columns that may appear in SELECT / GROUP BY. */
function hf_la_columns($kind) {
  if ($kind === 'events') {
    return ['location', 'page_url', 'page_title', 'channel', 'utm_source', 'utm_campaign', 'click_id_type', 'device', 'os', 'browser'];
  }
  return ['status', 'service', 'zip', 'city', 'in_area', 'form_location', 'page_url', 'page_title', 'landing_page', 'referrer', 'channel',
          'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'click_id_type', 'device', 'os', 'browser'];
}

/** COUNT(*) of non-spam leads ('leads') or call clicks ('events'); null when there is no previous period. */
function hf_la_count($kind, array $range, $prev = false) {
  global $wpdb;
  hf_la_ready();
  if ($prev && $range['prev_start_utc'] === null) return null;
  if ($kind === 'events') {
    list($w, $p) = hf_la_events_where($range, $prev);
    $t = hf_events_table();
  } else {
    list($w, $p) = hf_la_stats_where($range, $prev);
    $t = hf_leads_table();
  }
  return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE " . implode(' AND ', $w), $p));
}

/**
 * Grouped counts.
 *
 * @param string $kind 'leads' (non-spam leads) | 'events' (call clicks)
 * @param array  $cols columns to group by — must be in hf_la_columns($kind)
 * @param array  $o    limit (int), won (bool: add booked+completed count),
 *                     nonempty (true: every col <> '' | 'any': at least one),
 *                     max (cols to return as MAX(col) AS col), last (MAX(created_at) AS last_at),
 *                     where (list of [hard-coded SQL fragment, params] — never request data)
 * @return array rows (ARRAY_A) with the group columns + n (+ won, last_at)
 */
function hf_la_group($kind, array $cols, array $range, array $o = []) {
  global $wpdb;
  hf_la_ready();
  $wl = hf_la_columns($kind);
  if (!$cols) return [];
  foreach ($cols as $c) {
    if (!in_array($c, $wl, true)) return [];
  }
  $o = array_merge(['limit' => 50, 'won' => ($kind === 'leads'), 'nonempty' => false, 'max' => [], 'last' => false, 'where' => []], $o);

  if ($kind === 'events') {
    list($w, $p) = hf_la_events_where($range);
    $table = hf_events_table();
  } else {
    list($w, $p) = hf_la_stats_where($range);
    $table = hf_leads_table();
  }

  if ($o['nonempty'] === 'any') {
    $or = [];
    foreach ($cols as $c) { $or[] = "{$c} <> %s"; $p[] = ''; }
    $w[] = '(' . implode(' OR ', $or) . ')';
  } elseif ($o['nonempty']) {
    foreach ($cols as $c) { $w[] = "{$c} <> %s"; $p[] = ''; }
  }
  foreach ((array) $o['where'] as $frag) {
    $w[] = $frag[0];
    foreach ((array) $frag[1] as $v) $p[] = $v;
  }

  $select     = $cols;
  $sel_params = [];
  foreach ((array) $o['max'] as $m) {
    if (in_array($m, $wl, true) && !in_array($m, $cols, true)) $select[] = "MAX({$m}) AS {$m}";
  }
  if ($o['last']) $select[] = 'MAX(created_at) AS last_at';
  $select[] = 'COUNT(*) AS n';
  if ($o['won'] && $kind === 'leads') {
    $select[]   = 'SUM(CASE WHEN status IN (%s, %s) THEN 1 ELSE 0 END) AS won';
    $sel_params = ['booked', 'completed'];
  }
  $group = implode(', ', $cols);
  $sql   = 'SELECT ' . implode(', ', $select) . " FROM {$table} WHERE " . implode(' AND ', $w)
         . " GROUP BY {$group} ORDER BY n DESC, {$group} LIMIT %d";

  $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($sel_params, $p, [max(1, (int) $o['limit'])])), ARRAY_A);
  return is_array($rows) ? $rows : [];
}

/** One-row KPI sums for non-spam leads in a range. */
function hf_la_kpi_sums(array $range) {
  global $wpdb;
  hf_la_ready();
  list($w, $p) = hf_la_stats_where($range);
  $sql = 'SELECT COUNT(*) AS n_total,
      SUM(CASE WHEN channel = %s THEN 1 ELSE 0 END) AS n_gads,
      SUM(CASE WHEN in_area = %d THEN 1 ELSE 0 END) AS n_in,
      SUM(CASE WHEN in_area = %d THEN 1 ELSE 0 END) AS n_out,
      SUM(CASE WHEN in_area IS NULL THEN 1 ELSE 0 END) AS n_unk,
      SUM(CASE WHEN status IN (%s, %s) THEN 1 ELSE 0 END) AS n_won,
      SUM(CASE WHEN status = %s THEN 1 ELSE 0 END) AS n_new
    FROM ' . hf_leads_table() . ' WHERE ' . implode(' AND ', $w);
  $row = $wpdb->get_row($wpdb->prepare($sql, array_merge(['google_ads', 1, 0, 'booked', 'completed', 'new'], $p)), ARRAY_A);
  $out = [];
  foreach (['total', 'gads', 'in', 'out', 'unk', 'won', 'new'] as $k) {
    $out[$k] = isset($row['n_' . $k]) ? (int) $row['n_' . $k] : 0;
  }
  return $out;
}

/** UTC timestamps of non-spam leads / call clicks in a range (for local-time bucketing in PHP). */
function hf_la_timestamps($kind, array $range) {
  global $wpdb;
  hf_la_ready();
  if ($kind === 'events') {
    list($w, $p) = hf_la_events_where($range);
    $t = hf_events_table();
  } else {
    list($w, $p) = hf_la_stats_where($range);
    $t = hf_leads_table();
  }
  $col = $wpdb->get_col($wpdb->prepare("SELECT created_at FROM {$t} WHERE " . implode(' AND ', $w), $p));
  $out = [];
  foreach ((array) $col as $v) {
    $ts = strtotime($v . ' UTC');
    if ($ts) $out[] = $ts;
  }
  return $out;
}

/**
 * Bucket timestamps into day / week (Mon-based) / month bars in site time.
 * @return array list of [label, long, v]
 */
function hf_la_series(array $ts, array $range) {
  $tz     = wp_timezone();
  $bucket = $range['bucket'];
  $start  = $range['start'];
  $end    = $range['end'] ? $range['end'] : (new DateTimeImmutable('today', $tz))->modify('+1 day');
  if (!$start) {
    if (!$ts) return [];
    $start = (new DateTimeImmutable('@' . min($ts)))->setTimezone($tz)->setTime(0, 0);
  }
  if ($bucket === 'week') {
    $start = $start->modify('-' . ((int) $start->format('N') - 1) . ' days');
  } elseif ($bucket === 'month') {
    $start = $start->modify('first day of this month');
  }

  $series = [];
  $guard  = 0;
  for ($cur = $start; $cur < $end && $guard < 1500; $guard++) {
    if ($bucket === 'month') {
      $key   = $cur->format('Y-m');
      $label = $cur->format('M') . (($cur->format('n') === '1' || !$series) ? ' ' . $cur->format('Y') : '');
      $long  = $cur->format('F Y');
      $next  = $cur->modify('+1 month');
    } elseif ($bucket === 'week') {
      $key   = $cur->format('Y-m-d');
      $label = $cur->format('M j');
      $long  = sprintf(__('Week of %s', 'hamersfix'), $cur->format('M j, Y'));
      $next  = $cur->modify('+7 days');
    } else {
      $key   = $cur->format('Y-m-d');
      $label = $range['days'] <= 14 ? $cur->format('D j') : $cur->format('M j');
      $long  = $cur->format('D, M j, Y');
      $next  = $cur->modify('+1 day');
    }
    $series[$key] = ['label' => $label, 'long' => $long, 'v' => 0];
    $cur = $next;
  }

  $dt = new DateTime('now', $tz);
  foreach ($ts as $t) {
    $dt->setTimestamp($t);
    if ($bucket === 'month') {
      $k = $dt->format('Y-m');
    } elseif ($bucket === 'week') {
      $k = gmdate('Y-m-d', strtotime($dt->format('Y-m-d') . ' 00:00:00 UTC') - ((int) $dt->format('N') - 1) * DAY_IN_SECONDS);
    } else {
      $k = $dt->format('Y-m-d');
    }
    if (isset($series[$k])) $series[$k]['v']++;
  }
  return array_values($series);
}

/** Weekday (1 = Mon … 7 = Sun) and hour-of-day (0–23) counts in site time. */
function hf_la_weekday_hour(array $ts) {
  $wd = array_fill(1, 7, 0);
  $hr = array_fill(0, 24, 0);
  $dt = new DateTime('now', wp_timezone());
  foreach ($ts as $t) {
    $dt->setTimestamp($t);
    $wd[(int) $dt->format('N')]++;
    $hr[(int) $dt->format('G')]++;
  }
  return [$wd, $hr];
}

/* ---- Leads list (shared by the list table, bulk handler and CSV export) ---- */

/** Sanitized list state from the request ('' = not set / default). */
function hf_la_list_state() {
  $st = sanitize_key(hf_la_get('lead_status', 20));
  $sv = sanitize_key(hf_la_get('service', 40));
  $ch = sanitize_key(hf_la_get('channel', 30));
  $dv = sanitize_key(hf_la_get('device', 10));
  return [
    'lead_status' => isset(hf_lead_statuses()[$st]) ? $st : '',
    'service'     => isset(hf_lead_services()[$sv]) ? $sv : '',
    'channel'     => isset(hf_lead_channels()[$ch]) ? $ch : '',
    'city'        => hf_la_get('city', 80),
    'device'      => in_array($dv, ['desktop', 'mobile', 'tablet'], true) ? $dv : '',
    's'           => hf_la_get('s', 100),
    'orderby'     => hf_la_get('orderby', 10) === 'date' ? 'date' : '',
    'order'       => strtolower(hf_la_get('order', 4)) === 'asc' ? 'asc' : '',
  ];
}

/** Filter conditions (everything except status and date) appended to $w / $p. */
function hf_la_leads_filter_sql(array $state, array &$w, array &$p) {
  global $wpdb;
  foreach (['service', 'channel', 'device'] as $c) { // hard-coded column names
    if ($state[$c] !== '') { $w[] = "{$c} = %s"; $p[] = $state[$c]; }
  }
  if ($state['city'] === '_out') {
    $w[] = 'in_area = %d';
    $p[] = 0;
  } elseif ($state['city'] === '_unknown') {
    $w[] = 'in_area IS NULL';
  } elseif ($state['city'] !== '') {
    $w[] = 'city = %s';
    $p[] = $state['city'];
  }
  if ($state['s'] !== '') {
    $like = '%' . $wpdb->esc_like($state['s']) . '%';
    $or   = [];
    foreach (['name', 'phone', 'address', 'message', 'city', 'zip', 'notes', 'utm_campaign', 'utm_term'] as $c) { // hard-coded column names
      $or[] = "{$c} LIKE %s";
      $p[]  = $like;
    }
    if (preg_match('/^#?(\d{1,10})$/', trim($state['s']), $m)) { // "#128" or "128" → that lead
      $or[] = 'id = %d';
      $p[]  = (int) $m[1];
    }
    $digits = preg_replace('/\D+/', '', $state['s']);
    if (strlen($digits) >= 3) { // "6789799707" should find "(678) 979-9707"
      $or[] = 'REPLACE(REPLACE(REPLACE(REPLACE(phone, %s, %s), %s, %s), %s, %s), %s, %s) LIKE %s';
      array_push($p, '(', '', ')', '', '-', '', ' ', '', '%' . $wpdb->esc_like($digits) . '%');
    }
    $w[] = '(' . implode(' OR ', $or) . ')';
  }
}

/** WHERE for the list / export: range + status view (All = everything but spam) + filters. */
function hf_la_leads_where(array $state, array $range) {
  list($w, $p) = hf_la_range_sql($range);
  if ($state['lead_status'] !== '') {
    $w[] = 'status = %s';
    $p[] = $state['lead_status'];
  } else {
    $w[] = 'status <> %s';
    $p[] = 'spam';
  }
  hf_la_leads_filter_sql($state, $w, $p);
  return [implode(' AND ', $w), $p];
}

/** Lead counts per status for the status views (range + filters, ignoring status). */
function hf_la_status_counts(array $state, array $range) {
  global $wpdb;
  list($w, $p) = hf_la_range_sql($range);
  hf_la_leads_filter_sql($state, $w, $p);
  $sql  = 'SELECT status, COUNT(*) AS n FROM ' . hf_leads_table() . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' GROUP BY status';
  $rows = $wpdb->get_results(hf_la_q($sql, $p), ARRAY_A);
  $out  = [];
  foreach ((array) $rows as $r) $out[(string) $r['status']] = (int) $r['n'];
  return $out;
}

function hf_la_city_options() {
  global $wpdb;
  return (array) $wpdb->get_col($wpdb->prepare(
    'SELECT DISTINCT city FROM ' . hf_leads_table() . ' WHERE city <> %s AND status <> %s ORDER BY city ASC LIMIT 200',
    '', 'spam'
  ));
}

function hf_la_get_lead($id) {
  global $wpdb;
  hf_la_ready();
  $id = absint($id);
  if (!$id) return null;
  $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . hf_leads_table() . ' WHERE id = %d', $id), ARRAY_A);
  return $row ? $row : null;
}

/** @return int rows changed */
function hf_la_set_status_ids(array $ids, $status) {
  global $wpdb;
  if (!isset(hf_lead_statuses()[$status])) return 0;
  $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
  if (!$ids) return 0;
  $ph  = implode(', ', array_fill(0, count($ids), '%d'));
  $res = $wpdb->query($wpdb->prepare(
    'UPDATE ' . hf_leads_table() . " SET status = %s, updated_at = %s WHERE id IN ({$ph})",
    array_merge([$status, current_time('mysql', true)], $ids)
  ));
  if ($res) do_action('hf_leads_status_updated', $ids, $status);
  return $res === false ? 0 : (int) $res;
}

/** @return int rows deleted */
function hf_la_delete_ids(array $ids) {
  global $wpdb;
  $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
  if (!$ids) return 0;
  $ph  = implode(', ', array_fill(0, count($ids), '%d'));
  $res = $wpdb->query($wpdb->prepare('DELETE FROM ' . hf_leads_table() . " WHERE id IN ({$ph})", $ids));
  return $res === false ? 0 : (int) $res;
}

/** Non-spam "new" leads (menu bubble). */
function hf_la_new_count() {
  static $n = null;
  if ($n !== null) return $n;
  global $wpdb;
  hf_la_ready();
  $n = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . hf_leads_table() . ' WHERE status = %s', 'new'));
  return $n;
}

/* ================================================================
 * Formatting helpers (all return escaped HTML unless noted)
 * ================================================================ */

function hf_la_num($n) { return number_format_i18n((int) $n); }

/** Percentage string (plain text). */
function hf_la_pct($part, $whole) {
  $whole = (float) $whole;
  if ($whole <= 0) return '0%';
  $v = (float) $part / $whole * 100;
  if ($v > 0 && $v < 9.95) return number_format_i18n($v, 1) . '%';
  return number_format_i18n(round($v)) . '%';
}

/** Like hf_la_pct but "—" when there is nothing to divide by (plain text). */
function hf_la_rate($part, $whole) {
  return ((float) $whole > 0) ? hf_la_pct($part, $whole) : '—';
}

/** Collapse whitespace and cut to $len characters with an ellipsis (plain text). */
function hf_la_excerpt($s, $len) {
  $s  = trim((string) preg_replace('/\s+/u', ' ', (string) $s));
  $mb = function_exists('mb_strlen');
  if (($mb ? mb_strlen($s) : strlen($s)) <= $len) return $s;
  return rtrim($mb ? mb_substr($s, 0, $len - 1) : substr($s, 0, $len - 1)) . '…';
}

/** Host-less path for own URLs, host + path otherwise (plain text). */
function hf_la_short_url($url, $max = 60) {
  $url = (string) $url;
  if ($url === '') return '';
  $p    = wp_parse_url($url);
  $home = wp_parse_url(home_url('/'));
  if (!is_array($p)) return hf_la_excerpt($url, $max);
  $host = isset($p['host']) ? strtolower($p['host']) : '';
  $path = (isset($p['path']) && $p['path'] !== '' ? $p['path'] : '/') . (isset($p['query']) ? '?' . $p['query'] : '');
  $own  = isset($home['host']) ? preg_replace('/^www\./', '', strtolower($home['host'])) : '';
  $out  = ($host === '' || preg_replace('/^www\./', '', $host) === $own) ? $path : $host . $path;
  return hf_la_excerpt($out, $max);
}

/** External link (new tab) or '' when the URL is not http(s). */
function hf_la_ext_link($url, $text = null) {
  $u = esc_url((string) $url, ['http', 'https']);
  if ($u === '') return $url !== '' ? esc_html($url) : '';
  return sprintf(
    '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
    $u,
    esc_html($text !== null && $text !== '' ? $text : hf_la_short_url($url))
  );
}

/** tel: URL for a stored phone number (plain URL; escape on output). */
function hf_la_tel_href($phone) {
  $d = preg_replace('/\D+/', '', (string) $phone);
  if (strlen($d) === 10) return 'tel:+1' . $d;
  if (strlen($d) === 11 && $d[0] === '1') return 'tel:+' . $d;
  return 'tel:' . $d;
}

function hf_la_status_pill($status) {
  $status = (string) $status;
  return sprintf(
    '<span class="hf-pill hf-pill--%1$s">%2$s</span>',
    esc_attr(sanitize_html_class($status, 'unknown')),
    esc_html(hf_lead_label('statuses', $status))
  );
}

/** Initials circle for a lead name (escaped HTML). Colour is stable per name. */
function hf_la_avatar($name, $mod = '') {
  $name  = trim((string) $name);
  $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s\'-]+/u', ' ', wp_strip_all_tags($name)));
  $parts = preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY);
  $first = function ($w) { return function_exists('mb_substr') ? mb_strtoupper(mb_substr($w, 0, 1)) : strtoupper(substr($w, 0, 1)); };
  $ini   = '';
  if ($parts) {
    $ini = $first($parts[0]);
    if (count($parts) > 1) $ini .= $first($parts[count($parts) - 1]);
  }
  return sprintf(
    '<span class="hf-avatar hf-avatar--c%1$d%2$s" aria-hidden="true">%3$s</span>',
    $name !== '' ? (abs(crc32(strtolower($name))) % 6) + 1 : 0,
    $mod !== '' ? ' hf-avatar--' . esc_attr($mod) : '',
    $ini !== '' ? esc_html($ini) : '?'
  );
}

/** Channel as a chip with a coloured dot (escaped HTML). */
function hf_la_channel_chip($channel) {
  $channel = (string) $channel;
  return sprintf(
    '<span class="hf-chan hf-chan--%1$s">%2$s</span>',
    esc_attr(sanitize_html_class($channel, 'unknown')),
    esc_html(hf_lead_label('channels', $channel))
  );
}

/** The usual next status after $status ('' when there is none). */
function hf_la_next_status($status) {
  $next = ['new' => 'contacted', 'contacted' => 'booked', 'booked' => 'completed'];
  return isset($next[$status]) ? $next[$status] : '';
}

/** Nonce URL that sets one lead's status (handled by hf_la_handle_set_status). */
function hf_la_status_url($id, $status) {
  return hf_la_post_url('hf_lead_set_status', ['lead' => (int) $id, 'status' => $status], 'hf_lead_status_' . (int) $id . '_' . $status);
}

function hf_la_device_label($d) {
  $map = ['mobile' => __('Mobile', 'hamersfix'), 'desktop' => __('Desktop', 'hamersfix'), 'tablet' => __('Tablet', 'hamersfix')];
  return isset($map[$d]) ? $map[$d] : ($d !== '' ? ucfirst((string) $d) : __('Unknown', 'hamersfix'));
}

function hf_la_device_icon($d) {
  $map = ['mobile' => 'dashicons-smartphone', 'desktop' => 'dashicons-desktop', 'tablet' => 'dashicons-tablet'];
  return isset($map[$d]) ? $map[$d] : 'dashicons-editor-help';
}

/** Area cell: city, else "ZIP 30xxx"; badges for outside / unknown. */
function hf_la_area_html(array $r) {
  $city = (string) $r['city'];
  $zip  = (string) $r['zip'];
  $in   = ($r['in_area'] === null || $r['in_area'] === '') ? null : (int) $r['in_area'];
  if ($city !== '') {
    $out = esc_html($city) . ($zip !== '' ? ' <span class="hf-muted">' . esc_html($zip) . '</span>' : '');
  } elseif ($zip !== '') {
    $out = esc_html(sprintf(__('ZIP %s', 'hamersfix'), $zip));
  } else {
    $out = '<span class="hf-muted">—</span>';
  }
  if ($in === 0) {
    $out .= ' <span class="hf-badge hf-badge--warn">' . esc_html__('Outside area', 'hamersfix') . '</span>';
  } elseif ($in === null) {
    $out .= ' <span class="hf-badge">' . esc_html__('Unknown area', 'hamersfix') . '</span>';
  }
  return $out;
}

/** Click-position label for the Calls tab (`location` column of the events table). */
function hf_la_call_location_label($slug) {
  $map = [
    'header'        => __('Header button', 'hamersfix'),
    'hero'          => __('Home page hero', 'hamersfix'),
    'mb-sticky'     => __('Mobile sticky bar', 'hamersfix'),
    'svc-hero'      => __('Service page hero', 'hamersfix'),
    'services-hero' => __('Services page hero', 'hamersfix'),
    'sa-hero'       => __('Service Areas hero', 'hamersfix'),
    'dc-hero'       => __('Deep Cleaning hero', 'hamersfix'),
    'av-hero'       => __('Air Vent hero', 'hamersfix'),
    'mega'          => __('Mega menu', 'hamersfix'),
    'drawer'        => __('Mobile menu', 'hamersfix'),
    'footer'        => __('Footer', 'hamersfix'),
    'form-success'  => __('Form success message', 'hamersfix'),
    'request-block' => __('Request block', 'hamersfix'),
    'request-band'  => __('Request band', 'hamersfix'),
    'topline'       => __('Top info bar', 'hamersfix'),
    'mobile-bar'    => __('Mobile bottom bar', 'hamersfix'),
    'thank-you'     => __('Thank-you page', 'hamersfix'),
    'other'         => __('Other phone links (untagged)', 'hamersfix'),
  ];
  $slug = (string) $slug;
  if (isset($map[$slug])) return $map[$slug];
  return $slug !== '' ? ucwords(str_replace(['-', '_'], ' ', $slug)) : __('(not set)', 'hamersfix');
}

/* ================================================================
 * Menu, assets, page router
 * ================================================================ */

add_action('admin_menu', 'hf_la_register_menu');
function hf_la_register_menu() {
  $cap   = hf_la_cap();
  $title = __('Leads', 'hamersfix');
  $menu  = $title;
  if (current_user_can($cap)) {
    $n = hf_la_new_count();
    if ($n > 0) {
      $menu .= sprintf(
        ' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
        $n,
        esc_html(number_format_i18n($n)),
        esc_html(sprintf(_n('%s new lead', '%s new leads', $n, 'hamersfix'), number_format_i18n($n)))
      );
    }
  }
  $hook = add_menu_page($title, $menu, $cap, HF_LEADS_PAGE, 'hf_la_render_page', 'dashicons-megaphone', 3);
  if ($hook) {
    $GLOBALS['hf_la_hook'] = $hook;
    add_action('load-' . $hook, 'hf_la_on_load');
  }
}

add_action('admin_enqueue_scripts', 'hf_la_enqueue');
function hf_la_enqueue($hook) {
  if (empty($GLOBALS['hf_la_hook']) || $hook !== $GLOBALS['hf_la_hook']) return;
  $rel  = 'assets/css/admin-leads.css';
  $dir  = defined('HF_DIR') ? HF_DIR : get_template_directory();
  $uri  = defined('HF_URI') ? HF_URI : get_template_directory_uri();
  $ver  = file_exists($dir . '/' . $rel) ? (string) filemtime($dir . '/' . $rel) : (defined('HF_VERSION') ? HF_VERSION : null);
  wp_enqueue_style('hf-admin-leads', $uri . '/' . $rel, [], $ver);
}

/** load-{hook}: handle list-table bulk actions and tidy the URL before output. */
function hf_la_on_load() {
  if (!current_user_can(hf_la_cap())) return;
  hf_la_ready();
  if (hf_la_detail_id() || hf_la_current_tab() !== 'leads') return;

  hf_la_process_bulk(); // redirects + exits when an action ran

  if (!empty($_GET['_wp_http_referer']) || isset($_GET['action']) || isset($_GET['action2'])) {
    $remove = ['_wp_http_referer', '_wpnonce', 'action', 'action2', 'ids', 'filter_action'];
    if (!empty($_GET['filter_action'])) $remove[] = 'paged'; // new filter → back to page 1
    $uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
    wp_safe_redirect(remove_query_arg($remove, $uri));
    exit;
  }
}

function hf_la_bulk_actions() {
  $out = [];
  foreach (hf_lead_statuses() as $slug => $label) {
    $out['status_' . $slug] = $slug === 'spam'
      ? __('Mark as spam', 'hamersfix')
      : sprintf(__('Set status: %s', 'hamersfix'), $label);
  }
  $out['delete'] = __('Delete permanently', 'hamersfix');
  return $out;
}

/** List-table bulk handler (nonce bulk-leads is printed by WP_List_Table). */
function hf_la_process_bulk() {
  if (!empty($_REQUEST['filter_action'])) return; // "Filter" button, not a bulk action
  $action = '';
  foreach (['action', 'action2'] as $k) {
    if (isset($_REQUEST[$k]) && is_string($_REQUEST[$k]) && $_REQUEST[$k] !== '-1' && $_REQUEST[$k] !== '') {
      $action = sanitize_key(wp_unslash($_REQUEST[$k]));
      break;
    }
  }
  if ($action === '' || !isset(hf_la_bulk_actions()[$action])) return;

  check_admin_referer('bulk-leads');
  hf_la_require_cap(hf_la_cap());

  $ids   = isset($_REQUEST['ids']) ? array_values(array_unique(array_filter(array_map('absint', (array) wp_unslash($_REQUEST['ids']))))) : [];
  $paged = isset($_REQUEST['paged']) ? absint($_REQUEST['paged']) : 0;
  $back  = hf_la_url(array_merge(hf_la_range_args(hf_la_range()), hf_la_list_state(), ['paged' => $paged > 1 ? $paged : '']));

  if (!$ids) hf_la_redirect($back, ['hf_notice' => 'none']);

  if ($action === 'delete') {
    $n = hf_la_delete_ids($ids);
    hf_la_redirect($back, ['hf_notice' => 'deleted', 'hf_n' => $n]);
  }
  $status = substr($action, strlen('status_'));
  $n      = hf_la_set_status_ids($ids, $status);
  hf_la_redirect($back, ['hf_notice' => 'status', 'hf_n' => $n, 'hf_st' => $status]);
}

/** Load WP_List_Table + our subclass and return a table for the current request. */
function hf_la_list_table(array $state, array $range) {
  if (!class_exists('WP_List_Table')) require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
  require_once __DIR__ . '/admin-list.php';
  return new HF_Leads_List_Table($state, $range);
}

function hf_la_render_page() {
  hf_la_require_cap(hf_la_cap());
  hf_la_ready();

  echo '<div class="wrap hf-leads">';

  $id = hf_la_detail_id();
  if ($id) {
    hf_la_render_detail($id);
    echo '</div>';
    return;
  }

  $tab   = hf_la_current_tab();
  $range = hf_la_range();

  $new     = hf_la_new_count();
  $actions = '';
  if ($tab === 'leads') {
    $export  = hf_la_post_url('hf_leads_export', array_merge(hf_la_range_args($range), hf_la_list_state()), 'hf_leads_export');
    $actions = sprintf(
      '<a href="%1$s" class="hf-btn"><span class="dashicons dashicons-download" aria-hidden="true"></span>%2$s</a>',
      esc_url($export),
      esc_html__('Export CSV', 'hamersfix')
    );
  }
  hf_la_page_head(
    __('Leads', 'hamersfix'),
    $new > 0
      ? sprintf(_n('%s new request is waiting for a call back', '%s new requests are waiting for a call back', $new, 'hamersfix'), number_format_i18n($new))
      : __('Requests from the website forms, where they come from and what visitors do on the site', 'hamersfix'),
    $actions
  );

  hf_la_render_notices();
  hf_la_render_tabs($tab, $range);
  if ($tab !== 'settings') hf_la_render_rangebar($tab, $range);

  switch ($tab) {
    case 'overview':  hf_la_tab_overview($range); break;
    case 'sources':   hf_la_tab_sources($range); break;
    case 'locations': hf_la_tab_locations($range); break;
    case 'devices':   hf_la_tab_devices($range); break;
    case 'services':  hf_la_tab_services($range); break;
    case 'calls':     hf_la_tab_calls($range); break;
    case 'behavior':  hf_la_tab_behavior($range); break;
    case 'funnel':    hf_la_tab_funnel($range); break;
    case 'settings':  hf_la_tab_settings(); break;
    default:          hf_la_tab_leads($range);
  }

  echo '</div>';
}

/**
 * Screen header: brand mark, title, one line of context, actions on the right.
 * The <hr class="wp-header-end"> tells WordPress where to drop admin notices.
 * @param string $actions_html pre-escaped HTML
 */
function hf_la_page_head($title, $sub = '', $actions_html = '') {
  printf(
    '<header class="hf-top"><div class="hf-top__brand"><span class="hf-top__logo dashicons dashicons-megaphone" aria-hidden="true"></span><div><h1 class="hf-top__title">%1$s</h1>%2$s</div></div>%3$s</header><hr class="wp-header-end">',
    esc_html($title),
    $sub !== '' ? '<p class="hf-top__sub">' . esc_html($sub) . '</p>' : '',
    $actions_html !== '' ? '<div class="hf-top__actions">' . $actions_html . '</div>' : ''
  );
}

/** Dashicon per tab. */
function hf_la_tab_icons() {
  return [
    'leads'     => 'dashicons-list-view',
    'overview'  => 'dashicons-chart-bar',
    'sources'   => 'dashicons-share',
    'locations' => 'dashicons-location',
    'devices'   => 'dashicons-smartphone',
    'services'  => 'dashicons-admin-tools',
    'calls'     => 'dashicons-phone',
    'behavior'  => 'dashicons-visibility',
    'funnel'    => 'dashicons-filter',
    'settings'  => 'dashicons-admin-generic',
  ];
}

function hf_la_render_tabs($current, array $range) {
  $icons = hf_la_tab_icons();
  $new   = hf_la_new_count();
  echo '<nav class="hf-nav" aria-label="' . esc_attr__('Leads sections', 'hamersfix') . '">';
  foreach (hf_la_tabs() as $slug => $label) {
    if ($slug === 'settings' && !current_user_can(hf_la_admin_cap())) continue;
    $args = $slug === 'settings'
      ? ['tab' => 'settings']
      : array_merge(['tab' => $slug === 'leads' ? '' : $slug], hf_la_range_args($range));
    $on = $slug === $current;
    printf(
      '<a href="%1$s" class="hf-nav__link hf-nav__link--%2$s%3$s"%4$s><span class="dashicons %5$s" aria-hidden="true"></span>%6$s%7$s</a>',
      esc_url(hf_la_url($args)),
      esc_attr($slug),
      $on ? ' is-active' : '',
      $on ? ' aria-current="page"' : '',
      esc_attr(isset($icons[$slug]) ? $icons[$slug] : 'dashicons-marker'),
      esc_html($label),
      ($slug === 'leads' && $new > 0)
        ? sprintf('<span class="hf-nav__count" title="%1$s">%2$s</span>', esc_attr(sprintf(_n('%s new lead', '%s new leads', $new, 'hamersfix'), number_format_i18n($new))), esc_html(number_format_i18n($new)))
        : ''
    );
  }
  echo '</nav>';
}

/** Shared date-range control (presets + custom from–to). */
function hf_la_render_rangebar($tab, array $range) {
  $keep = ['tab' => $tab === 'leads' ? '' : $tab];
  if ($tab === 'leads') $keep = array_merge($keep, hf_la_list_state());

  echo '<div class="hf-rangebar">';
  echo '<div class="hf-seg" role="group" aria-label="' . esc_attr__('Date range', 'hamersfix') . '">';
  foreach (hf_la_range_presets() as $k => $label) {
    $on   = $range['key'] === $k;
    $args = array_merge($keep, $k === '30d' ? [] : ['range' => $k]);
    printf(
      '<a class="hf-seg__btn%1$s" href="%2$s"%3$s>%4$s</a>',
      $on ? ' is-active' : '',
      esc_url(hf_la_url($args)),
      $on ? ' aria-current="true"' : '',
      esc_html($label)
    );
  }
  echo '</div>';

  printf('<form method="get" class="hf-custom%s" action="%s">', $range['key'] === 'custom' ? ' is-active' : '', esc_url(admin_url('admin.php')));
  printf('<input type="hidden" name="page" value="%s">', esc_attr(HF_LEADS_PAGE));
  foreach ($keep as $k => $v) {
    if ($v === '') continue;
    printf('<input type="hidden" name="%1$s" value="%2$s">', esc_attr($k), esc_attr($v));
  }
  echo '<input type="hidden" name="range" value="custom">';
  $today = current_time('Y-m-d');
  $from  = $range['from']; // prefilled with the active preset's bounds ('' for All time)
  $to    = $range['to'];
  printf(
    '<span class="hf-custom__label">%1$s</span>
     <label class="screen-reader-text" for="hf-range-from">%2$s</label><input type="date" id="hf-range-from" name="from" value="%3$s" max="%4$s">
     <span aria-hidden="true">–</span>
     <label class="screen-reader-text" for="hf-range-to">%5$s</label><input type="date" id="hf-range-to" name="to" value="%6$s" max="%4$s">
     <button type="submit" class="button">%7$s</button>',
    esc_html__('Custom', 'hamersfix'),
    esc_html__('From date', 'hamersfix'),
    esc_attr($from),
    esc_attr($today),
    esc_html__('To date', 'hamersfix'),
    esc_attr($to),
    esc_html__('Apply', 'hamersfix')
  );
  echo '</form>';

  $scope = in_array($tab, ['behavior', 'funnel'], true)
    ? __('times in %s · logged-in editors and bots are not tracked', 'hamersfix')
    : __('times in %s · spam excluded', 'hamersfix');
  printf(
    '<p class="hf-rangebar__span"><strong>%1$s</strong> <span class="hf-muted">· %2$s</span></p>',
    esc_html($range['span']),
    esc_html(sprintf($scope, hf_la_tz_label()))
  );
  echo '</div>';
}

/** Leads tab (list table). */
function hf_la_tab_leads(array $range) {
  $state = hf_la_list_state();
  $table = hf_la_list_table($state, $range);
  $table->prepare_items();
  $table->views();

  $confirm = 'var s=event.submitter;if(s&&s.name==="filter_action")return true;'
           . 'var a=this.elements.action,b=this.elements.action2,v=(a&&a.value!=="-1")?a.value:(b?b.value:"");'
           . 'return v!=="delete"||confirm(' . wp_json_encode(__('Delete the selected leads permanently? This cannot be undone.', 'hamersfix')) . ');';

  printf('<form method="get" class="hf-list-form" action="%1$s" onsubmit="%2$s">', esc_url(admin_url('admin.php')), esc_attr($confirm));
  printf('<input type="hidden" name="page" value="%s">', esc_attr(HF_LEADS_PAGE));
  $hidden = array_merge(hf_la_range_args($range), [
    'lead_status' => $state['lead_status'],
    'orderby'     => $state['orderby'],
    'order'       => $state['order'],
  ]);
  foreach ($hidden as $k => $v) {
    if ($v === '') continue;
    printf('<input type="hidden" name="%1$s" value="%2$s">', esc_attr($k), esc_attr($v));
  }
  // The search button is named filter_action (first submit in the form, so also the Enter-key
  // default): searching never triggers a selected bulk action and always resets to page 1.
  printf(
    '<p class="search-box"><label class="screen-reader-text" for="hf-lead-search">%1$s</label><input type="search" id="hf-lead-search" name="s" value="%2$s" placeholder="%3$s"> <input type="submit" name="filter_action" class="button" value="%4$s"></p>',
    esc_html__('Search leads', 'hamersfix'),
    esc_attr($state['s']),
    esc_attr__('Name, phone, address, issue…', 'hamersfix'),
    esc_attr__('Search leads', 'hamersfix')
  );
  $table->display();
  echo '</form>';
}
