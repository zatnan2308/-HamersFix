<?php
/**
 * HamersFix — service area: regions, the coverage maps, city / ZIP counts in copy.
 *
 * The cities and ZIP codes themselves live in ONE place: Theme Settings →
 * Service ZIPs (hf_get_service_zips()). This file holds what that list cannot:
 *
 *   - which region a city belongs to (cards on the Service Areas page, map colours),
 *   - where a city is (lat / lon), so both coverage maps are drawn from the list
 *     instead of being placed by hand — hf_area_map_svg(),
 *   - {cities} / {zips} in editable copy → the live counts — hf_area_text().
 *
 * Add or remove a city in Theme Settings and the ZIP checker, the footer, the
 * city lists, the counts and the maps follow. A new city appears on the maps
 * when it is listed in hf_area_geo(), and in a region card when it is listed in
 * hf_area_regions() (otherwise it lands in "More cities we cover").
 *
 * @package HamersFix
 */

if (!defined('ABSPATH')) exit;

/** "{cities} cities, {zips} ZIP codes" → "23 cities, 36 ZIP codes". */
function hf_area_text($text) {
  $text = (string) $text;
  if (strpos($text, '{cities}') === false && strpos($text, '{zips}') === false) return $text;
  return strtr($text, ['{cities}' => (string) hf_count_cities(), '{zips}' => (string) hf_count_zips()]);
}

/** City names from Theme Settings, in their order. */
function hf_area_cities() {
  $out = [];
  foreach (hf_get_service_zips() as $row) {
    $c = trim((string) $row['city']);
    if ($c !== '') $out[] = $c;
  }
  return $out;
}

/** Region table: county groups around the Bethlehem HQ. */
function hf_area_region_table() {
  return [
    ['key' => 'home',     'title' => 'Barrow & Walton',           'pill' => 'Home base',          'note' => 'around our Bethlehem HQ', 'color' => '#EE6B1F', 'featured' => true,
     'cities' => ['Bethlehem', 'Winder', 'Statham', 'Auburn', 'Monroe', 'Good Hope', 'Loganville']],
    ['key' => 'gwinnett', 'title' => 'Gwinnett',                  'pill' => 'West of HQ',         'note' => '', 'color' => '#1FA39A', 'featured' => false,
     'cities' => ['Lawrenceville', 'Dacula', 'Grayson', 'Snellville', 'Lilburn', 'Norcross']],
    ['key' => 'athens',   'title' => 'Athens & Oconee',           'pill' => 'East of HQ',         'note' => '', 'color' => '#6B4FBF', 'featured' => false,
     'cities' => ['Athens', 'Bogart', 'Watkinsville', 'Bishop']],
    ['key' => 'metro',    'title' => 'DeKalb, Rockdale & Newton', 'pill' => 'East metro Atlanta', 'note' => '', 'color' => '#2F7FD1', 'featured' => false,
     'cities' => ['Stone Mountain', 'Tucker', 'Lithonia', 'Conyers', 'Covington', 'Oxford']],
  ];
}

/**
 * Regions with only the cities that are served right now (Theme Settings), in
 * the table's order. Served cities the table does not know go to a last group.
 */
function hf_area_regions() {
  static $out = null;
  if ($out !== null) return $out;

  $served = [];
  foreach (hf_area_cities() as $c) $served[strtolower($c)] = $c;

  $out = [];
  foreach (hf_area_region_table() as $r) {
    $cities = [];
    foreach ($r['cities'] as $c) {
      $k = strtolower($c);
      if (isset($served[$k])) { $cities[] = $served[$k]; unset($served[$k]); }
    }
    if (!$cities) continue;
    $r['cities'] = $cities;
    $out[] = $r;
  }
  if ($served) {
    $out[] = ['key' => 'more', 'title' => 'More cities we cover', 'pill' => 'Also served', 'note' => '', 'color' => '#6B7682', 'featured' => false, 'cities' => array_values($served)];
  }
  foreach ($out as &$r) {
    $n = count($r['cities']);
    $r['meta'] = sprintf(_n('%d city', '%d cities', $n, 'hamersfix'), $n) . ($r['note'] !== '' ? ' · ' . $r['note'] : '');
  }
  unset($r);
  return $out;
}

