<?php
/**
 * Reviews — the rating summary and, when the page has any, the testimonial cards.
 * Shared by the home page, the Reviews page and the service pages.
 *
 * $args['items']  testimonial rows of the page (initials / source / text / name / meta)
 *
 * The score and the review count come from Theme Settings (hf_reviews_agg());
 * nothing here is a default — no numbers and no quotes unless they were entered.
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_agg   = hf_reviews_agg();
$hf_cards = hf_review_cards(isset($args['items']) ? $args['items'] : []);
?>
<?php if ($hf_agg) : ?>
  <div class="agg">
    <div class="agg__score" aria-hidden="true"><?php echo esc_html($hf_agg['score']); ?></div>
    <div class="agg__meta">
      <div class="stars" role="img" aria-label="<?php echo esc_attr($hf_agg['aria']); ?>"><span style="width:<?php echo esc_attr($hf_agg['pct']); ?>%">★★★★★</span>★★★★★</div>
      <div class="ttl"><?php echo esc_html($hf_agg['title']); ?></div>
      <?php if ($hf_agg['url']) : ?>
        <div class="src"><a href="<?php echo esc_url($hf_agg['url']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read them on Google →', 'hamersfix'); ?></a></div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php if ($hf_cards) : ?>
  <div class="review-grid">
    <?php foreach ($hf_cards as $r) : ?>
      <article class="review">
        <div class="head"><div class="stars" role="img" aria-label="<?php esc_attr_e('5 of 5', 'hamersfix'); ?>">★★★★★</div><?php if (!empty($r['source'])) : ?><span class="src"><?php echo esc_html($r['source']); ?></span><?php endif; ?></div>
        <p>&ldquo;<?php echo esc_html($r['text']); ?>&rdquo;</p>
        <div class="who">
          <?php if (!empty($r['initials'])) : ?><span class="av" aria-hidden="true"><?php echo esc_html($r['initials']); ?></span><?php endif; ?>
          <div><div class="nm"><?php echo esc_html(isset($r['name']) ? $r['name'] : ''); ?></div><div class="meta"><?php echo esc_html(isset($r['meta']) ? $r['meta'] : ''); ?></div></div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
