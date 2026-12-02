<?php
/**
 * HamersFix — Leads admin: Settings tab (option hf_leads_settings).
 *
 *   hf_leads_save_settings  POST  nonce hf_leads_save_settings  manage_options
 *   hf_leads_test_email     POST  nonce hf_leads_test_email     manage_options
 *   hf_leads_delete_spam    POST  nonce hf_leads_delete_spam    manage_options
 *   hf_leads_delete_events  POST  nonce hf_leads_delete_events  manage_options
 *                           (empties the site-activity events table; leads untouched)
 *
 * Only keys from hf_leads_settings_defaults() are stored. Tracking IDs are
 * validated loosely; an invalid value keeps the previously saved one and the
 * field is listed in a warning notice.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

add_action('admin_post_hf_leads_save_settings', 'hf_la_handle_save_settings');
add_action('admin_post_hf_leads_test_email', 'hf_la_handle_test_email');
add_action('admin_post_hf_leads_delete_spam', 'hf_la_handle_delete_spam');
add_action('admin_post_hf_leads_delete_events', 'hf_la_handle_delete_events');

/** Human labels for settings keys (used in the "invalid value" notice). */
function hf_la_setting_labels() {
  return [
    'notify_enabled' => __('Email notifications', 'hamersfix'),
    'notify_emails'  => __('Recipient emails', 'hamersfix'),
    'ga4_id'         => __('GA4 Measurement ID', 'hamersfix'),
    'gtm_id'         => __('GTM container ID', 'hamersfix'),
    'ads_id'         => __('Google Ads conversion ID', 'hamersfix'),
    'ads_label_lead' => __('Conversion label — form leads', 'hamersfix'),
    'ads_label_call' => __('Conversion label — phone clicks', 'hamersfix'),
    'consent_text'   => __('SMS / consent text', 'hamersfix'),
    'terms_url'      => __('Terms URL', 'hamersfix'),
    'success_text'   => __('Success message', 'hamersfix'),
    'thanks_redirect'       => __('Thank-you page redirect', 'hamersfix'),
    'track_enabled'         => __('Record site activity', 'hamersfix'),
    'events_retention_days' => __('Keep events for (days)', 'hamersfix'),
    'clarity_id'            => __('Microsoft Clarity project ID', 'hamersfix'),
    'hcp_enabled'           => __('Housecall Pro — send leads', 'hamersfix'),
    'hcp_lead_source'       => __('Housecall Pro — lead source', 'hamersfix'),
    'hcp_tags'              => __('Housecall Pro — tags', 'hamersfix'),
    'hcp_key'               => __('Housecall Pro — API key', 'hamersfix'),
  ];
}

/**
 * Sanitize posted settings.
 * @return array [clean settings, list of invalid keys]
 */
