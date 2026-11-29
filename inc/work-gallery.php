<?php
/**
 * Work gallery — "Recent repairs" strip of the technicians' own photos and videos
 * (template-parts/work-gallery.php), printed once per page by hf_work_gallery().
 *
 * Where it sits (it is the proof that a real local crew does the work, so the pages paid
 * traffic lands on show it early; pages with another job keep it out of the way):
 *   service pages              right after the hero — the visitor already picked the appliance
 *   home, Appliance Repair     after the services grid — first find the appliance, then the proof
 *   About                      after "Who we are", team photos first
 *   Brands                     after the home + premium brand lists, before the commercial tier
 *   Service areas              after the map and the city list
 *   everything else            above the request block (footer.php fallback): Commercial and the
 *                              two cleaning pages (the photos are home repairs, not that service),
 *                              Contact (nothing before the form), Reviews, legal pages, posts
 *
 * Items: inc/work-items.php (files in assets/work/). Copy and the hide switch:
 * Theme Settings → Work gallery.
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

/** Filter categories, in chip order. slug => label. */
function hf_work_cats() {
  return [
    'fridge'     => __('Refrigerators', 'hamersfix'),
    'washer'     => __('Washers', 'hamersfix'),
    'dryer'      => __('Dryers', 'hamersfix'),
    'dishwasher' => __('Dishwashers', 'hamersfix'),
    'oven'       => __('Ovens & ranges', 'hamersfix'),
    'team'       => __('Our team', 'hamersfix'),
  ];
}

/** All gallery items in their stored order. */
function hf_work_items() {
  static $items = null;
  if ($items === null) {
    $file  = HF_DIR . '/inc/work-items.php';
    $items = file_exists($file) ? include $file : [];
    if (!is_array($items)) $items = [];
    $items = array_values(array_filter($items, function ($it) {
      return is_array($it) && !empty($it['slug']) && !empty($it['tw']) && !empty($it['th']) && !empty($it['w']) && !empty($it['h']);
    }));
  }
  return $items;
}

/** Theme Settings copy with defaults. */
function hf_work_copy($key) {
  return hf_opt('work_' . $key, hf_d('work', $key));
}

/** Is the gallery shown on this request? Same pages as the request block, unless hidden in Theme Settings. */
function hf_work_enabled() {
  if (is_404() || is_page_template('template-thank-you.php')) return false;
  if (hf_opt('work_hide', false)) return false;
  return (bool) hf_work_items();
}

/**
 * Print the gallery — once per page. A template calls it at the spot that suits the page;
 * footer.php calls it again, which only prints it where no template did.
 */
function hf_work_gallery() {
  static $done = false;
  if ($done || !hf_work_enabled()) return false;
  $done = true;
  get_template_part('template-parts/work-gallery');
  return true;
}

/**
 * Gallery category whose items lead on the page being viewed ('' = stored order):
 * the appliance on a service page, the crew on About, dryers on Air Vent Cleaning.
 */
function hf_work_current_cat() {
  if (is_page_template('template-about.php'))    return 'team';
  if (is_page_template('template-air-vent.php')) return 'dryer';
  $slug = function_exists('hf_current_service_slug') ? hf_current_service_slug() : '';
  if ($slug === 'cooktop') $slug = 'oven';
  return isset(hf_work_cats()[$slug]) && $slug !== 'team' ? $slug : '';
}

/** Items for this page: jobs on the appliance the page is about come first, the rest keep their order. */
function hf_work_ordered() {
  $items = hf_work_items();
  $cat   = hf_work_current_cat();
  if ($cat === '') return $items;
  $first = $rest = [];
  foreach ($items as $it) {
    if (in_array($cat, (array) $it['cats'], true)) $first[] = $it; else $rest[] = $it;
  }
  return array_merge($first, $rest);
}

/** URL of a file in assets/work/. */
function hf_work_url($file) {
  return HF_URI . '/assets/work/' . $file;
}

/** 74 → "1:14". */
function hf_work_duration($seconds) {
  $s = max(0, (int) $seconds);
  return floor($s / 60) . ':' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);
}

/** Chips: [key, label, count]. "All" first, then categories that have items, then videos. */
function hf_work_filters(array $items) {
  $out   = [['all', __('All', 'hamersfix'), count($items)]];
  $count = array_fill_keys(array_keys(hf_work_cats()), 0);
  $video = 0;
  foreach ($items as $it) {
    foreach ((array) $it['cats'] as $c) if (isset($count[$c])) $count[$c]++;
    if ($it['type'] === 'video') $video++;
  }
  foreach (hf_work_cats() as $slug => $label) if ($count[$slug] > 0) $out[] = [$slug, $label, $count[$slug]];
  if ($video > 0) $out[] = ['video', __('Videos', 'hamersfix'), $video];
  return $out;
}