/** Region cards for the "service areas" strips on the About and Commercial pages. */
function hf_area_cards() {
  $out = [];
  foreach (hf_area_regions() as $i => $r) {
    $out[] = [
      'num'    => sprintf(__('Area %1$d · %2$s', 'hamersfix'), $i + 1, $r['pill']),
      'title'  => $r['title'],
      'cities' => implode(' · ', $r['cities']),
      'link'   => __('View area', 'hamersfix'),
    ];
  }
  return $out;
}

/** City centre coordinates [lat, lon] for the maps. */
function hf_area_geo() {
  return [
    'Bethlehem'      => [33.933, -83.714],
    'Winder'         => [33.993, -83.720],
    'Statham'        => [33.965, -83.597],
    'Auburn'         => [34.014, -83.828],
    'Monroe'         => [33.795, -83.713],
    'Good Hope'      => [33.785, -83.610],
    'Loganville'     => [33.839, -83.901],
    'Dacula'         => [33.989, -83.898],
    'Lawrenceville'  => [33.956, -83.988],
    'Grayson'        => [33.894, -83.956],
    'Snellville'     => [33.857, -84.020],
    'Lilburn'        => [33.890, -84.143],
    'Norcross'       => [33.941, -84.214],
    'Bogart'         => [33.949, -83.535],
    'Athens'         => [33.952, -83.358],
    'Watkinsville'   => [33.863, -83.409],
    'Bishop'         => [33.818, -83.437],
    'Stone Mountain' => [33.808, -84.170],
    'Tucker'         => [33.855, -84.217],
    'Lithonia'       => [33.712, -84.105],
    'Conyers'        => [33.668, -84.018],
    'Covington'      => [33.597, -83.860],
    'Oxford'         => [33.619, -83.867],
    'Braselton'      => [34.109, -83.763],
    'Hoschton'       => [34.097, -83.761],
    'Jefferson'      => [34.117, -83.572],
    'Buford'         => [34.121, -84.004],
    'Social Circle'  => [33.656, -83.718],
    'Duluth'         => [34.003, -84.145],
    'Decatur'        => [33.775, -84.296],
  ];
}

/** Main roads as [lat, lon] way-points — a schematic, enough to orient the map. */
function hf_area_roads() {
  return [
    ['name' => 'I-85',   'major' => true,  'at' => 1, 'pts' => [[33.890, -84.270], [33.928, -84.222], [33.968, -84.105], [34.030, -84.045], [34.085, -83.960], [34.125, -83.800]]],
    ['name' => 'GA-316', 'major' => false, 'at' => 3, 'pts' => [[33.948, -84.060], [33.958, -83.990], [33.978, -83.900], [33.962, -83.720], [33.952, -83.600], [33.946, -83.535], [33.942, -83.440]]],
    ['name' => 'US-78',  'major' => false, 'at' => 4, 'pts' => [[33.822, -84.270], [33.815, -84.160], [33.855, -84.020], [33.840, -83.900], [33.805, -83.715], [33.865, -83.610], [33.930, -83.520], [33.950, -83.400]]],
    ['name' => 'I-20',   'major' => true,  'at' => 4, 'pts' => [[33.724, -84.270], [33.708, -84.160], [33.700, -84.100], [33.662, -84.020], [33.626, -83.930], [33.612, -83.860], [33.628, -83.720], [33.612, -83.560], [33.595, -83.400]]],
  ];
}

/** Convex hull (monotone chain) of [x, y] points. */
function hf_area_hull(array $p) {
  $p = array_values($p);
  if (count($p) < 3) return $p;
  usort($p, function ($a, $b) { return $a[0] == $b[0] ? $a[1] <=> $b[1] : $a[0] <=> $b[0]; });
  $cross = function ($o, $a, $b) { return ($a[0] - $o[0]) * ($b[1] - $o[1]) - ($a[1] - $o[1]) * ($b[0] - $o[0]); };
  $lower = [];
  foreach ($p as $pt) {
    while (count($lower) >= 2 && $cross($lower[count($lower) - 2], $lower[count($lower) - 1], $pt) <= 0) array_pop($lower);
    $lower[] = $pt;
  }
  $upper = [];
  foreach (array_reverse($p) as $pt) {
    while (count($upper) >= 2 && $cross($upper[count($upper) - 2], $upper[count($upper) - 1], $pt) <= 0) array_pop($upper);
    $upper[] = $pt;
  }
  array_pop($lower); array_pop($upper);
  return array_merge($lower, $upper);
}

