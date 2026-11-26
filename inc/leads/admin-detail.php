<?php
/**
 * HamersFix — Leads admin: single-lead screen (admin.php?page=hf-leads&lead=ID).
 *
 * Panels: Contact · Request · Attribution · Device, plus a side card with the
 * status dropdown + internal notes (→ admin-post hf_lead_update) and Delete
 * (→ admin-post hf_lead_delete). Everything stored is visitor input: escaped.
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
