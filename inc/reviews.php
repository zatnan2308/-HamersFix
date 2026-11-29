<?php
/**
 * HamersFix — review numbers: one source of truth.
 *
 * The rating and the number of reviews are typed ONCE, in Theme Settings →
 * "Google rating & Request form" (google_rating + google_review_count), copied
 * from the Google Business Profile. Everything that quotes them reads them here:
 *
 *   - the Google badge in the hero of every landing page
 *     and of the Reviews page                                hf_google_badge()
 *   - the rating summary above the review cards              template-parts/reviews-body.php
 *   - headings / intros that mention the numbers             {rating} and {count} → hf_reviews_text()
 *   - the optional aggregateRating in the JSON-LD            inc/schema.php
 *
 * Nothing is printed until BOTH numbers are filled in. The theme ships no
 * testimonials, and a reviews section (summary + cards) appears on a page only
 * once real testimonials were added to it — until then the hero badge is the
 * only place the rating is shown.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

/** @return array|null ['rating' => float, 'count' => int, 'url' => string], null until both numbers are set. */
function hf_google_rating() {
  $rating = (float) str_replace(',', '.', (string) hf_opt('google_rating', ''));
  $count  = (int) preg_replace('/\D+/', '', (string) hf_opt('google_review_count', ''));
  if ($rating < 1 || $rating > 5 || $count < 1) return null;
  return ['rating' => $rating, 'count' => $count, 'url' => (string) hf_opt('google_reviews_url', '')];
}

/** "84 Google reviews" */
function hf_google_reviews_label(array $g) {
  return sprintf(_n('%s Google review', '%s Google reviews', $g['count'], 'hamersfix'), number_format_i18n($g['count']));
}

/** Screen-reader sentence for the stars: "Rated 4.9 out of 5 on Google from 84 reviews". */
function hf_google_rating_aria(array $g) {
  return sprintf(
    /* translators: 1: rating, 2: review count */
    _n('Rated %1$s out of 5 on Google from %2$s review', 'Rated %1$s out of 5 on Google from %2$s reviews', $g['count'], 'hamersfix'),
    number_format($g['rating'], 1),
    number_format_i18n($g['count'])
  );
}

/** @return string Badge HTML ('' when not configured). */
function hf_google_badge($context = 'hero') {
  $g = hf_google_rating();
  if (!$g) return '';
  $value = number_format($g['rating'], 1);
  $pct   = round(max(0, min(100, $g['rating'] / 5 * 100)), 1);
  $tag   = $g['url'] ? 'a' : 'div';
  $attrs = $g['url'] ? ' href="' . esc_url($g['url']) . '" target="_blank" rel="noopener"' : '';
  $g_svg = '<svg class="gbadge__g" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.6-.4-3.9z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/></svg>';

  return '<' . $tag . ' class="gbadge gbadge--' . esc_attr($context) . '"' . $attrs . ' aria-label="' . esc_attr(hf_google_rating_aria($g)) . '">'
    . $g_svg
    . '<span class="gbadge__score">' . esc_html($value) . '</span>'
    . '<span class="gbadge__stars" aria-hidden="true"><span class="gbadge__stars-on" style="width:' . esc_attr($pct) . '%">★★★★★</span>★★★★★</span>'
    . '<span class="gbadge__count">' . esc_html(hf_google_reviews_label($g)) . '</span>'
    . '</' . $tag . '>';
}

/**
 * Rating summary for the reviews sections (the big score, the stars, "Excellent · 84 Google reviews").
 * @return array|null null while the Google numbers are not filled in.
 */
function hf_reviews_agg() {
  $g = hf_google_rating();
  if (!$g) return null;
  $word = $g['rating'] >= 4.7 ? __('Excellent', 'hamersfix') : ($g['rating'] >= 4.2 ? __('Very good', 'hamersfix') : '');
  return [
    'score' => number_format($g['rating'], 1),
    'pct'   => round(max(0, min(100, $g['rating'] / 5 * 100)), 1),
    'title' => ($word !== '' ? $word . ' · ' : '') . hf_google_reviews_label($g),
    'aria'  => hf_google_rating_aria($g),
    'url'   => $g['url'],
  ];
}

/**
 * Put the live numbers into editable copy:
 * "{rating} stars from {count} neighbors on Google" → "4.9 stars from 84 neighbors on Google".
 * While the numbers are missing, copy that needs them is replaced by $fallback.
 */
function hf_reviews_text($text, $fallback = '') {
  $text = (string) $text;
  if (strpos($text, '{rating}') === false && strpos($text, '{count}') === false) return $text;
  $g = hf_google_rating();
  if (!$g) return (string) $fallback;
  return strtr($text, [
    '{rating}' => number_format($g['rating'], 1),
    '{count}'  => number_format_i18n($g['count']),
  ]);
}

/** The note shown above the review fields in the editor (home, Reviews page, services). */
function hf_reviews_admin_note() {
  return 'This section is shown only when the Testimonials list below has at least one review; until then the rating appears in the Google badge of the first screen alone. '
    . 'Paste real customer reviews only (for example from your Google profile) — the theme has no sample reviews. '
    . 'The rating and the number of reviews are set once, in Theme Settings → “Google rating & Request form”; in the heading and the intro, {rating} and {count} are replaced with those numbers.';
}

/** Testimonial rows worth printing: a card needs its text. */
function hf_review_cards($rows) {
  if (!is_array($rows)) return [];
  return array_values(array_filter($rows, function ($r) {
    return is_array($r) && isset($r['text']) && trim((string) $r['text']) !== '';
  }));
}
