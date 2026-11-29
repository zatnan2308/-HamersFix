<?php
/**
 * Footer: footer columns, mobile bottom bar, scroll-to-top.
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

// "Recent repairs" gallery of real job photos / videos: here, right above the request block,
// on every page whose template has not already placed it higher (see inc/work-gallery.php).
hf_work_gallery();

// "Request service" block (contact panel + lead form) on every page except 404 and the
// Thank-you page (the visitor has just sent the form).
if (!is_404() && !is_page_template('template-thank-you.php')) get_template_part('template-parts/request-block');

get_template_part('template-parts/footer', 'main');
get_template_part('template-parts/mobile', 'bar');
get_template_part('template-parts/scroll', 'top');

wp_footer();
?>
</body>
</html>
