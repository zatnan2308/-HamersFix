<?php
/**
 * "Request service" block — rendered before the footer on every page
 * (footer.php). Contact panel on the left, lead form on the right, orange
 * same-day band underneath. Anchor: #request (all "Book online" buttons point
 * here when no external booking URL is configured).
 *
 * Copy: Theme Settings → Google rating & Request form.
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_phone_l = hf_phone_link();
$hf_phone_d = hf_phone_display();
$hf_email   = hf_email();
$hf_street  = hf_opt('address_street', hf_d('contact', 'address_street'));
$hf_csz     = hf_opt('address_city_state_zip', hf_d('contact', 'address_city_state_zip'));
$hf_areas   = hf_page_url('service-areas', '');
$hf_diag    = hf_diagnostic_lines('');
// The Commercial page quotes the commercial diagnostic, not the residential one.
if (is_page_template('template-commercial.php') && hf_diag_commercial_line() !== '') $hf_diag['base'] = hf_diag_commercial_line();
$hf_band_t  = hf_request_copy('band_title');
$hf_band_x  = hf_request_copy('band_text');
?>
<section class="req" id="request" aria-labelledby="req-h">
  <div class="req__inner">
    <div class="req__head">
      <span class="req__eyebrow"><?php echo esc_html(hf_request_copy('eyebrow')); ?></span>
      <h2 id="req-h"><?php echo esc_html(hf_request_copy('h2')); ?></h2>
      <p><?php echo esc_html(hf_request_copy('intro')); ?></p>
    </div>

    <div class="req__grid">
      <aside class="req__info" aria-label="<?php esc_attr_e('Contact information', 'hamersfix'); ?>">
        <p class="req__info-title"><?php esc_html_e('Contact information', 'hamersfix'); ?></p>

        <a class="req__item" href="tel:<?php echo esc_attr($hf_phone_l); ?>" data-call-tracking="request-block">
          <span class="req__ic" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" class="ic-stroke"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg></span>
          <span><small><?php esc_html_e('Phone', 'hamersfix'); ?></small><b><?php echo esc_html($hf_phone_d); ?></b></span>
        </a>

        <?php if ($hf_email) : ?>
          <a class="req__item" href="mailto:<?php echo esc_attr($hf_email); ?>">
            <span class="req__ic" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" class="ic-stroke"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span>
            <span><small><?php esc_html_e('Email', 'hamersfix'); ?></small><b><?php echo esc_html($hf_email); ?></b></span>
          </a>
        <?php endif; ?>

        <?php $hf_area_tag = $hf_areas ? 'a' : 'div'; ?>
        <<?php echo $hf_area_tag; ?> class="req__item"<?php echo $hf_areas ? ' href="' . esc_url($hf_areas) . '"' : ''; ?>>
          <span class="req__ic" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" class="ic-stroke"><path d="M12 21s7-5.8 7-11.5a7 7 0 0 0-14 0C5 15.2 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg></span>
          <span>
            <small><?php echo $hf_street ? esc_html__('Address', 'hamersfix') : esc_html__('Service area', 'hamersfix'); ?></small>
            <?php if ($hf_street) : ?>
              <b><?php echo esc_html($hf_street); ?><br><?php echo esc_html($hf_csz); ?></b>
            <?php else : ?>
              <b><?php echo esc_html(sprintf(_n('%d city across Northeast Georgia', '%d cities across Northeast Georgia', hf_count_cities(), 'hamersfix'), hf_count_cities())); ?></b>
            <?php endif; ?>
          </span>
        </<?php echo $hf_area_tag; ?>>

        <div class="req__hours">
          <small><?php esc_html_e('Business hours', 'hamersfix'); ?></small>
          <ul>
            <?php foreach (hf_get_hours() as $hr) :
              $hf_lbl = isset($hr['label']) ? $hr['label'] : '';
              $hf_val = !empty($hr['closed']) ? __('Closed', 'hamersfix') : trim((isset($hr['open']) ? $hr['open'] : '') . ' – ' . (isset($hr['close']) ? $hr['close'] : ''), ' –');
              if ($hf_lbl === '') continue; ?>
              <li><span><?php echo esc_html($hf_lbl); ?></span><b><?php echo esc_html($hf_val); ?></b></li>
            <?php endforeach; ?>
          </ul>
        </div>

        <ul class="req__perks">
          <?php if (!empty($hf_diag['base'])) : ?><li><?php echo esc_html($hf_diag['base']); ?></li><?php endif; ?>
          <?php $hf_w = hf_warranty_text(); if ($hf_w) : ?><li><?php echo esc_html(ucfirst($hf_w)); ?></li><?php endif; ?>
          <?php $hf_dc = hf_discount_text(); if ($hf_dc) : ?><li><?php echo esc_html($hf_dc); ?></li><?php endif; ?>
        </ul>
      </aside>

      <div class="req__form">
        <?php get_template_part('template-parts/lead-form', null, [
          'location' => is_page_template('template-contact.php') ? 'contact' : 'footer',
          'service'  => hf_current_service_slug(),
        ]); ?>
      </div>
    </div>

    <?php if ($hf_band_t) : ?>
      <div class="req__band">
        <p class="req__band-title">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>
          <?php echo esc_html($hf_band_t); ?>
        </p>
        <?php if ($hf_band_x) : ?><p class="req__band-text"><?php echo esc_html($hf_band_x); ?></p><?php endif; ?>
        <a class="req__band-cta" href="tel:<?php echo esc_attr($hf_phone_l); ?>" data-call-tracking="request-band"><?php echo esc_html(sprintf(__('Call %s', 'hamersfix'), $hf_phone_d)); ?></a>
      </div>
    <?php endif; ?>
  </div>
</section>
