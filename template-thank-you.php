<?php
/**
 * Template Name: Thank You
 *
 * Where a successful "Request service" form lands. Reaching this page is the
 * lead conversion: assets/js/lead-form.js fires GA4 generate_lead + the Google
 * Ads conversion + the theme's own lead_thanks event here, once per request
 * (reloads and direct visits are not counted). Google Ads / GA4 can also count
 * it by URL — the Google tag loads on this page like on any other.
 *
 * Not indexed, not in the sitemap (inc/leads/leads-front.php) and without the
 * pre-footer request form (footer.php) — the visitor has just sent one.
 *
 * Copy: page fields (ACF group "Thank You page") → defaults below. The first
 * paragraph falls back to Leads → Settings → Success message.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

get_header();

$phone_l = hf_phone_link();
$phone_d = hf_phone_display();
$text    = hf_pg('ty_text', (string) hf_leads_settings('success_text'));
$steps   = hf_pg_rows('ty_steps', hf_thanks_default_steps());
?>

<main id="main">

  <section class="ty" aria-labelledby="ty-h">
    <div class="ty__inner">
      <div class="ty__ic" aria-hidden="true"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></div>
      <span class="ty__eyebrow"><?php echo esc_html(hf_pg('ty_eyebrow', __('Request received', 'hamersfix'))); ?></span>
      <h1 id="ty-h"><?php echo esc_html(hf_pg('ty_h1', __('Thank you — we’ve got your request', 'hamersfix'))); ?></h1>
      <p class="ty__lede"><?php echo esc_html($text); ?></p>

      <?php /* Filled in by lead-form.js for the visitor who has just sent the form. */ ?>
      <p class="ty__sum" data-hf-thanks hidden>
        <span><?php esc_html_e('Your request', 'hamersfix'); ?> <b data-hf-thanks-id hidden></b></span>
        <span data-hf-thanks-service hidden></span>
      </p>

      <div class="ty__ctas">
        <a class="btn btn--cta btn--lg" href="tel:<?php echo esc_attr($phone_l); ?>" data-call-tracking="thank-you">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
          <span><?php echo esc_html(str_replace('%s', $phone_d, (string) hf_pg('ty_call_label', __('Need us sooner? Call %s', 'hamersfix')))); ?></span>
        </a>
        <a class="btn btn--ghost btn--lg" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Back to the home page', 'hamersfix'); ?></a>
      </div>
      <p class="ty__hours"><?php echo hf_hours_short_html(); /* escaped inside */ ?></p>
    </div>
  </section>

  <?php if ($steps) : ?>
    <section class="s s--bg ty-next" aria-labelledby="ty-next-h">
      <div class="s__head">
        <span class="eyebrow"><?php echo esc_html(hf_pg('ty_next_eyebrow', __('What happens next', 'hamersfix'))); ?></span>
        <h2 id="ty-next-h"><?php echo esc_html(hf_pg('ty_next_h2', __('Three steps to a working appliance', 'hamersfix'))); ?></h2>
      </div>
      <div class="s__body">
        <div class="steps">
          <?php foreach ($steps as $i => $st) : ?>
            <div class="step">
              <div class="num"><?php echo esc_html((string) ($i + 1)); ?></div>
              <h3><?php echo esc_html(isset($st['title']) ? $st['title'] : ''); ?></h3>
              <p><?php echo esc_html(isset($st['text']) ? $st['text'] : ''); ?></p>
              <?php if (!empty($st['time'])) : ?><div class="time"><?php echo esc_html($st['time']); ?></div><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  <?php endif; ?>

</main>

<?php
get_footer();
