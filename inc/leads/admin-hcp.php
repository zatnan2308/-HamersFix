<?php
/**
 * HamersFix — Leads admin: Housecall Pro (settings card, API-key field, checks, the
 * "Housecall Pro" card on a lead). The sending itself is in leads-hcp.php.
 *
 * The API key field is write-only: it is typed by an administrator, stored in its own
 * option and never printed back — the screen shows only its last four characters.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

add_action('admin_post_hf_leads_hcp_test', 'hf_la_handle_hcp_test');
add_action('admin_post_hf_leads_hcp_test_lead', 'hf_la_handle_hcp_test_lead');
add_action('admin_post_hf_leads_hcp_add_source', 'hf_la_handle_hcp_add_source');
add_action('admin_post_hf_lead_hcp_push', 'hf_la_handle_hcp_push');

/** Message of the last Housecall Pro action, shown once by hf_la_render_notices(). */
function hf_la_hcp_flash($msg = null) {
  $key = 'hf_la_hcp_msg_' . get_current_user_id();
  if ($msg !== null) { set_transient($key, (string) $msg, 5 * MINUTE_IN_SECONDS); return ''; }
  $m = get_transient($key);
  delete_transient($key);
  return is_string($m) ? $m : '';
}

/**
 * Store / remove the key posted with the settings form.
 * @return string '' nothing posted (the saved key stays) | 'saved' | 'removed' | 'bad'
 */
function hf_la_hcp_save_key() {
  if (!empty($_POST['hf_hcp_key_remove'])) {
    delete_option(HF_HCP_KEY_OPTION);
    return 'removed';
  }
  $key = (isset($_POST['hf_hcp_key']) && is_string($_POST['hf_hcp_key'])) ? trim(wp_unslash($_POST['hf_hcp_key'])) : '';
  if ($key === '') return '';
  $key = preg_replace('/^(Authorization:\s*)?Token\s+/i', '', $key); // pasted together with the header name
  if (!preg_match('/^[A-Za-z0-9_\-]{16,128}$/', $key)) return 'bad';
  update_option(HF_HCP_KEY_OPTION, $key, false); // not autoloaded
  return 'saved';
}

/** Sanitize the Housecall Pro settings that live in hf_leads_settings. */
function hf_la_hcp_sanitize(array $in, array &$out) {
  // The table of price book services. Not posted (a copy of the screen from before it
  // existed) → both keys are left out and the saved values stay.
  if (isset($in['hcp_items']) && is_array($in['hcp_items'])) {
    $out['hcp_items_enabled'] = !empty($in['hcp_items_enabled']) ? 1 : 0;
    $items = [];
    foreach (array_keys(hf_lead_services()) as $slug) {
      $row   = (isset($in['hcp_items'][$slug]) && is_array($in['hcp_items'][$slug])) ? $in['hcp_items'][$slug] : [];
      $name  = (isset($row['name']) && is_scalar($row['name'])) ? hf_leads_clip(sanitize_text_field((string) $row['name']), 120) : '';
      $cents = hf_hcp_cents((isset($row['price']) && is_scalar($row['price'])) ? (string) $row['price'] : '');
      $items[$slug] = ['name' => $name, 'price' => ($name !== '' && $cents > 0) ? hf_hcp_price_text($cents) : ''];
    }
    $out['hcp_items'] = $items;
  }

  $out['hcp_enabled'] = !empty($in['hcp_enabled']) ? 1 : 0;
  $src = (isset($in['hcp_lead_source']) && is_scalar($in['hcp_lead_source'])) ? sanitize_text_field((string) $in['hcp_lead_source']) : '';
  $out['hcp_lead_source'] = hf_leads_clip($src, 60);
  $tags = [];
  $raw  = (isset($in['hcp_tags']) && is_scalar($in['hcp_tags'])) ? (string) $in['hcp_tags'] : '';
  foreach (explode(',', $raw) as $t) {
    $t = hf_leads_clip(sanitize_text_field($t), 40);
    if ($t !== '') $tags[] = $t;
  }
  $out['hcp_tags'] = implode(', ', array_slice(array_unique($tags), 0, 8));
}

