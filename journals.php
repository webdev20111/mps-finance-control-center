<?php
require 'config.php';
require_once 'journal_lib.php';
require_login();
$pageTitle = 'Journal Entries';
$accounts = $pdo->query('SELECT id,code,name FROM accounts ORDER BY code')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $debits  = $_POST['debit'] ?? [];
    $credits = $_POST['credit'] ?? [];
    $ids     = $_POST['account_id'] ?? [];

    $lines = [];
    foreach ($ids as $i => $aid) {
        $lines[] = [
            'account_id' => $aid,
            'debit'      => $debits[$i] ?? 0,
            'credit'     => $credits[$i] ?? 0,
        ];
    }

    try {
        post_journal_entry(
            $pdo,
            (string)($_POST['entry_date'] ?? ''),
            (string)($_POST['reference'] ?? ''),
            (string)($_POST['description'] ?? ''),
            $lines,
            (int)$_SESSION['user_id']
        );
        audit($pdo, 'JOURNAL_POSTED', $_POST['reference']);
        header('Location:journals.php');
        exit;
    } catch (JournalException $e) {
        $err = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Journal save failed: ' . $e->getMessage());
        $err = 'Could not save journal entry. Please try again.';
    }
}
require 'includes/header.php';
?><div class="panel"><h2>New journal entry</h2><?php if(isset($err)):?><div class="notice"><?=h($err)?></div><?php endif?><form method="post"><div class="formgrid"><div class="field"><label>Date</label><input type="date" name="entry_date" value="<?=date('Y-m-d')?>" required></div><div class="field"><label>Reference</label><input name="reference" required placeholder="JV-2026-001"></div><div class="field"><label>Description</label><input name="description" required></div></div><h3>Entry lines (debit and credit must balance)</h3><div class="tablewrap"><table><thead><tr><th>Account</th><th>Debit (₹)</th><th>Credit (₹)</th></tr></thead><tbody><?php for($i=0;$i<4;$i++):?><tr><td><select name="account_id[]" required><option value="">Select account</option><?php foreach($accounts as $a):?><option value="<?=$a['id']?>"><?=h($a['code'].' · '.$a['name'])?></option><?php endforeach?></select></td><td><input type="number" name="debit[]" min="0" step="0.01" value="0"></td><td><input type="number" name="credit[]" min="0" step="0.01" value="0"></td></tr><?php endfor?></tbody></table></div><div class="form-actions"><button class="btn">Post Journal</button></div></form></div><div class="panel"><h2>Entry register</h2><div class="tablewrap"><table><tr><th>Date</th><th>Ref</th><th>Description</th><th>Status</th><th>Total</th></tr><?php foreach($pdo->query('SELECT je.*,SUM(jl.debit) total FROM journal_entries je JOIN journal_lines jl ON jl.entry_id=je.id GROUP BY je.id ORDER BY je.entry_date DESC,je.id DESC') as $r):?><tr><td><?=h($r['entry_date'])?></td><td><?=h($r['reference'])?></td><td><?=h($r['description'])?></td><td><span class="badge green"><?=h($r['status'])?></span></td><td><?=money($r['total'])?></td></tr><?php endforeach?></table></div></div><?php require 'includes/footer.php';?>
