<?php
/**
 * HamersFix — Leads admin: single-lead screen (admin.php?page=hf-leads&lead=ID).
 *
 * Panels: Contact · Request · Attribution · Device · Visitor journey, plus a
 * side card with the status dropdown + internal notes (→ admin-post
 * hf_lead_update) and Delete (→ admin-post hf_lead_delete). Everything stored
 * is visitor input: escaped.
 *
 * Visitor journey: the site-activity events of the lead's visitor_id from 30
 * days before until 10 minutes after the lead (newest 200 shown, oldest
 * first), grouped by session. Uses KEY visitor_id.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

/** <dl> of label => pre-escaped HTML ('' renders a muted dash). */
function hf_la_dl(array $pairs) {
  echo '<dl class="hf-dl">';
  foreach ($pairs as $label => $html) {
    printf(
      '<dt>%1$s</dt><dd>%2$s</dd>',
      esc_html($label),
      ($html === '' || $html === null) ? '<span class="hf-muted">—</span>' : $html
    );
  }
  echo '</dl>';
}

/** Escaped text or '' (so hf_la_dl shows a dash). */
function hf_la_txt($v) {
  $v = trim((string) $v);
  return $v === '' ? '' : esc_html($v);
}

function hf_la_render_detail($id) {
  $lead = hf_la_get_lead($id);
  $ref  = wp_get_referer();
  $back = ($ref && strpos($ref, 'page=' . HF_LEADS_PAGE) !== false && strpos($ref, 'lead=') === false) ? $ref : hf_la_url();

  printf(
    '<p class="hf-back"><a href="%1$s"><span aria-hidden="true">←</span> %2$s</a></p>',
    esc_url(remove_query_arg(['hf_notice', 'hf_n', 'hf_st'], $back)),
    esc_html__('Back to leads', 'hamersfix')
  );

  if (!$lead) {
    echo '<h1>' . esc_html__('Lead not found', 'hamersfix') . '</h1>';
    echo '<hr class="wp-header-end">';
    hf_la_render_notices();
    echo '<p class="hf-empty">' . esc_html__('This lead does not exist or has been deleted.', 'hamersfix') . '</p>';
    return;
  }

  $id   = (int) $lead['id'];
  $name = (string) $lead['name'] !== '' ? $lead['name'] : __('(no name)', 'hamersfix');
  $ts   = strtotime($lead['created_at'] . ' UTC');

  printf(
    '<h1 class="wp-heading-inline">%1$s</h1> %2$s',
    esc_html(sprintf(__('Lead #%1$d — %2$s', 'hamersfix'), $id, $name)),
    hf_la_status_pill($lead['status'])
  );
  echo '<hr class="wp-header-end">';
  hf_la_render_notices();

  echo '<div class="hf-detail"><div class="hf-detail__main">';

  /* ---- Contact ---- */
  $in = ($lead['in_area'] === null || $lead['in_area'] === '') ? null : (int) $lead['in_area'];
  if ($in === 1)      $in_html = '<span class="hf-badge hf-badge--ok">' . esc_html__('Yes — in service area', 'hamersfix') . '</span>';
  elseif ($in === 0)  $in_html = '<span class="hf-badge hf-badge--warn">' . esc_html__('No — outside service area', 'hamersfix') . '</span>';
  else                $in_html = '<span class="hf-badge">' . esc_html__('Unknown (no ZIP or city recognised)', 'hamersfix') . '</span>';

  $phone_html = '';
  if ((string) $lead['phone'] !== '') {
    $phone_html = sprintf('<a class="hf-tel hf-tel--big" href="%1$s">%2$s</a>', esc_url(hf_la_tel_href($lead['phone'])), esc_html($lead['phone']));
  }
  $addr_html = hf_la_txt($lead['address']);
  if ($addr_html !== '') {
    $maps = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode((string) $lead['address']);
    $addr_html .= sprintf(' <a class="hf-small" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url($maps), esc_html__('Open in Google Maps', 'hamersfix'));
  }
  $contact = [
    __('Name', 'hamersfix')    => hf_la_txt($lead['name']),
    __('Phone', 'hamersfix')   => $phone_html,
  ];
  if ((string) $lead['email'] !== '') {
    $contact[__('Email', 'hamersfix')] = sprintf('<a href="%1$s">%2$s</a>', esc_url('mailto:' . sanitize_email($lead['email'])), esc_html($lead['email']));
  }
  $contact[__('Address', 'hamersfix')]         = $addr_html;
  $contact[__('ZIP', 'hamersfix')]             = hf_la_txt($lead['zip']);
  $contact[__('City', 'hamersfix')]            = hf_la_txt($lead['city']);
  $contact[__('In service area', 'hamersfix')] = $in_html;

  hf_la_card_open(__('Contact', 'hamersfix'));
  hf_la_dl($contact);
  hf_la_card_close();

  /* ---- Request ---- */
  $submitted = esc_html(hf_leads_local_time($lead['created_at'], 'l, M j, Y g:i A'));
  if ($ts) $submitted .= ' <span class="hf-muted">(' . esc_html(sprintf(__('%s ago', 'hamersfix'), human_time_diff($ts, time()))) . ')</span>';
  $message = trim((string) $lead['message']);

  hf_la_card_open(__('Request', 'hamersfix'));
  hf_la_dl([
    __('Appliance', 'hamersfix')    => esc_html(hf_lead_label('services', (string) $lead['service'])),
    __('Issue', 'hamersfix')        => $message !== '' ? '<div class="hf-message">' . nl2br(esc_html($message)) . '</div>' : '',
    __('Submitted', 'hamersfix')    => $submitted,
    __('Last updated', 'hamersfix') => $lead['updated_at'] ? esc_html(hf_leads_local_time($lead['updated_at'], 'M j, Y g:i A')) : '',
  ]);
  hf_la_card_close();

  /* ---- Attribution ---- */
  $click = '';
  if ((string) $lead['click_id_type'] !== '') {
    $click = '<strong>' . esc_html(strtoupper($lead['click_id_type'])) . '</strong>';
    if ((string) $lead['click_id'] !== '') $click .= '<code class="hf-code">' . esc_html($lead['click_id']) . '</code>';
  }
  $page = '';
  if ((string) $lead['page_url'] !== '') {
    $page = ((string) $lead['page_title'] !== '' ? esc_html($lead['page_title']) . '<br>' : '') . hf_la_ext_link($lead['page_url'], hf_la_short_url($lead['page_url'], 80));
  } elseif ((string) $lead['page_title'] !== '') {
    $page = esc_html($lead['page_title']);
  }

  hf_la_card_open(__('Attribution', 'hamersfix'));
  hf_la_dl([
    __('Channel', 'hamersfix')       => '<strong>' . esc_html(hf_lead_label('channels', (string) $lead['channel'])) . '</strong>',
    __('utm_source', 'hamersfix')    => hf_la_txt($lead['utm_source']),
    __('utm_medium', 'hamersfix')    => hf_la_txt($lead['utm_medium']),
    __('utm_campaign', 'hamersfix')  => hf_la_txt($lead['utm_campaign']),
    __('utm_term', 'hamersfix')      => hf_la_txt($lead['utm_term']),
    __('utm_content', 'hamersfix')   => hf_la_txt($lead['utm_content']),
    __('Click ID', 'hamersfix')      => $click,
    __('Landing page', 'hamersfix')  => (string) $lead['landing_page'] !== '' ? hf_la_ext_link($lead['landing_page'], hf_la_short_url($lead['landing_page'], 80)) : '',
    __('Referrer', 'hamersfix')      => (string) $lead['referrer'] !== '' ? hf_la_ext_link($lead['referrer'], hf_la_short_url($lead['referrer'], 80)) : '',
    __('Form', 'hamersfix')          => esc_html(hf_lead_label('form_locations', (string) $lead['form_location'])),
    __('Submitted on', 'hamersfix')  => $page,
  ]);
  hf_la_card_close();

  /* ---- Device ---- */
  hf_la_card_open(__('Device', 'hamersfix'));
  hf_la_dl([
    __('Device', 'hamersfix')          => sprintf('<span class="dashicons %1$s hf-dev-ico" aria-hidden="true"></span> %2$s', esc_attr(hf_la_device_icon($lead['device'])), esc_html(hf_la_device_label((string) $lead['device']))),
    __('Operating system', 'hamersfix') => hf_la_txt($lead['os']),
    __('Browser', 'hamersfix')         => hf_la_txt($lead['browser']),
    __('User agent', 'hamersfix')      => (string) $lead['user_agent'] !== '' ? '<code class="hf-code hf-code--ua">' . esc_html($lead['user_agent']) . '</code>' : '',
    __('IP (anonymised)', 'hamersfix') => hf_la_txt($lead['ip']),
  ]);
  hf_la_card_close();

  /* ---- Visitor journey ---- */
  hf_la_render_journey($lead);

  echo '</div><aside class="hf-detail__side">';

  /* ---- Manage ---- */
  hf_la_card_open(__('Follow-up', 'hamersfix'), '', 'accent');
  if ((string) $lead['phone'] !== '') {
    printf(
      '<p><a class="button button-primary hf-btn-call" href="%1$s"><span class="dashicons dashicons-phone" aria-hidden="true"></span> %2$s</a></p>',
      esc_url(hf_la_tel_href($lead['phone'])),
      esc_html(sprintf(__('Call %s', 'hamersfix'), $lead['phone']))
    );
  }
  ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-manage">
    <input type="hidden" name="action" value="hf_lead_update">
    <input type="hidden" name="lead" value="<?php echo (int) $id; ?>">
    <?php wp_nonce_field('hf_lead_update_' . $id); ?>
    <p>
      <label for="hf-lead-status"><strong><?php esc_html_e('Status', 'hamersfix'); ?></strong></label><br>
      <select name="status" id="hf-lead-status">
        <?php foreach (hf_lead_statuses() as $slug => $label) : ?>
          <option value="<?php echo esc_attr($slug); ?>"<?php selected($lead['status'], $slug); ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
      </select>
    </p>
    <p>
      <label for="hf-lead-notes"><strong><?php esc_html_e('Internal notes', 'hamersfix'); ?></strong></label>
      <textarea name="notes" id="hf-lead-notes" rows="8" class="large-text" placeholder="<?php esc_attr_e('Call outcome, quote, appointment time…', 'hamersfix'); ?>"><?php echo esc_textarea((string) $lead['notes']); ?></textarea>
      <span class="description"><?php esc_html_e('Only visible to your team in the admin.', 'hamersfix'); ?></span>
    </p>
    <?php submit_button(__('Save', 'hamersfix'), 'primary', 'submit', false); ?>
  </form>
  <?php
  hf_la_card_close();

  /* ---- Danger zone ---- */
  hf_la_card_open(__('Remove', 'hamersfix'));
  if ($lead['status'] !== 'spam') {
    printf(
      '<p><a class="button" href="%1$s">%2$s</a></p>',
      esc_url(hf_la_post_url('hf_lead_set_status', ['lead' => $id, 'status' => 'spam'], 'hf_lead_status_' . $id . '_spam')),
      esc_html__('Mark as spam', 'hamersfix')
    );
  } else {
    printf(
      '<p><a class="button" href="%1$s">%2$s</a></p>',
      esc_url(hf_la_post_url('hf_lead_set_status', ['lead' => $id, 'status' => 'new'], 'hf_lead_status_' . $id . '_new')),
      esc_html__('Not spam — move back to New', 'hamersfix')
    );
  }
  $confirm = 'return confirm(' . wp_json_encode(__('Delete this lead permanently? This cannot be undone.', 'hamersfix')) . ');';
  ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="<?php echo esc_attr($confirm); ?>">
    <input type="hidden" name="action" value="hf_lead_delete">
    <input type="hidden" name="lead" value="<?php echo (int) $id; ?>">
    <?php wp_nonce_field('hf_lead_delete_' . $id); ?>
    <button type="submit" class="button hf-btn-delete"><?php esc_html_e('Delete lead', 'hamersfix'); ?></button>
  </form>
  <?php
  hf_la_card_close();

  echo '</aside></div>';
}

/* ================================================================
 * Visitor journey
 * ================================================================ */

function hf_la_journey_limit() { return 200; }

/**
 * One visitor's events between two UTC datetimes: the newest $limit rows,
 * returned oldest first. @return array [rows, truncated]
 */
function hf_la_journey_events($vid, $from, $to, $limit) {
  global $wpdb;
  $rows = $wpdb->get_results($wpdb->prepare(
    'SELECT id, created_at, type, location, label, value, page_url, page_title, session_id, channel, device FROM ' . hf_events_table()
      . ' WHERE visitor_id = %s AND created_at >= %s AND created_at <= %s ORDER BY created_at DESC, id DESC LIMIT %d',
    $vid, $from, $to, (int) $limit + 1
  ), ARRAY_A);
  $rows = is_array($rows) ? $rows : [];
  $cut  = count($rows) > $limit;
  if ($cut) $rows = array_slice($rows, 0, $limit);
  return [array_reverse($rows), $cut];
}

/** Header numbers: sessions / page views up to the lead, engaged time, first source, first seen. */
function hf_la_journey_summary($vid, $from, $lead_at, $to) {
  global $wpdb;
  $t   = hf_events_table();
  $row = $wpdb->get_row($wpdb->prepare(
    "SELECT COUNT(DISTINCT CASE WHEN created_at <= %s THEN NULLIF(session_id, '') END) AS sessions,
        SUM(CASE WHEN type = %s AND created_at <= %s THEN 1 ELSE 0 END) AS pages,
        SUBSTRING(MIN(CONCAT(created_at, channel)), 20) AS first_channel
      FROM {$t} WHERE visitor_id = %s AND created_at >= %s AND created_at <= %s",
    $lead_at, 'page_view', $lead_at, $vid, $from, $to
  ), ARRAY_A);
  // Cumulative engagement values → MAX per page view (label 'pv:…'), then sum.
  $eng = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COALESCE(SUM(x.v), 0) FROM (
        SELECT LEAST(GREATEST(MAX(value), 0), 3600) AS v FROM {$t}
        WHERE visitor_id = %s AND type = %s AND created_at >= %s AND created_at <= %s AND label <> '' AND value IS NOT NULL
        GROUP BY label
      ) x",
    $vid, 'page_engagement', $from, $to
  ));
  $first = $wpdb->get_var($wpdb->prepare("SELECT MIN(created_at) FROM {$t} WHERE visitor_id = %s", $vid));
  return [
    'sessions'      => isset($row['sessions']) ? (int) $row['sessions'] : 0,
    'pages'         => isset($row['pages']) ? (int) $row['pages'] : 0,
    'first_channel' => isset($row['first_channel']) ? (string) $row['first_channel'] : '',
    'engaged'       => $eng,
    'first_seen'    => $first ? (string) $first : '',
  ];
}

