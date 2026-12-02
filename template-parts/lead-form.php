<?php
/**
 * "Request service" lead form — one partial for every placement.
 *
 * get_template_part('template-parts/lead-form', null, [
 *   'location' => 'hero' | 'footer' | 'contact',   // stored with the lead
 *   'service'  => 'washer',                         // preselected appliance slug
 *   'title'    => '', 'sub' => '',                  // optional card heading
 *   'compact'  => true,                             // shorter textarea (hero)
 * ]);
 *
 * Submitted by assets/js/lead-form.js to admin-ajax.php?action=hf_submit_lead
 * (inc/leads/leads-capture.php). No nonce on purpose (page cache) — see there.
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$a = wp_parse_args(isset($args) && is_array($args) ? $args : [], [
  'location' => 'footer',
  'service'  => '',
  'title'    => '',
  'sub'      => '',
  'compact'  => false,
]);
$uid      = wp_unique_id('lf'); // unique per request — several forms can share a page
$services = hf_lead_services();
$service  = isset($services[$a['service']]) ? $a['service'] : '';
$privacy  = function_exists('get_privacy_policy_url') ? get_privacy_policy_url() : '';
$terms    = (string) hf_leads_settings('terms_url');
$consent  = (string) hf_leads_settings('consent_text');
?>
<form class="lf<?php echo $a['compact'] ? ' lf--compact' : ''; ?>" data-hf-lead-form data-location="<?php echo esc_attr($a['location']); ?>" novalidate>
  <?php if ($a['title'] !== '') : ?>
    <div class="lf__head">
      <p class="lf__title"><?php echo esc_html($a['title']); ?></p>
      <?php if ($a['sub'] !== '') : ?><p class="lf__sub"><?php echo esc_html($a['sub']); ?></p><?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="lf__fields">
    <div class="lf__row lf__row--2 lf__row--keep">
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-first"><?php esc_html_e('First name', 'hamersfix'); ?> <span class="lf__req" aria-hidden="true">*</span></label>
        <input class="input" id="<?php echo esc_attr($uid); ?>-first" name="first_name" type="text" autocomplete="given-name" placeholder="John" required maxlength="60">
        <p class="lf__err" id="<?php echo esc_attr($uid); ?>-first-err" hidden></p>
      </div>
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-last"><?php esc_html_e('Last name', 'hamersfix'); ?> <span class="lf__req" aria-hidden="true">*</span></label>
        <input class="input" id="<?php echo esc_attr($uid); ?>-last" name="last_name" type="text" autocomplete="family-name" placeholder="Smith" required maxlength="60">
        <p class="lf__err" id="<?php echo esc_attr($uid); ?>-last-err" hidden></p>
      </div>
    </div>

    <div class="lf__row lf__row--2 lf__row--keep lf__row--phone">
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-phone"><?php esc_html_e('Mobile phone', 'hamersfix'); ?> <span class="lf__req" aria-hidden="true">*</span></label>
        <input class="input" id="<?php echo esc_attr($uid); ?>-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="(770) 555-0123" required maxlength="20">
        <p class="lf__err" id="<?php echo esc_attr($uid); ?>-phone-err" hidden></p>
      </div>
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-zip"><?php esc_html_e('ZIP code', 'hamersfix'); ?> <span class="lf__req" aria-hidden="true">*</span></label>
        <input class="input" id="<?php echo esc_attr($uid); ?>-zip" name="zip" type="text" inputmode="numeric" autocomplete="postal-code" placeholder="30620" required maxlength="10">
        <p class="lf__err" id="<?php echo esc_attr($uid); ?>-zip-err" hidden></p>
      </div>
    </div>
    <p class="lf__zip" aria-live="polite" hidden></p>

    <div class="lf__field">
      <label for="<?php echo esc_attr($uid); ?>-address"><?php esc_html_e('Street address', 'hamersfix'); ?> <span class="lf__req" aria-hidden="true">*</span></label>
      <input class="input" id="<?php echo esc_attr($uid); ?>-address" name="address" type="text" autocomplete="address-line1" placeholder="<?php esc_attr_e('123 Main St, Apt 4', 'hamersfix'); ?>" required maxlength="200">
      <p class="lf__err" id="<?php echo esc_attr($uid); ?>-address-err" hidden></p>
    </div>

    <div class="lf__row lf__row--2">
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-service"><?php esc_html_e('Appliance', 'hamersfix'); ?> <span class="lf__req" aria-hidden="true">*</span></label>
        <div class="lf__select">
          <select class="input" id="<?php echo esc_attr($uid); ?>-service" name="service" required>
            <option value=""<?php selected($service, ''); ?> disabled><?php esc_html_e('Select an appliance', 'hamersfix'); ?></option>
            <?php foreach ($services as $slug => $label) : ?>
              <option value="<?php echo esc_attr($slug); ?>"<?php selected($service, $slug); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <p class="lf__err" id="<?php echo esc_attr($uid); ?>-service-err" hidden></p>
      </div>
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-info"><?php esc_html_e('Brand and type', 'hamersfix'); ?> <span class="lf__opt"><?php esc_html_e('optional', 'hamersfix'); ?></span></label>
        <input class="input" id="<?php echo esc_attr($uid); ?>-info" name="appliance_info" type="text" autocomplete="off" placeholder="<?php esc_attr_e('e.g. Samsung, front-load', 'hamersfix'); ?>" maxlength="160">
      </div>
    </div>

    <div class="lf__row lf__row--2 lf__row--keep">
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-date"><?php esc_html_e('Preferred day', 'hamersfix'); ?> <span class="lf__opt"><?php esc_html_e('optional', 'hamersfix'); ?></span></label>
        <input class="input" id="<?php echo esc_attr($uid); ?>-date" name="pref_date" type="date" autocomplete="off">
        <p class="lf__err" id="<?php echo esc_attr($uid); ?>-date-err" hidden></p>
      </div>
      <div class="lf__field">
        <label for="<?php echo esc_attr($uid); ?>-time"><?php esc_html_e('Preferred time', 'hamersfix'); ?> <span class="lf__opt"><?php esc_html_e('optional', 'hamersfix'); ?></span></label>
        <div class="lf__select">
          <select class="input" id="<?php echo esc_attr($uid); ?>-time" name="pref_time">
            <?php foreach (hf_lead_time_windows() as $slug => $label) : ?>
              <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
    <p class="lf__hint"><?php esc_html_e('Pick the day and time that suit you best — we’ll confirm the exact time by text message.', 'hamersfix'); ?></p>

    <div class="lf__field">
      <label for="<?php echo esc_attr($uid); ?>-message"><?php esc_html_e('Describe the issue', 'hamersfix'); ?> <span class="lf__req" aria-hidden="true">*</span></label>
      <textarea class="input" id="<?php echo esc_attr($uid); ?>-message" name="message" rows="<?php echo $a['compact'] ? 2 : 4; ?>" placeholder="<?php esc_attr_e('Please describe the problem with your appliance…', 'hamersfix'); ?>" required maxlength="2000"></textarea>
      <p class="lf__err" id="<?php echo esc_attr($uid); ?>-message-err" hidden></p>
    </div>

    <?php /* Honeypot — real visitors never see or fill it. */ ?>
    <div class="lf__hp" aria-hidden="true">
      <label for="<?php echo esc_attr($uid); ?>-website">Website</label>
      <input id="<?php echo esc_attr($uid); ?>-website" name="hf_hp" type="text" tabindex="-1" autocomplete="off">
    </div>

    <?php if ($consent !== '') : ?>
      <p class="lf__consent">
        <?php echo esc_html($consent); ?>
        <?php if ($privacy) : ?><a href="<?php echo esc_url($privacy); ?>" target="_blank" rel="noopener"><?php esc_html_e('Privacy Policy', 'hamersfix'); ?></a><?php endif; ?>
        <?php if ($privacy && $terms) echo ' · '; ?>
        <?php if ($terms) : ?><a href="<?php echo esc_url($terms); ?>" target="_blank" rel="noopener"><?php esc_html_e('Terms', 'hamersfix'); ?></a><?php endif; ?>
      </p>
    <?php endif; ?>

    <button class="btn btn--cta btn--lg btn--block lf__submit" type="submit">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/></svg>
      <span><?php esc_html_e('Send request', 'hamersfix'); ?></span>
    </button>
    <p class="lf__status" role="status" aria-live="polite"></p>
  </div>

  <div class="lf__done" hidden tabindex="-1">
    <div class="lf__done-ic" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></div>
    <p class="lf__done-title"><?php esc_html_e('Request received!', 'hamersfix'); ?></p>
    <p class="lf__done-text"></p>
    <a class="btn btn--ghost btn--block" href="tel:<?php echo esc_attr(hf_phone_link()); ?>" data-call-tracking="form-success">
      <?php echo esc_html(sprintf(__('Need us sooner? Call %s', 'hamersfix'), hf_phone_display())); ?>
    </a>
  </div>
</form>
