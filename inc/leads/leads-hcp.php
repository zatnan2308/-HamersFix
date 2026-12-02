<?php
/**
 * HamersFix — Leads: Housecall Pro.
 *
 * Every new website request is also created in Housecall Pro as a LEAD (Job inbox →
 * "API Leads" channel; that channel has to be switched on in Housecall Pro, MAX plan):
 *
 *   POST https://api.housecallpro.com/leads      Authorization: Token <company API key>
 *
 * The request is saved on the site first and sent a moment later in the background
 * (WP-Cron), so the visitor never waits for Housecall Pro and a lead is never lost when
 * the API is down: a failed send is retried, and stays visible — with the reason — on
 * the lead's screen, where it can be sent again by hand.
 *
 * The API key is a secret. It lives in its own option (not autoloaded, not part of
 * hf_leads_settings), is typed by an administrator on Leads → Settings, and is never
 * printed back, logged or put into an error message.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

if (!defined('HF_HCP_API')) define('HF_HCP_API', 'https://api.housecallpro.com');
const HF_HCP_KEY_OPTION = 'hf_hcp_api_key';

/* ----------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------- */

function hf_hcp_api_key() {
  $k = get_option(HF_HCP_KEY_OPTION, '');
  return is_string($k) ? trim($k) : '';
}

/** "••••1a2b" — enough to recognise the saved key, never the key itself. */
function hf_hcp_key_hint() {
  $k = hf_hcp_api_key();
  return $k === '' ? '' : '••••' . substr($k, -4);
}

function hf_hcp_enabled() { return (bool) hf_leads_settings('hcp_enabled'); }

/** Switched on AND a key is saved. */
function hf_hcp_ready() { return hf_hcp_enabled() && hf_hcp_api_key() !== ''; }

/** @return string[] tags for the Housecall Pro lead */
function hf_hcp_tags() {
  $out = [];
  foreach (explode(',', (string) hf_leads_settings('hcp_tags')) as $t) {
    $t = trim($t);
    if ($t !== '') $out[] = $t;
  }
  return array_values(array_unique($out));
}

/** @return array slug => label for the "Housecall Pro" state of a lead */
function hf_hcp_statuses() {
  return [
    ''        => 'Not sent',
    'pending' => 'Waiting to be sent',
    'sent'    => 'Sent',
    'failed'  => 'Not sent — error',
  ];
}

/* ----------------------------------------------------------------
 * HTTP
 * ---------------------------------------------------------------- */

/** A short, safe description of a failed response (never contains the key). */
function hf_hcp_error_text($code, $data, $raw) {
  $msg = '';
  if (is_array($data)) {
    foreach (['message', 'error_description', 'error', 'errors', 'detail'] as $k) {
      if (!isset($data[$k])) continue;
      $msg = is_scalar($data[$k]) ? (string) $data[$k] : (string) wp_json_encode($data[$k]);
      if ($msg !== '') break;
    }
  }
  if ($msg === '') $msg = trim(wp_strip_all_tags((string) $raw));
  $hint = '';
  if ($code === 401)      $hint = ' The API key was not accepted — check that it was copied in full.';
  elseif ($code === 403)  $hint = ' The key has no permission for this (it must be a Full access key) or the Housecall Pro plan has no API access.';
  elseif ($code === 404)  $hint = ' Housecall Pro did not find the address — the API may not be enabled for this account.';
  elseif ($code === 429)  $hint = ' Too many requests — it will be tried again.';
  return hf_leads_clip('HTTP ' . (int) $code . ($msg !== '' ? ': ' . preg_replace('/\s+/', ' ', $msg) : '') . $hint, 250);
}

/**
 * One API call.
 * @return array ['code' => int (0 = no answer), 'data' => array|null, 'error' => string ('' on 2xx)]
 */
