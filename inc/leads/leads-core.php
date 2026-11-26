<?php
/**
 * HamersFix — Leads: storage, settings and classification helpers.
 *
 * Two custom tables (created/updated with dbDelta, versioned by
 * HF_LEADS_DB_VERSION):
 *   {prefix}hf_leads        — one row per form submission
 *   {prefix}hf_lead_events  — lightweight events (phone-number clicks)
 *
 * Everything the admin "Leads" screens and the front-end form need to agree
 * on lives here: the service list, status list, channel labels, the settings
 * option, and the helpers that turn raw request data into a lead row
 * (ZIP → city, user agent → device/OS/browser, UTM/click IDs → channel).
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

define('HF_LEADS_DB_VERSION', '3'); // v3: site-behaviour events + visitor/session ids

/* ----------------------------------------------------------------
 * Tables
 * ---------------------------------------------------------------- */

function hf_leads_table()  { global $wpdb; return $wpdb->prefix . 'hf_leads'; }
function hf_events_table() { global $wpdb; return $wpdb->prefix . 'hf_lead_events'; }

/** Create / upgrade the tables when the stored schema version is behind. */
function hf_leads_maybe_install() {
  if (get_option('hf_leads_db_v') === HF_LEADS_DB_VERSION) return;

  global $wpdb;
  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  $charset = $wpdb->get_charset_collate();
  $leads   = hf_leads_table();
  $events  = hf_events_table();

  // dbDelta is picky: two spaces after PRIMARY KEY, one field per line.
  dbDelta("CREATE TABLE {$leads} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  updated_at datetime NULL,
  status varchar(20) NOT NULL DEFAULT 'new',
  name varchar(120) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  email varchar(160) NOT NULL DEFAULT '',
  address varchar(255) NOT NULL DEFAULT '',
  zip varchar(10) NOT NULL DEFAULT '',
  city varchar(80) NOT NULL DEFAULT '',
  in_area tinyint(1) NULL,
  service varchar(40) NOT NULL DEFAULT '',
  message text NULL,
  form_location varchar(40) NOT NULL DEFAULT '',
  page_url varchar(255) NOT NULL DEFAULT '',
  page_title varchar(191) NOT NULL DEFAULT '',
  landing_page varchar(255) NOT NULL DEFAULT '',
  referrer varchar(255) NOT NULL DEFAULT '',
  channel varchar(30) NOT NULL DEFAULT 'direct',
  utm_source varchar(191) NOT NULL DEFAULT '',
  utm_medium varchar(191) NOT NULL DEFAULT '',
  utm_campaign varchar(191) NOT NULL DEFAULT '',
  utm_term varchar(191) NOT NULL DEFAULT '',
  utm_content varchar(191) NOT NULL DEFAULT '',
  click_id varchar(191) NOT NULL DEFAULT '',
  click_id_type varchar(12) NOT NULL DEFAULT '',
  device varchar(10) NOT NULL DEFAULT '',
  os varchar(30) NOT NULL DEFAULT '',
  browser varchar(30) NOT NULL DEFAULT '',
  user_agent varchar(255) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  notes text NULL,
  visitor_id varchar(40) NOT NULL DEFAULT '',
  session_id varchar(40) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY visitor_id (visitor_id),
  KEY status (status),
  KEY service (service),
  KEY channel (channel),
  KEY city (city),
  KEY status_created (status,created_at)
) {$charset};");

  dbDelta("CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'call_click',
  location varchar(40) NOT NULL DEFAULT '',
  label varchar(191) NOT NULL DEFAULT '',
  value int(11) NULL,
  page_url varchar(255) NOT NULL DEFAULT '',
  page_title varchar(191) NOT NULL DEFAULT '',
  page_type varchar(30) NOT NULL DEFAULT '',
  visitor_id varchar(40) NOT NULL DEFAULT '',
  session_id varchar(40) NOT NULL DEFAULT '',
  channel varchar(30) NOT NULL DEFAULT 'direct',
  utm_source varchar(191) NOT NULL DEFAULT '',
  utm_campaign varchar(191) NOT NULL DEFAULT '',
  click_id_type varchar(12) NOT NULL DEFAULT '',
  device varchar(10) NOT NULL DEFAULT '',
  os varchar(30) NOT NULL DEFAULT '',
  browser varchar(30) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY type (type),
  KEY type_created (type,created_at),
  KEY session_id (session_id),
  KEY visitor_id (visitor_id)
) {$charset};");

  update_option('hf_leads_db_v', HF_LEADS_DB_VERSION, true);
}
add_action('after_switch_theme', 'hf_leads_maybe_install');
add_action('admin_init', 'hf_leads_maybe_install');