/**
 * The cities of Theme Settings laid out on a map: positions, colours, labels.
 *
 * Variants: 'wide' (Service Areas page, every city labelled), 'card' (service
 * pages) and 'narrow' (phones) — the last two label as many cities as fit, the
 * big ones first; every city still gets its dot.
 *
 * @return array|null ['w','h','cities'=>[...],'blobs'=>[...],'roads'=>[...]] — null when no city has coordinates.
 */
function hf_area_map_layout($variant = 'wide') {
  static $cache = [];
  if (array_key_exists($variant, $cache)) return $cache[$variant];

  $V = [
    //            viewBox        padding t / r / b / l      label font, dot, region blob radius
    'wide'   => ['w' => 800, 'h' => 500, 'pad' => [40, 48, 46, 48], 'fs' => 11,   'dot' => 4,   'blob' => 22, 'all' => true],
    'card'   => ['w' => 600, 'h' => 390, 'pad' => [34, 40, 38, 40], 'fs' => 10.5, 'dot' => 3.6, 'blob' => 17, 'all' => false],
    'narrow' => ['w' => 420, 'h' => 290, 'pad' => [30, 34, 34, 34], 'fs' => 11.5, 'dot' => 3.6, 'blob' => 13, 'all' => false],
  ];
  $v = isset($V[$variant]) ? $V[$variant] : $V['wide'];

  // Cities with coordinates + their region.
  $geo = [];
  foreach (hf_area_geo() as $name => $ll) $geo[strtolower($name)] = $ll;
  $cities = [];
  foreach (hf_area_regions() as $ri => $r) {
    foreach ($r['cities'] as $c) {
      $k = strtolower($c);
      if (!isset($geo[$k])) continue;
      $cities[] = ['name' => $c, 'lat' => $geo[$k][0], 'lon' => $geo[$k][1], 'region' => $ri, 'color' => $r['color'], 'hq' => false];
    }
  }
  if (!$cities) return $cache[$variant] = null;
  $cities[0]['hq'] = true; // first city of the first region = the home base

  // Equirectangular projection fitted into the padded box, centred.
  $lats = array_column($cities, 'lat'); $lons = array_column($cities, 'lon');
  $lat0 = (min($lats) + max($lats)) / 2;
  $kx   = cos(deg2rad($lat0));
  $gw   = max(0.02, (max($lons) - min($lons)) * $kx);
  $gh   = max(0.02, max($lats) - min($lats));
  $bw   = $v['w'] - $v['pad'][1] - $v['pad'][3];
  $bh   = $v['h'] - $v['pad'][0] - $v['pad'][2];
  $s    = min($bw / $gw, $bh / $gh);
  $ox   = $v['pad'][3] + ($bw - $gw * $s) / 2;
  $oy   = $v['pad'][0] + ($bh - $gh * $s) / 2;
  $lonMin = min($lons); $latMax = max($lats);
  $proj = function ($lat, $lon) use ($s, $kx, $ox, $oy, $lonMin, $latMax) {
    return [round($ox + ($lon - $lonMin) * $kx * $s, 1), round($oy + ($latMax - $lat) * $s, 1)];
  };
  foreach ($cities as &$c) { list($c['x'], $c['y']) = $proj($c['lat'], $c['lon']); }
  unset($c);

  // Region blobs: rounded convex hull of the region's cities.
  $blobs = [];
  foreach (hf_area_regions() as $ri => $r) {
    $pts = [];
    foreach ($cities as $c) if ($c['region'] === $ri) $pts[] = [$c['x'], $c['y']];
    if ($pts) $blobs[] = ['color' => $r['color'], 'pts' => hf_area_hull($pts), 'r' => $v['blob']];
  }

  // Roads + their name tags (the tags are obstacles for the city labels).
  $taken = [];
  $roads = [];
  foreach (hf_area_roads() as $rd) {
    $pts = [];
    foreach ($rd['pts'] as $ll) $pts[] = $proj($ll[0], $ll[1]);
    $a = $pts[min($rd['at'], count($pts) - 2)]; $b = $pts[min($rd['at'], count($pts) - 2) + 1];
    $tx = round(($a[0] + $b[0]) / 2, 1); $ty = round(($a[1] + $b[1]) / 2, 1);
    $tw = strlen($rd['name']) * 6.4 + 8;
    $tag  = null;
    $free = $tx > $tw && $tx < $v['w'] - $tw && $ty > 14 && $ty < $v['h'] - 14;
    foreach ($cities as $c) { // not on top of a city dot
      if (abs($c['x'] - $tx) < $tw / 2 + $v['dot'] + 3 && abs($c['y'] - $ty) < 8 + $v['dot'] + 3) $free = false;
    }
    if ($free) {
      $tag = ['x' => $tx, 'y' => $ty, 'w' => $tw];
      $taken[] = [$tx - $tw / 2, $ty - 8, $tx + $tw / 2, $ty + 8];
    }
    $roads[] = ['name' => $rd['name'], 'major' => $rd['major'], 'pts' => $pts, 'tag' => $tag];
  }

  // Labels: greedy — the home base first, then the big cities, then the rest.
  $rank  = array_flip(array_map('strtolower', ['Athens', 'Lawrenceville', 'Conyers', 'Monroe', 'Norcross', 'Covington', 'Winder', 'Stone Mountain', 'Snellville', 'Watkinsville', 'Loganville', 'Lithonia', 'Tucker', 'Dacula', 'Statham', 'Grayson', 'Lilburn', 'Auburn', 'Bogart', 'Bishop', 'Good Hope', 'Oxford']));
  $order = array_keys($cities);
  usort($order, function ($a, $b) use ($cities, $rank) {
    $ra = $cities[$a]['hq'] ? -1 : (isset($rank[strtolower($cities[$a]['name'])]) ? $rank[strtolower($cities[$a]['name'])] : 500 + $a);
    $rb = $cities[$b]['hq'] ? -1 : (isset($rank[strtolower($cities[$b]['name'])]) ? $rank[strtolower($cities[$b]['name'])] : 500 + $b);
    return $ra <=> $rb;
  });
  $d = $v['dot'];
  foreach ($cities as $c) $taken[] = [$c['x'] - $d - 2, $c['y'] - $d - 2, $c['x'] + $d + 2, $c['y'] + $d + 2];
  $hit = function ($r, $boxes) { // overlap area of rect $r with the boxes
    $sum = 0;
    foreach ($boxes as $q) {
      $w = min($r[2], $q[2]) - max($r[0], $q[0]); $h = min($r[3], $q[3]) - max($r[1], $q[1]);
      if ($w > 0 && $h > 0) $sum += $w * $h;
    }
    return $sum;
  };
  $fs = $v['fs']; $lh = round($fs + 9); $g = $d + 3;
  foreach ($order as $i) {
    $c    = $cities[$i];
    $text = $c['hq'] ? $c['name'] . ' · HQ' : $c['name'];
    $lw   = round((function_exists('mb_strlen') ? mb_strlen($text) : strlen($text)) * $fs * 0.6 + 18);
    $x = $c['x']; $y = $c['y'];
    $cand = [
      [$x - $lw / 2, $y + $g],            // below
      [$x - $lw / 2, $y - $g - $lh],      // above
      [$x + $g, $y - $lh / 2],            // right
      [$x - $g - $lw, $y - $lh / 2],      // left
      [$x + 1, $y + $g - 1], [$x - $lw - 1, $y + $g - 1], [$x + 1, $y - $g - $lh + 1], [$x - $lw - 1, $y - $g - $lh + 1],
    ];
    $own  = [$x - $d - 2, $y - $d - 2, $x + $d + 2, $y + $d + 2];
    $best = null; $bestHit = INF;
    foreach ($cand as $p) {
      $r = [$p[0] - 1.5, $p[1] - 1.5, $p[0] + $lw + 1.5, $p[1] + $lh + 1.5];
      if ($r[0] < 2 || $r[1] < 2 || $r[2] > $v['w'] - 2 || $r[3] > $v['h'] - 2) continue;
      $h = $hit($r, $taken) - $hit($r, [$own]); // its own dot is no obstacle
      if ($h < $bestHit) { $bestHit = $h; $best = $p; }
      if ($h <= 0) break;
    }
    if ($best === null || ($bestHit > 0 && !$v['all'] && !$c['hq'])) continue; // no room: the dot stays, the name is in the list
    $cities[$i]['label'] = ['x' => round($best[0], 1), 'y' => round($best[1], 1), 'w' => $lw, 'h' => $lh, 'text' => $text, 'clash' => $bestHit > 0];
    $taken[] = [$best[0], $best[1], $best[0] + $lw, $best[1] + $lh];
  }

  return $cache[$variant] = ['variant' => $variant, 'w' => $v['w'], 'h' => $v['h'], 'fs' => $fs, 'dot' => $d, 'cities' => $cities, 'blobs' => $blobs, 'roads' => $roads];
}