function hf_la_sanitize_settings(array $in, array $old) {
  $d   = hf_leads_settings_defaults();
  $out = [];
  $bad = [];
  $str = function ($k) use ($in) {
    return (isset($in[$k]) && is_scalar($in[$k])) ? trim((string) $in[$k]) : '';
  };
  $keep = function ($k) use ($old, $d) {
    return isset($old[$k]) ? $old[$k] : $d[$k];
  };

  // Notifications
  $out['notify_enabled'] = !empty($in['notify_enabled']) ? 1 : 0;
  $emails = [];
  foreach (preg_split('/[\s,;]+/', $str('notify_emails'), -1, PREG_SPLIT_NO_EMPTY) as $e) {
    $e2 = sanitize_email($e);
    if ($e2 !== '' && is_email($e2)) $emails[] = strtolower($e2);
    else $bad[] = 'notify_emails';
  }
  $out['notify_emails'] = implode(', ', array_unique($emails));

  // Tracking — loose format checks, spaces removed, upper-cased prefixes.
  $ga4 = strtoupper(preg_replace('/\s+/', '', $str('ga4_id')));
  if ($ga4 === '' || preg_match('/^G-[A-Z0-9]{4,20}$/', $ga4)) $out['ga4_id'] = $ga4;
  else { $out['ga4_id'] = $keep('ga4_id'); $bad[] = 'ga4_id'; }

  $gtm = strtoupper(preg_replace('/\s+/', '', $str('gtm_id')));
  if ($gtm === '' || preg_match('/^GTM-[A-Z0-9]{4,12}$/', $gtm)) $out['gtm_id'] = $gtm;
  else { $out['gtm_id'] = $keep('gtm_id'); $bad[] = 'gtm_id'; }

  // Accept "123456789", "AW-123456789" or a pasted send_to "AW-123456789/AbCdEf".
  $ads = strtoupper(preg_replace('/\s+/', '', $str('ads_id')));
  if (strpos($ads, '/') !== false) $ads = substr($ads, 0, strpos($ads, '/'));
  if (preg_match('/^\d{6,15}$/', $ads)) $ads = 'AW-' . $ads;
  if ($ads === '' || preg_match('/^AW-\d{6,15}$/', $ads)) $out['ads_id'] = $ads;
  else { $out['ads_id'] = $keep('ads_id'); $bad[] = 'ads_id'; }

  foreach (['ads_label_lead', 'ads_label_call'] as $k) {
    $v = preg_replace('/\s+/', '', $str($k));
    if (strpos($v, '/') !== false) $v = substr($v, strrpos($v, '/') + 1); // pasted full send_to
    if ($v === '' || preg_match('/^[A-Za-z0-9_-]{4,64}$/', $v)) $out[$k] = $v;
    else { $out[$k] = $keep($k); $bad[] = $k; }
  }

  // Form texts — empty restores the default wording.
  $consent = sanitize_textarea_field($str('consent_text'));
  $out['consent_text'] = $consent !== '' ? hf_leads_clip($consent, 2000) : $d['consent_text'];

  $terms = $str('terms_url');
  if ($terms === '') {
    $out['terms_url'] = '';
  } else {
    $clean = esc_url_raw($terms, ['http', 'https']);
    if ($clean !== '') $out['terms_url'] = hf_leads_clip($clean, 255);
    else { $out['terms_url'] = $keep('terms_url'); $bad[] = 'terms_url'; }
  }

  $success = sanitize_textarea_field($str('success_text'));
  $out['success_text'] = $success !== '' ? hf_leads_clip($success, 500) : $d['success_text'];

  // Thank-you page + site activity tracking
  $out['thanks_redirect'] = !empty($in['thanks_redirect']) ? 1 : 0;
  $out['track_enabled']   = !empty($in['track_enabled']) ? 1 : 0;

  $days = preg_replace('/\s+/', '', $str('events_retention_days'));
  if ($days === '') $out['events_retention_days'] = (int) $keep('events_retention_days');
  elseif (preg_match('/^\d{1,4}$/', $days) && (int) $days <= 3650) $out['events_retention_days'] = (int) $days;
  else { $out['events_retention_days'] = (int) $keep('events_retention_days'); $bad[] = 'events_retention_days'; }

  // Accept the bare ID or a pasted tag URL (…clarity.ms/tag/abcd1234ef).
  $clarity = preg_replace('/\s+/', '', $str('clarity_id'));
  if (preg_match('#clarity\.ms/tag/([A-Za-z0-9]+)#', $clarity, $m)) $clarity = $m[1];
  if ($clarity === '' || preg_match('/^[a-z0-9]{6,20}$/i', $clarity)) $out['clarity_id'] = $clarity;
  else { $out['clarity_id'] = $keep('clarity_id'); $bad[] = 'clarity_id'; }

  // Housecall Pro (the API key is handled apart — hf_la_hcp_save_key())
  hf_la_hcp_sanitize($in, $out);

  // Only known keys, in default order.
  $clean = [];
  foreach (array_keys($d) as $k) $clean[$k] = isset($out[$k]) ? $out[$k] : $keep($k);
  return [$clean, array_values(array_unique($bad))];
}

function hf_la_settings_url() {
  return hf_la_url(['tab' => 'settings']);
}

