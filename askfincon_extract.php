<?php
// Ask FinCon, step 1: read the text or file and return records for the person to REVIEW. Nothing is saved here.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/askfincon_lib.php';
require_once __DIR__ . '/askfincon_files.php';
require_once __DIR__ . '/ai_service.php';

header('Content-Type: application/json; charset=utf-8');

function afc_json(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- who may call this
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

// ---- rate limit: 10 requests per minute per session
$now = time();
$hits = array_values(array_filter($_SESSION['afc_hits'] ?? [], fn($t) => $t > $now - 60));
if (count($hits) >= 10) {
    afc_json(429, ['error' => 'Too many requests. Please wait a minute.']);
}
$hits[] = $now;
$_SESSION['afc_hits'] = $hits;

// ---- what was asked
$catalog = afc_catalog();
$key = (string)($_POST['module'] ?? '');
if (!isset($catalog[$key])) {
    afc_json(400, ['error' => 'Please choose a module first.']);
}
$cfg = $catalog[$key];
[$group, $label, , $statuses] = $cfg;
$fields = afc_fields($cfg);

$text = trim((string)($_POST['text'] ?? ''));
$hasFile = isset($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE;
$mode = (($_POST['mode'] ?? 'create') === 'edit') ? 'edit' : 'create';   // edit = the text describes changes to one existing record
$editId = (int)($_POST['edit_id'] ?? 0);
$live = (($_POST['live'] ?? '') === '1');                                  // the agent will type the values into the page form
if ($text === '' && !$hasFile) {
    afc_json(400, ['error' => 'Type or paste some text, or choose a file.']);
}
if ($text !== '' && $hasFile) {
    afc_json(400, ['error' => 'Please give either text or a file, not both.']);
}
if ($mode === 'edit') {
    if ($hasFile) {
        afc_json(400, ['error' => 'To change a record, type what you want to change. Files are only for new records.']);
    }
    if ($editId <= 0 || !afc_load_record($pdo, $key, $editId)) {
        afc_json(404, ['error' => 'That record was not found in this module.']);
    }
}

session_write_close();   // do not block other pages while we read the file or wait for the AI

$notes = [];
$flat = [];             // records as flat "field id => value"
$sourceText = '';       // text the values must come from (used to check the AI did not invent anything)
$viaAi = false;

try {
    if ($hasFile) {
        $f = $_FILES['file'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            afc_json(400, ['error' => 'The file could not be uploaded. Please try again.']);
        }
        if ($f['size'] > AFC_MAX_FILE_BYTES) {
            afc_json(400, ['error' => 'The file is too large (2 MB maximum).']);
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            afc_json(400, ['error' => 'Invalid upload.']);
        }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'docx', 'csv', 'txt'], true)) {
            afc_json(400, ['error' => 'Please use an Excel (.xlsx), Word (.docx), CSV or text file.']);
        }
        if (in_array($ext, ['xlsx', 'docx'], true) && file_get_contents($f['tmp_name'], false, null, 0, 2) !== 'PK') {
            afc_json(400, ['error' => 'This does not look like a real ' . strtoupper($ext) . ' file.']);
        }

        if ($ext === 'xlsx') {
            $sheets = afc_read_xlsx($f['tmp_name'], true);
            $res = afc_records_from_xlsx_sheets($sheets, $fields);
            $flat = $res['records'];
            $notes = array_merge($notes, $res['notes']);
            $sourceText = $res['sourceText'];
        } elseif ($ext === 'csv') {
            $rows = afc_read_csv($f['tmp_name']);
            $t = afc_records_from_table($rows, $fields);
            if ($t) {
                $flat = $t['records'];
                $notes[] = 'Read ' . count($flat) . ' row(s) from the CSV file and matched ' . $t['matched'] . ' column(s) to fields.';
                if ($t['ignored']) {
                    $notes[] = 'These columns did not match any field and were ignored: ' . implode(', ', $t['ignored']) . '.';
                }
            } else {
                $lines = array_map(fn($r) => implode(' | ', $r), $rows);
                $sourceText = implode("\n", $lines);
                $notes[] = 'The column headings did not match this module, so I read the sheet as text.';
            }
        } elseif ($ext === 'docx') {
            $doc = afc_read_docx($f['tmp_name']);
            foreach ($doc['tables'] as $tbl) {
                $t = afc_records_from_table($tbl, $fields);
                if ($t) {
                    $flat = array_merge($flat, $t['records']);
                    $notes[] = 'Read a table with ' . count($t['records']) . ' row(s) from the Word file and matched ' . $t['matched'] . ' column(s).';
                    if ($t['ignored']) {
                        $notes[] = 'Ignored columns: ' . implode(', ', $t['ignored']) . '.';
                    }
                }
            }
            if (!$flat) {
                $sourceText = $doc['text'];
                $notes[] = 'No matching table found, so I read the Word text.';
            }
        } else {
            $sourceText = afc_read_txt($f['tmp_name']);
        }
    } else {
        $sourceText = $text;
    }

    // ---- use the fixed-order fast path for delimited text, then fall back to AI.
    if (!$flat && $sourceText !== '') {
        if (mb_strlen($sourceText) > AFC_MAX_TEXT_CHARS) {
            afc_json(400, ['error' => 'There is too much text (' . AFC_MAX_TEXT_CHARS . ' characters maximum). Please split it into smaller parts.']);
        }
        $delimitedRecords = ($mode === 'edit') ? null : afc_records_from_semicolon_text($sourceText, $fields);
        if ($delimitedRecords !== null) {
            $flat = $delimitedRecords;
            $notes[] = 'Read ' . count($flat) . ' semicolon-separated record(s) directly without an AI request.';
        }
    }

    // ---- text path: ask the model to fill fields when the input is not structured.
    if (!$flat && $sourceText !== '') {
        $json = ai_json(afc_ai_messages($label, $fields, $statuses, $sourceText, $mode));
        $flat = afc_records_from_ai($json, $fields);
        $viaAi = true;
        $notes[] = 'The AI read the text and filled the fields. Please check every value.';
    }
} catch (RuntimeException $e) {
    error_log('Ask FinCon extract failed: ' . $e->getMessage());
    $msg = $e->getMessage();
    $safe = (strpos($msg, 'AI ') === 0) ? 'The AI is not available right now. You can still add records with the form on the page.' : $msg;
    afc_json(($safe === $msg) ? 422 : 502, ['error' => $safe]);
} catch (Throwable $e) {
    error_log('Ask FinCon extract failed: ' . $e->getMessage());
    afc_json(500, ['error' => 'Something went wrong while reading the data.']);
}

