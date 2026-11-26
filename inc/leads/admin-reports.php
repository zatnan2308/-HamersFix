<?php
/**
 * HamersFix — Leads admin: report tabs and their building blocks.
 *
 *   Overview · Sources · Locations · Devices · Services · Calls
 *   (Behavior · Funnel live in admin-behavior.php and reuse these blocks.)
 *
 * Charts are plain HTML/CSS bars (no libraries, no external requests).
 * Every number excludes spam; "booked rate" = (booked + completed) ÷ leads.
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

/* ================================================================
 * Building blocks
 * ================================================================ */

function hf_la_card_open($title, $sub = '', $mod = '') {
  printf(
    '<section class="hf-card%1$s"><header class="hf-card__head"><h2 class="hf-card__title">%2$s</h2>%3$s</header><div class="hf-card__body">',
    $mod !== '' ? ' hf-card--' . esc_attr($mod) : '',
    esc_html($title),
    $sub !== '' ? '<p class="hf-card__sub">' . esc_html($sub) . '</p>' : ''
  );
}

function hf_la_card_close() {
  echo '</div></section>';
}

function hf_la_empty($msg = '') {
  echo '<p class="hf-empty">' . esc_html($msg !== '' ? $msg : __('No leads in this period.', 'hamersfix')) . '</p>';
}

/** Whole-tab empty state with a shortcut to a longer range. */
function hf_la_empty_tab($tab, array $range, $msg = '') {
  echo '<div class="hf-card hf-card--empty"><div class="hf-card__body">';
  echo '<p class="hf-empty__title">' . esc_html($msg !== '' ? $msg : __('No leads in this period', 'hamersfix')) . '</p>';
  if ($range['key'] !== 'all') {
    printf(
      '<p>%1$s <a href="%2$s">%3$s</a></p>',
      esc_html__('New requests from the website forms appear here automatically.', 'hamersfix'),
      esc_url(hf_la_url(['tab' => $tab === 'leads' ? '' : $tab, 'range' => 'all'])),
      esc_html__('Show all time →', 'hamersfix')
    );
  } else {
    echo '<p>' . esc_html__('New requests from the website forms appear here automatically.', 'hamersfix') . '</p>';
  }
  echo '</div></div>';
}

/** Horizontal bar (value relative to $max). */
function hf_la_bar($v, $max, $mod = '') {
  $w = $max > 0 ? min(100, (float) $v / (float) $max * 100) : 0;
  return sprintf(
    '<span class="hf-bar%1$s" aria-hidden="true"><span style="width:%2$s%%"></span></span>',
    $mod !== '' ? ' hf-bar--' . esc_attr($mod) : '',
    sprintf('%.1F', $w)
  );
}

function hf_la_kpi($label, $value, $sub_html = '', $mod = '') {
  printf(
    '<div class="hf-kpi%1$s"><div class="hf-kpi__label">%2$s</div><div class="hf-kpi__value">%3$s</div>%4$s</div>',
    $mod !== '' ? ' hf-kpi--' . esc_attr($mod) : '',
    esc_html($label),
    esc_html($value),
    $sub_html !== '' ? '<div class="hf-kpi__sub">' . $sub_html . '</div>' : ''
  );
}

/** "▲ +25% vs 8 in the previous 30 days" (escaped HTML). */
function hf_la_delta($cur, $prev, array $range) {
  if ($prev === null) return '<span class="hf-muted">' . esc_html__('No comparison for All time', 'hamersfix') . '</span>';
  $cmp = sprintf(
    _n('vs %1$s in the previous %2$s day', 'vs %1$s in the previous %2$s days', $range['days'], 'hamersfix'),
    number_format_i18n($prev),
    number_format_i18n($range['days'])
  );
  if ((int) $prev === 0) {
    if ((int) $cur === 0) {
      return '<span class="hf-delta hf-delta--flat">' . esc_html__('No change', 'hamersfix') . '</span> <span class="hf-muted">' . esc_html($cmp) . '</span>';
    }
    return '<span class="hf-delta hf-delta--up">▲ ' . esc_html__('New', 'hamersfix') . '</span> <span class="hf-muted">' . esc_html($cmp) . '</span>';
  }
  $pct = ($cur - $prev) / $prev * 100;
  if ($pct >= 0.5)       { $cls = 'up';   $arrow = '▲'; }
  elseif ($pct <= -0.5)  { $cls = 'down'; $arrow = '▼'; }
  else                   { $cls = 'flat'; $arrow = '•'; }
  $txt = ($pct > 0 ? '+' : '') . number_format_i18n($pct, abs($pct) < 10 ? 1 : 0) . '%';
  return sprintf(
    '<span class="hf-delta hf-delta--%1$s">%2$s %3$s</span> <span class="hf-muted">%4$s</span>',
    esc_attr($cls),
    $arrow,
    esc_html($txt),
    esc_html($cmp)
  );
}

