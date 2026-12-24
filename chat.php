<?php
// AI chat endpoint. Receives one question (plus a little history), returns one answer as JSON.
// If the assistant prepared a journal entry, the reply also carries a preview of it.
require __DIR__ . '/config.php';
require __DIR__ . '/chat_tools.php';
require __DIR__ . '/chat_engine.php';
require __DIR__ . '/ai_service.php';

header('Content-Type: application/json; charset=utf-8');

function chat_json(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// 1. Must be a POST from a logged-in user
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    chat_json(405, ['error' => 'POST only.']);
}
if (empty($_SESSION['user_id'])) {
    chat_json(401, ['error' => 'Please log in again.']);
}

// 2. CSRF token (set by assistant.php)
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['chat_csrf']) || !hash_equals($_SESSION['chat_csrf'], $token)) {
    chat_json(403, ['error' => 'Invalid request. Please reload the page.']);
}

// 3. Rate limit: 10 questions per minute per session
$now  = time();
$hits = array_values(array_filter($_SESSION['chat_hits'] ?? [], fn($t) => $t > $now - 60));
if (count($hits) >= 10) {
    chat_json(429, ['error' => 'Too many questions. Please wait a minute.']);
}
$hits[] = $now;
$_SESSION['chat_hits'] = $hits;

// 4. Read and check the question
$input    = json_decode(file_get_contents('php://input'), true);
$question = trim((string)($input['message'] ?? ''));
if ($question === '') {
    chat_json(400, ['error' => 'Please type a question.']);
}
if (mb_strlen($question) > 500) {
    chat_json(400, ['error' => 'Question is too long (500 characters maximum).']);
}

// Earlier messages of the conversation: only plain user/assistant text, the last 6, trimmed
$history = [];
$rawHistory = is_array($input['history'] ?? null) ? $input['history'] : [];
foreach (array_slice($rawHistory, -6) as $h) {
    $r = is_array($h) ? ($h['role'] ?? '') : '';
    $c = is_array($h) ? trim((string)($h['content'] ?? '')) : '';
    if (in_array($r, ['user', 'assistant'], true) && $c !== '') {
        $history[] = ['role' => $r, 'content' => mb_substr($c, 0, 1000)];
    }
}

// 5. Role comes from the database, not from the browser
$userId = (int)$_SESSION['user_id'];
$st = $pdo->prepare('SELECT role FROM users WHERE id = ? AND active = 1');
$st->execute([$userId]);
$role = $st->fetchColumn();
if ($role === false) {
    chat_json(403, ['error' => 'Your account is not active.']);
}

// 6. Release the session lock so other pages are not blocked while the AI thinks
session_write_close();

try {
    $result = chat_answer($pdo, ['user_id' => $userId, 'role' => (string)$role], $question, 'ai_chat', $history);
} catch (Throwable $e) {
    error_log('Chat error: ' . $e->getMessage());
    chat_json(502, ['error' => 'The assistant is not available right now. The rest of the application is not affected.']);
}

// 7. If a journal entry was prepared, build its preview from the saved proposal
$proposal = null;
if (!empty($result['proposal_id'])) {
    $proposal = chat_proposal_preview($pdo, (int)$result['proposal_id'], $userId);
    if ($proposal) {
        $proposal['can_confirm'] = chat_can_confirm((string)$role);
        audit($pdo, 'AI_PROPOSAL', 'Proposal #' . $proposal['id'] . ' prepared: ' . $proposal['reference'] . ' total ' . $proposal['total']);
    }
}

// 8. Record the question in the audit log
audit($pdo, 'AI_CHAT', 'Q: ' . mb_substr($question, 0, 200) . ' | tools: ' . implode(',', $result['tools']));

chat_json(200, ['answer' => $result['answer'], 'proposal' => $proposal]);
