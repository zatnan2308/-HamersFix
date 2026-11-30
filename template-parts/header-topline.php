<?php
/**
 * Topline (hours / serving area / offer, plus the optional license line).
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_discount = hf_discount_text();
$hf_license  = trim((string) hf_license_text()); // empty unless the client fills it in Theme Settings
?>
<div class="topline" role="region" aria-label="<?php esc_attr_e('Business hours and location', 'hamersfix'); ?>">
  <div class="topline__inner">
    <div class="grp">
      <span>🕒 <?php echo hf_hours_short_html(); /* escaped inside */ ?></span>
      <span class="sep"></span>
      <span>📍 <?php echo esc_html(hf_serving_area()); ?></span>
    </div>
    <?php if ($hf_discount || $hf_license !== '') : ?>
      <div class="grp">
        <?php if ($hf_discount) : ?>
          <span class="topline__offer">🎖️ <?php echo esc_html($hf_discount); ?></span>
        <?php endif; ?>
        <?php if ($hf_discount && $hf_license !== '') : ?>
          <span class="sep"></span>
        <?php endif; ?>
        <?php if ($hf_license !== '') : ?>
          <span><?php echo esc_html($hf_license); ?></span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