/** "Dec 3, 2026 2:15 PM" of the last "Check the connection", or ''. */
function hf_la_hcp_checked_at(array $account) {
  return $account['at'] ? wp_date('M j, Y g:i A', $account['at']) : '';
}

/** Lead source field: suggests the lead sources of the account and says when the typed one is not among them. */
function hf_la_hcp_source_field(array $s, array $account) {
  $html = sprintf(
    '<input type="text" name="hf_leads[hcp_lead_source]" id="hf-set-hcp_lead_source" value="%s" class="regular-text" placeholder="Website" autocomplete="off" spellcheck="false"%s>',
    esc_attr((string) $s['hcp_lead_source']),
    $account['lead_sources'] ? ' list="hf-hcp-sources"' : ''
  );
  if ($account['lead_sources']) {
    $html .= '<datalist id="hf-hcp-sources">';
    foreach ($account['lead_sources'] as $n) $html .= '<option value="' . esc_attr($n) . '"></option>';
    $html .= '</datalist>';
  }
  if (hf_hcp_lead_source_state($account) === 'missing') {
    $html .= '<p class="hf-note hf-note--warn hf-hcp-warn">' . esc_html(sprintf(
      /* translators: 1: lead source typed in the settings, 2: date of the last check, 3: lead sources of the account */
      __('“%1$s” is not among the lead sources of your Housecall Pro account (checked %2$s), so leads arrive without a source. Add it with “Add the lead source” under Tools, or use one that is there: %3$s.', 'hamersfix'),
      (string) $s['hcp_lead_source'],
      hf_la_hcp_checked_at($account),
      $account['lead_sources'] ? implode(', ', $account['lead_sources']) : '—'
    )) . '</p>';
  }
  return $html;
}

/** The table "appliance in the form → service in the Housecall Pro price book". */
function hf_la_hcp_items_table(array $account) {
  $items  = hf_hcp_items();
  $check  = hf_hcp_items_check($account);
  $known  = is_array($account['services']);
  $html   = '<table class="hf-hcp-items"><thead><tr><th scope="col">' . esc_html__('Appliance in the form', 'hamersfix') . '</th><th scope="col">' . esc_html__('Service in Housecall Pro', 'hamersfix') . '</th><th scope="col">' . esc_html__('Price', 'hamersfix') . '</th>';
  if ($known) $html .= '<th scope="col">' . esc_html__('Price book', 'hamersfix') . '</th>';
  $html  .= '</tr></thead><tbody>';
  foreach (hf_lead_services() as $slug => $label) {
    $row  = $items[$slug];
    $id   = 'hf-hcp-item-' . $slug;
    $html .= '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label></th>';
    $c    = isset($check[$slug]) ? $check[$slug] : null;
    $near = ($c && $c['state'] === 'missing' && $c['closest'] !== '')
      ? '<span class="hf-hcp-items__hint hf-small hf-muted">' . esc_html(sprintf(/* translators: %s: service name */ __('Closest in the price book: “%s”', 'hamersfix'), $c['closest'])) . '</span>'
      : '';
    $html .= sprintf(
      '<td><input type="text" name="hf_leads[hcp_items][%1$s][name]" id="%2$s" value="%3$s" placeholder="%4$s" autocomplete="off" spellcheck="false"%5$s>%6$s</td>',
      esc_attr($slug), esc_attr($id), esc_attr($row['name']), esc_attr__('— nothing is added —', 'hamersfix'), $known ? ' list="hf-hcp-services"' : '', $near
    );
    $html .= sprintf(
      '<td class="hf-hcp-items__price"><span aria-hidden="true">$</span><input type="text" inputmode="decimal" name="hf_leads[hcp_items][%1$s][price]" value="%2$s" aria-label="%3$s" autocomplete="off"></td>',
      esc_attr($slug), esc_attr($row['price']), esc_attr(sprintf(__('Price for %s, in dollars', 'hamersfix'), $label))
    );
    if ($known) {
      if (!$c)                           $cell = '<span class="hf-muted">—</span>';
      elseif ($c['state'] === 'ok')      $cell = '<span class="hf-badge hf-badge--ok">' . esc_html__('found', 'hamersfix') . '</span>';
      elseif ($c['state'] === 'price')   $cell = '<span class="hf-badge hf-badge--warn">' . esc_html(sprintf(__('there: %s', 'hamersfix'), hf_hcp_service_price_text($c['service']))) . '</span>';
      else                               $cell = '<span class="hf-badge hf-badge--warn">' . esc_html__('not found', 'hamersfix') . '</span>';
      $html .= '<td class="hf-hcp-items__state">' . $cell . '</td>';
    }
    $html .= '</tr>';
  }
  $html .= '</tbody></table>';
  if ($known) {
    $html .= '<datalist id="hf-hcp-services">';
    foreach ($account['services'] as $svc) {
      $html .= '<option value="' . esc_attr($svc['name']) . '">' . esc_html(hf_hcp_service_price_text($svc) . ($svc['category'] !== '' ? ' · ' . $svc['category'] : '')) . '</option>';
    }
    $html .= '</datalist>';
    $html .= '<p class="hf-small hf-muted">' . esc_html(sprintf(
      /* translators: 1: number of services, 2: date */
      __('Compared with the %1$s services of your Housecall Pro price book on %2$s. Start typing a name to pick one of them.', 'hamersfix'),
      number_format_i18n(count($account['services'])), hf_la_hcp_checked_at($account)
    )) . '</p>';
  }
  return $html;
}