/* ----------------------------------------------------------------
 * Vocabularies (stored as slugs, displayed as English labels)
 * ---------------------------------------------------------------- */

/** @return array slug => label. Order = order in the form dropdown. */
function hf_lead_services() {
  return [
    'fridge'        => 'Refrigerator',
    'washer'        => 'Washer',
    'dryer'         => 'Dryer',
    'dishwasher'    => 'Dishwasher',
    'oven'          => 'Oven / Range',
    'cooktop'       => 'Cooktop',
    'deep-cleaning' => 'Appliance deep cleaning',
    'air-vent'      => 'Air / dryer vent cleaning',
    'commercial'    => 'Commercial equipment',
    'other'         => 'Other / not sure',
  ];
}

/** @return array slug => label. */
function hf_lead_statuses() {
  return [
    'new'       => 'New',
    'contacted' => 'Contacted',
    'booked'    => 'Booked',
    'completed' => 'Completed',
    'lost'      => 'Lost',
    'spam'      => 'Spam',
  ];
}

/** @return array slug => label. */
function hf_lead_channels() {
  return [
    'google_ads'  => 'Google Ads',
    'bing_ads'    => 'Microsoft Ads',
    'paid_social' => 'Paid Social',
    'other_paid'  => 'Other Paid',
    'organic'     => 'Organic Search',
    'social'      => 'Social',
    'email'       => 'Email',
    'referral'    => 'Referral',
    'campaign'    => 'Other Campaign (UTM)',
    'direct'      => 'Direct',
  ];
}

/** @return array slug => label. Where on the site the form was submitted. */
function hf_lead_form_locations() {
  return [
    'hero'    => 'Hero form',
    'footer'  => 'Pre-footer form',
    'contact' => 'Contact page form',
  ];
}

/**
 * Site-behaviour event types stored in {prefix}hf_lead_events.type.
 * Column meaning per type: location / label / value.
 * @return array slug => English label
 */
function hf_event_types() {
  return [
    'page_view'       => 'Page view',            // location: page type · label: page title
    'page_engagement' => 'Time on page',         // value: engaged seconds for one page view
    'scroll_depth'    => 'Scroll depth',         // value: 25 / 50 / 75 / 100 (%)
    'section_view'    => 'Section seen',         // location: section key · label: heading
    'nav_click'       => 'Navigation click',     // location: header|mega|drawer|footer|breadcrumb|content · label: link text
    'cta_click'       => 'Button click',         // location: button position · label: button text
    'call_click'      => 'Phone click',          // location: position of the number
    'email_click'     => 'Email click',          // location: position
    'outbound_click'  => 'External link click',  // label: host + path
    'menu_open'       => 'Menu opened',          // label: services|maintenance|about|drawer
    'faq_open'        => 'FAQ opened',           // label: question
    'zip_check'       => 'ZIP coverage check',   // location: covered|not_covered|invalid · label: ZIP
    'form_zip'        => 'ZIP typed in form',    // location: in_area|out_of_area · label: ZIP
    'form_start'      => 'Form started',         // location: hero|footer|contact · label: preselected service
    'service_select'  => 'Appliance chosen',     // location: form location · label: service slug
    'form_error'      => 'Form error',           // location: form location · label: invalid fields
    'form_abandon'    => 'Form abandoned',       // location: form location · value: fields filled · label: last field
    'lead_submit'     => 'Lead submitted',       // location: form location · label: service slug
    'copy'            => 'Text copied',          // label: phone|email|text
  ];
}

/** Rows older than this many days are deleted daily (0 = keep forever). Leads are never auto-deleted. */
function hf_events_retention_days() {
  $d = (int) hf_leads_settings('events_retention_days');
  return $d > 0 ? $d : 0;
}

