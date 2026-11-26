<?php
/**
 * Footer: footer columns, mobile bottom bar, scroll-to-top.
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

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
