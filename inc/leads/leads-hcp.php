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
 * What Housecall Pro checks (seen on the live account, 2026-12-02): a lead source that is
 * not in the account is refused with 400 "Lead source not found". So a refused request is
 * repeated without the part the answer names — and only that part: the address, the tags
 * and the price book service stay on the lead.
 *
 * The lead also carries the price book service of its appliance ("Washer Diagnostic", $89)
 * as a line item. The API takes line items by name and price, not by a price book id, so
 * the names are kept on Leads → Settings and "Check the connection" compares them with
 * the real price book (GET /api/price_book/services).
 *
 * The API key is a secret. It lives in its own option (not autoloaded, not part of
 * hf_leads_settings), is typed by an administrator on Leads → Settings, and is never
 * printed back, logged or put into an error message.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

if (!defined('HF_HCP_API')) define('HF_HCP_API', 'https://api.housecallpro.com');
const HF_HCP_KEY_OPTION     = 'hf_hcp_api_key';
const HF_HCP_ACCOUNT_OPTION = 'hf_hcp_account'; // lead sources + price book as last read from the account (no secrets)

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
      $v = $data[$k];
      if (is_array($v) && isset($v['message']) && is_scalar($v['message'])) $v = $v['message']; // {"error":{"message":"Lead source not found"}}
      $msg = is_scalar($v) ? (string) $v : (string) wp_json_encode($v);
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

/* ---- price book services (line items) ---- */

/** "$89", "139.50", "1,250" → cents; '' or junk → 0. */
function hf_hcp_cents($price) {
  $p = preg_replace('/[^0-9.]/', '', (string) $price);
  if ($p === '' || !is_numeric($p)) return 0;
  return (int) min(100000000, round(((float) $p) * 100));
}

/** 8900 → "89", 13950 → "139.50" (the form in which a price is kept in the settings). */
function hf_hcp_price_text($cents) {
  $cents = (int) $cents;
  return $cents % 100 === 0 ? (string) intdiv($cents, 100) : number_format($cents / 100, 2, '.', '');
}

/** 8900 → "$89". */
function hf_hcp_money($cents) { return '$' . hf_hcp_price_text($cents); }

/** Two names are the same service / lead source: case and spacing do not matter. */
function hf_hcp_same($a, $b) {
  $n = function ($s) { return strtolower(trim(preg_replace('/\s+/', ' ', (string) $s))); };
  return $n($a) !== '' && $n($a) === $n($b);
}

/**
 * Built-in table: which service of the Housecall Pro price book stands for each appliance
 * of the request form. Names as in the client's price book (2026-12-03); the prices are
 * the diagnostic prices of Theme Settings → Offers, i.e. what the website quotes.
 * @return array slug => ['name' => string, 'price' => string]   name '' = nothing is added
 */
function hf_hcp_item_defaults() {
  $std = function_exists('hf_diag_price') ? hf_hcp_cents(hf_diag_price()) : 8900;
  $com = function_exists('hf_diag_commercial_price') ? hf_hcp_cents(hf_diag_commercial_price()) : 15000;
  $names = [
    'fridge'     => 'Refrigerator Diagnostic',
    'washer'     => 'Washer Diagnostic',
    'dryer'      => 'Dryer Diagnostic',
    'dishwasher' => 'Dishwasher Diagnostic',
    'oven'       => 'Oven / Range Diagnostic',
    'cooktop'    => 'Cooktop Diagnostic',
    'commercial' => 'Commercial Appliance Diagnostic Service Call',
    'air-vent'   => 'Dryer Vent Cleaning', // deep cleaning has several services (refrigerator, single / double oven) — the office picks
  ];
  $vent = 19500; // the "from" price of the Air Vent Cleaning page
  if (function_exists('hf_air_vent_defaults')) {
    $v = hf_air_vent_defaults();
    if (!empty($v['hero']['price_from']) && hf_hcp_cents($v['hero']['price_from']) > 0) $vent = hf_hcp_cents($v['hero']['price_from']);
  }
  $out = [];
  foreach (hf_lead_services() as $slug => $label) {
    $name  = isset($names[$slug]) ? $names[$slug] : '';
    $cents = $slug === 'commercial' ? $com : ($slug === 'air-vent' ? $vent : $std);
    $out[$slug] = ['name' => $name, 'price' => ($name !== '' && $cents > 0) ? hf_hcp_price_text($cents) : ''];
  }
  return $out;
}

