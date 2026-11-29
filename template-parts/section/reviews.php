<?php
/**
 * Home section — Reviews (rating summary + testimonial cards).
 * Printed only when the home page has its own "Testimonials" rows; until then
 * the rating lives in the hero badge alone. The numbers come from Theme
 * Settings → Google rating.
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_cards = hf_review_cards(hf_home_rows('reviews', []));
if (!$hf_cards) return;
?>
<section class="s s--bg" id="reviews" aria-labelledby="rev-h">
  <div class="s__head">
    <span class="eyebrow"><?php echo esc_html(hf_home('reviews_eyebrow', hf_d('home', 'reviews_eyebrow'))); ?></span>
    <h2 id="rev-h"><?php echo esc_html(hf_reviews_text(hf_home('reviews_h2', hf_d('home', 'reviews_h2')), __('What our customers say', 'hamersfix'))); ?></h2>
    <?php $hf_intro = hf_reviews_text(hf_home('reviews_intro', hf_d('home', 'reviews_intro')));
    if ($hf_intro !== '') : ?><p><?php echo esc_html($hf_intro); ?></p><?php endif; ?>
  </div>
  <div class="s__body">
    <?php get_template_part('template-parts/reviews-body', null, ['items' => $hf_cards]); ?>
  </div>
</section>
