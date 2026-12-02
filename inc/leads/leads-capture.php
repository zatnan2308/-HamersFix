<?php
/**
 * HamersFix — Leads: public endpoints.
 *
 *   admin-ajax.php?action=hf_submit_lead  — "Request service" form
 *   admin-ajax.php?action=hf_track_call   — phone-number click beacon
 *
 * No WordPress nonce on purpose: pages are served from the LiteSpeed page
 * cache, so a nonce baked into the HTML would expire and silently break the
 * form. Spam is handled with a honeypot field, a JS-only token, a minimum
 * fill time and a per-IP rate limit instead.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

add_action('wp_ajax_hf_submit_lead', 'hf_ajax_submit_lead');
add_action('wp_ajax_nopriv_hf_submit_lead', 'hf_ajax_submit_lead');
add_action('wp_ajax_hf_track_call', 'hf_ajax_track_call');
add_action('wp_ajax_nopriv_hf_track_call', 'hf_ajax_track_call');

/** Read a POST string (unslashed, sanitized, clipped). */
function hf_leads_post($key, $len = 191, $multiline = false) {
  $v = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
  if (is_array($v)) return '';
  $v = $multiline ? sanitize_textarea_field($v) : sanitize_text_field($v);
  return hf_leads_clip($v, $len);
}

/** Attribution payload posted by lead-form.js (JSON in "attr"). */
function hf_leads_post_attr() {
  $raw  = isset($_POST['attr']) ? wp_unslash($_POST['attr']) : '';
  $data = is_string($raw) ? json_decode($raw, true) : null;
  if (!is_array($data)) $data = [];
  $keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'click_id', 'click_id_type', 'referrer', 'landing_page'];
  $out  = [];
  foreach ($keys as $k) {
    $v = isset($data[$k]) && is_scalar($data[$k]) ? (string) $data[$k] : '';
    $out[$k] = in_array($k, ['referrer', 'landing_page'], true)
      ? hf_leads_clip(esc_url_raw($v), 255)
      : hf_leads_clip(sanitize_text_field($v), 191);
  }
  if (!in_array($out['click_id_type'], ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid'], true)) {
    $out['click_id_type'] = '';
    $out['click_id'] = '';
  }
  return $out;
}

/**
 * Per-IP fixed-window rate limit: at most $max hits per $window seconds.
 * The window's end is stored with the counter, so a hit never extends it —
 * a slow steady stream (one beacon every few minutes) is not locked out.
 * @return bool true when allowed
 */
function hf_leads_rate_ok($bucket, $max, $window) {
  $key = 'hf_rl_' . $bucket . '_' . md5(hf_leads_anon_ip() . '|' . (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''));
  $now = time();
  $st  = get_transient($key);
  if (!is_array($st) || !isset($st['n'], $st['exp']) || (int) $st['exp'] <= $now) {
    $st = ['n' => 0, 'exp' => $now + (int) $window];
  }
  if ((int) $st['n'] >= $max) return false;
  $st['n'] = (int) $st['n'] + 1;
  set_transient($key, $st, max(1, (int) $st['exp'] - $now));
  return true;
}

/**
 * Id of an identical request (same phone, appliance and text) from the last
 * 10 minutes, or 0. Catches double taps, retries after a slow connection and
 * the Back button on the thank-you page — without it each retry would create
 * another lead and another email.
 */