/**
 * Vertical bar chart.
 * @param array $items list of [label, long, v]
 * @param array $o     unit / unit1 (plural / singular noun), every (label step), height, aria, mod
 */
function hf_la_vchart(array $items, array $o = []) {
  if (!$items) return;
  $o = array_merge([
    'unit'   => __('leads', 'hamersfix'),
    'unit1'  => __('lead', 'hamersfix'),
    'every'  => 0,
    'height' => 180,
    'aria'   => '',
    'mod'    => '',
  ], $o);
  $max = 0;
  $sum = 0;
  foreach ($items as $it) {
    $max = max($max, (int) $it['v']);
    $sum += (int) $it['v'];
  }
  $n         = count($items);
  $every     = $o['every'] ? (int) $o['every'] : max(1, (int) ceil($n / 12));
  $show_vals = $n <= 31;
  $aria      = $o['aria'] !== '' ? $o['aria'] : sprintf(__('Bar chart, %1$s %2$s in total, peak %3$s', 'hamersfix'), number_format_i18n($sum), $o['unit'], number_format_i18n($max));

  printf(
    '<div class="hf-vc%1$s%2$s" role="img" aria-label="%3$s"><div class="hf-vc__plot" style="height:%4$dpx">',
    $o['mod'] !== '' ? ' hf-vc--' . esc_attr($o['mod']) : '',
    $n > 45 ? ' hf-vc--dense' : '',
    esc_attr($aria),
    (int) $o['height']
  );
  foreach ($items as $i => $it) {
    $v   = (int) $it['v'];
    $h   = $max > 0 ? $v / $max * 100 : 0;
    $tip = sprintf('%1$s: %2$s %3$s', $it['long'], number_format_i18n($v), $v === 1 ? $o['unit1'] : $o['unit']);
    printf(
      '<div class="hf-vc__col" data-tip="%1$s"><div class="hf-vc__track"><span class="hf-vc__bar%2$s" style="height:%3$s%%">%4$s</span></div><span class="hf-vc__lbl"><span>%5$s</span></span></div>',
      esc_attr($tip),
      $v === 0 ? ' is-zero' : '',
      sprintf('%.2F', $h),
      ($show_vals && $v > 0) ? '<em>' . esc_html(number_format_i18n($v)) . '</em>' : '',
      esc_html(($i % $every === 0) ? $it['label'] : '')
    );
  }
  echo '</div></div>';
}

/**
 * Ranked table: Label | (extra…) | Leads | Share (bar) | Booked rate | (after…).
 * Each row: label (escaped HTML), n, won (optional), extra / after (escaped HTML cells).
 * Options: label, unit, won, extra_heads, after_heads, empty, share (heading of the share column).
 */
function hf_la_table(array $rows, $total, array $o = []) {
  $o = array_merge([
    'label'       => __('Value', 'hamersfix'),
    'unit'        => __('Leads', 'hamersfix'),
    'won'         => true,
    'extra_heads' => [],
    'after_heads' => [],
    'empty'       => '',
    'share'       => __('Share', 'hamersfix'),
  ], $o);
  if (!$rows) {
    hf_la_empty($o['empty']);
    return;
  }
  $max = 0;
  foreach ($rows as $r) $max = max($max, (int) $r['n']);

  echo '<div class="hf-table-wrap"><table class="hf-table"><thead><tr>';
  echo '<th scope="col">' . esc_html($o['label']) . '</th>';
  foreach ($o['extra_heads'] as $h) echo '<th scope="col">' . esc_html($h) . '</th>';
  echo '<th scope="col" class="num">' . esc_html($o['unit']) . '</th>';
  echo '<th scope="col" class="hf-table__sharehead">' . esc_html($o['share']) . '</th>';
  if ($o['won']) {
    printf('<th scope="col" class="num"><abbr title="%1$s">%2$s</abbr></th>', esc_attr__('(Booked + Completed) ÷ leads', 'hamersfix'), esc_html__('Booked rate', 'hamersfix'));
  }
  foreach ($o['after_heads'] as $h) echo '<th scope="col">' . esc_html($h) . '</th>';
  echo '</tr></thead><tbody>';

  foreach ($rows as $r) {
    $n = (int) $r['n'];
    echo '<tr><td class="hf-table__label">' . $r['label'] . '</td>';
    foreach (isset($r['extra']) ? (array) $r['extra'] : [] as $cell) echo '<td>' . $cell . '</td>';
    echo '<td class="num"><strong>' . esc_html(number_format_i18n($n)) . '</strong></td>';
    printf('<td class="hf-table__share">%1$s<span>%2$s</span></td>', hf_la_bar($n, $max, isset($r['mod']) ? $r['mod'] : ''), esc_html(hf_la_pct($n, $total)));
    if ($o['won']) {
      $won = isset($r['won']) ? (int) $r['won'] : 0;
      printf('<td class="num">%1$s <span class="hf-muted">(%2$s)</span></td>', esc_html(hf_la_rate($won, $n)), esc_html(number_format_i18n($won)));
    }
    foreach (isset($r['after']) ? (array) $r['after'] : [] as $cell) echo '<td>' . $cell . '</td>';
    echo '</tr>';
  }
  echo '</tbody></table></div>';
}

