

<?php
// InfinityFree Database Configuration

$host = 'sql210.infinityfree.com';
$db   = 'if0_42337878_fincontrol_enterprise';
$user = 'if0_42337878';
$pass = '9pmDnxnQdm9rb';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

} catch (PDOException $e) {
    die('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money($n) {
    return '₹' . number_format((float)$n, 2);
}

function audit($pdo, $action, $details = '') {
    if (isset($_SESSION['user_id'])) {
        $st = $pdo->prepare(
            'INSERT INTO audit_logs(user_id, action, details) VALUES(?,?,?)'
        );
        $st->execute([$_SESSION['user_id'], $action, $details]);
    }
}

function require_login() {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function current_company() {
    return $_SESSION['company_id'] ?? 1;
}
?>
