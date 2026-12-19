<?php
// partials/top.php: opens the page. Set $pageTitle and $activeNav before including.
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$pageTitle = $pageTitle ?? 'Khau Galli';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle) ?> · Khau Galli</title>
<meta name="description" content="Khau Galli: street-food trails across India, one bite at a time.">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🍢</text></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Shrikhand&family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,600;12..96,700;12..96,800&family=Yatra+One&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/khau.css">
</head>
<body>
<?php require_once __DIR__ . '/helpers.php'; include __DIR__ . '/../header.php'; ?>