add_action('init', function () {
  if (!wp_next_scheduled('hf_events_cleanup')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hf_events_cleanup');
});
add_action('hf_events_cleanup', function () {
  $days = hf_events_retention_days();
  if (!$days) return;
  global $wpdb;
  $cut = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
  // Batched so a large backlog never locks the table for long.
  for ($i = 0; $i < 50; $i++) {
    $n = $wpdb->query($wpdb->prepare('DELETE FROM ' . hf_events_table() . ' WHERE created_at < %s LIMIT 5000', $cut));
    if (!$n) break;
  }
});

function hf_lead_label($vocab, $slug) {
  $map = call_user_func('hf_lead_' . $vocab);
  return isset($map[$slug]) ? $map[$slug] : ($slug !== '' ? ucwords(str_replace(['-', '_'], ' ', $slug)) : '—');
}

/* ----------------------------------------------------------------
 * Settings (option hf_leads_settings; edited on Leads → Settings)
 * ---------------------------------------------------------------- */

function hf_leads_settings_defaults() {
  return [
    'notify_enabled' => 1,
    'notify_emails'  => '', // empty → Theme Settings email (service@…)
    'ga4_id'         => '', // G-XXXXXXX
    'gtm_id'         => '', // GTM-XXXXXXX
    'ads_id'         => '', // AW-XXXXXXXXX
    'ads_label_lead' => '', // conversion label for form submissions
    'ads_label_call' => '', // conversion label for phone clicks
    'consent_text'   => 'By submitting this form, you agree to receive service-related calls and text messages from HamersFix about your request (appointment updates, technician ETA, and service follow-ups). Message frequency may vary. Message and data rates may apply. Reply STOP to opt out, HELP for help.',
    'terms_url'      => '',
    'success_text'   => 'Thanks! Your request is in. Our dispatcher will call you shortly to confirm your visit.',
    'track_enabled'         => 1,   // record site-behaviour events (page views, clicks, scroll, forms…)
    'events_retention_days' => 365, // delete behaviour events older than this (0 = keep forever)
    'clarity_id'            => '',  // Microsoft Clarity project ID — session recordings & heatmaps
  ];
}

/** Merged settings, or a single key. */
function hf_leads_settings($key = null) {
  static $s = null;
  if ($s === null) {
    $saved = get_option('hf_leads_settings', []);
    $s = array_merge(hf_leads_settings_defaults(), is_array($saved) ? $saved : []);
  }
  if ($key === null) return $s;
  return isset($s[$key]) ? $s[$key] : '';
}

/** Recipient list for new-lead notifications. */
function hf_leads_notify_recipients() {
  $raw = (string) hf_leads_settings('notify_emails');
  $out = [];
  foreach (preg_split('/[\s,;]+/', $raw) as $e) {
    $e = sanitize_email($e);
    if ($e && is_email($e)) $out[] = $e;
  }
  if (!$out) {
    $fallback = function_exists('hf_email') ? hf_email() : get_option('admin_email');
    if (is_email($fallback)) $out[] = $fallback;
  }
  return array_values(array_unique($out));
}

/* ----------------------------------------------------------------
 * Classification helpers
 * ---------------------------------------------------------------- */

/** ZIP → city map from Theme Settings → Service ZIPs. */
function hf_leads_zip_city_map() {
  static $map = null;
  if ($map !== null) return $map;
  $map = [];
  foreach (hf_get_service_zips() as $row) {
    $city = trim((string) $row['city']);
    foreach (preg_split('/[,\s]+/', (string) $row['zips']) as $z) {
      if (preg_match('/^\d{5}$/', $z)) $map[$z] = $city;
    }
  }
  return $map;
}

/**
 * Resolve ZIP / city / in-area from what the visitor typed ("30680",
 * "123 Main St, Winder GA 30680", "Winder").
 * @return array [zip, city, in_area (1|0|null)]
 */
function hf_leads_resolve_location($address) {
  $address = (string) $address;
  $map     = hf_leads_zip_city_map();
  $zip     = '';
  if (preg_match_all('/\b(\d{5})(?:-\d{4})?\b/', $address, $m)) {
    $zip = end($m[1]); // the ZIP is normally the last 5-digit group
  }
  if ($zip !== '') {
    if (isset($map[$zip])) return [$zip, $map[$zip], 1];
    return [$zip, '', 0];
  }
  // No ZIP: try to spot a served city name.
  foreach (array_unique(array_values($map)) as $city) {
    if ($city !== '' && stripos($address, $city) !== false) return ['', $city, 1];
  }
  return ['', '', null];
}

/** @return array [device, os, browser] from a user-agent string (+ optional JS hint). */
function hf_leads_parse_ua($ua, $hint = '') {
  $ua = (string) $ua;

  if ($hint === 'tablet' || preg_match('/iPad|Tablet|PlayBook|Silk|Kindle|(Android(?!.*Mobile))/i', $ua)) {
    $device = 'tablet';
  } elseif (preg_match('/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|Opera Mini/i', $ua)) {
    $device = 'mobile';
  } else {
    $device = 'desktop';
  }

  if (preg_match('/iPhone|iPad|iPod/i', $ua) || ($hint === 'tablet' && stripos($ua, 'Macintosh') !== false)) $os = 'iOS';
  elseif (stripos($ua, 'Android') !== false) $os = 'Android';
  elseif (stripos($ua, 'CrOS') !== false)    $os = 'ChromeOS';
  elseif (stripos($ua, 'Windows') !== false) $os = 'Windows';
  elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) $os = 'macOS';
  elseif (stripos($ua, 'Linux') !== false)   $os = 'Linux';
  else $os = 'Other';

  if (preg_match('/Edg(e|A|iOS)?\//', $ua))           $browser = 'Edge';
  elseif (stripos($ua, 'SamsungBrowser') !== false)   $browser = 'Samsung Internet';
  elseif (preg_match('/OPR\/|Opera/', $ua))           $browser = 'Opera';
  elseif (preg_match('/FBAN|FBAV|Instagram/', $ua))   $browser = 'In-app (Meta)';
  elseif (preg_match('/CriOS|Chrome\//', $ua))        $browser = 'Chrome';
  elseif (preg_match('/FxiOS|Firefox\//', $ua))       $browser = 'Firefox';
  elseif (stripos($ua, 'Safari') !== false)           $browser = 'Safari';
  else $browser = 'Other';

  return [$device, $os, $browser];
}