function hf_hcp_request($method, $path, $body = null, $key = null) {
  $key = $key === null ? hf_hcp_api_key() : trim((string) $key);
  if ($key === '') return ['code' => 0, 'data' => null, 'error' => 'No API key is saved.'];

  $args = [
    'method'     => $method,
    'timeout'    => 15,
    'user-agent' => 'HamersFix-Website/' . (defined('HF_VERSION') ? HF_VERSION : '1'),
    'headers'    => [
      'Authorization' => 'Token ' . $key,
      'Accept'        => 'application/json',
      'Content-Type'  => 'application/json',
    ],
  ];
  if ($body !== null) $args['body'] = wp_json_encode($body);

  $res = wp_remote_request(HF_HCP_API . $path, $args);
  if (is_wp_error($res)) {
    return ['code' => 0, 'data' => null, 'error' => hf_leads_clip('No answer from Housecall Pro: ' . $res->get_error_message(), 250)];
  }
  $code = (int) wp_remote_retrieve_response_code($res);
  $raw  = (string) wp_remote_retrieve_body($res);
  $data = json_decode($raw, true);
  $ok   = $code >= 200 && $code < 300;
  return ['code' => $code, 'data' => is_array($data) ? $data : null, 'error' => $ok ? '' : hf_hcp_error_text($code, $data, $raw)];
}

/** Worth trying again later: no answer, rate limit, or Housecall Pro's own error. */
function hf_hcp_is_transient(array $r) {
  return $r['code'] === 0 || $r['code'] === 408 || $r['code'] === 429 || $r['code'] >= 500;
}

/* ----------------------------------------------------------------
 * What is sent
 * ---------------------------------------------------------------- */

function hf_hcp_digits($phone) {
  $d = preg_replace('/\D+/', '', (string) $phone);
  if (strlen($d) === 11 && $d[0] === '1') $d = substr($d, 1);
  return $d;
}

/** The lead's note: everything the office needs that has no field of its own in Housecall Pro. */
function hf_hcp_note(array $lead, $with_address = false) {
  $service = hf_lead_label('services', (string) $lead['service']);
  $info    = trim((string) (isset($lead['appliance_info']) ? $lead['appliance_info'] : ''));
  $lines   = [
    'Website request #' . (int) $lead['id'],
    'Appliance: ' . $service . ($info !== '' ? ' — ' . $info : ''),
    'Preferred visit: ' . hf_lead_pref_label($lead),
  ];
  if ($with_address) $lines[] = 'Address: ' . hf_lead_address_line($lead);
  $lines[] = 'Issue: ' . trim((string) $lead['message']);
  if (isset($lead['in_area']) && $lead['in_area'] !== null && $lead['in_area'] !== '' && (int) $lead['in_area'] === 0) {
    $lines[] = 'Note: this ZIP is outside the service area listed on the website.';
  }
  $src = hf_lead_label('channels', (string) $lead['channel']);
  if ((string) $lead['utm_campaign'] !== '') $src .= ' / campaign: ' . $lead['utm_campaign'];
  if ((string) $lead['utm_term'] !== '')     $src .= ' / keyword: ' . $lead['utm_term'];
  $lines[] = 'Came from: ' . $src;
  if ((string) $lead['page_url'] !== '') $lines[] = 'Page: ' . $lead['page_url'];
  return hf_leads_clip(implode("\n", $lines), 4000);
}

/** Address object for the API, or [] when the lead has no street. */
function hf_hcp_address(array $lead) {
  $street = trim((string) $lead['address']);
  if ($street === '') return [];
  $a = ['street' => hf_leads_clip($street, 200)];
  if ((string) $lead['city'] !== '') { $a['city'] = (string) $lead['city']; $a['state'] = 'GA'; } // every served city is in Georgia
  if ((string) $lead['zip'] !== '')  $a['zip'] = (string) $lead['zip'];
  return $a;
}

function hf_hcp_customer(array $lead) {
  $first = trim((string) (isset($lead['first_name']) ? $lead['first_name'] : ''));
  $last  = trim((string) (isset($lead['last_name']) ? $lead['last_name'] : ''));
  if ($first === '' && $last === '') { // requests from before the form asked for both
    $parts = preg_split('/\s+/', trim((string) $lead['name']), 2);
    $first = (string) $parts[0];
    $last  = isset($parts[1]) ? (string) $parts[1] : '';
  }
  $c = ['first_name' => $first, 'last_name' => $last, 'mobile_number' => hf_hcp_digits($lead['phone']), 'notifications_enabled' => true];
  if ((string) $lead['email'] !== '') $c['email'] = (string) $lead['email'];
  $src = trim((string) hf_leads_settings('hcp_lead_source'));
  if ($src !== '') $c['lead_source'] = $src;
  $addr = hf_hcp_address($lead);
  if ($addr) $c['addresses'] = [$addr];
  return $c;
}

