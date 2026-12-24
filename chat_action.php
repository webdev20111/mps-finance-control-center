<?php
// Confirm or reject an AI proposal. Only a person's button click reaches this file.
// Posting goes through post_journal_entry(), the same rules as the Journal Entries page.
require __DIR__ . '/config.php';
require __DIR__ . '/journal_lib.php';
require __DIR__ . '/chat_tools.php';

header('Content-Type: application/json; charset=utf-8');

function action_json(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    action_json(405, ['error' => 'POST only.']);
}
if (empty($_SESSION['user_id'])) {
    action_json(401, ['error' => 'Please log in again.']);
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['chat_csrf']) || !hash_equals($_SESSION['chat_csrf'], $token)) {
    action_json(403, ['error' => 'Invalid request. Please reload the page.']);
}

$input    = json_decode(file_get_contents('php://input'), true);
$id       = (int)($input['proposal_id'] ?? 0);
$decision = (string)($input['decision'] ?? '');
if ($id <= 0 || !in_array($decision, ['confirm', 'reject'], true)) {
    action_json(400, ['error' => 'Invalid request.']);
}

$userId = (int)$_SESSION['user_id'];
$st = $pdo->prepare('SELECT role FROM users WHERE id = ? AND active = 1');
$st->execute([$userId]);
$role = $st->fetchColumn();
if ($role === false) {
    action_json(403, ['error' => 'Your account is not active.']);
}
session_write_close();

// ---- Reject
if ($decision === 'reject') {
    $u = $pdo->prepare("UPDATE ai_proposals SET status = 'Rejected', decided_at = NOW() WHERE id = ? AND user_id = ? AND status = 'Pending'");
    $u->execute([$id, $userId]);
    if ($u->rowCount() !== 1) {
        action_json(409, ['error' => 'This proposal is no longer pending.']);
    }
    audit($pdo, 'AI_PROPOSAL_REJECTED', 'Proposal #' . $id);
    action_json(200, ['ok' => true, 'message' => 'Rejected. Nothing was posted.']);
}

// ---- Confirm
if (!chat_can_confirm((string)$role)) {
    action_json(403, ['error' => 'Your role cannot post journal entries.']);
}

// Claim the proposal in one step: only one click can win, and only while it is fresh.
$claim = $pdo->prepare(
    "UPDATE ai_proposals SET status = 'Confirmed', decided_at = NOW()
     WHERE id = ? AND user_id = ? AND status = 'Pending'
       AND created_at >= (NOW() - INTERVAL " . (int)AI_PROPOSAL_TTL_MIN . " MINUTE)"
);
$claim->execute([$id, $userId]);
if ($claim->rowCount() !== 1) {
    $chk = $pdo->prepare('SELECT status FROM ai_proposals WHERE id = ? AND user_id = ?');
    $chk->execute([$id, $userId]);
    $status = $chk->fetchColumn();
    if ($status === 'Pending') {
        $pdo->prepare("UPDATE ai_proposals SET status = 'Expired', decided_at = NOW() WHERE id = ? AND status = 'Pending'")->execute([$id]);
        action_json(410, ['error' => 'This proposal expired. Please ask the assistant again.']);
    }
    action_json(409, ['error' => 'This proposal is no longer pending.']);
}

$row = $pdo->prepare('SELECT payload FROM ai_proposals WHERE id = ? AND user_id = ?');
$row->execute([$id, $userId]);
$p = json_decode((string)$row->fetchColumn(), true);

try {
    if (!is_array($p) || empty($p['lines'])) {
        throw new JournalException('The proposal data is not valid.');
    }
    $reference = ai_proposal_reference($p['date'], $id);
    $entryId = post_journal_entry($pdo, $p['date'], $reference, $p['description'], $p['lines'], $userId);

    $pdo->prepare('UPDATE ai_proposals SET result_ref = ? WHERE id = ?')->execute([(string)$entryId, $id]);
    audit($pdo, 'JOURNAL_POSTED', $reference . ' (AI proposal #' . $id . ', confirmed by user)');
    action_json(200, ['ok' => true, 'message' => 'Posted journal entry ' . $reference . '.', 'entry_id' => $entryId]);
} catch (JournalException $e) {
    $pdo->prepare("UPDATE ai_proposals SET status = 'Failed' WHERE id = ?")->execute([$id]);
    audit($pdo, 'AI_PROPOSAL_FAILED', 'Proposal #' . $id . ': ' . $e->getMessage());
    action_json(422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('AI proposal post failed: ' . $e->getMessage());
    $pdo->prepare("UPDATE ai_proposals SET status = 'Failed' WHERE id = ?")->execute([$id]);
    audit($pdo, 'AI_PROPOSAL_FAILED', 'Proposal #' . $id . ' could not be posted');
    action_json(500, ['error' => 'The entry could not be posted. Nothing was changed.']);
}