/** The "Housecall Pro" card inside the settings form. */
function hf_la_hcp_settings_card(array $s) {
  $hint    = hf_hcp_key_hint();
  $account = hf_hcp_account();
  hf_la_card_open(__('Housecall Pro', 'hamersfix'), __('Every new request from the website is also created in Housecall Pro as a lead (Job inbox → API Leads).', 'hamersfix'));
  if (!empty($s['hcp_enabled']) && $hint === '') {
    echo '<p class="hf-note hf-note--warn">' . esc_html__('Sending is switched on, but no API key is saved — nothing is sent yet.', 'hamersfix') . '</p>';
  }
  echo '<table class="form-table" role="presentation"><tbody>';
  hf_la_setting_row(
    __('Send leads', 'hamersfix'),
    '',
    hf_la_switch('hcp_enabled', !empty($s['hcp_enabled']), __('Create a Housecall Pro lead for every new request', 'hamersfix')),
    esc_html__('Requests flagged as spam are not sent. A request that could not be sent is tried again automatically and can be sent by hand from its screen.', 'hamersfix')
  );
  $key_html = '<input type="password" name="hf_hcp_key" id="hf-hcp-key" value="" class="regular-text" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr($hint !== '' ? __('Leave empty to keep the saved key', 'hamersfix') : __('Paste the API key', 'hamersfix')) . '">';
  $key_html .= '<p class="description"><strong>' . ($hint !== ''
    ? esc_html(sprintf(__('A key is saved (%s).', 'hamersfix'), $hint))
    : esc_html__('No key saved yet.', 'hamersfix')) . '</strong> '
    . esc_html__('It is stored on this site only and is never shown again.', 'hamersfix') . '</p>';
  if ($hint !== '') {
    $key_html .= '<label class="hf-small"><input type="checkbox" name="hf_hcp_key_remove" value="1"> ' . esc_html__('Remove the saved key', 'hamersfix') . '</label>';
  }
  hf_la_setting_row(
    __('API key', 'hamersfix'),
    'hf-hcp-key',
    $key_html,
    esc_html__('In Housecall Pro (Admin user, MAX plan): My Apps → All Apps → API Key Management → Generate API Key, permission “Full access”.', 'hamersfix')
  );
  hf_la_setting_row(
    __('Lead source', 'hamersfix'),
    'hf-set-hcp_lead_source',
    hf_la_hcp_source_field($s, $account),
    esc_html__('How these leads are labelled in Housecall Pro reports. It must be a lead source that exists in your Housecall Pro account — one that is not there is refused, and the lead then arrives without a source. Leave empty to send none.', 'hamersfix')
  );
  hf_la_setting_row(
    __('Tags', 'hamersfix'),
    'hf-set-hcp_tags',
    hf_la_text_input('hcp_tags', $s['hcp_tags'], 'website'),
    esc_html__('Optional, comma-separated. Put on every lead sent from the website.', 'hamersfix')
  );
  hf_la_setting_row(
    __('Price book services', 'hamersfix'),
    '',
    hf_la_switch('hcp_items_enabled', !empty($s['hcp_items_enabled']), __('Put the service of the chosen appliance, with its price, on the lead', 'hamersfix')) . hf_la_hcp_items_table($account),
    esc_html__('The service is already on the lead when it becomes an estimate or a job. Type the names as they are in your Housecall Pro price book; leave a name empty to add nothing for that appliance. “Check the connection” under Tools compares this table with the price book.', 'hamersfix')
  );
  echo '</tbody></table>';
  echo '<p class="hf-muted hf-small">' . esc_html__('In Housecall Pro also switch on: My Apps → Job inbox → API Leads. Without it the leads are accepted but not shown in the inbox.', 'hamersfix') . '</p>';
  hf_la_card_close();
}

