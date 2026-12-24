<?php
// AI assistant tools.
//  - READ tools only run SELECT queries.
//  - The WRITE tool (proposeJournalEntry) does NOT touch the ledger. It only saves a proposal.
//    A person must press Confirm (chat_action.php) before anything is posted.

if (!defined('AI_MAX_ENTRY_AMOUNT')) { define('AI_MAX_ENTRY_AMOUNT', 100000); }   // largest total per AI-proposed entry (rupees)
if (!defined('AI_PROPOSAL_TTL_MIN')) { define('AI_PROPOSAL_TTL_MIN', 15); }       // minutes a proposal stays valid
if (!defined('AI_MAX_DATE_DRIFT_DAYS')) { define('AI_MAX_DATE_DRIFT_DAYS', 90); } // entry date must be within this many days of today

// Tools the model is told about (name, description, parameters).
function chat_tool_definitions(): array
{
    return [
        [
            'type' => 'function',
            'function' => [
                'name' => 'getOpenExceptions',
                'description' => 'List reconciliation exceptions that are not resolved yet (status Open or In Progress). Returns the count, the total amount and the most urgent items.',
                'parameters' => ['type' => 'object', 'properties' => (object)[], 'required' => []],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'getTrialBalanceTotals',
                'description' => 'Total debit and total credit of all posted journal entries, and whether the books balance.',
                'parameters' => ['type' => 'object', 'properties' => (object)[], 'required' => []],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'getAccountBalance',
                'description' => 'Total debit, total credit and net balance of one account, found by its account code (for example 1000 for Main Bank Account).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'code' => ['type' => 'string', 'description' => 'The account code, for example 1100'],
                    ],
                    'required' => ['code'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'listAccounts',
                'description' => 'List the active accounts of the chart of accounts (code, name, type). Always call this before proposing a journal entry, so that real account codes are used.',
                'parameters' => ['type' => 'object', 'properties' => (object)[], 'required' => []],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'proposeJournalEntry',
                'description' => 'Prepare a journal entry for the user to review. This does NOT post anything: the user must confirm it on a preview card. Total debit must equal total credit. Use real account codes from listAccounts. Typical examples: an expense paid from the bank is Debit the expense account, Credit Main Bank Account (1000).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'description' => 'Entry date as YYYY-MM-DD. If the user gave no exact date, use today\'s date.'],
                        'description' => ['type' => 'string', 'description' => 'Short description, for example December office rent'],
                        'lines' => [
                            'type' => 'array',
                            'description' => 'Two or more lines. Each line has either a debit or a credit amount, never both.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'account_code' => ['type' => 'string', 'description' => 'Account code from listAccounts'],
                                    'debit' => ['type' => 'number', 'description' => 'Debit amount, or 0'],
                                    'credit' => ['type' => 'number', 'description' => 'Credit amount, or 0'],
                                ],
                                'required' => ['account_code', 'debit', 'credit'],
                            ],
                        ],
                    ],
                    'required' => ['description', 'lines'],
                ],
            ],
        ],
    ];
}

// Which tools each role may use. An unknown role gets no tools.
function chat_allowed_tools(string $role): array
{
    $read  = ['getOpenExceptions', 'getTrialBalanceTotals', 'getAccountBalance', 'listAccounts'];
    $write = ['proposeJournalEntry'];
    $map = [
        'Admin'      => array_merge($read, $write),
        'Accountant' => array_merge($read, $write),
        'CMA'        => $read,
        'Auditor'    => $read,
    ];
    return $map[$role] ?? [];
}

// Roles that may press Confirm on a proposal.
function chat_can_confirm(string $role): bool
{
    return in_array($role, ['Admin', 'Accountant'], true);
}

function chat_money($n): string
{
    return number_format((float)$n, 2, '.', '');
}

function ai_proposal_reference(string $date, int $id): string
{
    return 'AI-' . str_replace('-', '', $date) . '-P' . $id;
}

// ---------------------------------------------------------------- read tools

function tool_getOpenExceptions(PDO $pdo, array $args, array $ctx): array
{
    $sum = $pdo->query(
        "SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total
         FROM exceptions
         WHERE status IN ('Open', 'In Progress')"
    )->fetch();

    $rows = $pdo->query(
        "SELECT id, title, amount, priority, status, source_type, created_at
         FROM exceptions
         WHERE status IN ('Open', 'In Progress')
         ORDER BY FIELD(priority, 'High', 'Medium', 'Low'), created_at
         LIMIT 20"
    )->fetchAll();

    foreach ($rows as &$r) {
        $r['amount'] = chat_money($r['amount']);
    }
    unset($r);

    return [
        'open_count'   => (int)$sum['n'],
        'total_amount' => chat_money($sum['total']),
        'items'        => $rows,
    ];
}