/** Readable description of one event (escaped HTML). */
function hf_la_journey_detail(array $e) {
  $type = (string) $e['type'];
  $loc  = (string) $e['location'];
  $lab  = trim((string) $e['label']);
  $val  = ($e['value'] === null || $e['value'] === '') ? null : (int) $e['value'];
  $q    = function ($s, $len = 90) { return '“' . esc_html(hf_la_excerpt($s, $len)) . '”'; };
  $area = function ($s) { return esc_html(hf_la_area_label($s)); };
  $form = function ($s) { return esc_html(hf_lead_label('form_locations', (string) $s)); };

  switch ($type) {
    case 'page_view':
      if ($loc === '404') return '<span class="hf-badge hf-badge--warn">404</span> ' . esc_html__('Page not found', 'hamersfix');
      $title = $lab !== '' ? $lab : trim((string) $e['page_title']);
      return sprintf(esc_html__('Opened %s', 'hamersfix'), $title !== '' ? $q($title) : esc_html__('a page', 'hamersfix'))
        . ($loc !== '' ? ' <span class="hf-badge">' . esc_html(hf_la_page_type_label($loc)) . '</span>' : '');
    case 'page_engagement':
      return sprintf(esc_html__('Spent %s on this page', 'hamersfix'), '<strong>' . esc_html(hf_la_duration((int) $val)) . '</strong>');
    case 'scroll_depth':
      return sprintf(esc_html__('Scrolled %s of the page', 'hamersfix'), '<strong>' . esc_html((int) $val . '%') . '</strong>');
    case 'section_view':
      return sprintf(esc_html__('Saw the section %s', 'hamersfix'), $lab !== '' ? $q($lab, 70) : $area($loc));
    case 'nav_click':
      return sprintf(esc_html__('Clicked %1$s in the %2$s', 'hamersfix'), $lab !== '' ? sprintf(esc_html__('the link %s', 'hamersfix'), $q($lab, 60)) : esc_html__('a link', 'hamersfix'), $area($loc));
    case 'cta_click':
      return sprintf(esc_html__('Clicked %1$s in the %2$s', 'hamersfix'), $lab !== '' ? $q($lab, 60) : esc_html__('a button', 'hamersfix'), $area($loc));
    case 'call_click':
      return '<strong>' . sprintf(esc_html__('Clicked the phone number in the %s', 'hamersfix'), esc_html(hf_la_call_location_label($loc))) . '</strong>'
        . ($lab !== '' ? ' ' . $q($lab, 40) : '');
    case 'email_click':
      return sprintf(esc_html__('Clicked the email address in the %s', 'hamersfix'), $area($loc));
    case 'outbound_click':
      return sprintf(esc_html__('Opened the external link %s', 'hamersfix'), '<code class="hf-path">' . esc_html(hf_la_excerpt($lab, 70)) . '</code>');
    case 'menu_open':
      return sprintf(esc_html__('Opened the menu %s', 'hamersfix'), esc_html(hf_la_menu_label($lab, $loc)));
    case 'faq_open':
      return sprintf(esc_html__('Opened FAQ: %s', 'hamersfix'), $q($lab, 110));
    case 'zip_check':
      $badge = $loc === 'covered' ? 'ok' : 'warn';
      return sprintf(esc_html__('Checked ZIP %s', 'hamersfix'), '<strong>' . esc_html(hf_la_excerpt($lab, 20)) . '</strong>')
        . ' <span class="hf-badge hf-badge--' . $badge . '">' . esc_html(hf_la_zip_result_label($loc)) . '</span>';
    case 'form_zip':
      $badge = $loc === 'in_area' ? 'ok' : 'warn';
      return sprintf(esc_html__('Typed ZIP %s in the form', 'hamersfix'), '<strong>' . esc_html(hf_la_excerpt($lab, 20)) . '</strong>')
        . ' <span class="hf-badge hf-badge--' . $badge . '">' . esc_html(hf_la_zip_result_label($loc)) . '</span>';
    case 'form_start':
      return sprintf(esc_html__('Started the %s', 'hamersfix'), $form($loc))
        . ($lab !== '' ? ' <span class="hf-muted">' . esc_html(sprintf(__('(appliance preselected: %s)', 'hamersfix'), hf_lead_label('services', $lab))) . '</span>' : '');
    case 'service_select':
      return sprintf(esc_html__('Chose %1$s in the %2$s', 'hamersfix'), '<strong>' . esc_html(hf_lead_label('services', $lab)) . '</strong>', $form($loc));
    case 'form_error':
      $server = strpos($lab, 'server:') === 0;
      $names  = [];
      foreach (array_filter(array_map('sanitize_key', explode(',', preg_replace('/^server:/', '', $lab)))) as $f) $names[] = hf_la_field_label($f);
      return sprintf(esc_html__('The %1$s showed errors for: %2$s', 'hamersfix'), $form($loc), '<strong>' . esc_html($names ? implode(', ', $names) : __('(unknown fields)', 'hamersfix')) . '</strong>')
        . ($server ? ' <span class="hf-muted">' . esc_html__('(rejected by the server)', 'hamersfix') . '</span>' : '');
    case 'form_abandon':
      return sprintf(
        esc_html__('Left the %1$s without sending — %2$s of 5 fields filled, last field: %3$s', 'hamersfix'),
        $form($loc),
        esc_html((string) (int) $val),
        esc_html(hf_la_field_label($lab))
      );
    case 'lead_submit':
      return '<strong>' . sprintf(esc_html__('Submitted the %s', 'hamersfix'), $form($loc)) . '</strong>'
        . ($lab !== '' ? ' — ' . esc_html(hf_lead_label('services', $lab)) : '');
    case 'copy':
      $what = ['phone' => __('the phone number', 'hamersfix'), 'email' => __('an email address', 'hamersfix'), 'text' => __('some text', 'hamersfix')];
      return sprintf(esc_html__('Copied %1$s in the %2$s', 'hamersfix'), esc_html(isset($what[$lab]) ? $what[$lab] : ($lab !== '' ? $lab : __('something', 'hamersfix'))), $area($loc));
  }
  $parts = [];
  if ($loc !== '') $parts[] = $loc;
  if ($lab !== '') $parts[] = hf_la_excerpt($lab, 80);
  if ($val !== null) $parts[] = (string) $val;
  return esc_html(implode(' · ', $parts));
}