/** The coverage map as inline SVG ('' when there is nothing to draw). */
function hf_area_map_svg($variant = 'wide') {
  $m = hf_area_map_layout($variant);
  if (!$m) return '';

  $names = array_column($m['cities'], 'name');
  $aria  = sprintf(__('Service area map: %s.', 'hamersfix'), implode(', ', $names));
  $o  = '<svg class="map map--' . esc_attr($m['variant']) . '" viewBox="0 0 ' . $m['w'] . ' ' . $m['h'] . '" role="img" aria-label="' . esc_attr($aria) . '">';
  $o .= '<rect width="' . $m['w'] . '" height="' . $m['h'] . '" fill="#EFF1F3"/>';

  // region blobs — group opacity keeps fill + rounded stroke one flat shape
  foreach ($m['blobs'] as $b) {
    $n = count($b['pts']);
    $o .= '<g opacity=".22" fill="' . esc_attr($b['color']) . '" stroke="' . esc_attr($b['color']) . '" stroke-width="' . ($b['r'] * 2) . '" stroke-linejoin="round" stroke-linecap="round">';
    if ($n === 1) {
      $o .= '<circle cx="' . $b['pts'][0][0] . '" cy="' . $b['pts'][0][1] . '" r="' . $b['r'] . '" stroke="none"/>';
    } elseif ($n === 2) {
      $o .= '<line x1="' . $b['pts'][0][0] . '" y1="' . $b['pts'][0][1] . '" x2="' . $b['pts'][1][0] . '" y2="' . $b['pts'][1][1] . '"/>';
    } else {
      $o .= '<polygon points="' . implode(' ', array_map(function ($p) { return $p[0] . ',' . $p[1]; }, $b['pts'])) . '"/>';
    }
    $o .= '</g>';
  }

  // roads
  foreach ($m['roads'] as $rd) {
    $line = implode(' ', array_map(function ($p) { return $p[0] . ',' . $p[1]; }, $rd['pts']));
    $o .= '<polyline points="' . $line . '" fill="none" stroke="#B6BFCA" stroke-width="' . ($rd['major'] ? 5 : 3.5) . '" stroke-linecap="round" stroke-linejoin="round" opacity=".7"/>';
    if ($rd['major']) $o .= '<polyline points="' . $line . '" fill="none" stroke="#fff" stroke-width="1.6" stroke-dasharray="9,7" stroke-linecap="round" stroke-linejoin="round"/>';
  }
  foreach ($m['roads'] as $rd) {
    if (!$rd['tag']) continue;
    $t = $rd['tag'];
    $o .= '<rect x="' . round($t['x'] - $t['w'] / 2, 1) . '" y="' . ($t['y'] - 7.5) . '" width="' . $t['w'] . '" height="15" rx="3" fill="#EFF1F3"/>'
        . '<text x="' . $t['x'] . '" y="' . ($t['y'] + 3.6) . '" text-anchor="middle" font-family="IBM Plex Mono, monospace" font-size="10" font-weight="700" fill="#6B7682">' . esc_html($rd['name']) . '</text>';
  }

  // dots, then the name pills on top
  foreach ($m['cities'] as $c) {
    $o .= '<circle cx="' . $c['x'] . '" cy="' . $c['y'] . '" r="' . ($c['hq'] ? $m['dot'] + 1.4 : $m['dot']) . '" fill="' . esc_attr($c['color']) . '" stroke="#fff" stroke-width="' . ($c['hq'] ? 2 : 1.5) . '"/>';
  }
  $o .= '<g font-family="Public Sans, sans-serif" font-weight="700" font-size="' . $m['fs'] . '" fill="#fff" text-anchor="middle">';
  foreach ($m['cities'] as $c) {
    if (empty($c['label'])) continue;
    $l = $c['label'];
    $o .= '<rect x="' . $l['x'] . '" y="' . $l['y'] . '" width="' . $l['w'] . '" height="' . $l['h'] . '" rx="' . ($l['h'] / 2) . '" fill="' . ($c['hq'] ? '#062B57' : '#0B4F9A') . '"/>'
        . '<text x="' . round($l['x'] + $l['w'] / 2, 1) . '" y="' . round($l['y'] + $l['h'] / 2 + $m['fs'] * 0.35, 1) . '">' . esc_html($l['text']) . '</text>';
  }
  $o .= '</g></svg>';
  return $o;
}