/** Map raw hf_la_group() rows to hf_la_table() rows using a label callback (returns escaped HTML). */
function hf_la_rows(array $raw, callable $label) {
  $out = [];
  foreach ($raw as $r) {
    $out[] = [
      'label' => call_user_func($label, $r),
      'n'     => (int) $r['n'],
      'won'   => isset($r['won']) ? (int) $r['won'] : 0,
      'raw'   => $r,
    ];
  }
  return $out;
}

/** Text or a muted "(not set)" — escaped HTML. */
function hf_la_label_or_unset($v) {
  $v = trim((string) $v);
  return $v !== '' ? esc_html($v) : '<span class="hf-muted">' . esc_html__('(not set)', 'hamersfix') . '</span>';
}

/** Normalised URL key: host (no www) + path, no query / fragment. '' when not a URL. */
function hf_la_url_key($url) {
  $p = wp_parse_url((string) $url);
  if (!is_array($p) || empty($p['host'])) return '';
  $host = preg_replace('/^www\./', '', strtolower($p['host']));
  $path = isset($p['path']) ? rtrim($p['path'], '/') : '';
  return $host . ($path === '' ? '/' : $path);
}

/** Referrer host without www. */
function hf_la_host_key($url) {
  $h = wp_parse_url((string) $url, PHP_URL_HOST);
  return $h ? preg_replace('/^www\./', '', strtolower((string) $h)) : '';
}

/**
 * Merge raw grouped rows by a derived key (URL path, referrer host) in PHP.
 * @return array rows: k, n, won, url, title
 */
function hf_la_regroup(array $raw, $col, callable $keyfn, $limit = 25) {
  $out = [];
  foreach ($raw as $r) {
    $k = (string) call_user_func($keyfn, $r[$col]);
    if ($k === '') continue;
    if (!isset($out[$k])) {
      $out[$k] = ['k' => $k, 'n' => 0, 'won' => 0, 'url' => (string) $r[$col], 'title' => ''];
    }
    $out[$k]['n']   += (int) $r['n'];
    $out[$k]['won'] += isset($r['won']) ? (int) $r['won'] : 0;
    if ($out[$k]['title'] === '' && !empty($r['page_title'])) $out[$k]['title'] = (string) $r['page_title'];
  }
  uasort($out, function ($a, $b) {
    if ($a['n'] === $b['n']) return strcmp($a['k'], $b['k']);
    return $a['n'] < $b['n'] ? 1 : -1;
  });
  return array_slice(array_values($out), 0, $limit);
}

/** Link to a page (title or path), dropping the query string. */
function hf_la_page_link($url, $title = '') {
  $p = wp_parse_url((string) $url);
  if (!is_array($p) || empty($p['host'])) return hf_la_label_or_unset($url);
  $clean = (isset($p['scheme']) ? $p['scheme'] : 'https') . '://' . $p['host'] . (isset($p['path']) ? $p['path'] : '/');
  $path  = hf_la_short_url($clean, 70);
  if ($title !== '') {
    return esc_html(hf_la_excerpt($title, 70)) . '<span class="hf-sub">' . hf_la_ext_link($clean, $path) . '</span>';
  }
  return hf_la_ext_link($clean, $path);
}

function hf_la_weekday_names($short = true) {
  return $short
    ? [1 => __('Mon', 'hamersfix'), 2 => __('Tue', 'hamersfix'), 3 => __('Wed', 'hamersfix'), 4 => __('Thu', 'hamersfix'), 5 => __('Fri', 'hamersfix'), 6 => __('Sat', 'hamersfix'), 7 => __('Sun', 'hamersfix')]
    : [1 => __('Monday', 'hamersfix'), 2 => __('Tuesday', 'hamersfix'), 3 => __('Wednesday', 'hamersfix'), 4 => __('Thursday', 'hamersfix'), 5 => __('Friday', 'hamersfix'), 6 => __('Saturday', 'hamersfix'), 7 => __('Sunday', 'hamersfix')];
}

/** 9 → "9 AM", 24 → "12 AM". */
function hf_la_hour_name($h) {
  return gmdate('g A', ((int) $h % 24) * HOUR_IN_SECONDS);
}

/* ================================================================
 * Overview
 * ================================================================ */

