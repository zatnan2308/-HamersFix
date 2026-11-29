<?php
/**
 * Service Areas — the big coverage map with its legend.
 *
 * Drawn from Theme Settings → Service ZIPs (hf_area_map_svg() in
 * inc/service-area.php): the wide map on desktop / tablet, the compact one on
 * phones. The legend and the callout sit beside / under the map, never on it.
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_map = hf_area_map_svg('wide');
if ($hf_map === '') return;

$hf_regions = hf_area_regions();
$hf_sa      = hf_service_areas_defaults();
?>
      <div class="map-frame">
        <div class="map-frame__map"><?php echo $hf_map, hf_area_map_svg('narrow'); // built and escaped in hf_area_map_svg() ?></div>

        <div class="map-frame__side">
          <div class="map-overlay">
            <h3><?php esc_html_e('Coverage area', 'hamersfix'); ?></h3>
            <div class="sub"><?php echo esc_html(hf_area_text(__('{cities} cities · {zips} ZIP codes', 'hamersfix'))); ?></div>
            <?php foreach ($hf_regions as $hf_r) : ?>
              <div class="row"><span class="sw" style="background:<?php echo esc_attr($hf_r['color']); ?>"></span><?php echo esc_html($hf_r['title']); ?></div>
            <?php endforeach; ?>
            <div class="row"><span class="sw sw--hq"></span><?php echo esc_html(sprintf(__('HQ · %s', 'hamersfix'), $hf_regions[0]['cities'][0])); ?></div>
          </div>

          <div class="map-callout">
            <div class="lbl"><?php echo esc_html(sprintf(__('%s vans on the road', 'hamersfix'), hf_pg('stat_vans', $hf_sa['stat_vans']))); ?></div>
            <div class="val"><?php echo esc_html(sprintf(__('%s hr avg arrival', 'hamersfix'), hf_pg('stat_arrival', $hf_sa['stat_arrival']))); ?></div>
            <p><?php echo esc_html(hf_area_text(__('Across all {cities} cities, 6 days a week. After-hours emergency commercial coverage.', 'hamersfix'))); ?></p>
          </div>
        </div>
      </div>
