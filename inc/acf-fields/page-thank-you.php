<?php
/**
 * ACF field group — "Thank You" page (template-thank-you.php).
 *
 * Every field is optional: empty fields fall back to the built-in wording
 * (and the first paragraph to Leads → Settings → Success message).
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

add_action('acf/init', function () {
  if (!function_exists('acf_add_local_field_group')) return;

  acf_add_local_field_group([
    'key'      => 'group_hf_page_thank_you',
    'title'    => 'Thank You page',
    'location' => [[['param' => 'page_template', 'operator' => '==', 'value' => 'template-thank-you.php']]],
    'style'    => 'default',
    'fields'   => [
      ['key' => 'field_hf_ty_note', 'label' => 'About this page', 'name' => '', 'type' => 'message',
        'message' => 'Visitors land here right after sending the “Request service” form — reaching this page is counted as the lead conversion (Google Ads, GA4 and Leads → Funnel). It is hidden from search engines and the sitemap. Turn the redirect on or off in Leads → Settings.'],
      ['key' => 'field_hf_ty_eyebrow', 'label' => 'Eyebrow', 'name' => 'ty_eyebrow', 'type' => 'text', 'placeholder' => 'Request received'],
      ['key' => 'field_hf_ty_h1', 'label' => 'Heading', 'name' => 'ty_h1', 'type' => 'text', 'placeholder' => 'Thank you — we’ve got your request'],
      ['key' => 'field_hf_ty_text', 'label' => 'Text', 'name' => 'ty_text', 'type' => 'textarea', 'rows' => 3,
        'instructions' => 'Empty = the success message from Leads → Settings.'],
      ['key' => 'field_hf_ty_call', 'label' => 'Call button label', 'name' => 'ty_call_label', 'type' => 'text', 'placeholder' => 'Need us sooner? Call %s',
        'instructions' => '%s is replaced with the phone number.'],
      ['key' => 'field_hf_ty_next_eyebrow', 'label' => '“Next steps” eyebrow', 'name' => 'ty_next_eyebrow', 'type' => 'text', 'placeholder' => 'What happens next'],
      ['key' => 'field_hf_ty_next_h2', 'label' => '“Next steps” heading', 'name' => 'ty_next_h2', 'type' => 'text', 'placeholder' => 'Three steps to a working appliance'],
      ['key' => 'field_hf_ty_steps', 'label' => 'Next steps', 'name' => 'ty_steps', 'type' => 'repeater', 'layout' => 'block', 'button_label' => 'Add step', 'max' => 4,
        'instructions' => 'Empty = the three built-in steps.',
        'sub_fields' => [
          ['key' => 'field_hf_ty_step_title', 'label' => 'Title', 'name' => 'title', 'type' => 'text'],
          ['key' => 'field_hf_ty_step_text', 'label' => 'Text', 'name' => 'text', 'type' => 'textarea', 'rows' => 2],
          ['key' => 'field_hf_ty_step_time', 'label' => 'Small label', 'name' => 'time', 'type' => 'text', 'placeholder' => 'Usually within 15 minutes'],
        ]],
    ],
  ]);
});