function hf_la_tab_overview(array $range) {
  $s     = hf_la_kpi_sums($range);
  $total = $s['total'];
  $prev  = hf_la_count('leads', $range, true);
  $today = hf_la_count('leads', hf_la_build_range('today'));
  $yest  = hf_la_count('leads', hf_la_build_range('yesterday'));
  $calls = hf_la_count('events', $range);
  $callp = hf_la_count('events', $range, true);

  echo '<div class="hf-kpis">';
  hf_la_kpi(__('Leads in this period', 'hamersfix'), hf_la_num($total), hf_la_delta($total, $prev, $range), 'accent');
  hf_la_kpi(__('Leads today', 'hamersfix'), hf_la_num($today), esc_html(sprintf(__('Yesterday: %s', 'hamersfix'), hf_la_num($yest))));
  hf_la_kpi(__('Google Ads leads', 'hamersfix'), hf_la_num($s['gads']), esc_html(sprintf(__('%s of all leads', 'hamersfix'), hf_la_rate($s['gads'], $total))), 'blue');
  hf_la_kpi(__('Phone clicks', 'hamersfix'), hf_la_num($calls), hf_la_delta($calls, $callp, $range));
  hf_la_kpi(
    __('In service area', 'hamersfix'),
    hf_la_rate($s['in'], $total),
    esc_html(sprintf(__('%1$s outside · %2$s unknown', 'hamersfix'), hf_la_num($s['out']), hf_la_num($s['unk'])))
  );
  hf_la_kpi(
    __('Booked rate', 'hamersfix'),
    hf_la_rate($s['won'], $total),
    esc_html(sprintf(__('%1$s booked or completed · %2$s still new', 'hamersfix'), hf_la_num($s['won']), hf_la_num($s['new']))),
    'green'
  );
  echo '</div>';

  if (!$total) {
    hf_la_empty_tab('overview', $range);
    return;
  }

  $ts     = hf_la_timestamps('leads', $range);
  $titles = [
    'day'   => __('Leads per day', 'hamersfix'),
    'week'  => __('Leads per week', 'hamersfix'),
    'month' => __('Leads per month', 'hamersfix'),
  ];
  hf_la_card_open($titles[$range['bucket']], $range['span']);
  hf_la_vchart(hf_la_series($ts, $range));
  hf_la_card_close();

  /* ---- Top 5 lists ---- */
  echo '<div class="hf-grid hf-grid--3">';

  hf_la_card_open(__('Top appliances', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['service'], $range, ['limit' => 5, 'won' => false]), function ($r) {
    return esc_html(hf_lead_label('services', (string) $r['service']));
  }), $total, ['label' => __('Appliance', 'hamersfix'), 'won' => false]);
  hf_la_card_close();

  hf_la_card_open(__('Top cities', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['city'], $range, ['limit' => 5, 'won' => false, 'nonempty' => true]), function ($r) {
    return esc_html($r['city']);
  }), $total, ['label' => __('City', 'hamersfix'), 'won' => false, 'empty' => __('No recognised cities in this period.', 'hamersfix')]);
  hf_la_card_close();

  hf_la_card_open(__('Top channels', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['channel'], $range, ['limit' => 5, 'won' => false]), function ($r) {
    return esc_html(hf_lead_label('channels', (string) $r['channel']));
  }), $total, ['label' => __('Channel', 'hamersfix'), 'won' => false]);
  hf_la_card_close();

  echo '</div>';

  /* ---- Ad schedule planning ---- */
  list($wd, $hr) = hf_la_weekday_hour($ts);
  $short = hf_la_weekday_names(true);
  $long  = hf_la_weekday_names(false);

  echo '<h2 class="hf-section-title">' . esc_html__('Ad schedule planning (Google Ads)', 'hamersfix') . '</h2>';
  printf(
    '<p class="hf-note">%s</p>',
    esc_html(sprintf(
      __('When people submit the form, in site time (%s). Use it for Google Ads → Campaign → Ad schedule: raise bids in busy hours, lower or pause them in quiet ones. Make sure the Google Ads account uses the same time zone.', 'hamersfix'),
      hf_la_tz_label()
    ))
  );

  echo '<div class="hf-grid hf-grid--2">';

  $items = [];
  foreach ($wd as $d => $v) $items[] = ['label' => $short[$d], 'long' => $long[$d], 'v' => $v];
  $best_d = array_search(max($wd), $wd, true);
  hf_la_card_open(__('Leads by weekday', 'hamersfix'), sprintf(__('Busiest day: %1$s (%2$s of leads)', 'hamersfix'), $long[$best_d], hf_la_pct($wd[$best_d], $total)));
  hf_la_vchart($items, ['every' => 1, 'height' => 160, 'mod' => 'orange']);
  hf_la_card_close();

  $items = [];
  foreach ($hr as $h => $v) {
    $lbl     = $h === 0 ? '12a' : ($h < 12 ? $h . 'a' : ($h === 12 ? '12p' : ($h - 12) . 'p'));
    $items[] = ['label' => $lbl, 'long' => hf_la_hour_name($h) . ' – ' . hf_la_hour_name($h + 1), 'v' => $v];
  }
  // Busiest 3-hour window (no wrap past midnight).
  $best_h = 0;
  $best_v = -1;
  for ($h = 0; $h <= 21; $h++) {
    $v = $hr[$h] + $hr[$h + 1] + $hr[$h + 2];
    if ($v > $best_v) { $best_v = $v; $best_h = $h; }
  }
  hf_la_card_open(
    __('Leads by hour of day', 'hamersfix'),
    sprintf(__('Busiest 3 hours: %1$s – %2$s (%3$s of leads)', 'hamersfix'), hf_la_hour_name($best_h), hf_la_hour_name($best_h + 3), hf_la_pct($best_v, $total))
  );
  hf_la_vchart($items, ['every' => 3, 'height' => 160, 'mod' => 'orange']);
  hf_la_card_close();

  echo '</div>';

  /* ---- Status funnel ---- */
  $by = [];
  foreach (hf_la_group('leads', ['status'], $range, ['limit' => 20, 'won' => false]) as $r) $by[(string) $r['status']] = (int) $r['n'];

  hf_la_card_open(__('Status funnel', 'hamersfix'), __('Each lead’s current status — update it on the lead screen after you call.', 'hamersfix'));
  echo '<ol class="hf-funnel">';
  foreach (['new', 'contacted', 'booked', 'completed', 'lost'] as $i => $st) {
    $n = isset($by[$st]) ? $by[$st] : 0;
    printf(
      '<li class="hf-funnel__step hf-funnel__step--%1$s"><a class="hf-funnel__name" href="%6$s">%2$s</a>%3$s<span class="hf-funnel__n"><strong>%4$s</strong> <span class="hf-muted">%5$s</span></span></li>',
      esc_attr($st),
      hf_la_status_pill($st),
      hf_la_bar($n, $total, $st),
      esc_html(hf_la_num($n)),
      esc_html(hf_la_pct($n, $total)),
      esc_url(hf_la_url(array_merge(hf_la_range_args($range), ['lead_status' => $st])))
    );
  }
  echo '</ol>';
  hf_la_card_close();
}

