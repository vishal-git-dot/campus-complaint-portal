<?php
// Database configuration
$host = 'localhost';
$db   = 'campus_complaint_portal';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

// Application constants
define('COLLEGE_EMAIL_DOMAIN', '@campus.edu');
define('SLA_HOURS', [
    'Critical' => 24,
    'High'     => 48,
    'Medium'   => 96,
    'Low'      => 168,
]);
define('ASSET_REPLACEMENT_COMPLAINT_THRESHOLD', 3);
define('ASSET_REPLACEMENT_DAYS', 90);
define('ANONYMOUS_REPORTER_SALT', 'campuscare_anon_v3_9f4a2c7e');

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed. Check config.php and make sure MySQL is running.');
}

if (session_status() === PHP_SESSION_NONE) session_start();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        exit('Invalid CSRF token. Please refresh the page and try again.');
    }
}
?>