function hf_la_handle_save_settings() {
  check_admin_referer('hf_leads_save_settings');
  hf_la_require_cap(hf_la_admin_cap());

  $in = (isset($_POST['hf_leads']) && is_array($_POST['hf_leads'])) ? wp_unslash($_POST['hf_leads']) : [];
  list($clean, $bad) = hf_la_sanitize_settings($in, hf_leads_settings());
  update_option('hf_leads_settings', $clean);
  if (hf_la_hcp_save_key() === 'bad') $bad[] = 'hcp_key'; // does not look like an API key: the saved one stays

  $notice = ['hf_notice' => 'settings'];
  if ($bad) $notice['hf_invalid'] = implode(',', $bad);
  hf_la_redirect(hf_la_settings_url(), $notice);
}

function hf_la_handle_test_email() {
  check_admin_referer('hf_leads_test_email');
  hf_la_require_cap(hf_la_admin_cap());

  $to = hf_leads_notify_recipients();
  if (!$to) hf_la_redirect(hf_la_settings_url(), ['hf_notice' => 'no_recipients']);

  $err = '';
  $cb  = function ($wp_error) use (&$err) {
    if (is_wp_error($wp_error)) $err = $wp_error->get_error_message();
  };
  add_action('wp_mail_failed', $cb);

  $site    = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
  $subject = sprintf('Test: new-lead notifications — %s', $site);
  $body    = implode("\n", [
    'This is a test message from Leads → Settings.',
    '',
    'If you received it, new website leads will be emailed to this address.',
    'Notifications are currently ' . (hf_leads_settings('notify_enabled') ? 'ON' : 'OFF (enable them in Leads → Settings)') . '.',
    '',
    'Leads screen: ' . hf_la_url(),
  ]);
  $ok = wp_mail($to, $subject, $body);
  remove_action('wp_mail_failed', $cb);

  if (!$ok) {
    if ($err !== '') set_transient('hf_la_mail_err_' . get_current_user_id(), hf_leads_clip(wp_strip_all_tags($err), 300), 5 * MINUTE_IN_SECONDS);
    hf_la_redirect(hf_la_settings_url(), ['hf_notice' => 'test_failed']);
  }
  hf_la_redirect(hf_la_settings_url(), ['hf_notice' => 'test_sent', 'hf_n' => count($to)]);
}

function hf_la_handle_delete_spam() {
  global $wpdb;
  check_admin_referer('hf_leads_delete_spam');
  hf_la_require_cap(hf_la_admin_cap());
  hf_la_ready();

  $n = $wpdb->query($wpdb->prepare('DELETE FROM ' . hf_leads_table() . ' WHERE status = %s', 'spam'));
  hf_la_redirect(hf_la_settings_url(), ['hf_notice' => 'spam_deleted', 'hf_n' => $n === false ? 0 : (int) $n]);
}

/** Delete every row of the site-activity events table (page views, clicks, phone-click history …). Leads stay. */
function hf_la_handle_delete_events() {
  global $wpdb;
  check_admin_referer('hf_leads_delete_events');
  hf_la_require_cap(hf_la_admin_cap());
  hf_la_ready();

  $t      = hf_events_table();
  $before = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $t);
  if ($before > 0) {
    // TRUNCATE is instant on a large table; fall back to batched DELETEs when the DB user may not TRUNCATE.
    $quiet = $wpdb->suppress_errors(true);
    $ok    = $wpdb->query('TRUNCATE TABLE ' . $t);
    $wpdb->suppress_errors($quiet);
    if ($ok === false) {
      for ($i = 0; $i < 500; $i++) {
        $res = $wpdb->query($wpdb->prepare('DELETE FROM ' . $t . ' LIMIT %d', 10000));
        if (!$res) break;
      }
    }
  }
  $left = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $t);
  if ($left > 0) hf_la_redirect(hf_la_settings_url(), ['hf_notice' => 'error']);
  hf_la_redirect(hf_la_settings_url(), ['hf_notice' => 'events_deleted', 'hf_n' => $before]);
}