/* ================================================================
 * Sources
 * ================================================================ */

function hf_la_tab_sources(array $range) {
  $total = hf_la_count('leads', $range);
  if (!$total) {
    hf_la_empty_tab('sources', $range);
    return;
  }

  echo '<div class="hf-grid hf-grid--2">';

  hf_la_card_open(__('By channel', 'hamersfix'), __('How each lead found the site (click IDs, UTM tags, referrer).', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['channel'], $range, ['limit' => 20]), function ($r) {
    return esc_html(hf_lead_label('channels', (string) $r['channel']));
  }), $total, ['label' => __('Channel', 'hamersfix')]);
  hf_la_card_close();

  hf_la_card_open(__('Source / medium', 'hamersfix'), __('From UTM tags (utm_source / utm_medium).', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['utm_source', 'utm_medium'], $range, ['limit' => 25, 'nonempty' => 'any']), function ($r) {
    return hf_la_label_or_unset($r['utm_source']) . ' <span class="hf-muted">/</span> ' . hf_la_label_or_unset($r['utm_medium']);
  }), $total, ['label' => __('Source / medium', 'hamersfix'), 'empty' => __('No leads with UTM tags in this period.', 'hamersfix')]);
  echo '<p class="hf-tip">' . esc_html__('Tip: in Google Ads → Settings → Final URL suffix, add utm_source=google&utm_medium=cpc&utm_campaign={campaignid}&utm_term={keyword} so campaigns and keywords appear here.', 'hamersfix') . '</p>';
  hf_la_card_close();

  hf_la_card_open(__('Campaigns', 'hamersfix'), __('utm_campaign', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['utm_campaign'], $range, ['limit' => 25, 'nonempty' => true]), function ($r) {
    return esc_html($r['utm_campaign']);
  }), $total, ['label' => __('Campaign', 'hamersfix'), 'empty' => __('No campaign-tagged leads in this period.', 'hamersfix')]);
  hf_la_card_close();

  hf_la_card_open(__('Keywords', 'hamersfix'), __('utm_term', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['utm_term'], $range, ['limit' => 25, 'nonempty' => true]), function ($r) {
    return esc_html($r['utm_term']);
  }), $total, ['label' => __('Keyword', 'hamersfix'), 'empty' => __('No keyword-tagged leads in this period.', 'hamersfix')]);
  hf_la_card_close();

  $landing = hf_la_regroup(hf_la_group('leads', ['landing_page'], $range, ['limit' => 2000, 'nonempty' => true]), 'landing_page', 'hf_la_url_key');
  hf_la_card_open(__('Landing pages', 'hamersfix'), __('First page of the visit (query string removed).', 'hamersfix'));
  hf_la_table(array_map(function ($r) {
    return ['label' => hf_la_page_link($r['url']), 'n' => $r['n'], 'won' => $r['won']];
  }, $landing), $total, ['label' => __('Landing page', 'hamersfix'), 'empty' => __('No landing pages recorded in this period.', 'hamersfix')]);
  hf_la_card_close();

  hf_la_card_open(__('Form location', 'hamersfix'), __('Which form on the page was used.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['form_location'], $range, ['limit' => 10]), function ($r) {
    return esc_html(hf_lead_label('form_locations', (string) $r['form_location']));
  }), $total, ['label' => __('Form', 'hamersfix')]);
  hf_la_card_close();

  $pages = hf_la_regroup(hf_la_group('leads', ['page_url'], $range, ['limit' => 2000, 'nonempty' => true, 'max' => ['page_title']]), 'page_url', 'hf_la_url_key');
  hf_la_card_open(__('Pages where the form was submitted', 'hamersfix'));
  hf_la_table(array_map(function ($r) {
    return ['label' => hf_la_page_link($r['url'], $r['title']), 'n' => $r['n'], 'won' => $r['won']];
  }, $pages), $total, ['label' => __('Page', 'hamersfix'), 'empty' => __('No pages recorded in this period.', 'hamersfix')]);
  hf_la_card_close();

  $refs = hf_la_regroup(hf_la_group('leads', ['referrer'], $range, ['limit' => 2000, 'nonempty' => true]), 'referrer', 'hf_la_host_key');
  hf_la_card_open(__('Referrer domains', 'hamersfix'), __('Site the visitor came from (empty for direct visits and most apps).', 'hamersfix'));
  hf_la_table(array_map(function ($r) {
    return ['label' => esc_html($r['k']), 'n' => $r['n'], 'won' => $r['won']];
  }, $refs), $total, ['label' => __('Domain', 'hamersfix'), 'empty' => __('No referrers recorded in this period.', 'hamersfix')]);
  hf_la_card_close();

  echo '</div>';
}