// ---- check every record
if (count($flat) > AFC_MAX_RECORDS) {
    $notes[] = 'Only the first ' . AFC_MAX_RECORDS . ' records are shown. Upload the rest again afterwards.';
    $flat = array_slice($flat, 0, AFC_MAX_RECORDS);
}

$records = [];
$seen = [];
foreach ($flat as $in) {
    $nonEmpty = array_filter($in, fn($v) => trim((string)$v) !== '');
    if (!$nonEmpty) {
        continue;                                  // skip blank rows
    }
    $r = afc_validate($pdo, $key, $cfg, $in, $mode === 'edit' ? $editId : null);
    // which fields the data really contained (the live-fill agent types only these)
    $r['provided'] = array_values(array_keys(array_filter($in, fn($v) => trim((string)$v) !== '')));

    if ($viaAi) {                                   // the AI must not invent values: check they are in the source
        foreach ($fields as $fd) {
            $id = $fd['id'];
            // check what the AI actually said (not a value the code calculated, like Difference) and keep any warning already set
            if ($fd['type'] === 'text' && $id !== 'p:Difference' && ($r['values'][$id] ?? '') !== '' && isset($in[$id]) && $in[$id] !== ''
                && !afc_in_source((string)$in[$id], $sourceText) && !isset($r['errors'][$id]) && !isset($r['warnings'][$id])) {
                $r['warnings'][$id] = 'This value was not found in your text. Please check it.';
            }
        }
    }

    $rn = strtolower($r['values']['record_no'] ?? '');
    if ($rn !== '') {
        if (isset($seen[$rn])) {
            $r['errors']['record_no'] = 'This reference appears twice in the data.';
        }
        $seen[$rn] = true;
    }
    $records[] = $r;
}

if (!$records) {
    $notes[] = 'I could not find any records in this data.';
}

audit($pdo, 'ASK_FINCON_EXTRACT', "$key: " . count($records) . ' record(s) read from ' . ($hasFile ? 'file' : 'text') . ($viaAi ? ' via AI' : '') . ($live ? " [live fill, $mode" . ($mode === 'edit' ? " #$editId" : '') . ']' : ''));

afc_json(200, [
    'ok'      => true,
    'module'  => ['key' => $key, 'label' => $label, 'group' => $group],
    'fields'  => $fields,
    'records' => $records,
    'notes'   => $notes,
]);
