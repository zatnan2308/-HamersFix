<?php
/**
 * HamersFix — default content.
 *
 * Exact copy/structure transcribed from mocks/Home-desktop.html so the theme
 * renders identically to the design BEFORE any ACF data is entered. Every
 * helper in helpers.php falls back to these values. Editing a field in the
 * admin overrides the matching default.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

/**
 * @return array Cached default content tree.
 */
function hf_defaults() {
  static $d = null;
  if ($d !== null) return $d;

  $icons = [
    'fridge'     => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><rect x="7" y="3" width="18" height="26" rx="2"/><line x1="7" y1="13" x2="25" y2="13"/><line x1="11" y1="7" x2="11" y2="10"/><line x1="11" y1="17" x2="11" y2="22"/></svg>',
    'washer'     => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><rect x="6" y="4" width="20" height="24" rx="2"/><circle cx="16" cy="18" r="6"/><circle cx="22" cy="9" r="1.5"/></svg>',
    'dryer'      => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><rect x="6" y="4" width="20" height="24" rx="2"/><circle cx="16" cy="17" r="7"/><circle cx="16" cy="17" r="3"/></svg>',
    'dishwasher' => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><rect x="6" y="5" width="20" height="22" rx="2"/><path d="M10 11h12M10 17h12"/></svg>',
    'oven'       => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><rect x="5" y="5" width="22" height="22" rx="2"/><rect x="9" y="10" width="14" height="13" rx="1"/><circle cx="11" cy="8" r=".8"/><circle cx="16" cy="8" r=".8"/><circle cx="21" cy="8" r=".8"/></svg>',
    'cooktop'    => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><circle cx="10" cy="11" r="3.5"/><circle cx="22" cy="11" r="3.5"/><circle cx="10" cy="22" r="3.5"/><circle cx="22" cy="22" r="3.5"/></svg>',
    'clean'      => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><path d="M12 4l1.6 4.4L18 10l-4.4 1.6L12 16l-1.6-4.4L6 10l4.4-1.6z"/><path d="M22 18l.9 2.4L25 21l-2.1.6L22 24l-.9-2.4L19 21l2.1-.6z"/></svg>',
    'vent'       => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><rect x="5" y="6" width="22" height="20" rx="2"/><path d="M5 11h22M5 16h22M5 21h22"/></svg>',
    'about'      => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><path d="M16 4l11 5v6c0 7-5 11-11 13C10 26 5 22 5 15V9z"/><path d="M12 16l3 3 6-6"/></svg>',
    'brands'     => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><path d="M5 5h11l11 11-11 11L5 16z"/><circle cx="11" cy="11" r="1.6"/></svg>',
    'areas'      => '<svg viewBox="0 0 32 32" class="ic-stroke" aria-hidden="true"><path d="M16 28s9-7.5 9-15a9 9 0 0 0-18 0c0 7.5 9 15 9 15z"/><circle cx="16" cy="13" r="3.2"/></svg>',
  ];

  $d = [
    'identity' => [
      'site_title'     => 'HamersFix',
      'site_tagline'   => 'Appliance Repair',
      'logo_mark_text' => 'HF',
      // Empty on purpose: the client does not publish license / insurance details
      // (2026-11-30). The top bar and the footer print this line only when it is filled.
      'license_text'   => '',
      'serving_area'   => 'Serving Northeast Georgia',
    ],
    'contact' => [
      'phone_display'          => '(678) 979-9707',
      'phone_link'             => '+16789799707',
      'email'                  => 'service@hamersfix.com',
      'address_street'         => '',
      'address_city_state_zip' => 'Bethlehem, GA 30620',
      'booking_url'            => '#',
      'google_reviews_url'     => '',
    ],
    // The client's profiles (2026-11-30) — Theme Settings → Social / SEO. Footer, Contact page, schema sameAs.
    'social' => [
      ['network' => 'facebook',  'url' => 'https://www.facebook.com/people/HamersFix-appliance-repair/61592009750628/'],
      ['network' => 'instagram', 'url' => 'https://www.instagram.com/hamersfix.appliance.repair/'],
    ],
    'hours_short' => 'Open today · 7 AM – 9 PM',
    // Offers / pricing — editable in Theme Settings → Offers.
    'offers' => [
      'discount_text'      => '10% off repairs for veterans & seniors',
      'discount_text_long' => 'Veterans & seniors get 10% off the repair total — just ask when you book.',
      'diag_price'         => '$89',
      'diag_combo_price'   => '$139',
      'diag_commercial_price' => '$150',
      'diag_note'          => 'Diagnostic %s — waived when you repair.',
      'warranty_text'      => '3-month parts & labor warranty',
    ],
    // "Request service" form + pre-footer block — Theme Settings → Google rating & Request form.
    'request' => [
      'eyebrow'    => 'Get in touch · Request service today',
      'h2'         => 'Tell us what’s going on',
      'intro'      => 'Tell us about the appliance and pick the day and time that suit you — we’ll confirm your visit by text message. Same-day appointments may be available.',
      'form_title' => 'Request service today',
      'form_sub'   => 'Takes about a minute — we confirm the day and time by text message.',
      'band_title' => 'Same-day service available now',
      'band_text'  => 'Don’t wait days for a repair — our technicians can often fix your appliance today.',
    ],
    // "Recent repairs" gallery above the request block (template-parts/work-gallery.php).
    'work' => [
      'eyebrow' => 'Real jobs · No stock photos',
      'h2'      => 'Recent repairs from our technicians',
      'intro'   => 'Photos and videos our technicians took on real service calls — washers, dryers, dishwashers, ranges and refrigerators opened up, diagnosed and repaired.',
    ],
    'hours' => [
      ['label' => 'Monday – Friday', 'open' => '7 AM',  'close' => '9 PM', 'closed' => false],
      ['label' => 'Saturday',        'open' => '8 AM',  'close' => '8 PM', 'closed' => false],
      ['label' => 'Sunday',          'open' => '10 AM', 'close' => '8 PM', 'closed' => false],
    ],
    // The client's work area (their Housecall Pro "Work area" list, 2026-11-30):
    // 23 cities, 36 ZIP codes. The first six are the ones the footer shows.
    'service_zips' => [
      ['city' => 'Bethlehem',      'zips' => '30620'],
      ['city' => 'Winder',         'zips' => '30680'],
      ['city' => 'Lawrenceville',  'zips' => '30043, 30044, 30045, 30046'],
      ['city' => 'Athens',         'zips' => '30601, 30605, 30606'],
      ['city' => 'Monroe',         'zips' => '30655, 30656'],
      ['city' => 'Conyers',        'zips' => '30012, 30013, 30094'],
      ['city' => 'Loganville',     'zips' => '30052'],
      ['city' => 'Snellville',     'zips' => '30039, 30078'],
      ['city' => 'Dacula',         'zips' => '30019'],
      ['city' => 'Grayson',        'zips' => '30017'],
      ['city' => 'Auburn',         'zips' => '30011'],
      ['city' => 'Statham',        'zips' => '30666'],
      ['city' => 'Good Hope',      'zips' => '30641'],
      ['city' => 'Lilburn',        'zips' => '30047'],
      ['city' => 'Norcross',       'zips' => '30071, 30093'],
      ['city' => 'Bogart',         'zips' => '30622'],
      ['city' => 'Watkinsville',   'zips' => '30677'],
      ['city' => 'Bishop',         'zips' => '30621'],
      ['city' => 'Stone Mountain', 'zips' => '30083, 30087, 30088'],
      ['city' => 'Tucker',         'zips' => '30084'],
      ['city' => 'Lithonia',       'zips' => '30038, 30058'],
      ['city' => 'Covington',      'zips' => '30014'],
      ['city' => 'Oxford',         'zips' => '30054'],
    ],
    'zip_copy' => [
      'zip_label'       => 'Do we cover your ZIP?',
      'zip_placeholder' => 'e.g. 30620',
      'zip_hint'        => '', // empty => computed from city count at render time
      'zip_success'     => 'You\'re covered — earliest slot today, 4–6 PM',
      'zip_fail'        => 'We\'re not in that ZIP yet — call us and we\'ll check the nearest crew.',
      'zip_invalid'     => 'Please enter a valid 5-digit ZIP code.',
    ],
    'trust' => [
      ['icon_text' => 'A+',  'icon_style' => 'green',   'label' => 'BBB Accredited'],
      ['icon_text' => '✓',   'icon_style' => 'green',   'label' => 'Google Guaranteed'],
      ['icon_text' => '608', 'icon_style' => 'orange',  'label' => 'EPA Section 608'],
      ['icon_text' => '15',  'icon_style' => 'default', 'label' => 'Years in business'],
    ],
    'icons' => $icons,
    'services' => [
      ['slug' => 'fridge',     'icon' => 'fridge',     'title' => 'Refrigerator Repair', 'short_desc' => 'Not cooling · ice maker · leaking',            'long_desc' => 'Not cooling · ice maker · leaking water · loud noise · frost build-up · door seal · compressor.', 'price_note' => 'EPA-certified · same-day', 'job_count' => '318 jobs', 'url' => '#'],
      ['slug' => 'washer',     'icon' => 'washer',     'title' => 'Washer Repair',       'short_desc' => 'Won\'t drain · won\'t spin · leaks',           'long_desc' => 'Won\'t drain · won\'t spin · leaking · vibration · door lock · error codes · belt & pump.',         'price_note' => 'Top & front-load',                   'job_count' => '241 jobs', 'url' => '#'],
      ['slug' => 'dryer',      'icon' => 'dryer',      'title' => 'Dryer Repair',        'short_desc' => 'Not heating · vent clog · belt',              'long_desc' => 'Not heating · won\'t tumble · long dry time · noisy · vent clog · thermal fuse · belt replacement.', 'price_note' => 'Gas & electric',                     'job_count' => '196 jobs', 'url' => '#'],
      ['slug' => 'dishwasher', 'icon' => 'dishwasher', 'title' => 'Dishwasher Repair',   'short_desc' => 'Not draining · poor cleaning',                'long_desc' => 'Won\'t drain · not cleaning · leaking · door latch · soap dispenser · sprayer arm.',                'price_note' => 'Built-in & portable',                'job_count' => '174 jobs', 'url' => '#'],
      ['slug' => 'oven',       'icon' => 'oven',       'title' => 'Oven Repair',         'short_desc' => 'Not heating · igniter · display',             'long_desc' => 'Not heating · uneven cook · igniter · door · temperature drift · self-clean failure · display.',    'price_note' => 'Gas, electric, dual-fuel',           'job_count' => '142 jobs', 'url' => '#'],
      ['slug' => 'cooktop',    'icon' => 'cooktop',    'title' => 'Cooktop Repair',      'short_desc' => 'Burner · induction · cracked glass',          'long_desc' => 'Burner not igniting · induction error · cracked glass · faulty knob · gas leak diagnostics.',       'price_note' => 'Gas · induction · electric',         'job_count' => '98 jobs',  'url' => '#'],
    ],
    'home' => [
      'hero_eyebrow'       => 'Same-day service available today',
      'hero_h1'            => 'Appliance repair, <em>done right</em> — same day.',
      'hero_lede'          => 'EPA-certified technicians. Flat-rate pricing — no surprises. Every repair is backed by a 3-month parts & labor warranty.',
      'hero_book_label'    => 'Book online →',
      'hero_image'         => 'https://images.unsplash.com/photo-1556909114-f6e7ad7d3136?w=1100&auto=format&fit=crop&q=80',
      'hero_image_alt'     => 'Bright modern kitchen with refrigerator, range, and dishwasher',
      'hero_tech_initials' => 'MJ',
      'hero_tech_name'     => 'Marcus J. · Senior Tech',
      'hero_tech_meta'     => 'EPA 608 · 12 years · Sub-Zero certified',
      'hero_slot_label'    => 'Next available slot',
      'hero_slot_value'    => 'Today · 4 – 6 PM',
      'hero_slot_note'     => '3 technicians in your area',

      'services_eyebrow'   => 'What we fix',
      'services_h2'        => 'Six appliances, one expert team',
      'services_intro'     => 'Kitchen and laundry, residential and high-end. We handle 30+ models per week across Northeast Georgia — and our techs carry the parts for the most common failures.',

      'steps_eyebrow'      => 'How it works',
      'steps_h2'           => 'Three steps. No surprises.',
      'steps_intro'        => 'From the first call to the warranty paperwork — here\'s exactly what happens when you book us.',

      'brands_eyebrow'     => 'Brands we service',
      'brands_h2'          => 'Factory-authorized on premium, fluent on the mainstream',
      'brands_intro'       => 'From Sub-Zero refrigerators to Whirlpool washers — our technicians carry the right certifications and the right parts.',

      'reviews_eyebrow'    => 'Reviews',
      // {rating} / {count} = Theme Settings → Google rating (inc/reviews.php) — never typed here.
      'reviews_h2'         => '{rating} stars from {count} neighbors on Google',
      'reviews_intro'      => 'Every review is public on our Google profile — no curated highlight reel.',

      'faq_eyebrow'        => 'FAQ',
      'faq_h2'             => 'Common questions',
      'faq_intro'          => 'Don\'t see your question? Call us — we answer the phone during business hours, not a call center.',

      'cta_eyebrow'        => 'Ready when you are',
      'cta_h2'             => 'One call, technician at your door today.',
      'cta_intro'          => 'Open 7 days · 7 AM – 9 PM. Phone-routed to a real dispatcher, not a call center.',
    ],
    'steps' => [
      ['num' => '1', 'title' => 'Call or book online',  'desc' => 'Tell us the appliance and the symptom. We confirm your ZIP, your slot, and the technician assigned — by name.',                 'time' => '≈ 4 min'],
      ['num' => '2', 'title' => 'On-site diagnosis',    'desc' => 'Your technician arrives in the booked window, diagnoses the issue, and gives you a flat-rate written quote on the spot.',         'time' => '≈ 20 min'],
      ['num' => '3', 'title' => 'Repair & warranty',    'desc' => 'If you approve, we repair — often during the same visit, using OEM parts. You get a 3-month parts & labor warranty in writing.',   'time' => 'avg. 45 min'],
    ],
    'brands' => ['Sub-Zero', 'Wolf', 'Viking', 'Thermador', 'Miele', 'Dacor', 'KitchenAid', 'Whirlpool', 'GE', 'Samsung', 'LG', 'Bosch', 'Maytag', 'Frigidaire', 'Electrolux', 'Kenmore', 'JennAir', 'F&P'],
    // No default rating, review counts or testimonials: the numbers live in Theme
    // Settings → Google rating, review cards are added per page (inc/reviews.php).
    'commercial' => [
      'eyebrow' => 'Commercial appliance repair',
      'h2'      => 'Restaurants, laundromats, prep kitchens — running again, fast.',
      'intro'   => 'After-hours service, maintenance contracts, NSF/health-code compliance, and insurance billing. We work with multi-unit operators and property managers.',
      'features' => ['After-hours emergency dispatch', 'NSF-compliant repairs', 'Maintenance contracts', 'Multi-unit pricing', 'Insurance & warranty billing', 'Net-30 terms available'],
      'cta_label' => 'Request a B2B quote — callback in 30 min',
      'cta_url'   => '',
      'panel_label' => 'Active client snapshot',
      'stats' => [
        ['label' => 'Restaurants & cafés',         'value' => '34'],
        ['label' => 'Laundromats',                 'value' => '12'],
        ['label' => 'Multi-family property mgmt',  'value' => '8 portfolios'],
        ['label' => 'Avg. response time',          'value' => '2.4 hours'],
        ['label' => 'Repeat-business rate',        'value' => '92%'],
      ],
    ],
    'faq' => [
      ['q' => 'Do you offer same-day service?',                       'a' => 'Yes — we offer same-day service across most of our coverage area when you call before 12 PM. After 12 PM we typically book the next morning. Emergency commercial service is available after hours.'],
      // {diag} / {diag_combo} / {diag_commercial} = Theme Settings → Offers (hf_offer_text) — never typed here.
      ['q' => 'How much does a service call cost?',                   'a' => 'The diagnostic visit is {diag} for a standard appliance, {diag_combo} for stackable and combo units, and {diag_commercial} for commercial equipment. You get a flat-rate quote in writing before any work begins, so you approve the price before we start — no surprises.'],
      ['q' => 'What warranty do you provide?',                        'a' => 'All repairs are backed by a 3-month parts & labor warranty. If the same issue returns within 3 months, we return at no charge.'],
      ['q' => 'Which brands are you factory-authorized for?',         'a' => 'We are factory-authorized for Sub-Zero, Wolf, Viking, Thermador, and Dacor. We service all other major brands with manufacturer-spec parts and procedures.'],
      ['q' => 'Do you offer financing?',                             'a' => 'Yes — we offer financing through Synchrony and Wisetack with same-as-cash terms on qualifying repairs over $400.'],
    ],
    'footer' => [
      'services' => [
        ['label' => 'Refrigerator repair', 'url' => '#'],
        ['label' => 'Washer repair',       'url' => '#'],
        ['label' => 'Dryer repair',        'url' => '#'],
        ['label' => 'Dishwasher repair',   'url' => '#'],
        ['label' => 'Oven repair',         'url' => '#'],
        ['label' => 'Cooktop repair',      'url' => '#'],
        ['label' => 'Commercial appliance','url' => '#'],
      ],
      'company' => [
        ['label' => 'About us',        'url' => '#'],
        ['label' => 'Reviews',         'url' => '#'],
        ['label' => 'Brands serviced', 'url' => '#'],
        ['label' => 'Contact',         'url' => '#'],
        ['label' => 'Careers',         'url' => '#'],
        ['label' => 'Blog',            'url' => '#'],
      ],
      'legal' => [
        ['label' => 'Privacy Policy',    'url' => '#'],
        ['label' => 'Terms of Service',  'url' => '#'],
        ['label' => 'Accessibility',     'url' => '#'],
        ['label' => 'Do Not Sell or Share My Personal Information', 'url' => '#'],
        ['label' => 'Sitemap',           'url' => '#'],
      ],
      'credit_text' => 'Alexey Kachan Agency',
      'credit_url'  => 'https://alexeykachan.com/',
      'copyright'   => '© {year} HamersFix Appliance Repair, LLC. All rights reserved.',
    ],
  ];

  return $d;
}