/* ================================================================
 * Locations
 * ================================================================ */

function hf_la_tab_locations(array $range) {
  $s     = hf_la_kpi_sums($range);
  $total = $s['total'];
  if (!$total) {
    hf_la_empty_tab('locations', $range);
    return;
  }

  echo '<div class="hf-kpis hf-kpis--3">';
  hf_la_kpi(__('In service area', 'hamersfix'), hf_la_rate($s['in'], $total), esc_html(sprintf(_n('%s lead', '%s leads', $s['in'], 'hamersfix'), hf_la_num($s['in']))), 'green');
  hf_la_kpi(__('Outside service area', 'hamersfix'), hf_la_rate($s['out'], $total), esc_html(sprintf(_n('%s lead', '%s leads', $s['out'], 'hamersfix'), hf_la_num($s['out']))), 'orange');
  hf_la_kpi(__('Unknown area', 'hamersfix'), hf_la_rate($s['unk'], $total), esc_html__('No ZIP or served city in the address', 'hamersfix'));
  echo '</div>';

  echo '<div class="hf-grid hf-grid--2">';

  hf_la_card_open(__('By city', 'hamersfix'), __('Cities matched from Theme Settings → Service ZIPs.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['city'], $range, ['limit' => 50, 'nonempty' => true]), function ($r) {
    return esc_html($r['city']);
  }), $total, ['label' => __('City', 'hamersfix'), 'empty' => __('No recognised cities in this period.', 'hamersfix')]);
  hf_la_card_close();

  hf_la_card_open(__('By ZIP', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['zip'], $range, ['limit' => 50, 'nonempty' => true, 'max' => ['city', 'in_area']]), function ($r) {
    $out = '<strong>' . esc_html($r['zip']) . '</strong>';
    if ((string) $r['city'] !== '') $out .= ' <span class="hf-muted">' . esc_html($r['city']) . '</span>';
    if ($r['in_area'] !== null && (int) $r['in_area'] === 0) $out .= ' <span class="hf-badge hf-badge--warn">' . esc_html__('Outside', 'hamersfix') . '</span>';
    return $out;
  }), $total, ['label' => __('ZIP', 'hamersfix'), 'empty' => __('No ZIP codes in this period.', 'hamersfix')]);
  hf_la_card_close();

  hf_la_card_open(__('Service area coverage', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['in_area'], $range, ['limit' => 5]), function ($r) {
    if ($r['in_area'] === null) return esc_html__('Unknown (no ZIP / city recognised)', 'hamersfix');
    return (int) $r['in_area'] === 1 ? esc_html__('In service area', 'hamersfix') : esc_html__('Outside service area', 'hamersfix');
  }), $total, ['label' => __('Area', 'hamersfix')]);
  hf_la_card_close();

  $out = hf_la_group('leads', ['zip'], $range, ['limit' => 50, 'nonempty' => true, 'last' => true, 'won' => false, 'where' => [['in_area = %d', [0]]]]);
  hf_la_card_open(__('Possible expansion areas', 'hamersfix'), __('ZIP codes outside the service area that people requested service for.', 'hamersfix'), 'accent');
  hf_la_table(array_map(function ($r) {
    $last = $r['last_at'] ? hf_leads_local_time($r['last_at'], 'M j, Y') : '';
    return ['label' => '<strong>' . esc_html($r['zip']) . '</strong>', 'n' => (int) $r['n'], 'after' => [esc_html($last)]];
  }, $out), $total, [
    'label'       => __('ZIP', 'hamersfix'),
    'won'         => false,
    'after_heads' => [__('Last request', 'hamersfix')],
    'empty'       => __('No out-of-area requests in this period.', 'hamersfix'),
  ]);
  if ($out) {
    $hint = __('To start serving a ZIP, add it in Theme Settings → Service ZIPs; new leads from it will then count as in-area.', 'hamersfix');
    if (function_exists('acf_add_options_page') && current_user_can('edit_posts')) {
      printf('<p class="hf-tip">%1$s <a href="%2$s">%3$s</a></p>', esc_html($hint), esc_url(admin_url('admin.php?page=hf-theme-settings')), esc_html__('Open Theme Settings →', 'hamersfix'));
    } else {
      echo '<p class="hf-tip">' . esc_html($hint) . '</p>';
    }
  }
  hf_la_card_close();

  echo '</div>';
}

