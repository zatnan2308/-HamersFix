<?php
/**
 * HamersFix — Leads admin: "Leads — last 7 days" Dashboard widget.
 *
 * Shown to users with `edit_others_posts`. Styles are a few inline rules on
 * the Dashboard only (the full admin-leads.css loads on the Leads screen).
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

add_action('wp_dashboard_setup', 'hf_la_dashboard_setup');
function hf_la_dashboard_setup() {
  if (!current_user_can(hf_la_cap())) return;
  wp_add_dashboard_widget('hf_leads_dashboard', __('Leads — last 7 days', 'hamersfix'), 'hf_la_dashboard_widget');
}

add_action('admin_enqueue_scripts', 'hf_la_dashboard_styles');
function hf_la_dashboard_styles($hook) {
  if ($hook !== 'index.php' || !current_user_can(hf_la_cap())) return;
  wp_register_style('hf-leads-dashboard', false, [], null);
  wp_enqueue_style('hf-leads-dashboard');
  wp_add_inline_style('hf-leads-dashboard', '
#hf_leads_dashboard .hf-dash__kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:0 0 12px;padding:0;list-style:none}
#hf_leads_dashboard .hf-dash__kpis li{margin:0;padding:12px 14px;border:1px solid #E3E8EF;border-radius:12px;background:#fff}
#hf_leads_dashboard .hf-dash__kpis strong{display:block;font-size:26px;line-height:1.1;font-weight:700;letter-spacing:-.01em;color:#062B57;font-variant-numeric:tabular-nums}
#hf_leads_dashboard .hf-dash__kpis li:first-child{background:#062B57;border-color:#062B57}
#hf_leads_dashboard .hf-dash__kpis li:first-child strong,#hf_leads_dashboard .hf-dash__kpis li:first-child span{color:#fff}
#hf_leads_dashboard .hf-dash__kpis span{font-size:12px;color:#5B6675}
#hf_leads_dashboard .hf-dash__top{margin:0 0 10px;color:#2B3742}
#hf_leads_dashboard .hf-dash__recent{margin:0 0 12px;padding:0;list-style:none;border-top:1px solid #EEF1F4}
#hf_leads_dashboard .hf-dash__recent li{display:flex;justify-content:space-between;gap:8px;margin:0;padding:6px 0;border-bottom:1px solid #EEF1F4}
#hf_leads_dashboard .hf-dash__recent .hf-dash__meta{color:#6B7682;white-space:nowrap}
#hf_leads_dashboard .hf-dash__new{display:inline-block;margin-left:6px;padding:0 7px;border-radius:999px;background:#FDEBDD;color:#B4490F;font-size:11px;font-weight:600}
#hf_leads_dashboard .hf-dash__links{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0}
');
}

function hf_la_dashboard_widget() {
  global $wpdb;
  hf_la_ready();

  $range = hf_la_build_range('7d');
  $s     = hf_la_kpi_sums($range);
  $calls = hf_la_count('events', $range);
  $svc   = hf_la_group('leads', ['service'], $range, ['limit' => 1, 'won' => false]);
  $chan  = hf_la_group('leads', ['channel'], $range, ['limit' => 1, 'won' => false]);

  list($w, $p) = hf_la_stats_where($range);
  $recent = $wpdb->get_results($wpdb->prepare(
    'SELECT id, created_at, name, service, status FROM ' . hf_leads_table() . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY created_at DESC, id DESC LIMIT %d',
    array_merge($p, [4])
  ), ARRAY_A);

  echo '<div class="hf-dash">';
  printf(
    '<ul class="hf-dash__kpis"><li><strong>%1$s</strong><span>%2$s</span></li><li><strong>%3$s</strong><span>%4$s</span></li><li><strong>%5$s</strong><span>%6$s</span></li></ul>',
    esc_html(hf_la_num($s['total'])),
    esc_html(_n('lead', 'leads', $s['total'], 'hamersfix')),
    esc_html(hf_la_num($s['new'])),
    esc_html__('still new', 'hamersfix'),
    esc_html(hf_la_num($calls)),
    esc_html(_n('phone click', 'phone clicks', $calls, 'hamersfix'))
  );

  if ($s['total'] > 0) {
    $parts = [];
    if ($svc) {
      $parts[] = esc_html__('Top appliance:', 'hamersfix') . ' <strong>' . esc_html(hf_lead_label('services', (string) $svc[0]['service'])) . '</strong> (' . esc_html(hf_la_num($svc[0]['n'])) . ')';
    }
    if ($chan) {
      $parts[] = esc_html__('Top channel:', 'hamersfix') . ' <strong>' . esc_html(hf_lead_label('channels', (string) $chan[0]['channel'])) . '</strong> (' . esc_html(hf_la_num($chan[0]['n'])) . ')';
    }
    if ($parts) echo '<p class="hf-dash__top">' . implode(' · ', $parts) . '</p>';

    if ($recent) {
      echo '<ul class="hf-dash__recent">';
      foreach ($recent as $r) {
        printf(
          '<li><span><a href="%1$s">%2$s</a> — %3$s%4$s</span><span class="hf-dash__meta">%5$s</span></li>',
          esc_url(hf_la_lead_url($r['id'])),
          esc_html((string) $r['name'] !== '' ? hf_la_excerpt($r['name'], 30) : __('(no name)', 'hamersfix')),
          esc_html(hf_lead_label('services', (string) $r['service'])),
          $r['status'] === 'new' ? '<span class="hf-dash__new">' . esc_html__('New', 'hamersfix') . '</span>' : '',
          esc_html(hf_leads_local_time($r['created_at'], 'M j, g:i A'))
        );
      }
      echo '</ul>';
    }
  } else {
    echo '<p class="hf-dash__top">' . esc_html__('No leads in the last 7 days.', 'hamersfix') . '</p>';
  }

  printf(
    '<p class="hf-dash__links"><a class="button button-primary" href="%1$s">%2$s</a>%3$s<a href="%4$s">%5$s</a></p>',
    esc_url(hf_la_url(['range' => '7d'])),
    esc_html__('Open Leads', 'hamersfix'),
    $s['new'] > 0 ? sprintf(' <a class="button" href="%1$s">%2$s</a> ', esc_url(hf_la_url(['range' => '7d', 'lead_status' => 'new'])), esc_html(sprintf(__('View %s new', 'hamersfix'), hf_la_num($s['new'])))) : ' ',
    esc_url(hf_la_url(['tab' => 'overview', 'range' => '7d'])),
    esc_html__('Overview →', 'hamersfix')
  );
  echo '</div>';
}
