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
  // track.js first: it owns visitor/session ids + attribution that lead-form.js uses.
  wp_enqueue_script('hf-track', HF_URI . '/assets/js/track.js', [], HF_VERSION, true);
  wp_enqueue_script('hf-lead-form', HF_URI . '/assets/js/lead-form.js', ['hf-track'], HF_VERSION, true);

  $ads_id = strtoupper(trim((string) hf_leads_settings('ads_id')));
  $is_thanks = is_page_template('template-thank-you.php');
  wp_localize_script('hf-track', 'HF_TRACK', [
    'ajaxUrl'      => admin_url('admin-ajax.php'),
    // 1 / 0, not a boolean: wp_localize_script() turns false into '' and the script could not tell "off".
    'enabled'      => hf_leads_settings('track_enabled') ? 1 : 0,
    'pageType'     => hf_page_type(),
    'adsId'        => preg_match('/^AW-\d+$/', $ads_id) ? $ads_id : '',
    'adsCallLabel' => trim((string) hf_leads_settings('ads_label_call')),
  ]);
  wp_localize_script('hf-lead-form', 'HF_LEADS', [
    'ajaxUrl'      => admin_url('admin-ajax.php'),
    'zipMap'       => (object) hf_leads_zip_city_map(),
    'hours'        => hf_hours_for_js(),
    'tz'           => wp_timezone_string(),
    'adsId'        => preg_match('/^AW-\d+$/', $ads_id) ? $ads_id : '',
    'adsLeadLabel' => trim((string) hf_leads_settings('ads_label_lead')),
    'adsCallLabel' => trim((string) hf_leads_settings('ads_label_call')),
    // "Thank you" page: where a successful request lands ('' = stay on the page) and whether
    // this page is it (the lead conversion is counted there, once per request).
    'homeUrl'      => home_url('/'),
    'thanksUrl'    => hf_thanks_url(),
    'isThanks'     => $is_thanks ? 1 : 0,
    'services'     => $is_thanks ? hf_lead_services() : [],
    'i18n'         => [
      'today'       => __('Today', 'hamersfix'),
      'openToday'   => __('Open today', 'hamersfix'),
      'closedToday' => __('Closed today', 'hamersfix'),
      'zipOk'       => __('✓ Great — we serve %s.', 'hamersfix'),
      'zipOut'      => __('Outside our usual area — send the request anyway and we’ll check.', 'hamersfix'),
      'errFirst'    => __('Please enter your first name.', 'hamersfix'),
      'errLast'     => __('Please enter your last name.', 'hamersfix'),
      'errPhone'    => __('Please enter a valid 10-digit phone number.', 'hamersfix'),
      'errZip'      => __('Please enter your 5-digit ZIP code.', 'hamersfix'),
      'errAddress'  => __('Please enter your street address.', 'hamersfix'),
      'errDate'     => __('Please pick a day from today onwards.', 'hamersfix'),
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
  if (in_array($handle, ['hf-track', 'hf-lead-form'], true) && strpos($tag, ' defer') === false) {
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

/**
 * The gtag('config', …) calls another plugin already prints on this page, or null when none does.
 * Site Kit loads gtag.js under the "google_gtagjs" handle (queued on wp_enqueue_scripts, i.e.
 * before wp_head priority 2) with its config calls as inline script. The theme then reuses that
 * tag and only adds the IDs it does not cover, so no ID is loaded or configured twice.
 */
function hf_leads_foreign_gtag() {
  if (!function_exists('wp_script_is') || !wp_script_is('google_gtagjs', 'enqueued')) return null;
  $after = wp_scripts()->get_data('google_gtagjs', 'after');
  return is_array($after) ? implode("\n", array_filter($after, 'is_string')) : (string) $after;
}

add_action('wp_head', function () {
  if (is_admin() || is_preview()) return;
  $ids = hf_leads_tag_ids();

  if ($ids['gtm']) {
    echo "\n<!-- Google Tag Manager -->\n<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . wp_json_encode($ids['gtm']) . ");</script>\n";
  }

  $gtag_ids = array_values(array_filter([$ids['ga4'], $ids['ads']]));
  $foreign  = hf_leads_foreign_gtag();
  if ($foreign !== null) {
    $gtag_ids = array_values(array_filter($gtag_ids, function ($id) use ($foreign) {
      return !preg_match('/' . preg_quote($id, '/') . '(?![A-Za-z0-9])/i', $foreign);
    }));
  }
  if ($gtag_ids) {
    echo "\n<!-- Google tag (gtag.js) -->\n";
    // The library itself is loaded once: by the other plugin when it is there, otherwise here.
    if ($foreign === null) echo '<script async src="' . esc_url('https://www.googletagmanager.com/gtag/js?id=' . $gtag_ids[0]) . '"></script>' . "\n";
    echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());";
    foreach ($gtag_ids as $id) echo 'gtag(\'config\',' . wp_json_encode($id) . ');';
    echo "</script>\n";
  }
}, 2);

/** Microsoft Clarity (session recordings + heatmaps) — Leads → Settings → Clarity project ID. */
add_action('wp_head', function () {
  if (is_admin() || is_preview()) return;
  if (is_user_logged_in() && current_user_can('edit_posts')) return; // don't record staff
  $id = strtolower(trim((string) hf_leads_settings('clarity_id')));
  if (!preg_match('/^[a-z0-9]{6,20}$/', $id)) return;
  echo "\n<!-- Microsoft Clarity -->\n"
    . "<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,'clarity','script',"
    . wp_json_encode($id) . ");</script>\n";
}, 3);

add_action('wp_body_open', function () {
  $ids = hf_leads_tag_ids();
  if (!$ids['gtm']) return;
  echo '<noscript><iframe src="' . esc_url('https://www.googletagmanager.com/ns.html?id=' . $ids['gtm']) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
});

/* ----------------------------------------------------------------
 * "Thank you" page (template-thank-you.php)
 *
 * A successful request redirects here; reaching it is the lead conversion
 * (Google Ads / GA4 event fired once per request by lead-form.js, and a
 * plain page view Google Ads can also count by URL). Kept out of search
 * results and the sitemap.
 * ---------------------------------------------------------------- */

/** ID of the published page that uses the Thank You template (0 = none). */
function hf_thanks_page_id() {
  static $id = null;
  if ($id !== null) return $id;
  $ids = get_posts([
    'post_type'      => 'page',
    'post_status'    => 'publish',
    'numberposts'    => 1,
    'fields'         => 'ids',
    'meta_key'       => '_wp_page_template',
    'meta_value'     => 'template-thank-you.php',
    'orderby'        => 'ID',
    'order'          => 'ASC',
    'no_found_rows'  => true,
    'suppress_filters' => true,
  ]);
  $id = $ids ? (int) $ids[0] : 0;
  return $id;
}

/** Permalink of the Thank You page, even when the redirect is switched off ('' = no such page). */
function hf_thanks_page_url() {
  $id = hf_thanks_page_id();
  return $id ? (string) get_permalink($id) : '';
}

/** Where a successful request goes: the Thank You page, or '' to keep the inline message. */
function hf_thanks_url() {
  return hf_leads_settings('thanks_redirect') ? hf_thanks_page_url() : '';
}

/** Built-in "What happens next" steps of the Thank You page (overridable per page in ACF). */
function hf_thanks_default_steps() {
  return [
    ['title' => __('We got your request', 'hamersfix'), 'text' => __('Your details, the appliance and the day and time you prefer are with our office.', 'hamersfix'), 'time' => __('Just now', 'hamersfix')],
    ['title' => __('We confirm the time by text', 'hamersfix'), 'text' => __('You get a text message with the confirmed day and arrival window — same-day when a technician is free in your area.', 'hamersfix'), 'time' => __('During business hours', 'hamersfix')],
    ['title' => __('Diagnosis and a written quote', 'hamersfix'), 'text' => __('The technician finds the fault and gives you a flat-rate quote. Nothing is repaired until you approve it.', 'hamersfix'), 'time' => __('You approve before any work', 'hamersfix')],
  ];
}

add_filter('wp_robots', function ($robots) {
  if (is_page_template('template-thank-you.php')) {
    $robots = is_array($robots) ? $robots : [];
    unset($robots['max-image-preview'], $robots['index'], $robots['follow']);
    $robots['noindex']  = true;
    $robots['nofollow'] = true;
  }
  return $robots;
});

add_filter('wp_sitemaps_posts_query_args', function ($args, $post_type) {
  if ($post_type === 'page') {
    $id = hf_thanks_page_id();
    if ($id) $args['post__not_in'] = array_merge(isset($args['post__not_in']) ? (array) $args['post__not_in'] : [], [$id]);
  }
  return $args;
}, 10, 2);

/* ----------------------------------------------------------------
 * Template helpers
 * ---------------------------------------------------------------- */

/** Page type sent with every behaviour event (Leads → Behavior groups by it). */
function hf_page_type() {
  if (is_front_page()) return 'home';
  if (is_404()) return '404';
  if (is_singular('service')) return 'service';
  $map = [
    'template-deep-cleaning.php' => 'deep-cleaning', 'template-air-vent.php' => 'air-vent',
    'template-commercial.php' => 'commercial', 'template-about.php' => 'about', 'template-brands.php' => 'brands',
    'template-contact.php' => 'contact', 'template-service-areas.php' => 'service-areas',
    'template-services.php' => 'services', 'template-reviews.php' => 'reviews',
    'template-thank-you.php' => 'thank-you',
  ];
  foreach ($map as $tpl => $type) if (is_page_template($tpl)) return $type;
  return is_singular() ? 'page' : 'other';
}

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
