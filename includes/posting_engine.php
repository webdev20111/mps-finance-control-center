<?php
/** Accounting posting utility. Posting must be invoked inside the caller's workflow after approval.
 * It writes immutable journal lines and refuses unbalanced/zero/duplicate source postings.
 * This is a foundation utility, not yet wired to every document screen.
 */
function fc_post_journal(PDO $pdo, array $header, array $lines): int {
    if (empty($header['date']) || empty($header['reference']) || empty($header['description'])) throw new InvalidArgumentException('Journal header fields required.');
    if (count($lines) < 2) throw new InvalidArgumentException('At least two journal lines are required.');
    $debit=0.0; $credit=0.0;
    foreach ($lines as $line) {
        $account=(int)($line['account_id']??0); $d=round((float)($line['debit']??0),2); $c=round((float)($line['credit']??0),2);
        if ($account<1 || $d<0 || $c<0 || ($d>0 && $c>0) || ($d==0 && $c==0)) throw new InvalidArgumentException('Invalid journal line: use one positive debit or credit per line.');
        $debit += $d; $credit += $c;
    }
    if (round($debit,2) !== round($credit,2)) throw new InvalidArgumentException('Journal is not balanced. Debit total: '.number_format($debit,2).'; credit total: '.number_format($credit,2));
    $pdo->beginTransaction();
    try {
        $check=$pdo->prepare('SELECT id FROM journal_entries WHERE reference=? LIMIT 1'); $check->execute([$header['reference']]);
        if ($check->fetchColumn()) throw new RuntimeException('Journal reference already posted; duplicate posting blocked.');
        $ins=$pdo->prepare("INSERT INTO journal_entries(entry_date,reference,description,status,created_by) VALUES(?,?,?,'Posted',?)");
        $ins->execute([$header['date'],$header['reference'],$header['description'],$header['created_by']??($_SESSION['user_id']??null)]);
        $entry=(int)$pdo->lastInsertId();
        $li=$pdo->prepare('INSERT INTO journal_lines(entry_id,account_id,debit,credit,line_description) VALUES(?,?,?,?,?)');
        foreach($lines as $line) $li->execute([$entry,(int)$line['account_id'],round((float)($line['debit']??0),2),round((float)($line['credit']??0),2),$line['description']??null]);
        if (function_exists('audit')) audit($pdo,'Journal posted',$header['reference'].' | Dr '.number_format($debit,2).' Cr '.number_format($credit,2,));
        $pdo->commit(); return $entry;
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}