/* ================================================================
 * Devices
 * ================================================================ */

function hf_la_tab_devices(array $range) {
  $total = hf_la_count('leads', $range);
  if (!$total) {
    hf_la_empty_tab('devices', $range);
    return;
  }

  hf_la_card_open(__('Device type', 'hamersfix'), __('With booked rate per device — useful for Google Ads device bid adjustments.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['device'], $range, ['limit' => 10]), function ($r) {
    return sprintf('<span class="dashicons %1$s hf-dev-ico" aria-hidden="true"></span> %2$s', esc_attr(hf_la_device_icon($r['device'])), esc_html(hf_la_device_label((string) $r['device'])));
  }), $total, ['label' => __('Device', 'hamersfix')]);
  hf_la_card_close();

  echo '<div class="hf-grid hf-grid--2">';

  hf_la_card_open(__('Operating system', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['os'], $range, ['limit' => 15, 'won' => false]), function ($r) {
    return hf_la_label_or_unset($r['os']);
  }), $total, ['label' => __('OS', 'hamersfix'), 'won' => false]);
  hf_la_card_close();

  hf_la_card_open(__('Browser', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('leads', ['browser'], $range, ['limit' => 15, 'won' => false]), function ($r) {
    return hf_la_label_or_unset($r['browser']);
  }), $total, ['label' => __('Browser', 'hamersfix'), 'won' => false]);
  hf_la_card_close();

  echo '</div>';
}

/* ================================================================
 * Services
 * ================================================================ */

function hf_la_tab_services(array $range) {
  $total = hf_la_count('leads', $range);
  if (!$total) {
    hf_la_empty_tab('services', $range);
    return;
  }

  // Rows come back ordered by n DESC, so the first row per service is its top value.
  $top_ch = [];
  foreach (hf_la_group('leads', ['service', 'channel'], $range, ['limit' => 1000, 'won' => false]) as $r) {
    if (!isset($top_ch[$r['service']])) $top_ch[$r['service']] = $r;
  }
  $top_city = [];
  foreach (hf_la_group('leads', ['service', 'city'], $range, ['limit' => 2000, 'won' => false, 'nonempty' => true]) as $r) {
    if (!isset($top_city[$r['service']])) $top_city[$r['service']] = $r;
  }

  $rows = [];
  foreach (hf_la_group('leads', ['service'], $range, ['limit' => 50]) as $r) {
    $svc = (string) $r['service'];
    $ch  = isset($top_ch[$svc]) ? esc_html(hf_lead_label('channels', (string) $top_ch[$svc]['channel'])) . ' <span class="hf-muted">(' . esc_html(hf_la_num($top_ch[$svc]['n'])) . ')</span>' : '<span class="hf-muted">—</span>';
    $ci  = isset($top_city[$svc]) ? esc_html($top_city[$svc]['city']) . ' <span class="hf-muted">(' . esc_html(hf_la_num($top_city[$svc]['n'])) . ')</span>' : '<span class="hf-muted">—</span>';
    $rows[] = [
      'label' => '<strong>' . esc_html(hf_lead_label('services', $svc)) . '</strong>',
      'n'     => (int) $r['n'],
      'won'   => (int) $r['won'],
      'after' => [$ch, $ci],
    ];
  }

  hf_la_card_open(__('Leads per appliance', 'hamersfix'));
  hf_la_table($rows, $total, [
    'label'       => __('Appliance', 'hamersfix'),
    'after_heads' => [__('Top channel', 'hamersfix'), __('Top city', 'hamersfix')],
  ]);
  hf_la_card_close();
}

