<?php
/**
 * HamersFix functions — theme bootstrap.
 *
 * Loads the modular includes in /inc. Each file guards itself with an
 * ABSPATH check and (where relevant) a function_exists() ACF guard, so the
 * theme degrades gracefully when ACF Pro is not active.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

define('HF_VERSION', '1.5.0');
define('HF_DIR', get_template_directory());
define('HF_URI', get_template_directory_uri());

$hf_includes = [
  'inc/defaults.php',        // design default content (single source of truth)
  'inc/helpers.php',         // ACF-or-default accessors, ZIP/hours/services helpers
  'inc/service-defaults.php',// single-service reference content + accessors
  'inc/appliance-defaults.php',// per-appliance Problems/FAQ (washer…cooktop)
  'inc/appliance-grids.php', // per-appliance Problems/Types section headings
  'inc/page-defaults.php',   // Commercial/About/Brands/Contact default content
  'inc/maintenance-defaults.php', // Deep Cleaning + Air Vent page default content
  'inc/setup.php',           // theme supports, menus, image sizes
  'inc/enqueue.php',         // styles, scripts, fonts, HF_ZIP localization
  'inc/cpt.php',             // `service` custom post type
  'inc/seed.php',            // first-run: create the 6 service posts
  'inc/nav-mega.php',     // primary nav config + Residential mega from CPT
  'inc/zip-checker.php',  // optional AJAX endpoint (client-side is primary)
  'inc/seo.php',          // title/meta/OG/Twitter (yields to SEO plugins)
  'inc/schema.php',       // JSON-LD: LocalBusiness, FAQPage, Service, Breadcrumbs
  'inc/acf.php',          // ACF detection notice, Options page, field groups
  'inc/demo-import.php',  // admin "Demo Data" importer (fill-empty / reset)
  'inc/demo-pages.php',   // demo importer: the 7 section pages
  'inc/editor.php',       // classic editor for ACF-driven page templates
  'inc/leads/leads-core.php',    // leads: tables, settings, classification
  'inc/leads/leads-capture.php', // leads: form + phone-click endpoints, email
  'inc/leads/leads-hcp.php',     // leads: every new request also becomes a Housecall Pro lead
  'inc/leads/leads-front.php',   // leads: front-end JS/CSS, GTM/gtag, hero panel
  'inc/leads/leads-admin.php',   // leads: admin "Leads" screens + statistics
  'inc/work-gallery.php',        // "Recent repairs" photo / video gallery on every page
  'inc/reviews.php',             // review numbers: Google rating badge + reviews blocks, one source of truth
  'inc/service-area.php',        // service area: regions, coverage maps and city / ZIP counts from the one list
];

foreach ($hf_includes as $hf_file) {
  $hf_path = HF_DIR . '/' . $hf_file;
  if (file_exists($hf_path)) {
    require_once $hf_path;
  }
}
unset($hf_includes, $hf_file, $hf_path);
