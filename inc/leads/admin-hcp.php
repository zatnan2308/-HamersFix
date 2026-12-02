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

/** Sanitize the three Housecall Pro settings that live in hf_leads_settings. */
function hf_la_hcp_sanitize(array $in, array &$out) {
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

/** The "Housecall Pro" card inside the settings form. */
function hf_la_hcp_settings_card(array $s) {
  $hint = hf_hcp_key_hint();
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
    hf_la_text_input('hcp_lead_source', $s['hcp_lead_source'], 'Website'),
    esc_html__('How these leads are labelled in Housecall Pro reports. Use a lead source that exists in your Housecall Pro account, or leave empty to send none.', 'hamersfix')
  );
  hf_la_setting_row(
    __('Tags', 'hamersfix'),
    'hf-set-hcp_tags',
    hf_la_text_input('hcp_tags', $s['hcp_tags'], 'website'),
    esc_html__('Optional, comma-separated. Put on every lead sent from the website.', 'hamersfix')
  );
  echo '</tbody></table>';
  echo '<p class="hf-muted hf-small">' . esc_html__('In Housecall Pro also switch on: My Apps → Job inbox → API Leads. Without it the leads are accepted but not shown in the inbox.', 'hamersfix') . '</p>';
  hf_la_card_close();
}

/** Two checks for the Tools card. */
function hf_la_hcp_tools() {
  $has = hf_hcp_api_key() !== '';
  $off = $has ? [] : ['disabled' => 'disabled'];
  ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool">
    <input type="hidden" name="action" value="hf_leads_hcp_test">
    <?php wp_nonce_field('hf_leads_hcp_test'); ?>
    <h3><?php esc_html_e('Housecall Pro: check the key', 'hamersfix'); ?></h3>
    <p class="description"><?php echo esc_html($has ? __('Asks Housecall Pro whether the saved API key is accepted. Changes nothing there.', 'hamersfix') : __('Save an API key first.', 'hamersfix')); ?></p>
    <?php submit_button(__('Check the connection', 'hamersfix'), 'secondary', 'submit', false, $off); ?>
  </form>
  <?php $confirm = 'return confirm(' . wp_json_encode(__('Create one test lead (“Website Test”) in Housecall Pro? You can delete it there afterwards.', 'hamersfix')) . ');'; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool" onsubmit="<?php echo esc_attr($confirm); ?>">
    <input type="hidden" name="action" value="hf_leads_hcp_test_lead">
    <?php wp_nonce_field('hf_leads_hcp_test_lead'); ?>
    <h3><?php esc_html_e('Housecall Pro: send a test lead', 'hamersfix'); ?></h3>
    <p class="description"><?php esc_html_e('Creates one lead named “Website Test” so you can see where website requests appear in Housecall Pro. No customer is contacted.', 'hamersfix'); ?></p>
    <?php submit_button(__('Send a test lead', 'hamersfix'), 'secondary', 'submit', false, $off); ?>
  </form>
  <?php
}

function hf_la_handle_hcp_test() {
  check_admin_referer('hf_leads_hcp_test');
  hf_la_require_cap(hf_la_admin_cap());
  list($ok, $msg) = hf_hcp_test_connection();
  hf_la_hcp_flash($msg);
  hf_la_redirect(hf_la_settings_url(), ['hf_notice' => $ok ? 'hcp_ok' : 'hcp_fail']);
}

function hf_la_handle_hcp_test_lead() {
  check_admin_referer('hf_leads_hcp_test_lead');
  hf_la_require_cap(hf_la_admin_cap());
  list($ok, $msg) = hf_hcp_send_test_lead();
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
