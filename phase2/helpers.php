<?php
require_once __DIR__.'/../config.php';
require_login();
function fc_balances(PDO $pdo, ?string $from=null, ?string $to=null): array {
 $join='je.id=jl.entry_id AND je.status="Posted"';$params=[];
 if($from){$join.=' AND je.entry_date>=?';$params[]=$from;}if($to){$join.=' AND je.entry_date<=?';$params[]=$to;}
 $sql='SELECT a.id,a.code,a.name,a.type,a.subtype,a.normal_balance,COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.debit ELSE 0 END),0) debit,COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.credit ELSE 0 END),0) credit FROM accounts a LEFT JOIN journal_lines jl ON jl.account_id=a.id LEFT JOIN journal_entries je ON '.$join.' GROUP BY a.id ORDER BY a.code';
 $st=$pdo->prepare($sql);$st->execute($params);$rows=$st->fetchAll();
 foreach($rows as &$r){$r['net']=($r['normal_balance']==='Debit')?($r['debit']-$r['credit']):($r['credit']-$r['debit']);}unset($r);return $rows;
}
function fc_totals(array $rows): array { $t=['Asset'=>0,'Liability'=>0,'Equity'=>0,'Revenue'=>0,'Expense'=>0];foreach($rows as $r){$t[$r['type']]+=$r['net'];}return $t; }
function fc_page_start(string $title, string $description='') { global $pageTitle; $pageTitle=$title; require __DIR__.'/../includes/header.php'; if($description) echo '<div class="notice">'.h($description).'</div>'; }
function fc_table_rows(array $rows, string $type=null) { foreach($rows as $r){ if($type && $r['type']!==$type) continue; echo '<tr><td>'.h($r['code']).'</td><td><a href="../ledger.php?account='.(int)$r['id'].'">'.h($r['name']).'</a></td><td>'.h($r['subtype']).'</td><td class="num">'.money($r['net']).'</td></tr>'; } }
function fc_filter_form(string $from, string $to) { echo '<form class="panel datefilter" method="get"><div class="formgrid"><div class="field"><label>From date</label><input type="date" name="from" value="'.h($from).'" required></div><div class="field"><label>To date</label><input type="date" name="to" value="'.h($to).'" required></div></div><div class="form-actions"><button class="btn">Apply period</button><a class="btn secondary" href="'.h(basename($_SERVER['PHP_SELF'])).'">Reset</a></div></form>'; }
function fc_period(): array { $from=$_GET['from']??'2026-04-01';$to=$_GET['to']??'2026-04-30'; if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from))$from='2026-04-01';if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to))$to='2026-04-30';return [$from,$to]; }
?>
