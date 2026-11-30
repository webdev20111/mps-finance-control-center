
<?php
// MPS Finance Control Center
// TiDB Cloud - Render Configuration

$host = getenv('DB_HOST') ?: 'gateway01.us-west-2.prod.aws.tidbcloud.com';
$db   = getenv('DB_NAME') ?: 'mps_finance';
$user = getenv('DB_USER') ?: '4ZHZiavW5sxhGpq.root';
$pass = getenv('DB_PASS') ?: 'v2zw94OLMhRrsAFn';
$port = getenv('DB_PORT') ?: '4000';
$ca   = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';

try {
    if ($pass === '') {
        throw new RuntimeException('DB_PASS environment variable is missing.');
    }

    if (!is_readable($ca)) {
        throw new RuntimeException('TiDB CA certificate is missing or unreadable.');
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_SSL_CA => $ca,
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true
    ];

    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";

    $pdo = new PDO($dsn, $user, $pass, $options);

} catch (Throwable $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    die('Database connection failed. Please check the database configuration.');
}

// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Helper functions
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money($n) {
    return '₹' . number_format((float)$n, 2);
}

// Audit log
function audit($pdo, $action, $details = '') {
    if (isset($_SESSION['user_id'])) {
        $st = $pdo->prepare(
            'INSERT INTO audit_logs(user_id, action, details) VALUES(?,?,?)'
        );

        $st->execute([
            $_SESSION['user_id'],
            $action,
            $details
        ]);
    }
}

// Authentication
function require_login() {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

// Company configuration
function current_company() {
    return $_SESSION['company_id'] ?? 1;
}