/* ================================================================
 * Calls (phone-number clicks)
 * ================================================================ */

function hf_la_tab_calls(array $range) {
  $total = hf_la_count('events', $range);
  $prev  = hf_la_count('events', $range, true);
  $today = hf_la_count('events', hf_la_build_range('today'));
  $leads = hf_la_count('leads', $range);

  $mobile = 0;
  $by_dev = hf_la_group('events', ['device'], $range, ['limit' => 10]);
  foreach ($by_dev as $r) {
    if ($r['device'] === 'mobile') $mobile = (int) $r['n'];
  }

  echo '<p class="hf-note">' . esc_html__('A phone click means a visitor tapped or clicked a phone-number link on the site. It is not necessarily a completed call — compare with your phone provider’s call log for answered calls.', 'hamersfix') . '</p>';

  echo '<div class="hf-kpis">';
  hf_la_kpi(__('Phone clicks', 'hamersfix'), hf_la_num($total), hf_la_delta($total, $prev, $range), 'accent');
  hf_la_kpi(__('Clicks today', 'hamersfix'), hf_la_num($today));
  hf_la_kpi(__('From mobile', 'hamersfix'), hf_la_rate($mobile, $total), esc_html(sprintf(_n('%s click', '%s clicks', $mobile, 'hamersfix'), hf_la_num($mobile))));
  hf_la_kpi(__('Form leads, same period', 'hamersfix'), hf_la_num($leads), esc_html(sprintf(__('%s phone clicks per form lead', 'hamersfix'), $leads > 0 ? number_format_i18n($total / $leads, 1) : '—')), 'blue');
  echo '</div>';

  if (!$total) {
    hf_la_empty_tab('calls', $range, __('No phone clicks in this period', 'hamersfix'));
    return;
  }

  $titles = [
    'day'   => __('Phone clicks per day', 'hamersfix'),
    'week'  => __('Phone clicks per week', 'hamersfix'),
    'month' => __('Phone clicks per month', 'hamersfix'),
  ];
  hf_la_card_open($titles[$range['bucket']], $range['span']);
  hf_la_vchart(hf_la_series(hf_la_timestamps('events', $range), $range), ['unit' => __('clicks', 'hamersfix'), 'unit1' => __('click', 'hamersfix'), 'mod' => 'orange']);
  hf_la_card_close();

  $opts  = ['won' => false, 'unit' => __('Clicks', 'hamersfix'), 'empty' => __('No phone clicks in this period.', 'hamersfix')];

  echo '<div class="hf-grid hf-grid--2">';

  hf_la_card_open(__('By click position', 'hamersfix'), __('Which phone button was clicked.', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('events', ['location'], $range, ['limit' => 25]), function ($r) {
    return esc_html(hf_la_call_location_label($r['location'])) . ((string) $r['location'] !== '' ? ' <span class="hf-muted">' . esc_html($r['location']) . '</span>' : '');
  }), $total, array_merge($opts, ['label' => __('Position', 'hamersfix')]));
  hf_la_card_close();

  $pages = hf_la_regroup(hf_la_group('events', ['page_url'], $range, ['limit' => 2000, 'nonempty' => true, 'max' => ['page_title']]), 'page_url', 'hf_la_url_key');
  hf_la_card_open(__('By page', 'hamersfix'));
  hf_la_table(array_map(function ($r) {
    return ['label' => hf_la_page_link($r['url'], $r['title']), 'n' => $r['n']];
  }, $pages), $total, array_merge($opts, ['label' => __('Page', 'hamersfix')]));
  hf_la_card_close();

  hf_la_card_open(__('By device', 'hamersfix'));
  hf_la_table(hf_la_rows($by_dev, function ($r) {
    return sprintf('<span class="dashicons %1$s hf-dev-ico" aria-hidden="true"></span> %2$s', esc_attr(hf_la_device_icon($r['device'])), esc_html(hf_la_device_label((string) $r['device'])));
  }), $total, array_merge($opts, ['label' => __('Device', 'hamersfix')]));
  hf_la_card_close();

  hf_la_card_open(__('By channel', 'hamersfix'));
  hf_la_table(hf_la_rows(hf_la_group('events', ['channel'], $range, ['limit' => 20]), function ($r) {
    return esc_html(hf_lead_label('channels', (string) $r['channel']));
  }), $total, array_merge($opts, ['label' => __('Channel', 'hamersfix')]));
  hf_la_card_close();

  echo '</div>';
}