function hf_leads_recent_duplicate($phone, $service, $message) {
  global $wpdb;
  hf_leads_maybe_install();
  return (int) $wpdb->get_var($wpdb->prepare(
    'SELECT id FROM ' . hf_leads_table() . ' WHERE created_at >= %s AND phone = %s AND service = %s AND message = %s ORDER BY id DESC LIMIT 1',
    gmdate('Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS),
    $phone,
    $service,
    $message
  ));
}

/** What the browser needs after a successful request. */
function hf_leads_success_payload($id, $service, $channel, $where) {
  return [
    'message'  => hf_leads_settings('success_text'),
    'lead'     => ['id' => (int) $id, 'service' => $service, 'channel' => $channel, 'location' => $where],
    'redirect' => function_exists('hf_thanks_url') ? hf_thanks_url() : '', // '' → the form shows its inline "received" state
  ];
}

function hf_ajax_submit_lead() {
  nocache_headers();

  // --- bot checks: honeypot, JS token, minimum fill time ---------------
  $honeypot = isset($_POST['hf_hp']) ? trim((string) wp_unslash($_POST['hf_hp'])) : '';
  $js_token = isset($_POST['hf_js']) ? (string) wp_unslash($_POST['hf_js']) : '';
  $elapsed  = isset($_POST['hf_t']) ? (int) $_POST['hf_t'] : 0;
  if ($honeypot !== '' || $js_token !== '1') {
    // Pretend success so bots learn nothing; nothing is stored.
    wp_send_json_success(['message' => hf_leads_settings('success_text')]);
  }
  // Filled in under ~1.5 s (autofill + instant submit, or a script): keep it,
  // but file it under Spam for a human to review instead of dropping it.
  $too_fast = $elapsed < 1500;

  if (!hf_leads_rate_ok('lead', 6, 10 * MINUTE_IN_SECONDS)) {
    wp_send_json_error(['message' => __('Too many requests from this device. Please call us instead.', 'hamersfix')], 429);
  }

  // --- fields -----------------------------------------------------------
  // A page opened before the form changed still posts the old fields (one "name", one
  // "address or ZIP" box). Those requests are accepted as they are — never lose a lead.
  $legacy   = !isset($_POST['first_name']) && isset($_POST['name']);
  $first    = hf_leads_post('first_name', 60);
  $last     = hf_leads_post('last_name', 60);
  $phone    = hf_leads_post('phone', 40);
  $address  = hf_leads_post('address', 255);
  $zip_in   = hf_leads_post('zip', 10);
  $service  = sanitize_key(hf_leads_post('service', 40));
  $info     = hf_leads_post('appliance_info', 160);
  $pref_d   = hf_leads_post('pref_date', 10);
  $pref_t   = sanitize_key(hf_leads_post('pref_time', 20));
  $message  = hf_leads_post('message', 2000, true);
  $location = sanitize_key(hf_leads_post('form_location', 40));

  $errors = [];
  if ($legacy) {
    $name = hf_leads_post('name', 120);
    if (strlen($name) < 2) $errors['name'] = __('Please enter your name.', 'hamersfix');
    $parts = preg_split('/\s+/', $name, 2);
    $first = hf_leads_clip($parts[0], 60);
    $last  = isset($parts[1]) ? hf_leads_clip($parts[1], 60) : '';
    if (strlen($address) < 3) $errors['address'] = __('Please enter your address or ZIP code.', 'hamersfix');
  } else {
    if (strlen($first) < 2) $errors['first_name'] = __('Please enter your first name.', 'hamersfix');
    if (strlen($last) < 2)  $errors['last_name']  = __('Please enter your last name.', 'hamersfix');
    $name = hf_leads_clip(trim($first . ' ' . $last), 120);
    if (!preg_match('/^\d{5}(-?\d{4})?$/', $zip_in)) $errors['zip'] = __('Please enter your 5-digit ZIP code.', 'hamersfix');
    $zip_in = substr($zip_in, 0, 5);
    if (strlen($address) < 5) $errors['address'] = __('Please enter your street address.', 'hamersfix');
  }
  $digits = preg_replace('/\D+/', '', $phone);
  if (strlen($digits) === 11 && $digits[0] === '1') $digits = substr($digits, 1);
  if (strlen($digits) !== 10) $errors['phone'] = __('Please enter a valid 10-digit phone number.', 'hamersfix');
  if (!isset(hf_lead_services()[$service])) $errors['service'] = __('Please choose an appliance.', 'hamersfix');
  if (strlen($message) < 3) $errors['message'] = __('Please describe the issue.', 'hamersfix');

  // Preferred visit — a wish, both parts optional. A day in the past or far ahead is a typo.
  if (!isset(hf_lead_time_windows()[$pref_t])) $pref_t = '';
  if ($pref_d !== '') {
    $day   = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $pref_d, $dm) && checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1]);
    $today = wp_date('Y-m-d');
    if (!$day || $pref_d < $today || $pref_d > wp_date('Y-m-d', time() + 120 * DAY_IN_SECONDS)) {
      $errors['pref_date'] = __('Please pick a day from today onwards.', 'hamersfix');
    }
  }
  if ($errors) {
    wp_send_json_error(['message' => __('Please check the highlighted fields.', 'hamersfix'), 'fields' => $errors], 422);
  }
  if (!isset(hf_lead_form_locations()[$location])) $location = 'footer';

  // --- the same request again (double tap / retry / Back button) --------
  $phone_fmt = hf_leads_format_phone($digits);
  $dup       = hf_leads_recent_duplicate($phone_fmt, $service, $message);
  if ($dup) {
    wp_send_json_success(hf_leads_success_payload($dup, $service, '', $location) + ['duplicate' => true]);
  }

  // --- context ----------------------------------------------------------
  $attr = hf_leads_post_attr();
  // The ZIP box decides the area; the old single box is parsed as before.
  list($zip, $city, $in_area) = hf_leads_resolve_location($legacy ? $address : $zip_in);
  $ua   = isset($_SERVER['HTTP_USER_AGENT']) ? (string) wp_unslash($_SERVER['HTTP_USER_AGENT']) : '';
  list($device, $os, $browser) = hf_leads_parse_ua($ua, sanitize_key(hf_leads_post('device_hint', 10)));

  $row = [
    'status'        => $too_fast ? 'spam' : 'new',
    'name'          => $name,
    'first_name'    => $first,
    'last_name'     => $last,
    'phone'         => $phone_fmt,
    'address'       => $address,
    'zip'           => $zip,
    'city'          => $city,
    'in_area'       => $in_area,
    'service'       => $service,
    'appliance_info' => $info,
    'pref_date'     => $pref_d,
    'pref_time'     => $pref_t,
    'message'       => $message,
    'form_location' => $location,
    'page_url'      => hf_leads_clip(esc_url_raw(hf_leads_post('page_url', 255)), 255),
    'page_title'    => hf_leads_post('page_title', 191),
    'landing_page'  => $attr['landing_page'],
    'referrer'      => $attr['referrer'],
    'channel'       => hf_leads_classify_channel($attr),
    'utm_source'    => $attr['utm_source'],
    'utm_medium'    => $attr['utm_medium'],
    'utm_campaign'  => $attr['utm_campaign'],
    'utm_term'      => $attr['utm_term'],
    'utm_content'   => $attr['utm_content'],
    'click_id'      => $attr['click_id'],
    'click_id_type' => $attr['click_id_type'],
    'device'        => $device,
    'os'            => $os,
    'browser'       => $browser,
    'user_agent'    => hf_leads_clip($ua, 255),
    'ip'            => hf_leads_anon_ip(),
    // Links the lead to the visitor's on-site journey (events table).
    'visitor_id'    => hf_events_clean_id(hf_leads_post('vid', 40)),
    'session_id'    => hf_events_clean_id(hf_leads_post('sid', 40)),
  ];
  if ($in_area === null) unset($row['in_area']); // keep NULL = unknown
  if ($pref_d === '') unset($row['pref_date']);  // keep NULL = no day picked

  $id = hf_lead_insert($row);
  if (!$id) {
    wp_send_json_error(['message' => __('Sorry, something went wrong. Please call us — we answer during business hours.', 'hamersfix')], 500);
  }

  if (!$too_fast) {
    hf_leads_notify($id, $row);
    do_action('hf_lead_created', $id, $row);
  }

  wp_send_json_success(hf_leads_success_payload($id, $service, $row['channel'], $location));
}

