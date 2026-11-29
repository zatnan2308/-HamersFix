<?php
/**
 * Service pages — the coverage map card in "Areas we service".
 * Drawn from Theme Settings → Service ZIPs (hf_area_map_svg() in
 * inc/service-area.php); the compact map replaces it on phones.
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_map = hf_area_map_svg('card');
if ($hf_map === '') return;
?>
        <div class="map-card">
          <div class="map-card__map"><?php echo $hf_map, hf_area_map_svg('narrow'); // built and escaped in hf_area_map_svg() ?></div>

          <div class="map-card__foot">
            <div class="legend">
              <h4><?php esc_html_e('Service area', 'hamersfix'); ?></h4>
              <?php foreach (hf_area_regions() as $hf_r) : ?>
                <div class="row"><span class="sw" style="background:<?php echo esc_attr($hf_r['color']); ?>"></span><?php echo esc_html($hf_r['title']); ?></div>
              <?php endforeach; ?>
            </div>

            <div class="stat">
              <div class="num"><?php echo esc_html(hf_count_cities()); ?></div>
              <div class="lbl"><?php esc_html_e('Cities · east metro Atlanta to Athens', 'hamersfix'); ?></div>
            </div>
          </div>
        </div>
