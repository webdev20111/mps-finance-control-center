<?php
// Shared journal posting rules.
// Used by the Journal Entries page (journals.php) AND by the AI agent's Confirm step (chat_action.php),
// so both go through exactly the same checks.

class JournalException extends RuntimeException {}   // message is safe to show to the user

// Keep only filled lines and normalise the numbers.
function journal_clean_lines(array $lines): array
{
    $clean = [];
    foreach ($lines as $l) {
        $aid = (int)($l['account_id'] ?? 0);
        $d = round((float)($l['debit'] ?? 0), 2);
        $c = round((float)($l['credit'] ?? 0), 2);
        if ($d == 0.0 && $c == 0.0) {
            continue;                      // empty form rows are ignored
        }
        $clean[] = ['account_id' => $aid, 'debit' => $d, 'credit' => $c];
    }
    return $clean;
}

// Throws JournalException when the entry breaks a rule. Returns the cleaned lines.
function journal_validate(PDO $pdo, string $date, string $reference, string $description, array $lines): array
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        throw new JournalException('Please enter a valid date.');
    }
    $reference = trim($reference);
    if ($reference === '' || mb_strlen($reference) > 40) {
        throw new JournalException('Reference is required (40 characters maximum).');
    }
    $description = trim($description);
    if ($description === '' || mb_strlen($description) > 255) {
        throw new JournalException('Description is required (255 characters maximum).');
    }

    $lines = journal_clean_lines($lines);
    $totalD = 0.0;
    $totalC = 0.0;
    foreach ($lines as $l) {
        if ($l['account_id'] <= 0) {
            throw new JournalException('Every line needs an account.');
        }
        if ($l['debit'] < 0 || $l['credit'] < 0) {
            throw new JournalException('Amounts cannot be negative.');
        }
        if ($l['debit'] > 0 && $l['credit'] > 0) {
            throw new JournalException('A line cannot have both a debit and a credit.');
        }
        $totalD += $l['debit'];
        $totalC += $l['credit'];
    }

    if (count($lines) < 2 || abs($totalD - $totalC) >= 0.01 || $totalD <= 0) {
        throw new JournalException('Journal entry must have at least two lines and total debits must equal credits.');
    }

    // every account must exist
    $ids = array_values(array_unique(array_column($lines, 'account_id')));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT COUNT(*) FROM accounts WHERE id IN ($in)");
    $st->execute($ids);
    if ((int)$st->fetchColumn() !== count($ids)) {
        throw new JournalException('One of the selected accounts does not exist.');
    }

    return $lines;
}

// Validates and saves one journal entry. Returns the new entry id.
function post_journal_entry(PDO $pdo, string $date, string $reference, string $description, array $lines, int $userId, string $status = 'Posted'): int
{
    if (!in_array($status, ['Posted', 'Draft'], true)) {
        throw new JournalException('Invalid status.');
    }
    $lines = journal_validate($pdo, $date, $reference, $description, $lines);
    $reference = trim($reference);
    $description = trim($description);

    $eid = 0;
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        $st = $pdo->prepare('INSERT INTO journal_entries(entry_date,reference,description,status,created_by) VALUES(?,?,?,?,?)');
        $st->execute([$date, $reference, $description, $status, $userId]);
        $eid = (int)$pdo->lastInsertId();

        $ln = $pdo->prepare('INSERT INTO journal_lines(entry_id,account_id,debit,credit,line_description) VALUES(?,?,?,?,?)');
        foreach ($lines as $l) {
            $ln->execute([$eid, $l['account_id'], $l['debit'], $l['credit'], $description]);
        }
        if ($own) {
            $pdo->commit();
        }
        return $eid;
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($eid > 0) {
            // MyISAM tables ignore rollback, so remove anything that was already written
            try {
                $pdo->prepare('DELETE FROM journal_lines WHERE entry_id = ?')->execute([$eid]);
                $pdo->prepare('DELETE FROM journal_entries WHERE id = ?')->execute([$eid]);
            } catch (Throwable $e2) {
                error_log('Journal cleanup failed: ' . $e2->getMessage());
            }
        }
        throw $e;
    }
}