/** Email the new lead to the configured recipients (plain text). */
function hf_leads_notify($id, array $row) {
  if (!hf_leads_settings('notify_enabled')) return;
  $to = hf_leads_notify_recipients();
  if (!$to) return;

  $service = hf_lead_label('services', $row['service']);
  $where   = $row['city'] !== '' ? $row['city'] : ($row['zip'] !== '' ? 'ZIP ' . $row['zip'] : 'unknown area');
  if (isset($row['in_area']) && $row['in_area'] === 0) $where .= ' (outside service area)';
  $channel = hf_lead_label('channels', $row['channel']);

  $subject = sprintf('New lead: %s — %s — %s', $service, $where, $channel);
  $lines = [
    'New service request from the website.',
    '',
    'Name:      ' . $row['name'],
    'Phone:     ' . $row['phone'],
    'Address:   ' . hf_lead_address_line($row),
    'Area:      ' . $where,
    'Appliance: ' . $service . (!empty($row['appliance_info']) ? ' — ' . $row['appliance_info'] : ''),
    'Preferred: ' . hf_lead_pref_label($row),
    '',
    'Issue:',
    $row['message'],
    '',
    '— Where it came from —',
    'Source:    ' . $channel . ($row['utm_campaign'] !== '' ? ' / campaign: ' . $row['utm_campaign'] : ''),
    'Keyword:   ' . ($row['utm_term'] !== '' ? $row['utm_term'] : '—'),
    'Form:      ' . hf_lead_label('form_locations', $row['form_location']) . ' on ' . ($row['page_title'] !== '' ? $row['page_title'] : $row['page_url']),
    'Page:      ' . $row['page_url'],
    'Landing:   ' . ($row['landing_page'] !== '' ? $row['landing_page'] : '—'),
    'Device:    ' . ucfirst($row['device']) . ' · ' . $row['os'] . ' · ' . $row['browser'],
    '',
    'Open in admin: ' . admin_url('admin.php?page=hf-leads&lead=' . (int) $id),
  ];

  wp_mail($to, $subject, implode("\n", $lines));
}

