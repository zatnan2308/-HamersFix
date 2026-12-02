<?php
/**
 * HamersFix — Leads admin: admin-post.php handlers for single leads + CSV.
 *
 *   hf_lead_update      POST  lead, status, notes      nonce hf_lead_update_{id}
 *   hf_lead_set_status  GET   lead, status             nonce hf_lead_status_{id}_{status}
 *   hf_lead_delete      GET|POST lead                  nonce hf_lead_delete_{id}
 *   hf_leads_export     GET   current list filters     nonce hf_leads_export
 *
 * All need `edit_others_posts`. Settings / test email / delete-spam handlers
 * live in admin-settings.php.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

add_action('admin_post_hf_lead_update', 'hf_la_handle_update');
add_action('admin_post_hf_lead_set_status', 'hf_la_handle_set_status');
add_action('admin_post_hf_lead_delete', 'hf_la_handle_delete');
add_action('admin_post_hf_leads_export', 'hf_la_handle_export');

/** Lead detail form: status + internal notes. */
function hf_la_handle_update() {
  global $wpdb;
  $id = isset($_POST['lead']) && is_scalar($_POST['lead']) ? absint($_POST['lead']) : 0;
  check_admin_referer('hf_lead_update_' . $id);
  hf_la_require_cap(hf_la_cap());
  hf_la_ready();

  $lead = hf_la_get_lead($id);
  if (!$lead) hf_la_redirect(hf_la_url(), ['hf_notice' => 'notfound']);

  $status = isset($_POST['status']) && is_string($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
  if (!isset(hf_lead_statuses()[$status])) $status = (string) $lead['status'];

  $notes = isset($_POST['notes']) && is_string($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : '';
  $notes = function_exists('mb_substr') ? mb_substr($notes, 0, 10000) : substr($notes, 0, 10000);

  $ok = $wpdb->update(
    hf_leads_table(),
    ['status' => $status, 'notes' => $notes, 'updated_at' => current_time('mysql', true)],
    ['id' => $id],
    ['%s', '%s', '%s'],
    ['%d']
  );
  if ($ok === false) hf_la_redirect(hf_la_lead_url($id), ['hf_notice' => 'error']);
  if ($status !== $lead['status']) do_action('hf_leads_status_updated', [$id], $status);

  hf_la_redirect(hf_la_lead_url($id), ['hf_notice' => 'updated']);
}

/** Row action / detail quick action: set one lead's status (Mark as spam / Not spam). */
function hf_la_handle_set_status() {
  $id     = isset($_GET['lead']) && is_scalar($_GET['lead']) ? absint($_GET['lead']) : 0;
  $status = isset($_GET['status']) && is_string($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
  check_admin_referer('hf_lead_status_' . $id . '_' . $status);
  hf_la_require_cap(hf_la_cap());
  hf_la_ready();

  $back = hf_la_referer_url(true);
  if (!isset(hf_lead_statuses()[$status])) hf_la_redirect($back, ['hf_notice' => 'error']);
  if (!hf_la_get_lead($id)) hf_la_redirect(hf_la_url(), ['hf_notice' => 'notfound']);

  hf_la_set_status_ids([$id], $status);
  hf_la_redirect($back, ['hf_notice' => 'status', 'hf_n' => 1, 'hf_st' => $status]);
}

/** Delete one lead (row action link or detail-screen form). */
function hf_la_handle_delete() {
  $raw = isset($_REQUEST['lead']) && is_scalar($_REQUEST['lead']) ? $_REQUEST['lead'] : 0;
  $id  = absint($raw);
  check_admin_referer('hf_lead_delete_' . $id);
  hf_la_require_cap(hf_la_cap());
  hf_la_ready();

  $n = hf_la_delete_ids([$id]);
  // Never go back to the (now deleted) detail screen.
  hf_la_redirect(hf_la_referer_url(false), $n ? ['hf_notice' => 'deleted', 'hf_n' => $n] : ['hf_notice' => 'notfound']);
}

/* ---- CSV export ------------------------------------------------ */

function hf_la_csv_columns() {
  return [
    'id'            => 'ID',
    'created_local' => 'Date (site time)',
    'created_at'    => 'Date (UTC)',
    'status'        => 'Status',
    'name'          => 'Name',
    'first_name'    => 'First name',
    'last_name'     => 'Last name',
    'phone'         => 'Phone',
    'email'         => 'Email',
    'address'       => 'Address',
    'zip'           => 'ZIP',
    'city'          => 'City',
    'in_area'       => 'In service area',
    'service'       => 'Appliance',
    'appliance_info' => 'Brand and type',
    'pref_date'     => 'Preferred day',
    'pref_time'     => 'Preferred time',
    'message'       => 'Issue',
    'form_location' => 'Form',
    'page_title'    => 'Page title',
    'page_url'      => 'Page URL',
    'landing_page'  => 'Landing page',
    'referrer'      => 'Referrer',
    'channel'       => 'Channel',
    'utm_source'    => 'UTM source',
    'utm_medium'    => 'UTM medium',
    'utm_campaign'  => 'UTM campaign',
    'utm_term'      => 'UTM term (keyword)',
    'utm_content'   => 'UTM content',
    'click_id_type' => 'Click ID type',
    'click_id'      => 'Click ID',
    'device'        => 'Device',
    'os'            => 'OS',
    'browser'       => 'Browser',
    'user_agent'    => 'User agent',
    'ip'            => 'IP (anonymised)',
    'notes'         => 'Internal notes',
    'updated_at'    => 'Updated (UTC)',
    'hcp_status'    => 'Housecall Pro',
    'hcp_lead_id'   => 'Housecall Pro lead ID',
  ];
}

/** Neutralise spreadsheet formulas in visitor-supplied text (CSV injection). */
function hf_la_csv_cell($v) {
  $v = (string) $v;
  if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) $v = "'" . $v;
  return $v;
}

function hf_la_csv_row(array $r) {
  $vocab = ['status' => 'statuses', 'service' => 'services', 'channel' => 'channels', 'form_location' => 'form_locations'];
  $out   = [];
  foreach (array_keys(hf_la_csv_columns()) as $k) {
    if ($k === 'created_local') {
      $v = hf_leads_local_time($r['created_at'], 'Y-m-d H:i:s');
    } elseif ($k === 'in_area') {
      $v = ($r['in_area'] === null || $r['in_area'] === '') ? 'Unknown' : ((int) $r['in_area'] === 1 ? 'Yes' : 'No');
    } elseif (isset($vocab[$k])) {
      $v = (string) $r[$k] !== '' ? hf_lead_label($vocab[$k], (string) $r[$k]) : '';
    } else {
      $v = isset($r[$k]) ? (string) $r[$k] : '';
    }
    $out[] = hf_la_csv_cell($v);
  }
  return $out;
}

/** Stream the current filtered list (range + status view + filters + search) as CSV. */
function hf_la_handle_export() {
  global $wpdb;
  check_admin_referer('hf_leads_export');
  hf_la_require_cap(hf_la_cap());
  hf_la_ready();

  $range = hf_la_range();
  $state = hf_la_list_state();
  list($where, $params) = hf_la_leads_where($state, $range);
  $order = $state['order'] === 'asc' ? 'ASC' : 'DESC';
  $t     = hf_leads_table();

  $file = 'leads-' . current_time('Y-m-d-His') . '.csv';
  nocache_headers();
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $file . '"');
  header('X-Content-Type-Options: nosniff');

  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows accents / dashes correctly
  fputcsv($out, array_values(hf_la_csv_columns()), ',', '"', '');

  $batch  = 500;
  $offset = 0;
  do {
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT * FROM {$t} WHERE {$where} ORDER BY created_at {$order}, id {$order} LIMIT %d OFFSET %d",
      array_merge($params, [$batch, $offset])
    ), ARRAY_A);
    $rows = is_array($rows) ? $rows : [];
    foreach ($rows as $r) fputcsv($out, hf_la_csv_row($r), ',', '"', '');
    $offset += $batch;
  } while (count($rows) === $batch);

  fclose($out);
  exit;
}
