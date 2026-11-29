<?php
/**
 * "Recent repairs" work gallery — a strip of real job photos and videos with appliance
 * filters and a full-screen viewer. Rendered above the request block on every page
 * (footer.php). Data: inc/work-items.php · helpers: inc/work-gallery.php ·
 * copy: Theme Settings → Work gallery.
 *
 * Without JavaScript every card is a plain link to the large photo / the video file.
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

$hf_items = hf_work_ordered();
if (!$hf_items) return;

$hf_cats    = hf_work_cats();
$hf_filters = hf_work_filters($hf_items);
$hf_total   = count($hf_items);
?>
<section class="s s--ink pfolio" id="work" aria-labelledby="work-h" data-track="work">
  <div class="s__head pfolio__head">
    <div class="pfolio__intro">
      <span class="eyebrow"><?php echo esc_html(hf_work_copy('eyebrow')); ?></span>
      <h2 id="work-h"><?php echo esc_html(hf_work_copy('h2')); ?></h2>
      <p><?php echo esc_html(hf_work_copy('intro')); ?></p>
    </div>
    <div class="pfolio__nav" aria-hidden="true">
      <button type="button" class="pfolio__arrow" data-pf-dir="-1" tabindex="-1" disabled><svg width="20" height="20" viewBox="0 0 24 24" class="ic-stroke"><path d="M15 5l-7 7 7 7"/></svg><span class="pfolio__sr"><?php esc_html_e('Previous photos', 'hamersfix'); ?></span></button>
      <button type="button" class="pfolio__arrow" data-pf-dir="1" tabindex="-1"><svg width="20" height="20" viewBox="0 0 24 24" class="ic-stroke"><path d="M9 5l7 7-7 7"/></svg><span class="pfolio__sr"><?php esc_html_e('More photos', 'hamersfix'); ?></span></button>
    </div>
  </div>

  <?php if (count($hf_filters) > 2) : ?>
    <div class="pfolio__filters" role="group" aria-label="<?php esc_attr_e('Filter the gallery by appliance', 'hamersfix'); ?>">
      <?php foreach ($hf_filters as $i => $f) : ?>
        <button type="button" class="pfolio__chip<?php echo $i === 0 ? ' is-on' : ''; ?>" data-pf-filter="<?php echo esc_attr($f[0]); ?>" aria-pressed="<?php echo $i === 0 ? 'true' : 'false'; ?>"><?php echo esc_html($f[1]); ?> <span class="pfolio__n"><?php echo (int) $f[2]; ?></span></button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <ul class="pfolio__track" role="list" tabindex="0" aria-label="<?php esc_attr_e('Photos and videos of our repair work', 'hamersfix'); ?>">
    <?php foreach ($hf_items as $it) :
      $is_video = $it['type'] === 'video';
      $cats     = array_values(array_intersect((array) $it['cats'], array_keys($hf_cats)));
      $tag      = $cats ? $hf_cats[$cats[0]] : '';
      $href     = hf_work_url($it['slug'] . ($is_video ? '.mp4' : '.webp'));
      $shape    = $it['th'] >= $it['tw'] ? 'p' : 'l';
      ?>
      <li class="pfolio__cell pfolio__cell--<?php echo esc_attr($shape); ?>" data-pf-cats="<?php echo esc_attr(implode(' ', $cats) . ($is_video ? ' video' : '')); ?>">
        <a class="pfolio__item" href="<?php echo esc_url($href); ?>"
           data-pf-type="<?php echo $is_video ? 'video' : 'photo'; ?>"
           data-pf-w="<?php echo (int) $it['w']; ?>" data-pf-h="<?php echo (int) $it['h']; ?>"
           data-pf-title="<?php echo esc_attr($it['title']); ?>" data-pf-tag="<?php echo esc_attr($tag); ?>"
           <?php if ($is_video) : ?>data-pf-poster="<?php echo esc_url(hf_work_url($it['slug'] . '-poster.webp')); ?>"<?php endif; ?>>
          <img src="<?php echo esc_url(hf_work_url($it['slug'] . '-t.webp')); ?>" width="<?php echo (int) $it['tw']; ?>" height="<?php echo (int) $it['th']; ?>" alt="<?php echo esc_attr($it['alt']); ?>" loading="lazy" decoding="async">
          <?php if ($is_video) : ?>
            <span class="pfolio__play" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg></span>
            <span class="pfolio__dur"><span class="pfolio__sr"><?php esc_html_e('Video,', 'hamersfix'); ?> </span><?php echo esc_html(hf_work_duration(isset($it['dur']) ? $it['dur'] : 0)); ?></span>
          <?php endif; ?>
          <span class="pfolio__cap">
            <?php if ($tag !== '') : ?><span class="pfolio__tag"><?php echo esc_html($tag); ?></span><?php endif; ?>
            <span class="pfolio__ttl"><?php echo esc_html($it['title']); ?></span>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
  <p class="pfolio__sr" data-pf-status="<?php /* translators: %d: number of gallery items shown */ esc_attr_e('%d items shown', 'hamersfix'); ?>" aria-live="polite"></p>

  <dialog class="pfbox" aria-label="<?php esc_attr_e('Work gallery viewer', 'hamersfix'); ?>">
    <div class="pfbox__bar">
      <span class="pfbox__count" data-pf-count>1 / <?php echo (int) $hf_total; ?></span>
      <button type="button" class="pfbox__btn pfbox__close" data-pf-close><svg width="22" height="22" viewBox="0 0 24 24" class="ic-stroke"><path d="M6 6l12 12M18 6L6 18"/></svg><span class="pfolio__sr"><?php esc_html_e('Close', 'hamersfix'); ?></span></button>
    </div>
    <div class="pfbox__stage" data-pf-stage>
      <button type="button" class="pfbox__btn pfbox__prev" data-pf-step="-1"><svg width="24" height="24" viewBox="0 0 24 24" class="ic-stroke"><path d="M15 5l-7 7 7 7"/></svg><span class="pfolio__sr"><?php esc_html_e('Previous', 'hamersfix'); ?></span></button>
      <figure class="pfbox__fig">
        <img class="pfbox__media" data-pf-img alt="" hidden>
        <video class="pfbox__media" data-pf-video controls playsinline muted preload="metadata" hidden></video>
        <span class="pfbox__spin" data-pf-spin aria-hidden="true"></span>
      </figure>
      <button type="button" class="pfbox__btn pfbox__next" data-pf-step="1"><svg width="24" height="24" viewBox="0 0 24 24" class="ic-stroke"><path d="M9 5l7 7-7 7"/></svg><span class="pfolio__sr"><?php esc_html_e('Next', 'hamersfix'); ?></span></button>
    </div>
    <p class="pfbox__cap" aria-live="polite"><span class="pfbox__tag" data-pf-tag hidden></span><span data-pf-title></span></p>
  </dialog>
</section>
