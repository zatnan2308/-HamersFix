<?php
/**
 * Template Name: Brands
 *
 * Source: Brands.html. Fully ACF-editable (inc/acf-fields/page-brands.php) —
 * every string/list falls back to the design defaults in hf_brands_defaults()
 * until a field is set. Phone resolves from Theme Settings; the page ends with
 * the global "Request service" block (#request) rendered by footer.php.
 *
 * @package HamersFix
 */
if ( ! defined( 'ABSPATH' ) ) exit;
get_header();

$d       = hf_brands_defaults();
$phone_l = hf_phone_link();
$phone_d = hf_phone_display();
$request = '#request';

/* Hero image: ACF image field (array/id/url) → design default fallback. */
$hero_img = hf_pg('hero_image', '');
$hero_alt = hf_pg('hero_image_alt', $d['hero']['image_alt']);
$hero_url = '';
if (is_array($hero_img) && !empty($hero_img['url'])) {
  $hero_url = $hero_img['url'];
  if (!empty($hero_img['alt'])) $hero_alt = $hero_img['alt'];
} elseif (is_numeric($hero_img)) {
  $hero_url = wp_get_attachment_image_url((int) $hero_img, 'hf-hero');
} elseif (is_string($hero_img) && $hero_img) {
  $hero_url = $hero_img;
}
if (!$hero_url) $hero_url = $d['hero']['image'];

/* Repeaters (ACF rows → design defaults). */
$hero_stats = hf_pg_rows('hero_stats', $d['hero']['stats']);
$scope      = hf_pg_rows('scope_cards', $d['scope']['cards']);
$home       = hf_pg_rows('home_cards', $d['home']['cards']);
$prem       = hf_pg_rows('prem_cards', $d['prem']['cards']);
$com_cats   = hf_pg_rows('com_cats', $d['com']['cats']);
$mx_rows    = hf_pg_rows('matrix_rows', $d['matrix']['rows']);
$why        = hf_pg_rows('why_cards', $d['why']['cards']);
$faqs       = hf_pg_rows('faq', $d['faq']['items']);

/** Row value or ''. */
$col = function ($row, $key) {
  return (is_array($row) && isset($row[$key])) ? $row[$key] : '';
};

/** Comma- or newline-separated string (or array / ACF rows) → flat string list. */
$csv = function ($v) {
  if (is_string($v)) $v = preg_split('/[\r\n,]+/', $v);
  return hf_to_list($v);
};

/** Icon SVG from a field: keep only SVG shape markup. */
$svg_attr = array_fill_keys(['xmlns', 'class', 'width', 'height', 'viewbox', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'transform', 'aria-hidden', 'focusable', 'd', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'points'], true);
$svg_tags = array_fill_keys(['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon'], $svg_attr);
$svg = function ($markup) use ($svg_tags) {
  // kses may lowercase attribute names; restore the camel-cased SVG one.
  return str_replace(' viewbox=', ' viewBox=', wp_kses((string) $markup, $svg_tags));
};

/** Matrix link: URL, or "service:<slug>" → that service post's permalink. */
$mx_url = function ($href) {
  $href = trim((string) $href);
  if ($href === '') return '';
  if (strpos($href, 'service:') === 0) {
    $slug = sanitize_title(substr($href, 8));
    if ($slug === '') return '';
    $p = get_page_by_path($slug, OBJECT, 'service');
    return $p ? get_permalink($p) : home_url('/services/' . $slug . '/');
  }
  return $href;
};

/* Design rows keyed by label/name, so stored rows with an empty icon/link
   still line up with the right design icon/link. */
$scope_def = [];
foreach ($d['scope']['cards'] as $c) $scope_def[strtolower(trim($c['l']))] = $c;
$mx_def = [];
foreach ($d['matrix']['rows'] as $r) $mx_def[strtolower(trim($r['nm']))] = $r;