/** An existing Housecall Pro customer with this phone number, or null. */
function hf_hcp_find_customer($digits) {
  if (strlen($digits) !== 10) return null;
  $r = hf_hcp_request('GET', '/customers?page_size=10&q=' . rawurlencode($digits));
  if ($r['code'] !== 200 || empty($r['data']['customers']) || !is_array($r['data']['customers'])) return null;
  foreach ($r['data']['customers'] as $c) {
    if (!is_array($c) || empty($c['id'])) continue;
    foreach (['mobile_number', 'home_number', 'work_number'] as $k) {
      if (!empty($c[$k]) && hf_hcp_digits($c[$k]) === $digits) return $c;
    }
  }
  return null;
}

/**
 * Request bodies to try, fullest first. Housecall Pro does not document which optional
 * fields it validates, so when it answers "bad request" the next, plainer body is tried —
 * the lead must arrive even if, say, an address without a city is refused.
 * @return array[] each: ['body' => array, 'label' => string]
 */
function hf_hcp_payloads(array $lead, $customer_id = '') {
  $src  = trim((string) hf_leads_settings('hcp_lead_source'));
  $tags = hf_hcp_tags();
  $addr = hf_hcp_address($lead);
  $who  = $customer_id !== '' ? ['customer_id' => $customer_id] : ['customer' => hf_hcp_customer($lead)];

  $full = $who + ['note' => hf_hcp_note($lead)];
  if ($addr)        $full['address'] = $addr;
  if ($src !== '')  $full['lead_source'] = $src;
  if ($tags)        $full['tags'] = $tags;

  $out = [['body' => $full, 'label' => '']];
  if ($addr) {
    $b = $full;
    unset($b['address']);
    if (isset($b['customer']['addresses'])) unset($b['customer']['addresses']);
    $b['note'] = hf_hcp_note($lead, true);
    $out[] = ['body' => $b, 'label' => 'the address went into the note'];
  }
  $plain = $who + ['note' => hf_hcp_note($lead, true)];
  if (isset($plain['customer'])) unset($plain['customer']['addresses'], $plain['customer']['lead_source']);
  if ($plain != end($out)['body']) $out[] = ['body' => $plain, 'label' => 'sent without address, lead source and tags'];
  return $out;
}

/* ----------------------------------------------------------------
 * Sending
 * ---------------------------------------------------------------- */

function hf_hcp_get_lead($id) {
  global $wpdb;
  hf_leads_maybe_install();
  $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . hf_leads_table() . ' WHERE id = %d', (int) $id), ARRAY_A);
  return is_array($row) ? $row : null;
}

function hf_hcp_mark($id, array $fields) {
  global $wpdb;
  return $wpdb->update(hf_leads_table(), $fields, ['id' => (int) $id]);
}

/** Minutes to wait before attempt n+1 (after n failed attempts); 0 = give up. */
function hf_hcp_retry_delay($attempts) {
  $steps = [1 => 5, 2 => 30, 3 => 120, 4 => 720];
  return isset($steps[$attempts]) ? $steps[$attempts] : 0;
}

/**
 * Create the lead in Housecall Pro.
 * @param bool $manual sent by hand from the lead's screen: no automatic retry, and an already sent lead is refused
 * @return array [bool ok, string message]
 */
