<?php
/**
 * Work gallery — "Recent repairs" strip of the technicians' own photos and videos,
 * rendered above the request block on every page (footer.php → template-parts/work-gallery.php).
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

/** Gallery category that matches the page being viewed ('' = none), e.g. 'dishwasher' on Dishwasher Repair. */
function hf_work_current_cat() {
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
