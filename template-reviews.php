<?php
/**
 * Template Name: Reviews
 *
 * Hero with the Google badge; below it, once this page has "Testimonials" rows,
 * the rating summary + the cards. The rating and the review count come from
 * Theme Settings → Google rating (inc/reviews.php); the theme ships no reviews.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

get_header();

$d        = hf_reviews_defaults();
$phone_l  = hf_phone_link();
$phone_d  = hf_phone_display();
$booking  = hf_booking_url();
$call     = sprintf(__('Call %s', 'hamersfix'), $phone_d);

$cards    = hf_review_cards(hf_pg_rows('reviews', []));
$intro    = hf_reviews_text(hf_pg('reviews_intro', hf_d('home', 'reviews_intro')));
?>

<main id="main">

  <nav class="crumbs" aria-label="<?php esc_attr_e('Breadcrumb', 'hamersfix'); ?>"><a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Home', 'hamersfix'); ?></a><span>›</span><b><?php echo esc_html(get_the_title()); ?></b></nav>

  <!-- 1 · HERO (centered) -->
  <section class="c-hero" aria-labelledby="hero-h">
    <div class="c-hero__inner">
      <span class="hero__eyebrow"><span class="pulse"></span><?php echo esc_html(hf_pg('hero_eyebrow', $d['hero']['eyebrow'])); ?></span>
      <h1 id="hero-h"><?php echo hf_kses_inline(hf_pg('hero_h1', $d['hero']['h1'])); ?></h1>
      <p class="lede"><?php echo esc_html(hf_pg('hero_lede', $d['hero']['lede'])); ?></p>
      <?php echo hf_google_badge('hero'); /* escaped inside */ ?>
    </div>
  </section>

  <?php if ($cards) : // no testimonials yet → the hero (with the Google badge) only ?>
  <!-- 2 · RATING SUMMARY + REVIEWS -->
  <section class="s" id="reviews" aria-labelledby="rev-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('reviews_eyebrow', __('Reviews', 'hamersfix'))); ?></span>
      <h2 id="rev-h"><?php echo esc_html(hf_reviews_text(hf_pg('reviews_h2', hf_d('home', 'reviews_h2')), __('What our customers say', 'hamersfix'))); ?></h2>
      <?php if ($intro !== '') : ?><p><?php echo esc_html($intro); ?></p><?php endif; ?>
    </div>
    <div class="s__body">
      <?php get_template_part('template-parts/reviews-body', null, ['items' => $cards]); ?>
    </div>
  </section>
  <?php endif; ?>


</main>

<?php
get_footer();