/** Phone-click beacon (navigator.sendBeacon from lead-form.js). */
function hf_ajax_track_call() {
  nocache_headers();
  if (!hf_leads_rate_ok('call', 30, 10 * MINUTE_IN_SECONDS)) {
    status_header(204);
    exit;
  }
  $attr = hf_leads_post_attr();
  $ua   = isset($_SERVER['HTTP_USER_AGENT']) ? (string) wp_unslash($_SERVER['HTTP_USER_AGENT']) : '';
  // Skip obvious bots / crawlers.
  if ($ua === '' || preg_match('/bot|crawl|spider|slurp|lighthouse|headless/i', $ua)) {
    status_header(204);
    exit;
  }
  list($device, $os, $browser) = hf_leads_parse_ua($ua, sanitize_key(hf_leads_post('device_hint', 10)));

  hf_lead_event_insert([
    'type'          => 'call_click',
    'location'      => sanitize_key(hf_leads_post('location', 40)),
    'page_url'      => hf_leads_clip(esc_url_raw(hf_leads_post('page_url', 255)), 255),
    'page_title'    => hf_leads_post('page_title', 191),
    'channel'       => hf_leads_classify_channel($attr),
    'utm_source'    => $attr['utm_source'],
    'utm_campaign'  => $attr['utm_campaign'],
    'click_id_type' => $attr['click_id_type'],
    'device'        => $device,
    'os'            => $os,
    'browser'       => $browser,
    'ip'            => hf_leads_anon_ip(),
  ]);
  status_header(204);
  exit;
}

/* ----------------------------------------------------------------
 * Site-behaviour events (batched): admin-ajax.php?action=hf_track
 * Sent by assets/js/track.js with navigator.sendBeacon — usually one
 * request shortly after load and one when the visitor leaves the page.
 * ---------------------------------------------------------------- */
add_action('wp_ajax_hf_track', 'hf_ajax_track');
add_action('wp_ajax_nopriv_hf_track', 'hf_ajax_track');

/** Random visitor/session ids from the browser: [a-z0-9-], max 40 chars. */
function hf_events_clean_id($v) {
  $v = strtolower(preg_replace('/[^A-Za-z0-9-]/', '', (string) $v));
  return substr($v, 0, 40);
}