$faq_intro = str_replace(
  '{phone}',
  '<a href="tel:' . esc_attr($phone_l) . '" style="color:var(--brand-700);font-weight:700">' . esc_html($phone_d) . '</a>',
  esc_html(hf_pg('faq_intro', $d['faq']['intro']))
);
?>
<main id="main">

  <nav class="crumbs" aria-label="<?php esc_attr_e('Breadcrumb', 'hamersfix'); ?>">
    <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Home', 'hamersfix'); ?></a>
    <span>›</span>
    <b><?php echo esc_html(hf_pg('crumb_label', $d['hero']['crumb'])); ?></b>
  </nav>

  <!-- ════════════════════════════════════════════════════════
       1 · HERO — Appliance Brands Homes & Businesses Rely On
       ════════════════════════════════════════════════════════ -->
  <section class="b-hero" aria-labelledby="hero-h">
    <div class="b-hero__grid">
      <div>
        <span class="hero__eyebrow"><span class="pulse"></span><?php echo esc_html(hf_pg('hero_eyebrow', $d['hero']['eyebrow'])); ?></span>
        <h1 id="hero-h"><?php echo hf_kses_inline(hf_pg('hero_h1', $d['hero']['h1'])); ?></h1>
        <p class="lede"><?php echo esc_html(hf_pg('hero_lede', $d['hero']['lede'])); ?></p>

        <div class="ctas">
          <a class="btn btn--cta btn--lg" href="tel:<?php echo esc_attr($phone_l); ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" class="ic-stroke" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
            <?php echo esc_html(sprintf(__('Call %s', 'hamersfix'), $phone_d)); ?>
          </a>
          <a class="btn btn--ghost btn--lg" href="<?php echo esc_url($request); ?>"><?php echo esc_html(hf_pg('hero_cta_label', $d['hero']['cta_label'])); ?></a>
        </div>

        <div class="b-hero__stats">
          <?php foreach ($hero_stats as $s) : $sup = (string) $col($s, 'sup'); ?>
          <div class="stat"><div class="n"><?php echo esc_html($col($s, 'n')); ?><?php if ($sup !== '') : ?><small><?php echo esc_html($sup); ?></small><?php endif; ?></div><div class="l"><?php echo esc_html($col($s, 'l')); ?></div></div>
          <?php endforeach; ?>
        </div>
      </div>

      <figure class="logo-cluster" aria-hidden="false" style="padding:0">
        <img src="<?php echo esc_url($hero_url); ?>"
             alt="<?php echo esc_attr($hero_alt); ?>"
             style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;"
             loading="eager" fetchpriority="high">
        <span class="badge-top" style="z-index:2"><?php echo esc_html(hf_pg('hero_badge', $d['hero']['badge'])); ?></span>
        <div style="position:absolute;left:24px;bottom:24px;z-index:2;background:rgba(6,43,87,.92);color:#fff;padding:16px 20px;border-radius:12px;backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);max-width:300px;">
          <div style="font:700 11px/1 var(--ff-mono);letter-spacing:.12em;color:var(--cta-500);text-transform:uppercase"><?php echo esc_html(hf_pg('hero_overlay_lbl', $d['hero']['overlay_lbl'])); ?></div>
          <div style="margin-top:8px;font:700 16px/1.3 var(--ff-disp)"><?php echo esc_html(hf_pg('hero_overlay_txt', $d['hero']['overlay_txt'])); ?></div>
        </div>
      </figure>
    </div>
  </section>

  <!-- ════════════════════════════════════════════════════════
       2 · BRANDS WE REPAIR (intro / scope)
       ════════════════════════════════════════════════════════ -->
  <section class="s" aria-labelledby="scope-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('scope_eyebrow', $d['scope']['eyebrow'])); ?></span>
      <h2 id="scope-h"><?php echo esc_html(hf_pg('scope_h2', $d['scope']['h2'])); ?></h2>
      <p><?php echo esc_html(hf_pg('scope_intro', $d['scope']['intro'])); ?></p>
    </div>
    <div class="s__body">
      <div class="scope-row">
        <?php foreach ($scope as $i => $c) :
          $l    = (string) $col($c, 'l');
          $sup  = (string) $col($c, 'sup');
          $icon = $col($c, 'icon');
          if (!$icon) {
            $k = strtolower(trim($l));
            if (isset($scope_def[$k])) $icon = $scope_def[$k]['icon'];
            elseif (isset($d['scope']['cards'][$i])) $icon = $d['scope']['cards'][$i]['icon'];
          }
        ?>
        <div class="scope-card">
          <div class="ic"><?php echo $svg($icon); ?></div>
          <div><div class="n"><?php echo esc_html($col($c, 'n')); ?><?php if ($sup !== '') : ?><span style="color:var(--brand-700)"><?php echo esc_html($sup); ?></span><?php endif; ?></div><div class="l"><?php echo esc_html($l); ?></div></div>
          <p><?php echo esc_html($col($c, 'p')); ?></p>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ════════════════════════════════════════════════════════
       3 · HOME APPLIANCE BRANDS
       ════════════════════════════════════════════════════════ -->
  <section class="s s--bg" aria-labelledby="home-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('home_eyebrow', $d['home']['eyebrow'])); ?></span>
      <h2 id="home-h"><?php echo esc_html(hf_pg('home_h2', $d['home']['h2'])); ?></h2>
      <p><?php echo esc_html(hf_pg('home_intro', $d['home']['intro'])); ?></p>
    </div>
    <div class="s__body">
      <div class="brand-grid">
        <?php foreach ($home as $c) : ?>
        <a class="brand-card" href="<?php echo esc_url($request); ?>"><div class="nm"><?php echo esc_html($col($c, 'nm')); ?></div><p class="ds"><?php echo esc_html($col($c, 'ds')); ?></p><div class="tags"><?php foreach ($csv($col($c, 'tags')) as $t) echo '<span>' . esc_html($t) . '</span>'; ?></div><div class="arrow"><span><?php esc_html_e('View repairs', 'hamersfix'); ?></span><span>→</span></div></a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ════════════════════════════════════════════════════════
       4 · PREMIUM KITCHEN BRANDS
       ════════════════════════════════════════════════════════ -->
  <section class="s" aria-labelledby="prem-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('prem_eyebrow', $d['prem']['eyebrow'])); ?></span>
      <h2 id="prem-h"><?php echo esc_html(hf_pg('prem_h2', $d['prem']['h2'])); ?></h2>
      <p><?php echo esc_html(hf_pg('prem_intro', $d['prem']['intro'])); ?></p>
    </div>
    <div class="s__body">
      <div class="prem-grid">
        <?php foreach ($prem as $c) : $seal = (string) $col($c, 'seal'); ?>
        <a class="prem" href="<?php echo esc_url($request); ?>">
          <?php if ($seal !== '') : ?><span class="seal"><?php echo esc_html($seal); ?></span><?php endif; ?>
          <div class="nm"><?php echo esc_html($col($c, 'nm')); ?></div>
          <div class="ds"><?php echo esc_html($col($c, 'ds')); ?></div>
          <div class="focus"><?php echo esc_html($col($c, 'focus')); ?></div>
          <div class="more"><span><?php esc_html_e('Repair specs', 'hamersfix'); ?></span><span>→</span></div>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <?php hf_work_gallery(); // real job photos after the home + premium brand lists, before the commercial tier ?>

  <!-- ════════════════════════════════════════════════════════
       5 · COMMERCIAL EQUIPMENT BRANDS
       ════════════════════════════════════════════════════════ -->
  <section class="s s--bg" id="commercial" aria-labelledby="com-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('com_eyebrow', $d['com']['eyebrow'])); ?></span>
      <h2 id="com-h"><?php echo esc_html(hf_pg('com_h2', $d['com']['h2'])); ?></h2>
      <p><?php echo esc_html(hf_pg('com_intro', $d['com']['intro'])); ?></p>
    </div>
    <div class="s__body">
      <div class="com-row">

        <div class="com-promo">
          <span class="eyebrow"><?php echo esc_html(hf_pg('com_promo_eyebrow', $d['com']['promo_eyebrow'])); ?></span>
          <h3><?php echo esc_html(hf_pg('com_promo_h3', $d['com']['promo_h3'])); ?></h3>
          <p><?php echo esc_html(hf_pg('com_promo_p', $d['com']['promo_p'])); ?></p>
          <ul>
            <?php foreach (hf_to_list(hf_pg('com_promo_list', $d['com']['promo_list'])) as $li) echo '<li>' . esc_html($li) . '</li>'; ?>
          </ul>
          <a href="<?php echo esc_url(hf_page_url('commercial', '#request')); ?>" class="cta-btn">
            <?php echo esc_html(hf_pg('com_promo_cta', $d['com']['promo_cta'])); ?>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
          </a>
        </div>

        <div class="com-brands">
          <h3><?php echo esc_html(hf_pg('com_brands_h3', $d['com']['brands_h3'])); ?></h3>
          <div class="meta"><?php echo esc_html(hf_pg('com_brands_meta', $d['com']['brands_meta'])); ?></div>

          <?php foreach ($com_cats as $cat) : ?>
          <div class="com-cat">
            <h4><?php echo esc_html($col($cat, 'h4')); ?></h4>
            <div class="list">
              <?php foreach ($csv($col($cat, 'list')) as $b) echo '<span>' . esc_html($b) . '</span>'; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

      </div>
    </div>
  </section>

  <!-- ════════════════════════════════════════════════════════
       6 · FIND BRANDS BY THE APPLIANCE YOU NEED REPAIRED
       ════════════════════════════════════════════════════════ -->
  <section class="s" aria-labelledby="matrix-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('matrix_eyebrow', $d['matrix']['eyebrow'])); ?></span>
      <h2 id="matrix-h"><?php echo esc_html(hf_pg('matrix_h2', $d['matrix']['h2'])); ?></h2>
      <p><?php echo esc_html(hf_pg('matrix_intro', $d['matrix']['intro'])); ?></p>
    </div>
    <div class="s__body">

      <div class="matrix" role="table" aria-label="<?php esc_attr_e('Brands by appliance type', 'hamersfix'); ?>">
        <div class="matrix__hd">
          <div><?php echo esc_html(hf_pg('matrix_hd_appl', $d['matrix']['hd_appl'])); ?></div>
          <div><?php echo esc_html(hf_pg('matrix_hd_brands', $d['matrix']['hd_brands'])); ?></div>
        </div>

        <?php foreach ($mx_rows as $i => $r) :
          $nm   = (string) $col($r, 'nm');
          $def  = isset($mx_def[strtolower(trim($nm))]) ? $mx_def[strtolower(trim($nm))] : [];
          $icon = $col($r, 'icon');
          if (!$icon) $icon = $def ? $def['icon'] : (isset($d['matrix']['rows'][$i]) ? $d['matrix']['rows'][$i]['icon'] : '');
          $url  = $mx_url($col($r, 'href'));
          if (!$url && $def) $url = $mx_url($def['href']);
          if (!$url) $url = $request;
        ?>
        <div class="matrix__row">
          <a class="matrix__appl" href="<?php echo esc_url($url); ?>">
            <div class="ic"><?php echo $svg($icon); ?></div>
            <div><div class="nm"><?php echo esc_html($nm); ?></div><div class="ct"><?php echo esc_html($col($r, 'ct')); ?></div></div>
          </a>
          <div class="matrix__brands">
            <?php
            foreach (hf_to_list($col($r, 'brands')) as $b) {
              if ($b[0] === '*') {        // factory-authorized chip
                $b = trim(preg_replace('/\s*★\s*$/u', '', substr($b, 1)));
                if ($b !== '') echo '<a class="--prem" href="' . esc_url($url) . '">' . esc_html($b) . ' ★</a>';
              } elseif ($b[0] === '+') {  // "+N more" link
                echo '<a class="more" href="' . esc_url($url) . '">' . esc_html(preg_replace('/\s*→\s*$/u', '', $b)) . ' →</a>';
              } else {
                echo '<a href="' . esc_url($url) . '">' . esc_html($b) . '</a>';
              }
            }
            ?>
          </div>
        </div>
        <?php endforeach; ?>

      </div>
    </div>
  </section>

  <!-- ════════════════════════════════════════════════════════
       7 · APPLIANCE BRAND REPAIR — why us
       ════════════════════════════════════════════════════════ -->
  <section class="s s--bg" aria-labelledby="why-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('why_eyebrow', $d['why']['eyebrow'])); ?></span>
      <h2 id="why-h"><?php echo esc_html(hf_pg('why_h2', $d['why']['h2'])); ?></h2>
      <p><?php echo esc_html(hf_pg('why_intro', $d['why']['intro'])); ?></p>
    </div>
    <div class="s__body">
      <div class="why-grid">
        <?php foreach ($why as $c) : ?>
        <div class="why-card">
          <div class="num"><?php echo esc_html($col($c, 'num')); ?></div>
          <h3><?php echo esc_html($col($c, 'h3')); ?></h3>
          <p><?php echo esc_html($col($c, 'p')); ?></p>
          <ul>
            <?php foreach (hf_to_list($col($c, 'list')) as $li) echo '<li>' . esc_html($li) . '</li>'; ?>
          </ul>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ════════════════════════════════════════════════════════
       8 · QUESTIONS BEFORE YOU BOOK?
       ════════════════════════════════════════════════════════ -->
  <section class="s" aria-labelledby="faq-h">
    <div class="s__head">
      <span class="eyebrow"><?php echo esc_html(hf_pg('faq_eyebrow', $d['faq']['eyebrow'])); ?></span>
      <h2 id="faq-h"><?php echo esc_html(hf_pg('faq_h2', $d['faq']['h2'])); ?></h2>
      <p><?php echo $faq_intro; /* escaped above; {phone} → tel: link */ ?></p>
    </div>
    <div class="s__body">
      <div class="faq-list">
        <?php $first = true; foreach ($faqs as $f) { $q = (string) $col($f, 'q'); if ($q === '') continue; ?>
        <details<?php echo $first ? ' open' : ''; ?>>
          <summary><?php echo esc_html($q); ?></summary>
          <p><?php echo esc_html($col($f, 'a')); ?></p>
        </details>
        <?php $first = false; } ?>
      </div>
    </div>
  </section>

</main>
<?php get_footer();
