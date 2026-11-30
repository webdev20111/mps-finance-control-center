<?php
require_once 'config.php'; require_login(); $catalog=require 'modules_catalog.php';
$key=$_GET['module']??$_POST['module']??''; if(!isset($catalog[$key])){http_response_code(404);die('Unknown module. <a href="modules.php">Back to modules</a>');}
$cfg=$catalog[$key]; [$group,$label,$fields,$statuses]=$cfg;
if(empty($_SESSION['fc_csrf'])) $_SESSION['fc_csrf']=bin2hex(random_bytes(32)); $csrf=$_SESSION['fc_csrf']; $notice='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($csrf,(string)($_POST['csrf']??''))){http_response_code(403);die('Invalid form token. Refresh and retry.');}
 if(isset($_POST['status_action'])){
  $id=(int)($_POST['record_id']??0); $newStatus=trim($_POST['status_action']); if(in_array($newStatus,$statuses,true)){
   $st=$pdo->prepare('SELECT status FROM finance_records WHERE id=? AND module_key=?');$st->execute([$id,$key]);$old=$st->fetchColumn();
   if($old!==false){$pdo->beginTransaction();$u=$pdo->prepare('UPDATE finance_records SET status=? WHERE id=? AND module_key=?');$u->execute([$newStatus,$id,$key]);$ev=$pdo->prepare('INSERT INTO finance_workflow_events(record_id,action,from_status,to_status,remarks,performed_by) VALUES(?,?,?,?,?,?)');$ev->execute([$id,'Status Change',$old,$newStatus,trim($_POST['remarks']??''),$_SESSION['user_id']??null]);$pdo->commit();audit($pdo,'Module status change',"$key #$id: $old -> $newStatus");$notice='Status updated.';}
  }
 } else {
  $recNo=trim($_POST['record_no']??''); if($recNo==='') $recNo=strtoupper(substr($key,0,3)).'-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(2)));
  $title=trim($_POST['title']??''); if($title==='')$title=$label.' entry'; $payload=[]; foreach(($fields['payload']??[]) as $pfield){$payload[$pfield]=trim($_POST['payload'][$pfield]??'');}
  $date=$_POST['record_date']??null; $date=$date?:null; $due=$_POST['due_date']??null; $due=$due?:null;
  $status=trim($_POST['status']??'Draft'); if(!in_array($status,$statuses,true))$status=$statuses[0];
  $insert=$pdo->prepare('INSERT INTO finance_records(module_key,record_no,record_date,party_name,title,amount,tax_amount,status,due_date,payload,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
  $insert->execute([$key,$recNo,$date,trim($_POST['party_name']??''),$title,(float)($_POST['amount']??0),(float)($_POST['tax_amount']??0),$status,$due,json_encode($payload,JSON_UNESCAPED_UNICODE),$_SESSION['user_id']??null]);$newId=(int)$pdo->lastInsertId();
  $ev=$pdo->prepare('INSERT INTO finance_workflow_events(record_id,action,from_status,to_status,remarks,performed_by) VALUES(?,?,?,?,?,?)');$ev->execute([$newId,'Created',null,$status,'Record created',$_SESSION['user_id']??null]);audit($pdo,'Create module record',"$key $recNo");$notice='Record created successfully.';
 }
}
$search=trim($_GET['q']??''); $sql='SELECT * FROM finance_records WHERE module_key=?';$params=[$key]; if($search!==''){$sql.=' AND (record_no LIKE ? OR party_name LIKE ? OR title LIKE ?)';$params[]='%'.$search.'%';$params[]='%'.$search.'%';$params[]='%'.$search.'%';}$sql.=' ORDER BY record_date DESC,id DESC LIMIT 200';$st=$pdo->prepare($sql);$st->execute($params);$rows=$st->fetchAll();
$pageTitle=$label; require 'includes/header.php';
?>
<style>.fc-module{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-bottom:18px}.fc-formgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}.fc-module input,.fc-module select,.fc-module textarea{width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:7px}.fc-module label{font-size:13px;color:#475569;font-weight:600}.fc-module button{padding:8px 12px;border:0;border-radius:7px;background:#1f3a5b;color:#fff;cursor:pointer}.fc-table{width:100%;border-collapse:collapse;overflow:auto}.fc-table th,.fc-table td{padding:9px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}.fc-table th{background:#f8fafc;font-size:12px}.fc-status{display:inline-block;background:#edf2f7;border-radius:20px;padding:4px 8px;font-size:12px}.fc-scroll{overflow-x:auto}</style>
<div style="margin-bottom:12px"><a href="modules">← All modules</a> · <?=h($group)?></div>
<?php if($notice): ?><div class="fc-module" style="border-color:#9bd2aa;color:#166534"><?=h($notice)?></div><?php endif ?>
<div class="fc-module"><h2>Create <?=h($label)?> Record</h2><form method="post"><input type="hidden" name="module" value="<?=h($key)?>"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><div class="fc-formgrid">
<?php foreach($fields as $name=>$fieldLabel): if($name==='payload')continue; ?><div><label><?=h($fieldLabel)?></label><input name="<?=h($name)?>" <?=in_array($name,['record_date','due_date'])?'type="date"':''?> <?=in_array($name,['amount','tax_amount'])?'type="number" step="0.01"':''?> <?=($name==='title'||$name==='record_no')?'required':''?>></div><?php endforeach ?>
<div><label>Initial Status</label><select name="status"><?php foreach($statuses as $s):?><option><?=h($s)?></option><?php endforeach?></select></div>
<?php foreach(($fields['payload']??[]) as $pf):?><div><label><?=h($pf)?></label><input name="payload[<?=h($pf)?>]" placeholder="Enter <?=h($pf)?>"></div><?php endforeach ?>
</div><div style="margin-top:12px"><button type="submit">Save Record</button></div></form></div>
<div class="fc-module"><div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><h2><?=h($label)?> Records (<?=count($rows)?>)</h2><form method="get"><input type="hidden" name="module" value="<?=h($key)?>"><input name="q" value="<?=h($search)?>" placeholder="Search reference, party or title"><button>Search</button></form></div><div class="fc-scroll"><table class="fc-table"><thead><tr><th>Reference</th><th>Date</th><th>Party</th><th>Description</th><th>Amount</th><th>Tax</th><th>Status</th><th>Workflow</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><?=h($r['record_no'])?></td><td><?=h($r['record_date'])?></td><td><?=h($r['party_name'])?></td><td><?=h($r['title'])?></td><td><?=money($r['amount'])?></td><td><?=money($r['tax_amount'])?></td><td><span class="fc-status"><?=h($r['status'])?></span></td><td><form method="post" style="display:flex;gap:5px;flex-wrap:wrap"><input type="hidden" name="module" value="<?=h($key)?>"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="record_id" value="<?=h($r['id'])?>"><select name="status_action" style="width:auto"><?php foreach($statuses as $s):?><option <?=($s===$r['status'])?'selected':''?>><?=h($s)?></option><?php endforeach?></select><input name="remarks" placeholder="Workflow note" style="width:130px"><button>Update</button></form></td></tr><?php endforeach ?>
<?php if(!$rows):?><tr><td colspan="8">No records found. Create a record above.</td></tr><?php endif?></tbody></table></div></div>
<?php require 'includes/footer.php'; ?>