function hf_ajax_track() {
  nocache_headers();
  $done = function () { status_header(204); exit; };

  // Tracking switched off in Settings: phone clicks are still counted (they are
  // a lead statistic — the Calls tab), everything else is dropped.
  $enabled = (bool) hf_leads_settings('track_enabled');
  // Staff browsing the site would skew the numbers.
  if (is_user_logged_in() && current_user_can('edit_posts')) $done();
  $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) wp_unslash($_SERVER['HTTP_USER_AGENT']) : '';
  if ($ua === '' || preg_match('/bot|crawl|spider|slurp|lighthouse|headless|pingdom|uptime|monitor|preview/i', $ua)) $done();
  if (!hf_leads_rate_ok('trk', 120, 10 * MINUTE_IN_SECONDS)) $done();

  $raw    = isset($_POST['events']) ? wp_unslash($_POST['events']) : '';
  $events = is_string($raw) ? json_decode($raw, true) : null;
  if (!is_array($events) || !$events) $done();
  $events = array_slice($events, 0, 60);

  $types = hf_event_types();
  $attr  = hf_leads_post_attr();
  list($device, $os, $browser) = hf_leads_parse_ua($ua, sanitize_key(hf_leads_post('device_hint', 10)));
  $base = [
    'page_url'      => hf_leads_clip(esc_url_raw(hf_leads_post('page_url', 255)), 255),
    'page_title'    => hf_leads_post('page_title', 191),
    'page_type'     => sanitize_key(hf_leads_post('page_type', 30)),
    'visitor_id'    => hf_events_clean_id(hf_leads_post('vid', 40)),
    'session_id'    => hf_events_clean_id(hf_leads_post('sid', 40)),
    'channel'       => hf_leads_classify_channel($attr),
    'utm_source'    => $attr['utm_source'],
    'utm_campaign'  => $attr['utm_campaign'],
    'click_id_type' => $attr['click_id_type'],
    'device'        => $device,
    'os'            => $os,
    'browser'       => $browser,
    'ip'            => hf_leads_anon_ip(),
  ];
  if (!$enabled) {
    $events = array_values(array_filter($events, function ($e) { return is_array($e) && isset($e['t']) && $e['t'] === 'call_click'; }));
    if (!$events) $done();
    $base['visitor_id'] = '';
    $base['session_id'] = '';
  } elseif ($base['visitor_id'] === '' || $base['session_id'] === '') {
    $done();
  }

  global $wpdb;
  hf_leads_maybe_install();
  $now    = time();
  $cols   = ['created_at', 'type', 'location', 'label', 'value', 'page_url', 'page_title', 'page_type', 'visitor_id', 'session_id', 'channel', 'utm_source', 'utm_campaign', 'click_id_type', 'device', 'os', 'browser', 'ip'];
  $rows   = [];
  $params = [];
  foreach ($events as $e) {
    if (!is_array($e)) continue;
    $type = isset($e['t']) ? sanitize_key((string) $e['t']) : '';
    if (!isset($types[$type])) continue;
    // Client-side age in ms (events are queued); clamp to the last 30 minutes.
    $age   = isset($e['a']) ? max(0, min(1800, (int) floor((int) $e['a'] / 1000))) : 0;
    $value = (isset($e['v']) && is_numeric($e['v'])) ? max(-2147483647, min(2147483647, (int) $e['v'])) : null;
    $row = [
      gmdate('Y-m-d H:i:s', $now - $age),
      $type,
      hf_leads_clip(sanitize_key(isset($e['l']) ? (string) $e['l'] : ''), 40),
      hf_leads_clip(sanitize_text_field(isset($e['b']) ? (string) $e['b'] : ''), 191),
      $value,
    ];
    foreach (array_slice($cols, 5) as $c) $row[] = $base[$c];
    $ph = [];
    foreach ($row as $v) {
      if ($v === null) { $ph[] = 'NULL'; continue; }
      $ph[] = is_int($v) ? '%d' : '%s';
      $params[] = $v;
    }
    $rows[] = '(' . implode(',', $ph) . ')';
  }
  if (!$rows) $done();

  $sql = 'INSERT INTO ' . hf_events_table() . ' (' . implode(',', $cols) . ') VALUES ' . implode(',', $rows);
  $wpdb->query($wpdb->prepare($sql, $params));
  $done();
}
