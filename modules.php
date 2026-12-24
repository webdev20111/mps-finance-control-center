<?php
require_once 'config.php'; require_login(); $catalog=require 'modules_catalog.php';
$groups=[]; foreach($catalog as $key=>$cfg){$groups[$cfg[0]][$key]=$cfg[1];}
$pageTitle='Enterprise Modules'; require 'includes/header.php';
?>
<div class="panel" style="padding:20px;margin-bottom:18px"><h2>Operational Finance Workbench</h2><p>Manage operational records and workflow statuses across sales, purchase, expenses, cash & bank, tax, inventory, assets, budgets, audit and period close. Sample records are fictional.</p></div>
<?php foreach($groups as $group=>$items): ?><div class="panel" style="padding:18px;margin-bottom:16px"><h3><?=h($group)?></h3><div class="grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px"><?php foreach($items as $key=>$label): ?><a class="card" style="display:block;padding:14px;text-decoration:none;border:1px solid #dce3ec;border-radius:10px" href="workbench?module=<?=h($key)?>"><strong><?=h($label)?></strong><div style="margin-top:6px;color:#64748b;font-size:13px">Open records and create entries →</div></a><?php endforeach ?></div></div><?php endforeach ?>
<?php require 'includes/footer.php'; ?>
