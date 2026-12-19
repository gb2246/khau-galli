<?php
// maps-lookup.php: reads the location out of a Google Maps link (used by the Suggest form)
require_once __DIR__ . '/partials/session.php';
require 'partials/helpers.php';
header('Content-Type: application/json');
if (!isset($_SESSION['user'])) { http_response_code(401); echo json_encode(['ok' => false]); exit(); }
$info = lookupMapsLink((string)($_GET['url'] ?? ''));
echo json_encode($info && $info['lat'] !== null ? ['ok' => true] + $info : ['ok' => false, 'name' => $info['name'] ?? null]);