/* ---- Rendering --------------------------------------------------- */

/** One form-table row. $control is pre-escaped HTML. */
function hf_la_setting_row($label, $for, $control, $help = '') {
  printf(
    '<tr><th scope="row">%1$s</th><td>%2$s%3$s</td></tr>',
    $for !== '' ? '<label for="' . esc_attr($for) . '">' . esc_html($label) . '</label>' : esc_html($label),
    $control,
    $help !== '' ? '<p class="description">' . $help . '</p>' : ''
  );
}

/** On / off switch for a 1 / 0 setting (escaped HTML). */
function hf_la_switch($key, $on, $text) {
  return sprintf(
    '<label class="hf-switch" for="hf-set-%1$s"><input type="checkbox" name="hf_leads[%1$s]" id="hf-set-%1$s" value="1"%2$s><span class="hf-switch__ui" aria-hidden="true"></span><span class="hf-switch__text">%3$s</span></label>',
    esc_attr($key),
    checked((bool) $on, true, false),
    esc_html($text)
  );
}

function hf_la_text_input($key, $value, $placeholder = '', $class = 'regular-text', $type = 'text') {
  return sprintf(
    '<input type="%1$s" name="hf_leads[%2$s]" id="hf-set-%2$s" value="%3$s" class="%4$s" placeholder="%5$s" autocomplete="off" spellcheck="false">',
    esc_attr($type),
    esc_attr($key),
    esc_attr((string) $value),
    esc_attr($class),
    esc_attr($placeholder)
  );
}