/**
 * Marketing channel from attribution data.
 * @param array $a keys: utm_source, utm_medium, click_id_type, referrer
 */
function hf_leads_classify_channel(array $a) {
  $src   = strtolower(isset($a['utm_source']) ? $a['utm_source'] : '');
  $med   = strtolower(isset($a['utm_medium']) ? $a['utm_medium'] : '');
  $cid   = strtolower(isset($a['click_id_type']) ? $a['click_id_type'] : '');
  $ref   = strtolower(isset($a['referrer']) ? $a['referrer'] : '');
  $paid  = (bool) preg_match('/^(cpc|ppc|paid|paidsearch|paid_search|paid-search|sem|display|cpm|ads?)$/', $med);

  if (in_array($cid, ['gclid', 'gbraid', 'wbraid'], true)) return 'google_ads';
  if ($paid && strpos($src, 'google') !== false)            return 'google_ads';
  if ($cid === 'msclkid' || ($paid && preg_match('/bing|microsoft/', $src))) return 'bing_ads';
  if ($paid && preg_match('/facebook|instagram|meta|fb|ig|tiktok|nextdoor/', $src)) return 'paid_social';
  if ($paid) return 'other_paid';
  if ($med === 'email' || $med === 'newsletter') return 'email';
  if ($src !== '' && preg_match('/^(social|social-media|organic_social)$/', $med)) return 'social';
  if ($src !== '') return 'campaign';
  if ($cid === 'fbclid') return 'social';

  if ($ref !== '') {
    $host = (string) wp_parse_url($ref, PHP_URL_HOST);
    $own  = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
    if ($host === '' || $host === $own) return 'direct';
    if (preg_match('/(^|\.)(google|bing|yahoo|duckduckgo|ecosia|baidu|yandex|search\.brave)\./', $host)) return 'organic';
    if (preg_match('/(^|\.)(facebook|instagram|t\.co|twitter|x\.com|linkedin|nextdoor|pinterest|reddit|tiktok|youtube)\b/', $host)) return 'social';
    return 'referral';
  }
  return 'direct';
}

/** Anonymised visitor IP (last IPv4 octet / last 80 IPv6 bits zeroed). */
function hf_leads_anon_ip() {
  $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
  if (function_exists('wp_privacy_anonymize_ip')) return (string) wp_privacy_anonymize_ip($ip);
  return $ip;
}

/** Digits-only US phone → "(770) 601-4241"; anything else returned trimmed. */
function hf_leads_format_phone($raw) {
  $d = preg_replace('/\D+/', '', (string) $raw);
  if (strlen($d) === 11 && $d[0] === '1') $d = substr($d, 1);
  if (strlen($d) === 10) return sprintf('(%s) %s-%s', substr($d, 0, 3), substr($d, 3, 3), substr($d, 6));
  return trim((string) $raw);
}

/** Truncate to a column width without breaking multibyte characters. */
function hf_leads_clip($s, $len) {
  $s = trim((string) $s);
  return function_exists('mb_substr') ? mb_substr($s, 0, $len) : substr($s, 0, $len);
}

/* ----------------------------------------------------------------
 * Writes
 * ---------------------------------------------------------------- */

/** Insert a lead row. @return int|false new id */
function hf_lead_insert(array $row) {
  global $wpdb;
  hf_leads_maybe_install();
  $row['created_at'] = current_time('mysql', true); // UTC
  $ok = $wpdb->insert(hf_leads_table(), $row);
  return $ok ? (int) $wpdb->insert_id : false;
}

/** Insert an event row. @return bool */
function hf_lead_event_insert(array $row) {
  global $wpdb;
  hf_leads_maybe_install();
  $row['created_at'] = current_time('mysql', true);
  return (bool) $wpdb->insert(hf_events_table(), $row);
}

/** Convert a stored UTC datetime to site time for display. */
function hf_leads_local_time($utc, $format = 'M j, Y g:i A') {
  if (!$utc) return '';
  return get_date_from_gmt($utc, $format);
}