/** The Housecall Pro checks for the Tools card. */
function hf_la_hcp_tools() {
  $has = hf_hcp_api_key() !== '';
  $off = $has ? [] : ['disabled' => 'disabled'];
  $src = trim((string) hf_leads_settings('hcp_lead_source'));
  ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool">
    <input type="hidden" name="action" value="hf_leads_hcp_test">
    <?php wp_nonce_field('hf_leads_hcp_test'); ?>
    <h3><?php esc_html_e('Housecall Pro: check the connection', 'hamersfix'); ?></h3>
    <p class="description"><?php echo esc_html($has ? __('Asks Housecall Pro whether the saved API key is accepted, and compares the lead source and the price book services of the settings with your account. Changes nothing there.', 'hamersfix') : __('Save an API key first.', 'hamersfix')); ?></p>
    <?php submit_button(__('Check the connection', 'hamersfix'), 'secondary', 'submit', false, $off); ?>
  </form>
  <?php if ($src !== '' && hf_hcp_lead_source_state() !== 'ok') : ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool">
      <input type="hidden" name="action" value="hf_leads_hcp_add_source">
      <?php wp_nonce_field('hf_leads_hcp_add_source'); ?>
      <h3><?php esc_html_e('Housecall Pro: add the lead source', 'hamersfix'); ?></h3>
      <p class="description"><?php echo esc_html(sprintf(
        /* translators: %s: lead source name */
        __('Creates the lead source “%s” in Housecall Pro if it is not there yet. Until it exists, Housecall Pro refuses it and website leads arrive without a source.', 'hamersfix'),
        $src
      )); ?></p>
      <?php submit_button(sprintf(/* translators: %s: lead source name */ __('Add “%s” to Housecall Pro', 'hamersfix'), $src), 'secondary', 'submit', false, $off); ?>
    </form>
  <?php endif; ?>
  <?php $confirm = 'return confirm(' . wp_json_encode(__('Create one test lead (“Website Test”) in Housecall Pro? You can delete it there afterwards.', 'hamersfix')) . ');'; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool" onsubmit="<?php echo esc_attr($confirm); ?>">
    <input type="hidden" name="action" value="hf_leads_hcp_test_lead">
    <?php wp_nonce_field('hf_leads_hcp_test_lead'); ?>
    <h3><?php esc_html_e('Housecall Pro: send a test lead', 'hamersfix'); ?></h3>
    <p class="description"><?php esc_html_e('Creates one lead named “Website Test”, built like a real request (lead source, tags, a price book service), so you can see where website requests appear in Housecall Pro and what it accepts. No customer is contacted.', 'hamersfix'); ?></p>
    <?php submit_button(__('Send a test lead', 'hamersfix'), 'secondary', 'submit', false, $off); ?>
  </form>
  <?php
}

function hf_la_handle_hcp_test() {
  check_admin_referer('hf_leads_hcp_test');
  hf_la_require_cap(hf_la_admin_cap());
  list($ok, $msg, $warn) = hf_hcp_test_connection();
  hf_la_hcp_flash($msg);
  hf_la_redirect(hf_la_settings_url(), ['hf_notice' => $ok ? ($warn ? 'hcp_warn' : 'hcp_ok') : 'hcp_fail']);
}