function tool_getTrialBalanceTotals(PDO $pdo, array $args, array $ctx): array
{
    $row = $pdo->query(
        "SELECT COALESCE(SUM(jl.debit), 0)  AS total_debit,
                COALESCE(SUM(jl.credit), 0) AS total_credit,
                COUNT(DISTINCT jl.entry_id) AS entries
         FROM journal_lines jl
         JOIN journal_entries je ON je.id = jl.entry_id
         WHERE je.status = 'Posted'"
    )->fetch();

    $diff = round((float)$row['total_debit'] - (float)$row['total_credit'], 2);

    return [
        'total_debit'    => chat_money($row['total_debit']),
        'total_credit'   => chat_money($row['total_credit']),
        'difference'     => chat_money($diff),
        'balanced'       => ($diff == 0.0),
        'posted_entries' => (int)$row['entries'],
    ];
}

function tool_getAccountBalance(PDO $pdo, array $args, array $ctx): array
{
    $code = trim((string)($args['code'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9.\-]{1,20}$/', $code)) {
        return ['error' => 'Please give a valid account code, for example 1100.'];
    }

    $st = $pdo->prepare(
        "SELECT a.code, a.name, a.type, a.normal_balance,
                COALESCE(x.d, 0) AS total_debit,
                COALESCE(x.c, 0) AS total_credit
         FROM accounts a
         LEFT JOIN (
             SELECT jl.account_id, SUM(jl.debit) AS d, SUM(jl.credit) AS c
             FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.entry_id
             WHERE je.status = 'Posted'
             GROUP BY jl.account_id
         ) x ON x.account_id = a.id
         WHERE a.code = ?"
    );
    $st->execute([$code]);
    $row = $st->fetch();

    if (!$row) {
        return ['error' => "No account found with code $code."];
    }

    $net = round((float)$row['total_debit'] - (float)$row['total_credit'], 2);

    return [
        'code'         => $row['code'],
        'name'         => $row['name'],
        'type'         => $row['type'],
        'total_debit'  => chat_money($row['total_debit']),
        'total_credit' => chat_money($row['total_credit']),
        'net_balance'  => chat_money(abs($net)),
        'net_side'     => ($net >= 0) ? 'Debit' : 'Credit',
    ];
}

function tool_listAccounts(PDO $pdo, array $args, array $ctx): array
{
    $rows = $pdo->query(
        "SELECT code, name, type FROM accounts WHERE active = 1 ORDER BY code LIMIT 80"
    )->fetchAll();
    return ['accounts' => $rows];
}

// ---------------------------------------------------------------- write tool (proposal only)

function tool_proposeJournalEntry(PDO $pdo, array $args, array $ctx): array
{
    $desc = trim((string)($args['description'] ?? ''));
    if ($desc === '' || mb_strlen($desc) > 200) {
        return ['error' => 'A short description is needed (200 characters maximum).'];
    }

    $date = trim((string)($args['date'] ?? ''));
    if ($date === '') {
        $date = date('Y-m-d');
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        return ['error' => 'The date must be in YYYY-MM-DD format.'];
    }
    $drift = abs((int)(new DateTime('today'))->diff($dt)->format('%a'));
    if ($drift > AI_MAX_DATE_DRIFT_DAYS) {
        return ['error' => 'The date must be within ' . AI_MAX_DATE_DRIFT_DAYS . ' days of today.'];
    }

    $lines = $args['lines'] ?? [];
    if (is_string($lines)) {
        $lines = json_decode($lines, true);
    }
    if (!is_array($lines) || count($lines) < 2 || count($lines) > 6) {
        return ['error' => 'An entry needs between 2 and 6 lines.'];
    }

    // look up the accounts by code (active accounts only)
    $codes = [];
    foreach ($lines as $l) {
        $codes[] = trim((string)($l['account_code'] ?? ''));
    }
    $codes = array_values(array_unique($codes));
    $in = implode(',', array_fill(0, count($codes), '?'));
    $st = $pdo->prepare("SELECT id, code, name FROM accounts WHERE active = 1 AND code IN ($in)");
    $st->execute($codes);
    $byCode = [];
    foreach ($st->fetchAll() as $a) {
        $byCode[$a['code']] = $a;
    }

    $clean = [];
    $totalD = 0.0;
    $totalC = 0.0;
    foreach ($lines as $l) {
        $code = trim((string)($l['account_code'] ?? ''));
        if (!isset($byCode[$code])) {
            return ['error' => "Account code '$code' was not found. Call listAccounts and use a real code."];
        }
        $d = $l['debit'] ?? 0;
        $c = $l['credit'] ?? 0;
        if (!is_numeric($d) || !is_numeric($c)) {
            return ['error' => 'Debit and credit must be numbers.'];
        }
        $d = round((float)$d, 2);
        $c = round((float)$c, 2);
        if ($d < 0 || $c < 0) {
            return ['error' => 'Amounts cannot be negative.'];
        }
        if (($d > 0) === ($c > 0)) {
            return ['error' => 'Each line must have either a debit or a credit amount, not both and not neither.'];
        }
        $totalD += $d;
        $totalC += $c;
        $clean[] = [
            'account_id' => (int)$byCode[$code]['id'],
            'code'       => $code,
            'name'       => $byCode[$code]['name'],
            'debit'      => $d,
            'credit'     => $c,
        ];
    }

    if (abs($totalD - $totalC) >= 0.01) {
        return ['error' => 'Total debit (' . chat_money($totalD) . ') must equal total credit (' . chat_money($totalC) . ').'];
    }
    if ($totalD > AI_MAX_ENTRY_AMOUNT) {
        return ['error' => 'The assistant can only prepare entries up to ' . number_format(AI_MAX_ENTRY_AMOUNT) . ' rupees. Please use the Journal Entries page for larger amounts.'];
    }

    $payload = ['date' => $date, 'description' => $desc, 'lines' => $clean, 'total' => round($totalD, 2)];
    $ins = $pdo->prepare("INSERT INTO ai_proposals(user_id, kind, payload, status) VALUES(?, 'journal_entry', ?, 'Pending')");
    $ins->execute([(int)($ctx['user_id'] ?? 0), json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    $id = (int)$pdo->lastInsertId();

    return [
        'proposal_id' => $id,
        'status'      => 'WAITING_FOR_USER_CONFIRMATION',
        'reference'   => ai_proposal_reference($date, $id),
        'total'       => chat_money($totalD),
        'note'        => 'NOTHING HAS BEEN POSTED. The user must press Confirm on the preview card shown under your reply.',
    ];
}

// Builds what the preview card shows. Comes from the saved proposal, never from the model's words.
function chat_proposal_preview(PDO $pdo, int $id, int $userId): ?array
{
    $st = $pdo->prepare("SELECT id, kind, payload, status, created_at FROM ai_proposals WHERE id = ? AND user_id = ?");
    $st->execute([$id, $userId]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $p = json_decode($row['payload'], true);
    if (!is_array($p)) {
        return null;
    }
    $lines = [];
    foreach ($p['lines'] as $l) {
        $lines[] = [
            'code'   => $l['code'],
            'name'   => $l['name'],
            'debit'  => chat_money($l['debit']),
            'credit' => chat_money($l['credit']),
        ];
    }
    return [
        'id'          => (int)$row['id'],
        'status'      => $row['status'],
        'date'        => $p['date'],
        'reference'   => ai_proposal_reference($p['date'], (int)$row['id']),
        'description' => $p['description'],
        'lines'       => $lines,
        'total'       => chat_money($p['total']),
        'valid_for_minutes' => AI_PROPOSAL_TTL_MIN,
    ];
}

// ---------------------------------------------------------------- the only way a tool request is run

function chat_run_tool(PDO $pdo, string $name, array $args, array $ctx): array
{
    $role = (string)($ctx['role'] ?? '');
    if (!in_array($name, chat_allowed_tools($role), true)) {
        return ['error' => 'This tool is not available for your role.'];
    }

    $handlers = [
        'getOpenExceptions'     => 'tool_getOpenExceptions',
        'getTrialBalanceTotals' => 'tool_getTrialBalanceTotals',
        'getAccountBalance'     => 'tool_getAccountBalance',
        'listAccounts'          => 'tool_listAccounts',
        'proposeJournalEntry'   => 'tool_proposeJournalEntry',
    ];

    if (!isset($handlers[$name])) {
        return ['error' => 'Unknown tool.'];
    }

    try {
        return $handlers[$name]($pdo, $args, $ctx);
    } catch (Throwable $e) {
        error_log('Chat tool failed (' . $name . '): ' . $e->getMessage());
        return ['error' => 'The request could not be completed right now.'];
    }
}
