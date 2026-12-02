<?php
/**
 * HamersFix — Leads admin: single-lead screen (admin.php?page=hf-leads&lead=ID).
 *
 * Header (who / what / when + Call · Text · Map), a status stepper (one click
 * → admin-post hf_lead_set_status), then Request · Contact · Where it came
 * from · Visitor journey, and a side column with status + internal notes
 * (→ admin-post hf_lead_update), Device and Delete (→ admin-post
 * hf_lead_delete). Everything stored is visitor input: escaped.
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
  $back_html = sprintf(
    '<p class="hf-back"><a href="%1$s"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>%2$s</a></p>',
    esc_url(remove_query_arg(['hf_notice', 'hf_n', 'hf_st'], $back)),
    esc_html__('All leads', 'hamersfix')
  );

  if (!$lead) {
    echo $back_html; // escaped above
    hf_la_page_head(__('Lead not found', 'hamersfix'));
    hf_la_render_notices();
    echo '<div class="hf-card hf-card--empty"><div class="hf-card__body"><p class="hf-empty__title">' . esc_html__('This lead does not exist or has been deleted.', 'hamersfix') . '</p></div></div>';
    return;
  }

  $id     = (int) $lead['id'];
  $name   = (string) $lead['name'] !== '' ? $lead['name'] : __('(no name)', 'hamersfix');
  $ts     = strtotime($lead['created_at'] . ' UTC');
  $status = (string) $lead['status'];
  $phone  = (string) $lead['phone'];
  $in     = ($lead['in_area'] === null || $lead['in_area'] === '') ? null : (int) $lead['in_area'];
  $where  = hf_lead_address_line($lead); // street + city + ZIP (older leads: whatever was typed)
  $maps   = (string) $lead['address'] !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($where) : '';

  /* ---- Header: who, what, when + one-tap actions ---- */
  $meta   = [];
  $meta[] = '<strong>' . esc_html(hf_lead_label('services', (string) $lead['service'])) . '</strong>';
  if ((string) $lead['city'] !== '')     $meta[] = esc_html($lead['city'] . ((string) $lead['zip'] !== '' ? ' ' . $lead['zip'] : ''));
  elseif ((string) $lead['zip'] !== '')  $meta[] = esc_html(sprintf(__('ZIP %s', 'hamersfix'), $lead['zip']));
  $meta[] = esc_html(hf_leads_local_time($lead['created_at'], 'D, M j, Y · g:i A'))
    . ($ts ? ' <span class="hf-muted">(' . esc_html(sprintf(__('%s ago', 'hamersfix'), human_time_diff($ts, time()))) . ')</span>' : '');
  $meta[] = hf_la_channel_chip($lead['channel']);

  echo $back_html; // escaped above
  echo '<header class="hf-lead-head">';
  echo hf_la_avatar($lead['name'], 'lg');
  printf(
    '<div class="hf-lead-head__main"><h1 class="hf-lead-head__name">%1$s <span class="hf-lead-head__id">#%2$d</span> %3$s</h1><p class="hf-lead-head__meta">%4$s</p></div>',
    esc_html($name),
    $id,
    hf_la_status_pill($status),
    implode('<span class="hf-dot" aria-hidden="true">·</span>', $meta)
  );
  echo '<div class="hf-lead-head__actions">';
  if ($phone !== '') {
    printf(
      '<a class="hf-btn hf-btn--cta" href="%1$s"><span class="dashicons dashicons-phone" aria-hidden="true"></span>%2$s</a>',
      esc_url(hf_la_tel_href($phone)),
      esc_html(sprintf(__('Call %s', 'hamersfix'), $phone))
    );
    printf(
      '<a class="hf-btn" href="%1$s"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span>%2$s</a>',
      esc_url(str_replace('tel:', 'sms:', hf_la_tel_href($phone)), ['sms']),
      esc_html__('Text', 'hamersfix')
    );
  }
  if ($maps !== '') {
    printf(
      '<a class="hf-btn" href="%1$s" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-location" aria-hidden="true"></span>%2$s</a>',
      esc_url($maps),
      esc_html__('Map', 'hamersfix')
    );
  }
  echo '</div></header><hr class="wp-header-end">';
  hf_la_render_notices();

  /* ---- Status stepper: one click moves the lead along ---- */
  $flow   = ['new', 'contacted', 'booked', 'completed'];
  $pos    = array_search($status, $flow, true);
  $labels = hf_lead_statuses();
  echo '<nav class="hf-steps" aria-label="' . esc_attr__('Lead status', 'hamersfix') . '"><ol class="hf-steps__flow">';
  foreach ($flow as $i => $st) {
    $cls = $st === $status ? ' is-current' : (($pos !== false && $i < $pos) ? ' is-done' : '');
    if ($st === $status) {
      printf('<li class="hf-steps__step%1$s" aria-current="step"><span>%2$s</span></li>', $cls, esc_html($labels[$st]));
    } else {
      printf(
        '<li class="hf-steps__step%1$s"><a href="%2$s" title="%3$s">%4$s</a></li>',
        $cls,
        esc_url(hf_la_status_url($id, $st)),
        esc_attr(sprintf(__('Set status: %s', 'hamersfix'), $labels[$st])),
        esc_html($labels[$st])
      );
    }
  }
  echo '</ol><div class="hf-steps__side">';
  foreach (['lost', 'spam'] as $st) {
    if ($st === $status) {
      printf('<span class="hf-steps__alt is-current hf-steps__alt--%1$s">%2$s</span>', esc_attr($st), esc_html($labels[$st]));
    } else {
      printf(
        '<a class="hf-steps__alt hf-steps__alt--%1$s" href="%2$s">%3$s</a>',
        esc_attr($st),
        esc_url(hf_la_status_url($id, $st)),
        esc_html($st === 'spam' ? __('Mark as spam', 'hamersfix') : __('Mark as lost', 'hamersfix'))
      );
    }
  }
  echo '</div></nav>';

  echo '<div class="hf-detail"><div class="hf-detail__main">';

  /* ---- Request (what the customer wrote comes first) ---- */
  $message = trim((string) $lead['message']);
  hf_la_card_open(__('Request', 'hamersfix'), '', 'wide');
  if ($message !== '') echo '<blockquote class="hf-message">' . nl2br(esc_html($message)) . '</blockquote>';
  hf_la_dl([
    __('Appliance', 'hamersfix')    => esc_html(hf_lead_label('services', (string) $lead['service'])),
    __('Brand and type', 'hamersfix')  => hf_la_txt($lead['appliance_info']),
    __('Preferred visit', 'hamersfix') => esc_html(hf_lead_pref_label($lead)),
    __('Submitted', 'hamersfix')    => esc_html(hf_leads_local_time($lead['created_at'], 'l, M j, Y g:i A')),
    __('Last updated', 'hamersfix') => $lead['updated_at'] ? esc_html(hf_leads_local_time($lead['updated_at'], 'M j, Y g:i A')) : '',
  ]);
  hf_la_card_close();

  /* ---- Contact ---- */
  if ($in === 1)      $in_html = '<span class="hf-badge hf-badge--ok">' . esc_html__('Yes — in service area', 'hamersfix') . '</span>';
  elseif ($in === 0)  $in_html = '<span class="hf-badge hf-badge--warn">' . esc_html__('No — outside service area', 'hamersfix') . '</span>';
  else                $in_html = '<span class="hf-badge">' . esc_html__('Unknown (no ZIP or city recognised)', 'hamersfix') . '</span>';

  $phone_html = $phone !== '' ? sprintf('<a class="hf-tel hf-tel--big" href="%1$s">%2$s</a>', esc_url(hf_la_tel_href($phone)), esc_html($phone)) : '';
  $addr_html  = hf_la_txt($lead['address']);
  if ($addr_html !== '' && $maps !== '') {
    $addr_html .= sprintf(' <a class="hf-small" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url($maps), esc_html__('Open in Google Maps', 'hamersfix'));
  }
  $contact = [
    __('Name', 'hamersfix')  => hf_la_txt($lead['name']),
    __('Phone', 'hamersfix') => $phone_html,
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
  // Only the UTM tags that are actually set — five dashes tell nobody anything.
  $attr = [__('Channel', 'hamersfix') => hf_la_channel_chip($lead['channel'])];
  foreach (['utm_source' => __('Source', 'hamersfix'), 'utm_medium' => __('Medium', 'hamersfix'), 'utm_campaign' => __('Campaign', 'hamersfix'), 'utm_term' => __('Keyword', 'hamersfix'), 'utm_content' => __('Ad content', 'hamersfix')] as $k => $label) {
    if ((string) $lead[$k] !== '') $attr[$label] = hf_la_txt($lead[$k]);
  }
  if ($click !== '') $attr[__('Click ID', 'hamersfix')] = $click;
  $attr[__('Landing page', 'hamersfix')] = (string) $lead['landing_page'] !== '' ? hf_la_ext_link($lead['landing_page'], hf_la_short_url($lead['landing_page'], 80)) : '';
  $attr[__('Referrer', 'hamersfix')]     = (string) $lead['referrer'] !== '' ? hf_la_ext_link($lead['referrer'], hf_la_short_url($lead['referrer'], 80)) : '';
  $attr[__('Form', 'hamersfix')]         = esc_html(hf_lead_label('form_locations', (string) $lead['form_location']));
  $attr[__('Submitted on', 'hamersfix')] = $page;

  hf_la_card_open(__('Where it came from', 'hamersfix'));
  hf_la_dl($attr);
  hf_la_card_close();

  /* ---- Visitor journey ---- */
  hf_la_render_journey($lead);

  echo '</div><aside class="hf-detail__side">';

  /* ---- Follow-up ---- */
  hf_la_card_open(__('Follow-up', 'hamersfix'), '', 'accent');
  ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-manage">
    <input type="hidden" name="action" value="hf_lead_update">
    <input type="hidden" name="lead" value="<?php echo (int) $id; ?>">
    <?php wp_nonce_field('hf_lead_update_' . $id); ?>
    <p class="hf-field">
      <label for="hf-lead-status"><?php esc_html_e('Status', 'hamersfix'); ?></label>
      <select name="status" id="hf-lead-status">
        <?php foreach (hf_lead_statuses() as $slug => $label) : ?>
          <option value="<?php echo esc_attr($slug); ?>"<?php selected($lead['status'], $slug); ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
      </select>
    </p>
    <p class="hf-field">
      <label for="hf-lead-notes"><?php esc_html_e('Internal notes', 'hamersfix'); ?></label>
      <textarea name="notes" id="hf-lead-notes" rows="8" class="large-text" placeholder="<?php esc_attr_e('Call outcome, quote, appointment time…', 'hamersfix'); ?>"><?php echo esc_textarea((string) $lead['notes']); ?></textarea>
      <span class="description"><?php esc_html_e('Only visible to your team in the admin.', 'hamersfix'); ?></span>
    </p>
    <button type="submit" class="hf-btn hf-btn--primary hf-btn--block"><?php esc_html_e('Save status and notes', 'hamersfix'); ?></button>
  </form>
  <?php
  hf_la_card_close();

  /* ---- Housecall Pro ---- */
  hf_la_hcp_detail_card($lead);

  /* ---- Device ---- */
  hf_la_card_open(__('Device', 'hamersfix'));
  hf_la_dl([
    __('Device', 'hamersfix')          => sprintf('<span class="dashicons %1$s hf-dev-ico" aria-hidden="true"></span> %2$s', esc_attr(hf_la_device_icon($lead['device'])), esc_html(implode(' · ', array_filter([hf_la_device_label((string) $lead['device']), (string) $lead['os'], (string) $lead['browser']])))),
    __('IP (anonymised)', 'hamersfix') => hf_la_txt($lead['ip']),
  ]);
  if ((string) $lead['user_agent'] !== '') {
    echo '<details class="hf-more"><summary>' . esc_html__('User agent', 'hamersfix') . '</summary><code class="hf-code hf-code--ua">' . esc_html($lead['user_agent']) . '</code></details>';
  }
  hf_la_card_close();

  /* ---- Danger zone ---- */
  $confirm = 'return confirm(' . wp_json_encode(__('Delete this lead permanently? This cannot be undone.', 'hamersfix')) . ');';
  ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-danger" onsubmit="<?php echo esc_attr($confirm); ?>">
    <input type="hidden" name="action" value="hf_lead_delete">
    <input type="hidden" name="lead" value="<?php echo (int) $id; ?>">
    <?php wp_nonce_field('hf_lead_delete_' . $id); ?>
    <button type="submit" class="hf-btn hf-btn--danger"><span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e('Delete this lead', 'hamersfix'); ?></button>
  </form>
  <?php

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
    case 'lead_thanks':
      return '<strong>' . esc_html__('Reached the thank-you page', 'hamersfix') . '</strong> <span class="hf-muted">' . esc_html__('— conversion counted (Google Ads / GA4)', 'hamersfix') . '</span>';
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
    if (in_array($type, ['lead_submit', 'lead_thanks', 'call_click'], true)) $cls[] = 'is-key';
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