function hf_hcp_push($id, $manual = false) {
  $lead = hf_hcp_get_lead($id);
  if (!$lead) return [false, 'Lead not found.'];
  if ((string) $lead['hcp_status'] === 'sent') return [true, 'This lead is already in Housecall Pro.'];
  if (hf_hcp_api_key() === '') {
    hf_hcp_mark($id, ['hcp_status' => 'failed', 'hcp_error' => 'No API key is saved (Leads → Settings → Housecall Pro).']);
    return [false, 'No API key is saved.'];
  }

  $attempts = (int) $lead['hcp_attempts'] + 1;
  $found    = hf_hcp_find_customer(hf_hcp_digits($lead['phone']));
  $who      = $found ? [(string) $found['id'], ''] : ['']; // a known customer first, a new one as the fallback

  $r = null; $used = ''; $first_error = '';
  foreach ($who as $customer_id) {
    foreach (hf_hcp_payloads($lead, $customer_id) as $try) {
      $r = hf_hcp_request('POST', '/leads', $try['body']);
      if ($r['error'] === '') { $used = $try['label']; break 2; }
      if ($first_error === '') $first_error = $r['error'];
      if (!in_array($r['code'], [400, 422], true)) break 2; // not a "bad field" answer: a plainer body will not help
    }
  }

  if ($r && $r['error'] === '') {
    $d = is_array($r['data']) ? $r['data'] : [];
    hf_hcp_mark($id, [
      'hcp_status'      => 'sent',
      'hcp_lead_id'     => hf_leads_clip(isset($d['id']) ? (string) $d['id'] : '', 64),
      'hcp_customer_id' => hf_leads_clip(isset($d['customer']['id']) ? (string) $d['customer']['id'] : ($found ? (string) $found['id'] : ''), 64),
      'hcp_error'       => $used !== '' ? hf_leads_clip('Sent, but ' . $used . ' (' . $first_error . ')', 255) : '',
      'hcp_attempts'    => $attempts,
      'hcp_synced_at'   => current_time('mysql', true),
    ]);
    return [true, $found ? 'Lead created in Housecall Pro for an existing customer.' : 'Lead created in Housecall Pro.'];
  }

  $error = $first_error !== '' ? $first_error : ($r ? $r['error'] : 'Unknown error.');
  hf_hcp_mark($id, ['hcp_status' => 'failed', 'hcp_error' => hf_leads_clip($error, 255), 'hcp_attempts' => $attempts]);
  if (!$manual && $r && hf_hcp_is_transient($r)) {
    $delay = hf_hcp_retry_delay($attempts);
    if ($delay) wp_schedule_single_event(time() + $delay * MINUTE_IN_SECONDS, 'hf_hcp_push_event', [(int) $id]);
  }
  return [false, $error];
}

/** A new request came in (spam-flagged ones never get here): queue it for Housecall Pro. */
function hf_hcp_queue($id) {
  if (!hf_hcp_ready()) return;
  hf_hcp_mark($id, ['hcp_status' => 'pending']);
  wp_schedule_single_event(time(), 'hf_hcp_push_event', [(int) $id]);
  if (function_exists('spawn_cron')) spawn_cron(); // run it right away instead of on the next page view
}
add_action('hf_lead_created', 'hf_hcp_queue', 10, 1);
add_action('hf_hcp_push_event', function ($id) { hf_hcp_push((int) $id); });

/* ----------------------------------------------------------------
 * Checks run from Leads → Settings
 * ---------------------------------------------------------------- */

/** Read-only call that proves the key works. @return array [bool ok, string message] */
function hf_hcp_test_connection() {
  $r = hf_hcp_request('GET', '/customers?page_size=1');
  if ($r['error'] !== '') return [false, $r['error']];
  $n = isset($r['data']['total_items']) ? (int) $r['data']['total_items'] : null;
  return [true, 'Housecall Pro accepted the key.' . ($n !== null ? ' Customers in the account: ' . number_format_i18n($n) . '.' : '')];
}

/** Creates one clearly labelled test lead. @return array [bool ok, string message] */
function hf_hcp_send_test_lead() {
  $body = [
    'customer' => ['first_name' => 'Website', 'last_name' => 'Test', 'mobile_number' => hf_hcp_digits(function_exists('hf_phone_link') ? hf_phone_link() : ''), 'notifications_enabled' => false],
    'note'     => "TEST lead from the website integration (" . wp_parse_url(home_url('/'), PHP_URL_HOST) . ").\nNothing to do — it is safe to delete this lead and the customer \"Website Test\".",
  ];
  $src = trim((string) hf_leads_settings('hcp_lead_source'));
  if ($src !== '') { $body['lead_source'] = $src; $body['customer']['lead_source'] = $src; }
  $tags = hf_hcp_tags();
  if ($tags) $body['tags'] = $tags;

  $r = hf_hcp_request('POST', '/leads', $body);
  if ($r['error'] !== '' && in_array($r['code'], [400, 422], true)) { // same fallback as a real lead
    $first = $r['error'];
    unset($body['lead_source'], $body['tags'], $body['customer']['lead_source']);
    $r = hf_hcp_request('POST', '/leads', $body);
    if ($r['error'] === '') return [true, 'Test lead created, but only without the lead source and tags (' . $first . '). Clear or correct those two settings.'];
  }
  if ($r['error'] !== '') return [false, $r['error']];
  $num = isset($r['data']['number']) ? ' #' . $r['data']['number'] : '';
  return [true, 'Test lead' . $num . ' created — look in Housecall Pro → Job inbox → API Leads, then delete it there.'];
}
