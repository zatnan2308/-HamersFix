<?php
/**
 * HamersFix — Leads admin: the Leads tab list table.
 *
 * Loaded on demand by hf_la_list_table() after WP_List_Table is available.
 * Query building lives in leads-admin.php (hf_la_leads_where) so the CSV
 * export uses exactly the same filtered set. Bulk actions are processed on
 * load-{hook} by hf_la_process_bulk() (nonce "bulk-leads").
 *
 * Columns: Lead (who + what they wrote) · Contact (phone + area) ·
 * Request (appliance + which form, on which page) · Source (channel +
 * campaign / keyword) · Received · Status. Row actions offer the usual next
 * status in one click (New → Contacted → Booked → Completed).
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;
if (!class_exists('WP_List_Table')) return;

class HF_Leads_List_Table extends WP_List_Table {

  /** @var array sanitized list state (hf_la_list_state) */
  public $hf_state = [];

  /** @var array date range (hf_la_build_range) */
  public $hf_range = [];

  /** @var array status => count for the views */
  public $hf_counts = [];

  public function __construct(array $state, array $range) {
    $this->hf_state = $state;
    $this->hf_range = $range;
    parent::__construct([
      'singular' => 'lead',
      'plural'   => 'leads', // → bulk nonce "bulk-leads"
      'ajax'     => false,
    ]);
  }

  public function get_columns() {
    return [
      'cb'       => '<input type="checkbox" />',
      'name'     => __('Lead', 'hamersfix'),
      'contact'  => __('Contact', 'hamersfix'),
      'request'  => __('Request', 'hamersfix'),
      'source'   => __('Source', 'hamersfix'),
      'date'     => __('Received', 'hamersfix'),
      'status'   => __('Status', 'hamersfix'),
    ];
  }

  protected function get_sortable_columns() {
    // [orderby, desc first, abbr, label, initial order] — extra keys are ignored before WP 6.3.
    return ['date' => ['date', true, '', '', 'desc']];
  }

  protected function get_default_primary_column_name() {
    return 'name';
  }

  protected function get_bulk_actions() {
    return hf_la_bulk_actions();
  }

  public function prepare_items() {
    global $wpdb;
    $t   = hf_leads_table();
    $per = 25;

    list($where, $params) = hf_la_leads_where($this->hf_state, $this->hf_range);

    $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE {$where}", $params));

    $orderby = ['date' => 'created_at']; // whitelist
    $col     = $orderby['date'];
    $order   = $this->hf_state['order'] === 'asc' ? 'ASC' : 'DESC';
    $paged   = max(1, (int) $this->get_pagenum());

    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT * FROM {$t} WHERE {$where} ORDER BY {$col} {$order}, id {$order} LIMIT %d OFFSET %d",
      array_merge($params, [$per, ($paged - 1) * $per])
    ), ARRAY_A);
    $this->items = is_array($rows) ? $rows : [];

    $this->set_pagination_args([
      'total_items' => $total,
      'per_page'    => $per,
      'total_pages' => (int) ceil($total / $per),
    ]);
    $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns(), 'name'];
    $this->hf_counts       = hf_la_status_counts($this->hf_state, $this->hf_range);
  }

  /** All | New (n) | Contacted (n) | … | Spam (n) — counts follow the range + filters. */
  protected function get_views() {
    $base = $this->hf_state;
    $base['lead_status'] = '';
    $base = array_merge(hf_la_range_args($this->hf_range), $base);
    $cur  = $this->hf_state['lead_status'];

    $all = 0;
    foreach ($this->hf_counts as $s => $n) {
      if ($s !== 'spam') $all += $n;
    }

    $views = [
      'all' => $this->view_link(hf_la_url($base), __('All', 'hamersfix'), $all, $cur === '', __('All leads except spam', 'hamersfix')),
    ];
    foreach (hf_lead_statuses() as $slug => $label) {
      $n = isset($this->hf_counts[$slug]) ? $this->hf_counts[$slug] : 0;
      $views['st-' . $slug] = $this->view_link(hf_la_url(array_merge($base, ['lead_status' => $slug])), $label, $n, $cur === $slug);
    }
    return $views;
  }

  private function view_link($url, $label, $n, $current, $title = '') {
    return sprintf(
      '<a href="%1$s"%2$s%3$s>%4$s <span class="count">%5$s</span></a>',
      esc_url($url),
      $current ? ' class="current" aria-current="page"' : '',
      $title !== '' ? ' title="' . esc_attr($title) . '"' : '',
      esc_html($label),
      esc_html(number_format_i18n($n))
    );
  }

  protected function extra_tablenav($which) {
    if ($which !== 'top') return;
    $s = $this->hf_state;

    echo '<div class="alignleft actions hf-filters">';

    hf_la_select('service', ['' => __('All appliances', 'hamersfix')] + hf_lead_services(), $s['service'], __('Filter by appliance', 'hamersfix'));
    hf_la_select('channel', ['' => __('All sources', 'hamersfix')] + hf_lead_channels(), $s['channel'], __('Filter by source', 'hamersfix'));

    $cities = ['' => __('All areas', 'hamersfix')];
    foreach (hf_la_city_options() as $city) $cities[(string) $city] = (string) $city;
    $cities['_out']     = __('— Outside service area', 'hamersfix');
    $cities['_unknown'] = __('— Unknown area', 'hamersfix');
    if ($s['city'] !== '' && !isset($cities[$s['city']])) $cities[$s['city']] = $s['city'];
    hf_la_select('city', $cities, $s['city'], __('Filter by area', 'hamersfix'));

    hf_la_select('device', [
      ''        => __('All devices', 'hamersfix'),
      'mobile'  => __('Mobile', 'hamersfix'),
      'desktop' => __('Desktop', 'hamersfix'),
      'tablet'  => __('Tablet', 'hamersfix'),
    ], $s['device'], __('Filter by device', 'hamersfix'));

    submit_button(__('Filter', 'hamersfix'), '', 'filter_action', false, ['id' => 'hf-filter-submit']);

    if ($s['service'] !== '' || $s['channel'] !== '' || $s['city'] !== '' || $s['device'] !== '' || $s['s'] !== '') {
      printf(
        ' <a class="hf-reset" href="%1$s">%2$s</a>',
        esc_url(hf_la_url(array_merge(hf_la_range_args($this->hf_range), ['lead_status' => $s['lead_status']]))),
        esc_html__('Clear filters', 'hamersfix')
      );
    }
    echo '</div>';
  }

  public function no_items() {
    $s        = $this->hf_state;
    $filtered = $s['service'] !== '' || $s['channel'] !== '' || $s['city'] !== '' || $s['device'] !== '' || $s['s'] !== '' || $s['lead_status'] !== '';
    printf(
      '<div class="hf-noitems"><span class="dashicons dashicons-%1$s" aria-hidden="true"></span><p>%2$s</p></div>',
      $filtered ? 'search' : 'email-alt',
      esc_html($filtered
        ? __('No leads match these filters in this period.', 'hamersfix')
        : __('No leads in this period. Try a longer date range.', 'hamersfix'))
    );
  }

  public function single_row($item) {
    printf('<tr class="hf-row hf-row--%s">', esc_attr(sanitize_html_class((string) $item['status'])));
    $this->single_row_columns($item);
    echo '</tr>';
  }

  /* ---- columns ------------------------------------------------ */

  public function column_cb($item) {
    $id = (int) $item['id'];
    return sprintf(
      '<label class="screen-reader-text" for="cb-select-%1$d">%2$s</label><input type="checkbox" name="ids[]" id="cb-select-%1$d" value="%1$d">',
      $id,
      esc_html(sprintf(__('Select lead #%d', 'hamersfix'), $id))
    );
  }

  /** Who + what they wrote. */
  public function column_name($item) {
    $name = (string) $item['name'] !== '' ? $item['name'] : __('(no name)', 'hamersfix');
    $out  = hf_la_avatar($item['name']);
    $out .= '<div class="hf-lead">';
    $out .= sprintf('<strong><a class="row-title" href="%1$s">%2$s</a></strong>', esc_url(hf_la_lead_url($item['id'])), esc_html($name));
    if (trim((string) $item['notes']) !== '') {
      $out .= sprintf(
        ' <span class="dashicons dashicons-format-aside hf-has-notes" title="%1$s" aria-hidden="true"></span><span class="screen-reader-text">%1$s</span>',
        esc_attr__('Has internal notes', 'hamersfix')
      );
    }
    if ((string) $item['message'] !== '') {
      $out .= '<span class="hf-sub hf-msg">' . esc_html(hf_la_excerpt($item['message'], 110)) . '</span>';
    }
    return $out . '</div>';
  }

  protected function handle_row_actions($item, $column_name, $primary) {
    if ($column_name !== $primary) return '';
    $id = (int) $item['id'];
    $st = (string) $item['status'];
    $a  = [];
    $a['view'] = sprintf('<a href="%1$s">%2$s</a>', esc_url(hf_la_lead_url($id)), esc_html__('Open', 'hamersfix'));

    $next = hf_la_next_status($st);
    if ($next !== '') {
      $a['next'] = sprintf(
        '<a href="%1$s">%2$s</a>',
        esc_url(hf_la_status_url($id, $next)),
        esc_html(sprintf(__('Mark %s', 'hamersfix'), strtolower(hf_lead_label('statuses', $next))))
      );
    }
    if ($st !== 'spam') {
      $a['spam'] = sprintf('<a href="%1$s">%2$s</a>', esc_url(hf_la_status_url($id, 'spam')), esc_html__('Spam', 'hamersfix'));
    } else {
      $a['unspam'] = sprintf('<a href="%1$s">%2$s</a>', esc_url(hf_la_status_url($id, 'new')), esc_html__('Not spam', 'hamersfix'));
    }
    $a['delete'] = sprintf(
      '<a href="%1$s" class="submitdelete" onclick="%2$s">%3$s</a>',
      esc_url(hf_la_post_url('hf_lead_delete', ['lead' => $id], 'hf_lead_delete_' . $id)),
      esc_attr('return confirm(' . wp_json_encode(__('Delete this lead permanently? This cannot be undone.', 'hamersfix')) . ');'),
      esc_html__('Delete', 'hamersfix')
    );
    return $this->row_actions($a);
  }

  /** Phone (tap to call) + area. */
  public function column_contact($item) {
    $out = (string) $item['phone'] === ''
      ? '<span class="hf-muted">—</span>'
      : sprintf('<a class="hf-tel" href="%1$s">%2$s</a>', esc_url(hf_la_tel_href($item['phone'])), esc_html($item['phone']));
    return $out . '<span class="hf-sub">' . hf_la_area_html($item) . '</span>';
  }

  /** Appliance + which form on which page. */
  public function column_request($item) {
    $out  = '<span class="hf-svc">' . esc_html(hf_lead_label('services', (string) $item['service'])) . '</span>';
    $form = hf_lead_label('form_locations', (string) $item['form_location']);
    $page = '';
    if ((string) $item['page_url'] !== '') {
      $page = hf_la_ext_link($item['page_url'], hf_la_short_url($item['page_url'], 34));
    }
    $out .= '<span class="hf-sub">' . esc_html($form) . ($page !== '' ? ' · ' . $page : '') . '</span>';
    return $out;
  }

  public function column_source($item) {
    $out = hf_la_channel_chip($item['channel']);
    if ((string) $item['utm_campaign'] !== '') {
      $out .= '<span class="hf-sub" title="' . esc_attr__('Campaign', 'hamersfix') . '">' . esc_html(hf_la_excerpt($item['utm_campaign'], 40)) . '</span>';
    }
    if ((string) $item['utm_term'] !== '') {
      $out .= '<span class="hf-sub hf-kw" title="' . esc_attr__('Keyword', 'hamersfix') . '">“' . esc_html(hf_la_excerpt($item['utm_term'], 40)) . '”</span>';
    }
    return $out;
  }

  /** "2 hours ago" + exact local time + device. */
  public function column_date($item) {
    $ts    = strtotime($item['created_at'] . ' UTC');
    $age   = $ts ? time() - $ts : 0;
    $exact = hf_leads_local_time($item['created_at'], 'M j, Y · g:i A');
    $main  = ($ts && $age < 7 * DAY_IN_SECONDS)
      ? sprintf(__('%s ago', 'hamersfix'), human_time_diff($ts, time()))
      : hf_leads_local_time($item['created_at'], 'M j, Y');
    $d = (string) $item['device'];
    return sprintf(
      '<a class="hf-date" href="%1$s" title="%2$s"><strong>%3$s</strong><span>%4$s</span></a><span class="hf-sub hf-dev"><span class="dashicons %5$s hf-dev-ico" aria-hidden="true"></span>%6$s</span>',
      esc_url(hf_la_lead_url($item['id'])),
      esc_attr($exact),
      esc_html($main),
      esc_html(($ts && $age < 7 * DAY_IN_SECONDS) ? hf_leads_local_time($item['created_at'], 'M j · g:i A') : hf_leads_local_time($item['created_at'], 'g:i A')),
      esc_attr(hf_la_device_icon($d)),
      esc_html(implode(' · ', array_filter([hf_la_device_label($d), (string) $item['os']])))
    );
  }

  public function column_status($item) {
    return hf_la_status_pill($item['status']);
  }

  public function column_default($item, $column_name) {
    return isset($item[$column_name]) ? esc_html((string) $item[$column_name]) : '';
  }
}

/** <select> for the list filters. */
function hf_la_select($name, array $options, $current, $label) {
  $id = 'hf-filter-' . $name;
  printf('<label class="screen-reader-text" for="%1$s">%2$s</label><select name="%3$s" id="%1$s">', esc_attr($id), esc_html($label), esc_attr($name));
  foreach ($options as $v => $l) {
    printf('<option value="%1$s"%2$s>%3$s</option>', esc_attr((string) $v), selected((string) $current, (string) $v, false), esc_html($l));
  }
  echo '</select> ';
}
