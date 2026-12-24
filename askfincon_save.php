<?php
// Ask FinCon, step 2: save the records the person reviewed. Every record is checked again here.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/askfincon_lib.php';

header('Content-Type: application/json; charset=utf-8');

function afc_json(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    afc_json(405, ['error' => 'POST only.']);
}
if (empty($_SESSION['user_id'])) {
    afc_json(401, ['error' => 'Please log in again.']);
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['afc_csrf']) || !hash_equals($_SESSION['afc_csrf'], $token)) {
    afc_json(403, ['error' => 'Invalid request. Please reload the page.']);
}
$userId = (int)$_SESSION['user_id'];
$role = afc_user_role($pdo, $userId);
if ($role === null) {
    afc_json(403, ['error' => 'Your account is not active.']);
}
if (!afc_can_use_role($role)) {
    afc_json(403, ['error' => 'Your role can read data but cannot add records.']);
}

$input = json_decode(file_get_contents('php://input'), true);
$catalog = afc_catalog();
$key = (string)($input['module'] ?? '');
if (!isset($catalog[$key])) {
    afc_json(400, ['error' => 'Unknown module.']);
}
$list = $input['records'] ?? null;
if (!is_array($list) || !$list) {
    afc_json(400, ['error' => 'There is nothing to save.']);
}
if (count($list) > AFC_MAX_RECORDS) {
    afc_json(400, ['error' => 'Too many records (' . AFC_MAX_RECORDS . ' maximum at a time).']);
}
$cfg = $catalog[$key];
session_write_close();

$results = [];
$saved = 0;
$seen = [];
foreach ($list as $item) {
    $in = (is_array($item) && is_array($item['values'] ?? null)) ? $item['values'] : [];
    $r = afc_validate($pdo, $key, $cfg, $in);

    $rn = strtolower($r['values']['record_no'] ?? '');
    if ($rn !== '' && isset($seen[$rn])) {
        $r['errors']['record_no'] = 'This reference appears twice in the data.';
    }
    $seen[$rn] = true;

    if ($r['errors']) {
        $results[] = ['ok' => false, 'errors' => $r['errors'], 'warnings' => $r['warnings']];
        continue;
    }
    try {
        $created = afc_create_record($pdo, $key, $cfg, afc_flat_to_record($r['values']), $userId, 'via Ask FinCon');
        $results[] = ['ok' => true, 'id' => $created['id'], 'record_no' => $created['record_no']];
        $saved++;
    } catch (Throwable $e) {
        error_log('Ask FinCon save failed: ' . $e->getMessage());
        $results[] = ['ok' => false, 'errors' => ['_row' => 'This record could not be saved. Nothing was changed for it.'], 'warnings' => []];
    }
}

audit($pdo, 'ASK_FINCON_SAVE', "$key: saved $saved of " . count($list) . ' record(s)');
afc_json(200, ['ok' => true, 'saved' => $saved, 'total' => count($list), 'results' => $results]);
