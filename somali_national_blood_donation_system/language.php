<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $_SESSION['lang'] = ($_POST['lang'] ?? 'en') === 'so' ? 'so' : 'en';
}

$ref = $_SERVER['HTTP_REFERER'] ?? 'index.php';
$host = $_SERVER['HTTP_HOST'] ?? '';
$parsed = parse_url($ref);
if (!empty($parsed['host']) && $parsed['host'] !== $host) {
    $ref = 'index.php';
}
go($ref);
