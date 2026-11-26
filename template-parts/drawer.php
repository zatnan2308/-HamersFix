<?php
/**
 * Mobile drawer: phone CTA, Residential accordion (from CPT), other links.
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_nav     = hf_primary_nav();
$hf_phone_l = hf_phone_link();
$hf_phone_d = hf_phone_display();
?>
<div class="drawer-scrim" id="drawerScrim" aria-hidden="true"></div>
<aside class="drawer" id="drawer" aria-label="<?php esc_attr_e('Mobile menu', 'hamersfix'); ?>" aria-hidden="true">
  <div class="drawer__hd">
    <a href="<?php echo esc_url(home_url('/')); ?>" class="logo"><?php echo hf_logo_html('drawer'); /* trusted */ ?></a>
    <button class="drawer__close" aria-label="<?php esc_attr_e('Close menu', 'hamersfix'); ?>" id="drawerClose">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="6" y1="6" x2="18" y2="18"/><line x1="6" y1="18" x2="18" y2="6"/></svg>
    </button>
  </div>
  <div class="drawer__body">
    <div class="drawer__cta">
      <div class="lbl"><?php esc_html_e('Need a tech today?', 'hamersfix'); ?></div>
      <a class="num" href="tel:<?php echo esc_attr($hf_phone_l); ?>" data-call-tracking="drawer">
        <svg width="18" height="18" viewBox="0 0 24 24" class="ic-stroke" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
        <?php echo esc_html($hf_phone_d); ?>
      </a>
      <div class="hours"><span class="dot"></span><?php echo hf_hours_short_html(); /* escaped inside */ ?></div>
    </div>

    <?php foreach ($hf_nav as $item) :
      if ($item['key'] === 'home') continue;
      if (!empty($item['mega'])) :
        // Render the matching drawer accordion for each mega.
        if ($item['mega'] === 'services')         echo hf_render_residential_drawer();   /* trusted */
        elseif ($item['mega'] === 'maintenance')  echo hf_render_maintenance_drawer();   /* trusted */
        elseif ($item['mega'] === 'about')        echo hf_render_about_drawer();         /* trusted */
        continue;
      endif; ?>
      <a class="group" href="<?php echo esc_url($item['url']); ?>" style="display:flex;justify-content:space-between;padding:16px 4px;font-weight:700;text-decoration:none;color:var(--ink-900)">
        <?php echo esc_html($item['label']); ?>
        <?php if (!empty($item['badge'])) : ?><span style="color:var(--cta-700);font:700 11px/1 var(--ff-mono);letter-spacing:.08em;text-transform:uppercase;background:var(--cta-100);padding:4px 8px;border-radius:4px"><?php echo esc_html($item['badge']); ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="drawer__foot">
    <?php
    // Same rule as the footer legal row: only links with a real URL; fall back
    // to the WordPress Privacy Policy page (when published) — never a dead '#'.
    $hf_legal = function_exists('get_field') ? get_field('footer_legal_links', 'option') : null;
    if (!is_array($hf_legal)) $hf_legal = [];
    $hf_privacy = function_exists('get_privacy_policy_url') ? get_privacy_policy_url() : '';
    if ($hf_privacy) array_unshift($hf_legal, ['label' => __('Privacy Policy', 'hamersfix'), 'url' => $hf_privacy]);
    $hf_shown = 0;
    $hf_seen  = [];
    foreach ($hf_legal as $l) {
      if ($hf_shown >= 2) break;
      $label = is_array($l) ? (isset($l['label']) ? trim((string) $l['label']) : '') : '';
      $url   = is_array($l) ? (isset($l['url']) ? trim((string) $l['url']) : '') : '';
      if ($label === '' || $url === '' || $url === '#' || isset($hf_seen[$url])) continue;
      $hf_seen[$url] = true;
      echo '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
      $hf_shown++;
    }
    ?>
  </div>
</aside>
