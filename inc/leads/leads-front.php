<?php
/**
 * HamersFix — Leads: front-end wiring.
 *
 * - Enqueues the form CSS/JS on every page and localizes HF_LEADS (AJAX URL,
 *   ZIP → city map, hours, Google Ads conversion IDs, UI strings).
 * - Prints Google Tag Manager and/or gtag.js (GA4 + Google Ads) when their IDs
 *   are set on Leads → Settings. Nothing is loaded when they are empty.
 * - Helpers used by the templates: hf_current_service_slug(),
 *   hf_lead_hero_panel().
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

add_action('wp_enqueue_scripts', function () {
  wp_enqueue_style('hf-leads', HF_URI . '/assets/css/leads.css', ['hf-pages'], HF_VERSION);
  wp_enqueue_script('hf-lead-form', HF_URI . '/assets/js/lead-form.js', [], HF_VERSION, true);

  $ads_id = strtoupper(trim((string) hf_leads_settings('ads_id')));
  wp_localize_script('hf-lead-form', 'HF_LEADS', [
    'ajaxUrl'      => admin_url('admin-ajax.php'),
    'zipMap'       => (object) hf_leads_zip_city_map(),
    'hours'        => hf_hours_for_js(),
    'tz'           => wp_timezone_string(),
    'adsId'        => preg_match('/^AW-\d+$/', $ads_id) ? $ads_id : '',
    'adsLeadLabel' => trim((string) hf_leads_settings('ads_label_lead')),
    'adsCallLabel' => trim((string) hf_leads_settings('ads_label_call')),
    'i18n'         => [
      'today'       => __('Today', 'hamersfix'),
      'openToday'   => __('Open today', 'hamersfix'),
      'closedToday' => __('Closed today', 'hamersfix'),
      'zipOk'       => __('✓ Great — we serve %s.', 'hamersfix'),
      'zipOut'      => __('Outside our usual area — send the request anyway and we’ll check.', 'hamersfix'),
      'errName'     => __('Please enter your name.', 'hamersfix'),
      'errPhone'    => __('Please enter a valid 10-digit phone number.', 'hamersfix'),
      'errAddress'  => __('Please enter your address or ZIP code.', 'hamersfix'),
      'errService'  => __('Please choose an appliance.', 'hamersfix'),
      'errMessage'  => __('Please describe the issue.', 'hamersfix'),
      'errGeneric'  => __('Something went wrong. Please call us.', 'hamersfix'),
      'errNetwork'  => __('Connection problem. Please try again or call us.', 'hamersfix'),
      'success'     => hf_leads_settings('success_text'),
    ],
  ]);
}, 20);

/** Defer the form script like the other theme scripts. */
add_filter('script_loader_tag', function ($tag, $handle) {
  if ($handle === 'hf-lead-form' && strpos($tag, ' defer') === false) {
    $tag = str_replace(' src', ' defer src', $tag);
  }
  return $tag;
}, 10, 2);

/* ----------------------------------------------------------------
 * Google Tag Manager / gtag.js (only when configured)
 * ---------------------------------------------------------------- */

function hf_leads_tag_ids() {
  $gtm = strtoupper(trim((string) hf_leads_settings('gtm_id')));
  $ga4 = strtoupper(trim((string) hf_leads_settings('ga4_id')));
  $ads = strtoupper(trim((string) hf_leads_settings('ads_id')));
  return [
    'gtm' => preg_match('/^GTM-[A-Z0-9]+$/', $gtm) ? $gtm : '',
    'ga4' => preg_match('/^G-[A-Z0-9]+$/', $ga4) ? $ga4 : '',
    'ads' => preg_match('/^AW-\d+$/', $ads) ? $ads : '',
  ];
}

add_action('wp_head', function () {
  if (is_admin() || is_preview()) return;
  $ids = hf_leads_tag_ids();

  if ($ids['gtm']) {
    echo "\n<!-- Google Tag Manager -->\n<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . wp_json_encode($ids['gtm']) . ");</script>\n";
  }

  $gtag_ids = array_values(array_filter([$ids['ga4'], $ids['ads']]));
  if ($gtag_ids) {
    echo "\n<!-- Google tag (gtag.js) -->\n";
    echo '<script async src="' . esc_url('https://www.googletagmanager.com/gtag/js?id=' . $gtag_ids[0]) . '"></script>' . "\n";
    echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());";
    foreach ($gtag_ids as $id) echo 'gtag(\'config\',' . wp_json_encode($id) . ');';
    echo "</script>\n";
  }
}, 2);

add_action('wp_body_open', function () {
  $ids = hf_leads_tag_ids();
  if (!$ids['gtm']) return;
  echo '<noscript><iframe src="' . esc_url('https://www.googletagmanager.com/ns.html?id=' . $ids['gtm']) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
});

/* ----------------------------------------------------------------
 * Template helpers
 * ---------------------------------------------------------------- */

/** Appliance/service slug for the current page (preselects the form). */
function hf_current_service_slug() {
  if (is_singular('service')) {
    $slug = function_exists('get_field') ? get_field('icon', get_queried_object_id()) : '';
    if (is_string($slug) && isset(hf_lead_services()[$slug])) return $slug;
    $title = get_the_title(get_queried_object_id());
    foreach (hf_defaults()['services'] as $s) {
      if ($s['title'] === $title && isset(hf_lead_services()[$s['icon']])) return $s['icon'];
    }
    return '';
  }
  if (is_page_template('template-deep-cleaning.php')) return 'deep-cleaning';
  if (is_page_template('template-air-vent.php'))      return 'air-vent';
  if (is_page_template('template-commercial.php'))    return 'commercial';
  return '';
}

/**
 * Hero right column: a photo/illustration strip with the lead-form card
 * overlapping it. Anchor #request-now.
 *
 * @param string $media_html Trusted markup for the strip (an <img> or SVG art).
 * @param string $service    Preselected appliance slug.
 * @param string $extra_html Optional overlay chips for the strip (trusted).
 */
function hf_lead_hero_panel($media_html, $service = '', $extra_html = '') {
  ?>
  <div class="lf-hero" id="request-now">
    <?php if ($media_html) : ?>
      <div class="lf-hero__media">
        <?php echo $media_html; /* trusted: built by the template */ ?>
        <?php echo $extra_html; /* trusted */ ?>
      </div>
    <?php endif; ?>
    <div class="lf-hero__card<?php echo $media_html ? '' : ' lf-hero__card--flat'; ?>">
      <?php get_template_part('template-parts/lead-form', null, [
        'location' => 'hero',
        'service'  => $service,
        'title'    => hf_request_copy('form_title'),
        'sub'      => hf_request_copy('form_sub'),
        'compact'  => true,
      ]); ?>
    </div>
  </div>
  <?php
}
