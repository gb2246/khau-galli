<?php
// Database connection.
// On your Mac (XAMPP) the defaults below just work.
// On the live server, put the real details in config.local.php
// (copy config.local.example.php). That file is never committed to GitHub.
$cfg = ['host' => '127.0.0.1', 'user' => 'root', 'pass' => '', 'name' => 'bitebybite', 'port' => 3306];
if (is_file(__DIR__ . '/config.local.php')) {
    $cfg = array_merge($cfg, require __DIR__ . '/config.local.php');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['name'], (int)$cfg['port']);
    $conn->set_charset('utf8mb4');
    // Some hosts turn on ONLY_FULL_GROUP_BY, which our summary queries don't need. Switch it off for this connection.
    $conn->query("SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(REPLACE(@@SESSION.sql_mode, 'ONLY_FULL_GROUP_BY', ''), ',,', ','))");
} catch (mysqli_sql_exception $e) {
    error_log('Khau Galli DB connection failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Khau Galli can\'t reach its database right now. Please try again in a minute.');
}
unset($cfg);