function hf_la_tab_settings() {
  if (!current_user_can(hf_la_admin_cap())) {
    echo '<p class="hf-empty">' . esc_html__('Only administrators can change lead settings.', 'hamersfix') . '</p>';
    return;
  }
  global $wpdb;
  hf_la_ready();

  $s        = hf_leads_settings();
  $d        = hf_leads_settings_defaults();
  $fallback = function_exists('hf_email') ? (string) hf_email() : (string) get_option('admin_email');
  $recips   = hf_leads_notify_recipients();
  $spam     = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . hf_leads_table() . ' WHERE status = %s', 'spam'));
  $all      = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . hf_leads_table());
  $events   = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . hf_events_table());
  $calls    = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . hf_events_table() . ' WHERE type = %s', 'call_click'));
  $keep     = hf_events_retention_days();
  ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-settings">
    <input type="hidden" name="action" value="hf_leads_save_settings">
    <?php wp_nonce_field('hf_leads_save_settings'); ?>

    <?php hf_la_card_open(__('Notifications', 'hamersfix'), __('An email for every new lead submitted on the website.', 'hamersfix')); ?>
    <table class="form-table" role="presentation"><tbody>
      <?php
      hf_la_setting_row(
        __('Email notifications', 'hamersfix'),
        '',
        hf_la_switch('notify_enabled', !empty($s['notify_enabled']), __('Send an email when a new lead arrives', 'hamersfix'))
      );
      hf_la_setting_row(
        __('Recipients', 'hamersfix'),
        'hf-set-notify_emails',
        hf_la_text_input('notify_emails', $s['notify_emails'], $fallback, 'large-text'),
        esc_html(sprintf(__('Separate several addresses with commas. Leave empty to use the Theme Settings email (%s).', 'hamersfix'), $fallback !== '' ? $fallback : __('not set', 'hamersfix')))
          . '<br>' . esc_html__('Currently sending to:', 'hamersfix') . ' <strong>' . esc_html($recips ? implode(', ', $recips) : __('nobody — no valid address', 'hamersfix')) . '</strong>'
      );
      ?>
    </tbody></table>
    <?php hf_la_card_close(); ?>

    <?php hf_la_hcp_settings_card($s); ?>

    <?php hf_la_card_open(__('Tracking', 'hamersfix'), __('IDs used by the site’s analytics and conversion tags. Leave a field empty to disable that tag.', 'hamersfix')); ?>
    <?php if (defined('GOOGLESITEKIT_VERSION')) : ?>
      <p class="hf-note"><?php esc_html_e('Site Kit is active and already loads the Google tag, so the theme reuses it and never loads an ID twice. GA4 can stay empty here. The Google Ads conversion ID and the two labels are still needed: they tell the theme where to send the form and phone-click conversions.', 'hamersfix'); ?></p>
    <?php endif; ?>
    <table class="form-table" role="presentation"><tbody>
      <?php
      hf_la_setting_row(__('GA4 Measurement ID', 'hamersfix'), 'hf-set-ga4_id', hf_la_text_input('ga4_id', $s['ga4_id'], 'G-XXXXXXXXXX'),
        esc_html__('Google Analytics → Admin → Data streams → your web stream. Format G-XXXXXXXXXX.', 'hamersfix'));
      hf_la_setting_row(__('GTM container ID', 'hamersfix'), 'hf-set-gtm_id', hf_la_text_input('gtm_id', $s['gtm_id'], 'GTM-XXXXXXX'),
        esc_html__('Optional, only if you use Google Tag Manager. Format GTM-XXXXXXX.', 'hamersfix'));
      hf_la_setting_row(__('Google Ads conversion ID', 'hamersfix'), 'hf-set-ads_id', hf_la_text_input('ads_id', $s['ads_id'], 'AW-123456789'),
        esc_html__('Google Ads → Goals → Conversions → a conversion → Tag setup: the AW-… part of send_to.', 'hamersfix'));
      hf_la_setting_row(__('Conversion label — form leads', 'hamersfix'), 'hf-set-ads_label_lead', hf_la_text_input('ads_label_lead', $s['ads_label_lead'], 'AbCdEfGhIjK1'),
        esc_html__('The part after the slash in send_to “AW-123456789/AbCdEfGhIjK1” for the “Request service” form conversion. Pasting the full send_to also works.', 'hamersfix'));
      hf_la_setting_row(__('Conversion label — phone clicks', 'hamersfix'), 'hf-set-ads_label_call', hf_la_text_input('ads_label_call', $s['ads_label_call'], 'LmNoPqRsTuV2'),
        esc_html__('The label of the “Phone number click” conversion.', 'hamersfix'));
      ?>
    </tbody></table>
    <?php hf_la_card_close(); ?>

    <?php hf_la_card_open(__('Thank-you page', 'hamersfix'), __('Where a visitor lands after sending a request. Reaching it is the lead conversion.', 'hamersfix')); ?>
    <table class="form-table" role="presentation"><tbody>
      <?php
      $ty_url = function_exists('hf_thanks_page_url') ? hf_thanks_page_url() : '';
      $ty_id  = function_exists('hf_thanks_page_id') ? hf_thanks_page_id() : 0;
      hf_la_setting_row(
        __('After a request', 'hamersfix'),
        '',
        hf_la_switch('thanks_redirect', !empty($s['thanks_redirect']), __('Open the Thank-you page', 'hamersfix')),
        esc_html__('Off: the form shows its “Request received” message in place, and the conversion is counted on that page instead.', 'hamersfix')
      );
      if ($ty_url !== '') {
        $ty_html = sprintf('<a href="%1$s" target="_blank" rel="noopener noreferrer"><code>%2$s</code></a>', esc_url($ty_url), esc_html($ty_url));
        if ($ty_id && current_user_can('edit_page', $ty_id)) {
          $ty_html .= sprintf(' &nbsp; <a href="%1$s">%2$s</a>', esc_url(admin_url('post.php?post=' . $ty_id . '&action=edit')), esc_html__('Edit the page text', 'hamersfix'));
        }
      } else {
        $ty_html = '<span class="hf-badge hf-badge--warn">' . esc_html__('No page uses the “Thank You” template yet', 'hamersfix') . '</span>';
      }
      hf_la_setting_row(
        __('Page address', 'hamersfix'),
        '',
        $ty_html,
        $ty_url !== ''
          ? esc_html__('Conversions are counted once per request: the Google Ads conversion (label “form leads” above) and the GA4 generate_lead event fire when the visitor arrives here from the form — not on reloads or direct visits. In Google Ads you can also count it by URL (conversion → Website → “Page load”, URL contains the address above); use one of the two methods, not both, or leads are counted twice.', 'hamersfix')
          : esc_html__('Create a page with the template “Thank You” (Pages → Add New → Template) — the theme normally creates it for you. Until then the form keeps its in-place message.', 'hamersfix')
      );
      ?>
    </tbody></table>
    <?php hf_la_card_close(); ?>

    <?php hf_la_card_open(__('Site activity tracking', 'hamersfix'), __('The site’s own anonymous visitor analytics behind the Behavior and Funnel tabs and the visitor journey on each lead.', 'hamersfix')); ?>
    <table class="form-table" role="presentation"><tbody>
      <?php
      hf_la_setting_row(
        __('Record site activity', 'hamersfix'),
        '',
        hf_la_switch('track_enabled', !empty($s['track_enabled']), __('Record page views, time on page, scroll depth, clicks and form steps', 'hamersfix')),
        esc_html__('Random visitor / session IDs only — no names, no form contents. Logged-in editors and bots are never recorded. When this is off, phone clicks are still counted for the Calls tab (without visitor IDs).', 'hamersfix')
      );
      hf_la_setting_row(
        __('Keep events for', 'hamersfix'),
        'hf-set-events_retention_days',
        sprintf(
          '<input type="number" name="hf_leads[events_retention_days]" id="hf-set-events_retention_days" value="%1$s" min="0" max="3650" step="1" class="small-text"> %2$s',
          esc_attr((string) (int) $s['events_retention_days']),
          esc_html__('days', 'hamersfix')
        ),
        esc_html__('0 keeps events forever; leads are never auto-deleted. Older events are removed once a day.', 'hamersfix')
      );
      hf_la_setting_row(
        __('Microsoft Clarity project ID', 'hamersfix'),
        'hf-set-clarity_id',
        hf_la_text_input('clarity_id', $s['clarity_id'], 'abcd1234ef'),
        sprintf(
          /* translators: %s: link to clarity.microsoft.com */
          esc_html__('Free Microsoft Clarity session recordings and heatmaps — create a project at %s and paste the project ID (Clarity → Settings → Overview). Leave empty to turn Clarity off.', 'hamersfix'),
          '<a href="' . esc_url('https://clarity.microsoft.com/') . '" target="_blank" rel="noopener noreferrer">clarity.microsoft.com</a>'
        )
      );
      ?>
    </tbody></table>
    <?php hf_la_card_close(); ?>

    <?php hf_la_card_open(__('Form', 'hamersfix'), __('Texts shown with the “Request service” form.', 'hamersfix')); ?>
    <table class="form-table" role="presentation"><tbody>
      <?php
      hf_la_setting_row(
        __('SMS / consent text', 'hamersfix'),
        'hf-set-consent_text',
        sprintf('<textarea name="hf_leads[consent_text]" id="hf-set-consent_text" rows="5" class="large-text">%s</textarea>', esc_textarea($s['consent_text'])),
        esc_html__('Shown under the submit button. Keep the STOP / HELP wording for SMS (A2P 10DLC) compliance. Leave empty to restore the default text.', 'hamersfix')
      );
      hf_la_setting_row(
        __('Terms URL', 'hamersfix'),
        'hf-set-terms_url',
        hf_la_text_input('terms_url', $s['terms_url'], home_url('/terms/'), 'large-text', 'url'),
        esc_html__('Optional link to your Terms of Service next to the consent text. The Privacy Policy link comes from Settings → Privacy.', 'hamersfix')
      );
      hf_la_setting_row(
        __('Success message', 'hamersfix'),
        'hf-set-success_text',
        sprintf('<textarea name="hf_leads[success_text]" id="hf-set-success_text" rows="3" class="large-text" placeholder="%2$s">%1$s</textarea>', esc_textarea($s['success_text']), esc_attr($d['success_text'])),
        esc_html__('Shown after a successful submission. Leave empty to restore the default text.', 'hamersfix')
      );
      ?>
    </tbody></table>
    <?php hf_la_card_close(); ?>

    <p class="hf-savebar"><button type="submit" class="hf-btn hf-btn--primary"><?php esc_html_e('Save settings', 'hamersfix'); ?></button></p>
  </form>

  <?php hf_la_card_open(__('Tools', 'hamersfix')); ?>
  <div class="hf-tools">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool">
      <input type="hidden" name="action" value="hf_leads_test_email">
      <?php wp_nonce_field('hf_leads_test_email'); ?>
      <h3><?php esc_html_e('Send test email', 'hamersfix'); ?></h3>
      <p class="description"><?php esc_html_e('Sends a test message to the saved recipients. Save your changes first.', 'hamersfix'); ?></p>
      <?php submit_button(__('Send test email', 'hamersfix'), 'secondary', 'submit', false, $recips ? [] : ['disabled' => 'disabled']); ?>
    </form>

    <?php hf_la_hcp_tools(); ?>

    <?php $confirm = 'return confirm(' . wp_json_encode(sprintf(_n('Permanently delete %s spam lead? This cannot be undone.', 'Permanently delete %s spam leads? This cannot be undone.', $spam, 'hamersfix'), number_format_i18n($spam))) . ');'; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool" onsubmit="<?php echo esc_attr($confirm); ?>">
      <input type="hidden" name="action" value="hf_leads_delete_spam">
      <?php wp_nonce_field('hf_leads_delete_spam'); ?>
      <h3><?php esc_html_e('Delete all spam leads', 'hamersfix'); ?></h3>
      <p class="description"><?php echo esc_html(sprintf(_n('%s lead is marked as spam.', '%s leads are marked as spam.', $spam, 'hamersfix'), number_format_i18n($spam))); ?></p>
      <?php submit_button(__('Delete all spam leads', 'hamersfix'), 'delete', 'submit', false, $spam ? [] : ['disabled' => 'disabled']); ?>
    </form>

    <?php $confirm = 'return confirm(' . wp_json_encode(sprintf(_n('Permanently delete %s site-activity event (page views, clicks, form steps and the phone-click history of the Calls tab)? Leads are kept. This cannot be undone.', 'Permanently delete all %s site-activity events (page views, clicks, form steps and the phone-click history of the Calls tab)? Leads are kept. This cannot be undone.', $events, 'hamersfix'), number_format_i18n($events))) . ');'; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-tool" onsubmit="<?php echo esc_attr($confirm); ?>">
      <input type="hidden" name="action" value="hf_leads_delete_events">
      <?php wp_nonce_field('hf_leads_delete_events'); ?>
      <h3><?php esc_html_e('Delete all behaviour events', 'hamersfix'); ?></h3>
      <p class="description"><?php echo esc_html(sprintf(
        __('Empties the site-activity table: %1$s events, including %2$s phone clicks. The Behavior, Funnel and Calls tabs and the visitor journeys start from zero. Leads are not deleted.', 'hamersfix'),
        number_format_i18n($events),
        number_format_i18n($calls)
      )); ?></p>
      <?php submit_button(__('Delete all behaviour events', 'hamersfix'), 'delete', 'submit', false, $events ? [] : ['disabled' => 'disabled']); ?>
    </form>
  </div>
  <p class="hf-muted hf-small">
    <?php echo esc_html(sprintf(
      __('Stored: %1$s leads (incl. spam) · %2$s site-activity events (%3$s phone clicks), kept %4$s · database schema v%5$s · times shown in %6$s.', 'hamersfix'),
      number_format_i18n($all),
      number_format_i18n($events),
      number_format_i18n($calls),
      $keep ? sprintf(_n('%s day', '%s days', $keep, 'hamersfix'), number_format_i18n($keep)) : __('forever', 'hamersfix'),
      (string) get_option('hf_leads_db_v', '—'),
      hf_la_tz_label()
    )); ?>
  </p>
  <?php hf_la_card_close();
}