/** The table in effect: the rows saved on Leads → Settings over the built-in ones. */
function hf_hcp_items() {
  $out   = hf_hcp_item_defaults();
  $saved = hf_leads_settings('hcp_items');
  if (is_array($saved)) {
    foreach ($saved as $slug => $row) {
      if (!isset($out[$slug]) || !is_array($row)) continue;
      $out[$slug] = [
        'name'  => isset($row['name']) ? trim((string) $row['name']) : '',
        'price' => isset($row['price']) ? (string) $row['price'] : '',
      ];
    }
  }
  return $out;
}

/** The price book row with this name as last read from the account, or null. */
function hf_hcp_known_service($name) {
  $a = hf_hcp_account();
  if (!is_array($a['services'])) return null;
  foreach ($a['services'] as $s) if (hf_hcp_same($s['name'], $name)) return $s;
  return null;
}

/** Line items of a lead: the price book service of its appliance, or []. */
function hf_hcp_line_items(array $lead) {
  if (!hf_leads_settings('hcp_items_enabled')) return [];
  $items = hf_hcp_items();
  $slug  = isset($lead['service']) ? (string) $lead['service'] : '';
  if (!isset($items[$slug]) || $items[$slug]['name'] === '') return [];
  $item  = ['name' => hf_leads_clip($items[$slug]['name'], 120), 'kind' => 'labor', 'quantity' => 1, 'unit_price' => hf_hcp_cents($items[$slug]['price'])];
  $known = hf_hcp_known_service($item['name']);
  if ($known) {
    $item['name'] = $known['name']; // spelled exactly as in the price book
    if ($known['description'] !== '') $item['description'] = $known['description'];
  }
  return [$item];
}

/* ---- the note, the address, the customer ---- */

/**
 * The lead's note: everything the office needs that has no field of its own in Housecall Pro.
 * @param bool $with_address the address is not sent as a field → write it here
 * @param bool $with_item    the price book service is not sent as a line item → write it here
 */
