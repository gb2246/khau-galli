<?php
// ─── Database Configuration ───────────────────────────────────
// MAMP (Mac) defaults:  user root, password root, port 8889
// XAMPP defaults:       user root, password '' (empty), port 3306
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', 'root');
define('DB_NAME', 'bitebybite');
define('DB_PORT', 8889);

// ─── Create Connection ────────────────────────────────────────
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

// ─── Check Connection ─────────────────────────────────────────
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");
?>
