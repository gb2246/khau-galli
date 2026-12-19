<?php
// Small view helpers shared by every page
require_once __DIR__ . '/icons.php';

function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

function stars($rating, int $max = 5): string {
    $r = (int) round((float) $rating);
    $out = '<span class="stars-static" aria-label="' . e(number_format((float)$rating, 1)) . ' out of 5">';
    for ($i = 1; $i <= $max; $i++) $out .= $i <= $r ? icon('star') : '<span class="off">' . icon('star') . '</span>';
    return $out . '</span>';
}

function typeTag(string $type): string {
    $map = ['veg' => ['tag-veg', 'Veg'], 'nonveg' => ['tag-nonveg', 'Non-veg'], 'both' => ['tag-both', 'Veg & non-veg']];
    [$cls, $label] = $map[$type] ?? ['', ucfirst($type)];
    return '<span class="tag ' . $cls . '">' . $label . '</span>';
}

function requireLogin(): array {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (!isset($_SESSION['user'])) { header('Location: login.php'); exit(); }
    return $_SESSION['user'];
}

function initial(string $name): string { return e(mb_strtoupper(mb_substr($name, 0, 1))); }

// Google Maps link that opens the place in the Maps app or site (free, no API key)
function mapsLink(array $spot): string {
    $q = trim(($spot['name'] ?? '') . ', ' . ($spot['area'] ?? '') . ', Mumbai');
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q);
}

// CSRF protection for forms that change data
function csrf_token(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_ok(): bool { return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']); }

// ---------- diet tags ----------
const DIET_TAGS = ['jain' => 'Jain-friendly', 'vegan' => 'Vegan options', 'eggless' => 'Eggless'];

function cleanDietTags($input): string {
    $tags = is_array($input) ? $input : explode(',', (string)$input);
    return implode(',', array_values(array_intersect(array_keys(DIET_TAGS), array_map('trim', $tags))));
}
function dietTagsHtml(?string $csv): string {
    $out = '';
    foreach (array_filter(explode(',', (string)$csv)) as $t) {
        if (isset(DIET_TAGS[$t])) $out .= '<span class="tag tag-diet">' . DIET_TAGS[$t] . '</span>';
    }
    return $out;
}

// ---------- Google Maps links (free: we only read the link, no API) ----------
function isGoogleMapsHost(string $host): bool {
    $host = strtolower($host);
    return in_array($host, ['maps.app.goo.gl', 'goo.gl', 'g.co', 'maps.google.com', 'google.com', 'www.google.com', 'www.google.co.in', 'google.co.in', 'maps.google.co.in'], true);
}

// Short links (maps.app.goo.gl/...) redirect to the full link; follow them, but only to Google hosts.
function resolveMapsUrl(string $url): ?string {
    for ($hop = 0; $hop < 5; $hop++) {
        $p = parse_url($url);
        if (!$p || ($p['scheme'] ?? '') !== 'https' || !isGoogleMapsHost($p['host'] ?? '')) return null;
        $path = $p['path'] ?? '';
        if (str_contains($path, '/maps') || str_contains($url, '!3d') || preg_match('/[?&](q|query|ll|destination)=/', $url)) {
            if (!in_array($p['host'], ['maps.app.goo.gl', 'goo.gl', 'g.co'], true)) return $url;
        }
        if (!function_exists('curl_init')) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HEADER => true, CURLOPT_USERAGENT => 'KhauGalli/1.0']);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!$resp || $code < 300 || $code >= 400 || !preg_match('/^location:\s*(\S+)/mi', $resp, $m)) return $url;
        $url = trim($m[1]);
    }
    return null;
}

// Pulls coordinates (and the place name when present) out of a full Google Maps link.
function parseMapsUrl(string $url): ?array {
    $url = urldecode($url);
    $lat = $lng = null;
    if (preg_match('/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $url, $m)) { [$lat, $lng] = [$m[1], $m[2]]; }          // exact pin
    elseif (preg_match('/[?&](?:q|query|ll|destination|center)=(-?\d+\.\d+),\s*(-?\d+\.\d+)/', $url, $m)) { [$lat, $lng] = [$m[1], $m[2]]; }
    elseif (preg_match('/@(-?\d+\.\d+),(-?\d+\.\d+)/', $url, $m)) { [$lat, $lng] = [$m[1], $m[2]]; }          // map centre
    $name = null;
    if (preg_match('#/maps/place/([^/@]+)#', $url, $m)) $name = trim(str_replace('+', ' ', $m[1]));
    if ($lat === null && $name === null) return null;
    if ($lat !== null && (abs((float)$lat) > 90 || abs((float)$lng) > 180)) return null;
    return ['lat' => $lat !== null ? round((float)$lat, 6) : null, 'lng' => $lng !== null ? round((float)$lng, 6) : null, 'name' => $name];
}

function lookupMapsLink(string $url): ?array {
    $url = trim($url);
    if (!preg_match('#^https://#i', $url)) return null;
    $full = resolveMapsUrl($url);
    return $full ? parseMapsUrl($full) : null;
}

// ---------- walking route through several stops (a plain Google Maps link) ----------
function walkRouteUrl(array $spots): string {
    $pt = fn($s) => !empty($s['latitude']) ? $s['latitude'] . ',' . $s['longitude'] : $s['name'] . ', ' . ($s['area'] ?? '') . ', ' . ($s['city'] ?? 'Mumbai');
    $stops = array_values(array_map($pt, $spots));
    if (count($stops) < 2) return '';
    $url = 'https://www.google.com/maps/dir/?api=1&travelmode=walking&origin=' . rawurlencode($stops[0]) . '&destination=' . rawurlencode(end($stops));
    if (count($stops) > 2) $url .= '&waypoints=' . rawurlencode(implode('|', array_slice($stops, 1, -1)));
    return $url;
}