function hf_hcp_note(array $lead, $with_address = false, $with_item = false) {
  $service = hf_lead_label('services', (string) $lead['service']);
  $info    = trim((string) (isset($lead['appliance_info']) ? $lead['appliance_info'] : ''));
  $lines   = [
    'Website request #' . (int) $lead['id'],
    'Appliance: ' . $service . ($info !== '' ? ' — ' . $info : ''),
    'Preferred visit: ' . hf_lead_pref_label($lead),
  ];
  if ($with_item) {
    $li = hf_hcp_line_items($lead);
    if ($li) $lines[] = 'Service: ' . $li[0]['name'] . ($li[0]['unit_price'] > 0 ? ' — ' . hf_hcp_money($li[0]['unit_price']) : '');
  }
  if ($with_address && hf_lead_address_line($lead) !== '') $lines[] = 'Address: ' . hf_lead_address_line($lead);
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

/* ---- the request body, and what is left out when Housecall Pro refuses it ---- */

/** The full request body for a lead. */
function hf_hcp_body(array $lead, $customer_id = '') {
  $src   = trim((string) hf_leads_settings('hcp_lead_source'));
  $tags  = hf_hcp_tags();
  $addr  = hf_hcp_address($lead);
  $items = hf_hcp_line_items($lead);

  $body = $customer_id !== '' ? ['customer_id' => $customer_id] : ['customer' => hf_hcp_customer($lead)];
  $body['note'] = hf_hcp_note($lead, !$addr); // no street → at least city and ZIP in the note
  if ($addr)       $body['address'] = $addr;
  if ($src !== '') $body['lead_source'] = $src;
  if ($items)      $body['line_items'] = $items;
  if ($tags)       $body['tags'] = $tags;
  return $body;
}

/**
 * The optional parts of a body, in the order they are given up when Housecall Pro answers
 * "bad request" without saying what it disliked (the address is kept the longest).
 * @return array part => how it is named on the lead's screen
 */
function hf_hcp_parts() {
  return [
    'line_items'  => 'the price book service',
    'lead_source' => 'the lead source',
    'tags'        => 'the tags',
    'address'     => 'the address (it is in the note)',
  ];
}

function hf_hcp_has_part(array $body, $part) {
  if ($part === 'lead_source') return isset($body['lead_source']) || isset($body['customer']['lead_source']);
  if ($part === 'address')     return isset($body['address']) || isset($body['customer']['addresses']);
  return isset($body[$part]);
}

/** The part to leave out after a "bad request": the one the answer names, else the next in line; '' = nothing left. */
function hf_hcp_part_to_drop(array $body, $error) {
  $named = [
    'lead_source' => '/lead[\s_]*source/i',
    'line_items'  => '/line[\s_]*item|unit[\s_]*(price|cost)|quantity|\bkind\b/i',
    'tags'        => '/\btags?\b/i',
    'address'     => '/address|street|\bzip\b|\bcity\b|\bstate\b/i',
  ];
  foreach ($named as $part => $re) {
    if (preg_match($re, (string) $error) && hf_hcp_has_part($body, $part)) return $part;
  }
  foreach (array_keys(hf_hcp_parts()) as $part) {
    if (hf_hcp_has_part($body, $part)) return $part;
  }
  return '';
}

/** The body without one part; what was a field goes into the note ($lead = [] keeps the note as it is). */
function hf_hcp_without(array $body, $part, array $lead) {
  if ($part === 'lead_source') {
    unset($body['lead_source']);
    if (isset($body['customer'])) unset($body['customer']['lead_source']);
  } elseif ($part === 'address') {
    unset($body['address']);
    if (isset($body['customer'])) unset($body['customer']['addresses']);
  } else {
    unset($body[$part]);
  }
  if ($lead) $body['note'] = hf_hcp_note($lead, !isset($body['address']), !isset($body['line_items']));
  return $body;
}

/** "the lead source, the tags" for the parts that were left out. */
function hf_hcp_dropped_text(array $dropped) {
  $names = hf_hcp_parts();
  $out   = [];
  foreach ($dropped as $p) $out[] = isset($names[$p]) ? $names[$p] : $p;
  return implode(', ', $out);
}

/**
 * POST one lead; after a "bad request" repeat it without the refused part, so the lead
 * arrives in any case and keeps everything Housecall Pro accepts.
 * @return array ['r' => last response, 'dropped' => string[] parts left out, 'first_error' => string]
 */
function hf_hcp_post_lead(array $body, array $lead) {
  $dropped = []; $first = ''; $r = null;
  for ($i = 0; $i < 6; $i++) {
    $r = hf_hcp_request('POST', '/leads', $body);
    if ($r['error'] === '') break;
    if ($first === '') $first = $r['error'];
    if (!in_array($r['code'], [400, 422], true)) break; // not a "bad field" answer: a plainer body will not help
    $part = hf_hcp_part_to_drop($body, $r['error']);
    if ($part === '') break;
    $body      = hf_hcp_without($body, $part, $lead);
    $dropped[] = $part;
  }
  return ['r' => $r, 'dropped' => $dropped, 'first_error' => $first];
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

  $r = null; $dropped = []; $first_error = '';
  foreach ($who as $customer_id) {
    $res     = hf_hcp_post_lead(hf_hcp_body($lead, $customer_id), $lead);
    $r       = $res['r'];
    $dropped = $res['dropped'];
    if ($first_error === '') $first_error = $res['first_error'];
    if ($r['error'] === '' || !in_array($r['code'], [400, 422], true)) break;
  }

  if ($r && $r['error'] === '') {
    $d    = is_array($r['data']) ? $r['data'] : [];
    $note = $dropped ? 'Sent without ' . hf_hcp_dropped_text($dropped) . ' — ' . $first_error : '';
    hf_hcp_mark($id, [
      'hcp_status'      => 'sent',
      'hcp_lead_id'     => hf_leads_clip(isset($d['id']) ? (string) $d['id'] : '', 64),
      'hcp_customer_id' => hf_leads_clip(isset($d['customer']['id']) ? (string) $d['customer']['id'] : ($found ? (string) $found['id'] : ''), 64),
      'hcp_error'       => hf_leads_clip($note, 255),
      'hcp_attempts'    => $attempts,
      'hcp_synced_at'   => current_time('mysql', true),
    ]);
    return [true, ($found ? 'Lead created in Housecall Pro for an existing customer.' : 'Lead created in Housecall Pro.') . ($note !== '' ? ' ' . $note : '')];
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

/**
 * Lead sources and price book services as last read from the account by "Check the
 * connection" (names and prices only — nothing secret). null = not read / could not be read.
 * @return array ['at' => int, 'lead_sources' => string[]|null, 'services' => array[]|null]
 */
function hf_hcp_account() {
  $a = get_option(HF_HCP_ACCOUNT_OPTION, []);
  $a = is_array($a) ? $a : [];
  return [
    'at'           => isset($a['at']) ? (int) $a['at'] : 0,
    'lead_sources' => (isset($a['lead_sources']) && is_array($a['lead_sources'])) ? array_values(array_filter($a['lead_sources'], 'is_string')) : null,
    'services'     => (isset($a['services']) && is_array($a['services'])) ? array_values(array_filter($a['services'], function ($s) { return is_array($s) && isset($s['name'], $s['price'], $s['description']); })) : null,
  ];
}

/**
 * The pages of a list endpoint, 100 rows each. The page count of the answer is not relied
 * on (the live price book came back as 100 rows and nothing more, 2026-12-03): the next
 * page is asked for as long as the last one was full, and reading stops on a short page,
 * an empty page, or a page that repeats the one before it.
 * @param string $query extra query string, starting with "&"
 * @return array[]|null the rows; null when the first page could not be read ($error says why)
 */
function hf_hcp_fetch_all($path, $list_key, &$error = '', $max_pages = 5, $query = '') {
  $rows = []; $size = 100; $prev = '';
  for ($page = 1; $page <= $max_pages; $page++) {
    $r = hf_hcp_request('GET', $path . '?page_size=' . $size . '&page=' . $page . $query);
    if ($r['error'] !== '') {
      if ($page === 1) { $error = $r['error']; return null; }
      break;
    }
    $list = (isset($r['data'][$list_key]) && is_array($r['data'][$list_key])) ? array_values(array_filter($r['data'][$list_key], 'is_array')) : [];
    if (!$list) break;
    $sig = md5((string) wp_json_encode($list[0]));
    if ($sig === $prev) break; // "page" was ignored: the same rows again
    $prev = $sig;
    foreach ($list as $row) $rows[] = $row;
    if (count($list) < $size) break;
  }
  return $rows;
}

/** One price book row of the API → what is kept on the site, or null. */
function hf_hcp_service_row($row) {
  $n = (is_array($row) && isset($row['name']) && is_scalar($row['name'])) ? hf_leads_clip(sanitize_text_field((string) $row['name']), 120) : '';
  if ($n === '') return null;
  return [
    'name'        => $n,
    'price'       => (isset($row['price']) && is_numeric($row['price'])) ? (int) $row['price'] : 0, // cents
    'description' => (isset($row['description']) && is_scalar($row['description'])) ? hf_leads_clip(sanitize_textarea_field((string) $row['description']), 400) : '',
    'category'    => (isset($row['category']['name']) && is_scalar($row['category']['name'])) ? hf_leads_clip(sanitize_text_field((string) $row['category']['name']), 60) : '',
  ];
}

/**
 * Read the lead sources and the price book from Housecall Pro and remember them.
 * @return array hf_hcp_account() + 'errors' => ['lead_sources' => string, 'services' => string]
 */
function hf_hcp_refresh_account() {
  $e1 = ''; $e2 = '';
  $src = hf_hcp_fetch_all('/lead_sources', 'lead_sources', $e1, 3);
  $svc = hf_hcp_fetch_all('/api/price_book/services', 'data', $e2, 8); // up to 800 services
  $a   = ['at' => time(), 'lead_sources' => null, 'services' => null];
  if ($src !== null) {
    $a['lead_sources'] = [];
    foreach ($src as $row) {
      $n = isset($row['name']) && is_scalar($row['name']) ? hf_leads_clip(sanitize_text_field((string) $row['name']), 80) : '';
      if ($n !== '') $a['lead_sources'][] = $n;
    }
  }
  if ($svc !== null) {
    $a['services'] = [];
    foreach ($svc as $row) {
      $s = hf_hcp_service_row($row);
      if ($s) $a['services'][] = $s;
    }
    // A name of the settings that is not among the rows read (a price book longer than
    // what is read in one go) is looked up by itself, so the answer does not depend on
    // the size of the price book.
    foreach (hf_hcp_items() as $item) {
      if ($item['name'] === '') continue;
      foreach ($a['services'] as $s) if (hf_hcp_same($s['name'], $item['name'])) continue 2;
      $e3    = '';
      $found = hf_hcp_fetch_all('/api/price_book/services', 'data', $e3, 1, '&q=' . rawurlencode($item['name']));
      foreach ((array) $found as $row) {
        $s = hf_hcp_service_row($row);
        if (!$s) continue;
        foreach ($a['services'] as $have) if (hf_hcp_same($have['name'], $s['name']) && $have['category'] === $s['category']) continue 2;
        $a['services'][] = $s; // the hit itself, or — when the name is misspelled — candidates for "closest"
      }
    }
  }
  update_option(HF_HCP_ACCOUNT_OPTION, $a, false);
  return hf_hcp_account() + ['errors' => ['lead_sources' => $e1, 'services' => $e2]];
}

/**
 * Is the lead source of the settings in the account?
 * @return string 'none' (no lead source is set) | 'ok' | 'missing' | 'unknown' (the list was not read)
 */
function hf_hcp_lead_source_state(?array $account = null) {
  $name = trim((string) hf_leads_settings('hcp_lead_source'));
  if ($name === '') return 'none';
  $a = $account === null ? hf_hcp_account() : $account;
  if (!is_array($a['lead_sources'])) return 'unknown';
  foreach ($a['lead_sources'] as $n) if (hf_hcp_same($n, $name)) return 'ok';
  return 'missing';
}

/**
 * The table of hf_hcp_items() against the price book of the account.
 * @return array slug => ['state' => 'ok'|'price'|'missing', 'service' => price book row|null, 'closest' => string]; [] when the price book was not read
 */
function hf_hcp_items_check(?array $account = null) {
  $a = $account === null ? hf_hcp_account() : $account;
  if (!is_array($a['services'])) return [];
  $out = [];
  foreach (hf_hcp_items() as $slug => $row) {
    if ($row['name'] === '') continue;
    $hit = null;
    foreach ($a['services'] as $s) if (hf_hcp_same($s['name'], $row['name'])) { $hit = $s; break; }
    if (!$hit) {
      $best = ''; $best_pct = 0.0;
      foreach ($a['services'] as $s) {
        similar_text(strtolower($s['name']), strtolower($row['name']), $pct);
        if ($pct > $best_pct) { $best_pct = $pct; $best = $s['name']; }
      }
      $out[$slug] = ['state' => 'missing', 'service' => null, 'closest' => $best_pct >= 60 ? $best : ''];
      continue;
    }
    $mine = hf_hcp_cents($row['price']);
    // the price book price is documented as an integer without a unit: accept cents and whole dollars
    $same = $mine === (int) $hit['price'] || $mine === (int) $hit['price'] * 100;
    $out[$slug] = ['state' => $same ? 'ok' : 'price', 'service' => $hit, 'closest' => ''];
  }
  return $out;
}

/** The price of a price book row for people: 8900 → "$89" (89 is read as dollars). */
function hf_hcp_service_price_text(array $service) {
  $p = (int) $service['price'];
  return hf_hcp_money($p > 0 && $p < 1000 ? $p * 100 : $p);
}

/**
 * Read-only: proves the key works, then compares the lead source and the price book
 * services of the settings with the account.
 * @return array [bool ok, string message, bool something needs attention]
 */
function hf_hcp_test_connection() {
  $r = hf_hcp_request('GET', '/customers?page_size=1');
  if ($r['error'] !== '') return [false, $r['error'], false];
  $n    = isset($r['data']['total_items']) ? (int) $r['data']['total_items'] : null;
  $msg  = ['Housecall Pro accepted the key.' . ($n !== null ? ' Customers in the account: ' . number_format_i18n($n) . '.' : '')];
  $warn = false;

  $a    = hf_hcp_refresh_account();
  $name = trim((string) hf_leads_settings('hcp_lead_source'));
  switch (hf_hcp_lead_source_state($a)) {
    case 'ok':      $msg[] = sprintf('Lead source “%s”: found.', $name); break;
    case 'missing': $warn  = true;
      $msg[] = sprintf('Lead source “%s” is NOT in Housecall Pro%s, so leads arrive without a source — add it with the button under Tools, or change the setting.', $name, $a['lead_sources'] ? ' (there: ' . hf_leads_clip(implode(', ', $a['lead_sources']), 200) . ')' : '');
      break;
    case 'unknown': $msg[] = 'The lead sources could not be read (' . $a['errors']['lead_sources'] . ').'; break;
  }

  if (hf_leads_settings('hcp_items_enabled')) {
    if (!is_array($a['services'])) {
      $msg[] = 'The price book could not be read (' . $a['errors']['services'] . ') — the services are sent as typed in the settings.';
    } else {
      $check = hf_hcp_items_check($a);
      $labels = hf_lead_services(); $items = hf_hcp_items();
      $ok = 0; $missing = []; $price = [];
      foreach ($check as $slug => $c) {
        if ($c['state'] === 'missing') {
          $missing[] = '“' . $items[$slug]['name'] . '”' . ($c['closest'] !== '' ? ' (closest: “' . $c['closest'] . '”)' : '');
          continue;
        }
        $ok++;
        if ($c['state'] === 'price') $price[] = '“' . $c['service']['name'] . '” — ' . hf_hcp_money(hf_hcp_cents($items[$slug]['price'])) . ' here, ' . hf_hcp_service_price_text($c['service']) . ' in Housecall Pro';
      }
      $line = sprintf('Price book (%d services): %d of %d names from the settings found.', count($a['services']), $ok, count($check));
      if ($missing) $line .= ' Not found: ' . implode('; ', $missing) . '.';
      if ($price)   $line .= ' Different price: ' . implode('; ', $price) . '.';
      if ($missing || $price) $warn = true;
      $msg[] = $line;
    }
  }
  return [true, implode(' ', $msg), $warn];
}

/**
 * Make sure the lead source of the settings exists in Housecall Pro (creates it there
 * when it does not). @return array [bool ok, string message]
 */
function hf_hcp_ensure_lead_source() {
  $name = trim((string) hf_leads_settings('hcp_lead_source'));
  if ($name === '') return [false, 'No lead source is set (Leads → Settings → Housecall Pro → Lead source).'];
  $err  = '';
  $rows = hf_hcp_fetch_all('/lead_sources', 'lead_sources', $err, 3);
  if ($rows === null) return [false, $err];
  foreach ($rows as $row) {
    if (isset($row['name']) && is_scalar($row['name']) && hf_hcp_same($row['name'], $name)) {
      hf_hcp_refresh_account();
      return [true, sprintf('Lead source “%s” is already in Housecall Pro — nothing to add.', (string) $row['name'])];
    }
  }
  $r = hf_hcp_request('POST', '/lead_sources', ['name' => $name]);
  if ($r['error'] !== '') return [false, $r['error']];
  hf_hcp_refresh_account();
  return [true, sprintf('Lead source “%s” was added to Housecall Pro. New requests will carry it.', $name)];
}

/**
 * Creates one clearly labelled test lead, built like a real one (lead source, tags, a price
 * book service), so it shows what Housecall Pro accepts.
 * @return array [bool ok, string message, bool something needs attention]
 */
function hf_hcp_send_test_lead() {
  $body = [
    'customer' => ['first_name' => 'Website', 'last_name' => 'Test', 'mobile_number' => hf_hcp_digits(function_exists('hf_phone_link') ? hf_phone_link() : ''), 'notifications_enabled' => false],
    'note'     => "TEST lead from the website integration (" . wp_parse_url(home_url('/'), PHP_URL_HOST) . ").\nNothing to do — it is safe to delete this lead and the customer \"Website Test\".",
  ];
  $src = trim((string) hf_leads_settings('hcp_lead_source'));
  if ($src !== '') { $body['lead_source'] = $src; $body['customer']['lead_source'] = $src; }
  foreach (array_keys(hf_hcp_items()) as $slug) { // the first appliance that has a price book service
    $items = hf_hcp_line_items(['service' => $slug]);
    if ($items) { $body['line_items'] = $items; break; }
  }
  $tags = hf_hcp_tags();
  if ($tags) $body['tags'] = $tags;

  $res = hf_hcp_post_lead($body, []);
  $r   = $res['r'];
  if ($r['error'] !== '') return [false, $res['first_error'] !== '' ? $res['first_error'] : $r['error'], false];
  $num = isset($r['data']['number']) ? ' #' . $r['data']['number'] : '';
  $msg = 'Test lead' . $num . ' created — look in Housecall Pro → Job inbox → API Leads, then delete it there.';
  if ($res['dropped']) {
    $msg .= ' Housecall Pro took it only without ' . hf_hcp_dropped_text($res['dropped']) . ' (' . $res['first_error'] . ') — real requests are sent the same way until that is corrected.';
  } elseif (isset($body['line_items'])) {
    $msg .= ' It carries the service “' . $body['line_items'][0]['name'] . '”' . ($body['line_items'][0]['unit_price'] > 0 ? ' at ' . hf_hcp_money($body['line_items'][0]['unit_price']) : '') . '.';
  }
  return [true, $msg, (bool) $res['dropped']];
}