/** Visitor journey card (full width in the detail grid). */
function hf_la_render_journey(array $lead) {
  hf_la_card_open(
    __('Visitor journey', 'hamersfix'),
    sprintf(__('What this visitor did on the site in the 30 days before the request (and up to 10 minutes after). Times in %s.', 'hamersfix'), hf_la_tz_label()),
    'wide'
  );

  $vid     = isset($lead['visitor_id']) ? (string) $lead['visitor_id'] : '';
  $lead_ts = strtotime((string) $lead['created_at'] . ' UTC');
  if ($vid === '' || !$lead_ts) {
    echo '<p class="hf-empty">' . esc_html__('No journey for this lead — site-activity tracking started after it was received (or the visitor’s browser blocked the tracking script).', 'hamersfix') . '</p>';
    hf_la_card_close();
    return;
  }

  $lead_at = gmdate('Y-m-d H:i:s', $lead_ts);
  $from    = gmdate('Y-m-d H:i:s', $lead_ts - 30 * DAY_IN_SECONDS);
  $to      = gmdate('Y-m-d H:i:s', $lead_ts + 10 * MINUTE_IN_SECONDS);
  $limit   = hf_la_journey_limit();
  list($rows, $cut) = hf_la_journey_events($vid, $from, $to, $limit);

  if (!$rows) {
    echo '<p class="hf-empty">' . esc_html__('No site activity was recorded for this visitor in the 30 days before the lead. Older events may have been removed by the retention setting in Settings.', 'hamersfix') . '</p>';
    hf_la_card_close();
    return;
  }

  /* ---- Summary ---- */
  $sum       = hf_la_journey_summary($vid, $from, $lead_at, $to);
  $first     = '';
  $first_sub = '';
  if ($sum['first_seen'] !== '') {
    $fts   = strtotime($sum['first_seen'] . ' UTC');
    $first = hf_leads_local_time($sum['first_seen'], 'M j, Y');
    $first_sub = ($fts && $lead_ts - $fts >= HOUR_IN_SECONDS)
      ? sprintf(__('%s before the lead', 'hamersfix'), human_time_diff($fts, $lead_ts))
      : __('same visit as the lead', 'hamersfix');
  }
  $items = [
    [hf_la_num($sum['sessions']), _n('session up to the lead', 'sessions up to the lead', $sum['sessions'], 'hamersfix')],
    [hf_la_num($sum['pages']), _n('page viewed', 'pages viewed', $sum['pages'], 'hamersfix')],
    [hf_la_duration($sum['engaged']), __('engaged time on the site', 'hamersfix')],
    [$sum['first_channel'] !== '' ? hf_lead_label('channels', $sum['first_channel']) : '—', __('source of the first visit in this window', 'hamersfix')],
  ];
  if ($first !== '') $items[] = [$first, sprintf(__('first seen on the site · %s', 'hamersfix'), $first_sub)];
  echo '<ul class="hf-jr-sum">';
  foreach ($items as $it) printf('<li><strong>%1$s</strong><span>%2$s</span></li>', esc_html($it[0]), esc_html($it[1]));
  echo '</ul>';
  if ($cut) {
    echo '<p class="hf-muted hf-small">' . esc_html(sprintf(__('Showing the latest %s events before the lead; earlier ones are hidden.', 'hamersfix'), number_format_i18n($limit))) . '</p>';
  }

  /* ---- Pre-pass: collapse cumulative time-on-page rows, session facts ---- */
  $keep = []; // engagement label → index of its highest value
  $sess = []; // session id → n, pages, start, end, channel, device
  foreach ($rows as $i => $e) {
    if ($e['type'] === 'page_engagement' && (string) $e['label'] !== '') {
      $l = (string) $e['label'];
      if (!isset($keep[$l]) || (int) $e['value'] >= (int) $rows[$keep[$l]]['value']) $keep[$l] = $i;
    }
    $sid = (string) $e['session_id'];
    if (!isset($sess[$sid])) {
      $sess[$sid] = ['n' => count($sess) + 1, 'pages' => 0, 'start' => $e['created_at'], 'end' => $e['created_at'], 'channel' => (string) $e['channel'], 'device' => (string) $e['device']];
    }
    $sess[$sid]['end'] = $e['created_at'];
    if ($e['type'] === 'page_view') $sess[$sid]['pages']++;
  }

  $types   = hf_event_types();
  $lead_id = (int) $lead['id'];
  $lead_sid = isset($lead['session_id']) ? (string) $lead['session_id'] : '';
  $marker  = function () use ($lead, $lead_id) {
    printf(
      '<tr class="hf-jr__lead"><td class="hf-jr__time">%1$s</td><td colspan="3"><span aria-hidden="true">★</span> %2$s</td></tr>',
      esc_html(hf_leads_local_time($lead['created_at'], 'g:i:s A')),
      esc_html(sprintf(__('This lead was received (Lead #%d)', 'hamersfix'), $lead_id))
    );
  };

  echo '<div class="hf-table-wrap"><table class="hf-table hf-jr"><thead><tr>';
  printf(
    '<th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th>',
    esc_html__('Time', 'hamersfix'),
    esc_html__('Event', 'hamersfix'),
    esc_html__('Details', 'hamersfix'),
    esc_html__('Page', 'hamersfix')
  );
  echo '</tr></thead><tbody>';

  $cur_sid   = null;
  $cur_day   = '';
  $prev_url  = null;
  $lead_done = false;
  foreach ($rows as $i => $e) {
    $type = (string) $e['type'];
    if ($type === 'page_engagement' && (string) $e['label'] !== '' && $keep[(string) $e['label']] !== $i) continue;

    if (!$lead_done && strcmp((string) $e['created_at'], $lead_at) > 0) {
      $marker();
      $lead_done = true;
    }

    $sid = (string) $e['session_id'];
    if ($sid !== $cur_sid) {
      $s      = $sess[$sid];
      $len    = max(0, strtotime($s['end'] . ' UTC') - strtotime($s['start'] . ' UTC'));
      $parts  = [
        sprintf(__('Session %d', 'hamersfix'), $s['n']),
        hf_leads_local_time($s['start'], 'D, M j · g:i A'),
        hf_lead_label('channels', $s['channel']),
        hf_la_device_label($s['device']),
        sprintf(_n('%s page', '%s pages', $s['pages'], 'hamersfix'), number_format_i18n($s['pages'])),
      ];
      if ($len >= 60) $parts[] = hf_la_duration($len);
      printf(
        '<tr class="hf-jr__session"><th colspan="4" scope="rowgroup">%1$s%2$s</th></tr>',
        esc_html(implode(' · ', $parts)),
        ($lead_sid !== '' && $sid === $lead_sid) ? ' <span class="hf-badge hf-badge--ok">' . esc_html__('Lead sent in this session', 'hamersfix') . '</span>' : ''
      );
      $cur_sid  = $sid;
      $cur_day  = hf_leads_local_time($s['start'], 'Y-m-d');
      $prev_url = null;
    }

    $day  = hf_leads_local_time($e['created_at'], 'Y-m-d');
    $time = hf_leads_local_time($e['created_at'], $day !== $cur_day ? 'M j, g:i:s A' : 'g:i:s A');
    $url  = (string) $e['page_url'];
    $page = ($url !== '' && ($url !== $prev_url || $type === 'page_view')) ? hf_la_ext_link($url, hf_la_short_url($url, 48)) : '';
    $prev_url = $url;

    $cls = [];
    if (in_array($type, ['lead_submit', 'call_click'], true)) $cls[] = 'is-key';
    if (in_array($type, ['form_error', 'form_abandon'], true)) $cls[] = 'is-warn';
    if ($lead_done) $cls[] = 'is-after';

    printf(
      '<tr%1$s><td class="hf-jr__time">%2$s</td><td class="hf-jr__type"><span class="hf-ev hf-ev--%3$s">%4$s</span></td><td>%5$s</td><td class="hf-jr__page">%6$s</td></tr>',
      $cls ? ' class="' . esc_attr(implode(' ', $cls)) . '"' : '',
      esc_html($time),
      esc_attr(sanitize_html_class($type, 'other')),
      esc_html(isset($types[$type]) ? $types[$type] : ucwords(str_replace('_', ' ', $type))),
      hf_la_journey_detail($e),
      $page
    );
  }
  if (!$lead_done) $marker();

  echo '</tbody></table></div>';
  hf_la_card_close();
}