function hf_la_handle_hcp_test_lead() {
  check_admin_referer('hf_leads_hcp_test_lead');
  hf_la_require_cap(hf_la_admin_cap());
  list($ok, $msg, $warn) = hf_hcp_send_test_lead();
  hf_la_hcp_flash($msg);
  hf_la_redirect(hf_la_settings_url(), ['hf_notice' => $ok ? ($warn ? 'hcp_warn' : 'hcp_ok') : 'hcp_fail']);
}

/** "Add the lead source": creates the lead source of the settings in Housecall Pro when it is missing. */
function hf_la_handle_hcp_add_source() {
  check_admin_referer('hf_leads_hcp_add_source');
  hf_la_require_cap(hf_la_admin_cap());
  list($ok, $msg) = hf_hcp_ensure_lead_source();
  hf_la_hcp_flash($msg);
  hf_la_redirect(hf_la_settings_url(), ['hf_notice' => $ok ? 'hcp_ok' : 'hcp_fail']);
}

/** "Send to Housecall Pro" on a lead's screen. */
function hf_la_handle_hcp_push() {
  $id = isset($_POST['lead']) && is_scalar($_POST['lead']) ? absint($_POST['lead']) : 0;
  check_admin_referer('hf_lead_hcp_push_' . $id);
  hf_la_require_cap(hf_la_cap());
  hf_la_ready();
  if (!hf_la_get_lead($id)) hf_la_redirect(hf_la_url(), ['hf_notice' => 'notfound']);
  list($ok, $msg) = hf_hcp_push($id, true);
  hf_la_hcp_flash($msg);
  hf_la_redirect(hf_la_lead_url($id), ['hf_notice' => $ok ? 'hcp_ok' : 'hcp_fail']);
}

/** The "Housecall Pro" card in the side column of a lead. */
function hf_la_hcp_detail_card(array $lead) {
  $st = isset($lead['hcp_status']) ? (string) $lead['hcp_status'] : '';
  if ($st === '' && !hf_hcp_enabled()) return; // the integration is not in use

  $labels = hf_hcp_statuses();
  $cls    = $st === 'sent' ? ' hf-badge--ok' : ($st === 'failed' ? ' hf-badge--warn' : '');
  $rows   = [__('Status', 'hamersfix') => '<span class="hf-badge' . $cls . '">' . esc_html(isset($labels[$st]) ? $labels[$st] : $st) . '</span>'];
  if ((string) $lead['hcp_lead_id'] !== '') $rows[__('Lead ID', 'hamersfix')] = '<code class="hf-code">' . esc_html($lead['hcp_lead_id']) . '</code>';
  if ($lead['hcp_synced_at'])               $rows[__('Sent', 'hamersfix')] = esc_html(hf_leads_local_time($lead['hcp_synced_at'], 'M j, Y g:i A'));
  if ((int) $lead['hcp_attempts'] > 1)      $rows[__('Attempts', 'hamersfix')] = esc_html((string) (int) $lead['hcp_attempts']);
  if ((string) $lead['hcp_error'] !== '')   $rows[$st === 'sent' ? __('Note', 'hamersfix') : __('Error', 'hamersfix')] = esc_html($lead['hcp_error']);

  hf_la_card_open(__('Housecall Pro', 'hamersfix'));
  hf_la_dl($rows);
  if ($st !== 'sent') {
    if (hf_hcp_api_key() === '') {
      echo '<p class="hf-muted hf-small">' . esc_html__('No API key is saved — add it under Leads → Settings → Housecall Pro.', 'hamersfix') . '</p>';
    } else {
      $id = (int) $lead['id'];
      ?>
      <form class="hf-hcp-send" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="hf_lead_hcp_push">
        <input type="hidden" name="lead" value="<?php echo $id; ?>">
        <?php wp_nonce_field('hf_lead_hcp_push_' . $id); ?>
        <button type="submit" class="hf-btn hf-btn--block"><?php echo esc_html($st === 'failed' ? __('Send again', 'hamersfix') : __('Send to Housecall Pro', 'hamersfix')); ?></button>
      </form>
      <?php
    }
  }
  hf_la_card_close();
}
