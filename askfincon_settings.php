<?php
// Ask FinCon settings: which AI engine answers (Ollama or Gemini). Everyone who can use Ask FinCon may look; only an Admin may change.
// API keys are NOT stored here: they come from environment variables or ai_keys.local.php.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/askfincon_lib.php';
require_once __DIR__ . '/ai_service.php';

header('Content-Type: application/json; charset=utf-8');

function afc_json(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id'])) {
    afc_json(401, ['error' => 'Please log in again.']);
}
$userId = (int)$_SESSION['user_id'];
$role = afc_user_role($pdo, $userId);
if ($role === null || !afc_can_use_role($role)) {
    afc_json(403, ['error' => 'Your role cannot open these settings.']);
}
$isAdmin = ($role === 'Admin');

function afc_settings_view(bool $isAdmin): array
{
    $source = (ai_setting('ai_provider') !== '') ? 'settings' : 'environment';
    return [
        'ok'            => true,
        'provider'      => ai_provider(),
        'source'        => $source,
        'ollama_model'  => ai_model_ollama(),
        'gemini_model'  => ai_model_gemini(),
        'gemini_key'    => (ai_env('GEMINI_API_KEY') !== ''),     // only whether a key exists, never the key
        'can_change'    => $isAdmin,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    afc_json(200, afc_settings_view($isAdmin));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    afc_json(405, ['error' => 'GET or POST only.']);
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['afc_csrf']) || !hash_equals($_SESSION['afc_csrf'], $token)) {
    afc_json(403, ['error' => 'Invalid request. Please reload the page.']);
}
if (!$isAdmin) {
    afc_json(403, ['error' => 'Only an Admin can change or test the AI engine.']);
}
$in = json_decode(file_get_contents('php://input'), true);
$action = (string)($in['action'] ?? '');
session_write_close();

if ($action === 'test') {
    $now = time();
    // light protection against button mashing (each test is a real AI call)
    $stamp = sys_get_temp_dir() . '/afc_test_' . $userId . '.stamp';
    if (is_file($stamp) && $now - (int)@filemtime($stamp) < 3) {
        afc_json(429, ['error' => 'Please wait a few seconds between tests.']);
    }
    @touch($stamp);
    $res = ai_test_connection();
    audit($pdo, 'AI_SETTINGS_TEST', ($res['ok'] ? 'ok' : 'failed') . ' ' . $res['provider'] . ' ' . $res['model']);
    afc_json(200, ['ok' => true, 'test' => $res]);
}

if ($action !== 'save') {
    afc_json(400, ['error' => 'Unknown action.']);
}

$provider = (string)($in['provider'] ?? '');
if (!in_array($provider, ['ollama', 'gemini'], true)) {
    afc_json(400, ['error' => 'Choose Ollama or Gemini.']);
}
$models = [];
foreach (['ollama_model', 'gemini_model'] as $mk) {
    $v = trim((string)($in[$mk] ?? ''));
    if ($v !== '' && !preg_match('/^[A-Za-z0-9._:\-\/]{1,80}$/', $v)) {
        afc_json(400, ['error' => 'A model name may only contain letters, numbers and . _ : - /']);
    }
    $models[$mk] = $v;
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_by INT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $put = $pdo->prepare('INSERT INTO app_settings(setting_key, setting_value, updated_by) VALUES(?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
    $del = $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?');
    $put->execute(['ai_provider', $provider, $userId]);
    foreach ($models as $mk => $v) {
        if ($v === '') {
            $del->execute([$mk]);               // empty = back to the default / environment value
        } else {
            $put->execute([$mk, $v, $userId]);
        }
    }
} catch (Throwable $e) {
    error_log('Ask FinCon settings save failed: ' . $e->getMessage());
    afc_json(500, ['error' => 'The settings could not be saved. The database user may not be allowed to create tables: run app_settings.sql in phpMyAdmin once.']);
}

ai_setting('ai_provider', true);                 // reload the cache so the answer shows the new values
audit($pdo, 'AI_SETTINGS_CHANGED', "provider=$provider ollama_model=" . ($models['ollama_model'] ?: 'default') . ' gemini_model=' . ($models['gemini_model'] ?: 'default'));
$view = afc_settings_view(true);
$view['saved'] = true;
afc_json(200, $view);
