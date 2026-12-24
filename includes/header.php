<?php require_once __DIR__.'/../config.php'; require_login(); $pageTitle=$pageTitle??'FinControl Enterprise'; $appBase=rtrim(dirname($_SERVER['SCRIPT_NAME']),'/'); if(basename($appBase)==='phase2') $appBase=rtrim(dirname($appBase),'/'); if($appBase==='/'||$appBase==='.')$appBase=''; $assetRoot=$appBase.'/assets'; $root=$appBase; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=h($pageTitle)?> | FinControl</title>
<link rel="stylesheet" href="<?=h($assetRoot)?>/style.css">
<link rel="stylesheet" href="<?=h($assetRoot)?>/ai-sample-data.css">
<style>
/* Highlight of the current page in the sidebar (added by the sidebar script below) */
.sidebar nav a.active { background: rgba(255,255,255,.10); color: #fff; box-shadow: inset 3px 0 0 #6ea8ff; }
</style>
    <script type="text/javascript">
    (function(c,l,a,r,i,t,y){
        c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
        t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
        y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
    })(window, document, "clarity", "script", "zkscg7o78u");
</script>
</head>
<body>
<aside class="sidebar">
<div class="brand">Fin<span>Control</span><small>ENTERPRISE FINANCE</small></div>
<nav>
<a href="<?=h($root)?>/">▦ Dashboard</a>
<a href="<?=h($root)?>/modules">▣ Enterprise Modules</a>
<a href="<?=h($root)?>/assistant">✦ AI Assistant</a>

<div class="navlabel">SALES &amp; INCOME</div>
<a href="<?=h($root)?>/workbench?module=customers">Customers</a>
<a href="<?=h($root)?>/workbench?module=customer_duplicate">Customer Duplicate</a>
<a href="<?=h($root)?>/workbench?module=quotations">Quotations</a>
<a href="<?=h($root)?>/workbench?module=sales_orders">Sales Orders</a>
<a href="<?=h($root)?>/workbench?module=sales_invoices">Sales Invoices</a>
<a href="<?=h($root)?>/workbench?module=credit_notes">Credit Notes</a>
<a href="<?=h($root)?>/workbench?module=customer_receipts">Customer Receipts</a>
<a href="<?=h($root)?>/workbench?module=income_register">Income Register</a>
<a href="<?=h($root)?>/workbench?module=income_reconciliation">Income Reconciliation</a>

<div class="navlabel">PURCHASE &amp; VENDORS</div>
<a href="<?=h($root)?>/workbench?module=vendors">Vendors</a>
<a href="<?=h($root)?>/workbench?module=purchase_requisitions">Purchase Requisitions</a>
<a href="<?=h($root)?>/workbench?module=purchase_orders">Purchase Orders</a>
<a href="<?=h($root)?>/workbench?module=grn">Goods Receipt (GRN)</a>
<a href="<?=h($root)?>/workbench?module=vendor_bills">Vendor Bills</a>
<a href="<?=h($root)?>/workbench?module=debit_notes">Debit Notes</a>
<a href="<?=h($root)?>/workbench?module=vendor_payments">Vendor Payments</a>
<a href="<?=h($root)?>/workbench?module=vendor_reconciliation">Vendor Reconciliation</a>

<div class="navlabel">EXPENSES</div>
<a href="<?=h($root)?>/workbench?module=expense_vouchers">Expense Vouchers</a>
<a href="<?=h($root)?>/workbench?module=employee_claims">Employee Claims</a>
<a href="<?=h($root)?>/workbench?module=petty_cash">Petty Cash</a>
<a href="<?=h($root)?>/workbench?module=recurring_expenses">Recurring Expenses</a>
<a href="<?=h($root)?>/workbench?module=expense_approval">Expense Approval</a>

<div class="navlabel">CASH &amp; BANK</div>
<a href="<?=h($root)?>/workbench?module=bank_accounts">Bank Accounts</a>
<a href="<?=h($root)?>/workbench?module=cash_accounts">Cash Accounts</a>
<a href="<?=h($root)?>/workbench?module=bank_transactions">Bank Transactions</a>
<a href="<?=h($root)?>/workbench?module=bank_reconciliation">Bank Reconciliation</a>
<a href="<?=h($root)?>/workbench?module=fund_transfers">Fund Transfers</a>
<a href="<?=h($root)?>/workbench?module=cash_flow_forecast">Cash Flow Forecast</a>

<div class="navlabel">TAX &amp; COMPLIANCE</div>
<a href="<?=h($root)?>/workbench?module=gst">GST Register</a>
<a href="<?=h($root)?>/workbench?module=gst_reconciliation">GST Reconciliation</a>
<a href="<?=h($root)?>/workbench?module=itc_review">ITC Review</a>
<a href="<?=h($root)?>/workbench?module=tds">TDS Register</a>
<a href="<?=h($root)?>/workbench?module=tds_reconciliation">TDS Reconciliation</a>
<a href="<?=h($root)?>/workbench?module=tcs">TCS</a>
<a href="<?=h($root)?>/workbench?module=tax_payments">Tax Payments</a>
<a href="<?=h($root)?>/workbench?module=compliance_calendar">Compliance Calendar</a>

<div class="navlabel">ACCOUNTING &amp; REPORTING</div>
<a href="<?=h($root)?>/companies">Companies</a>
<a href="<?=h($root)?>/accounts">Chart of Accounts</a>
<a href="<?=h($root)?>/journals">Journal Entries</a>
<a href="<?=h($root)?>/ledger">General Ledger</a>
<a href="<?=h($root)?>/trial_balance">Trial Balance</a>
<a href="<?=h($root)?>/reports">Financial Statements</a>

<div class="navlabel">MANAGEMENT &amp; CONTROL</div>
<a href="<?=h($root)?>/workbench?module=inventory_items">Inventory</a>
<a href="<?=h($root)?>/workbench?module=fixed_assets">Fixed Assets</a>
<a href="<?=h($root)?>/workbench?module=budgets">Budgets</a>
<a href="<?=h($root)?>/workbench?module=cost_centres">Cost Centres</a>
<a href="<?=h($root)?>/workbench?module=audit_findings">Audit Findings</a>
<a href="<?=h($root)?>/workbench?module=closing_tasks">Closing Tasks</a>
<a href="<?=h($root)?>/exceptions">Exceptions</a>
<a href="<?=h($root)?>/audit">Audit Trail</a>
<a href="<?=h($root)?>/users">Users &amp; Roles</a>

<div class="navlabel">FINANCIAL INTELLIGENCE</div>
<a href="<?=h($root)?>/phase2/profit_loss">Profit &amp; Loss</a>
<a href="<?=h($root)?>/phase2/balance_sheet">Balance Sheet</a>
<a href="<?=h($root)?>/phase2/cash_flow">Cash Flow</a>
<a href="<?=h($root)?>/phase2/working_capital">Working Capital</a>
<a href="<?=h($root)?>/phase2/ratios">Financial Ratios</a>
<a href="<?=h($root)?>/phase2/budget">Budget vs Actual</a>
<a href="<?=h($root)?>/phase2/costing">Costing &amp; Profitability</a>
<a href="<?=h($root)?>/phase2/month_close">Month-End Closing</a>
</nav>

<div class="sidebar-bottom">
Logged in: <?=h($_SESSION['name']??'User')?>
<a href="<?=h($root)?>/logout">Logout</a>
</div>
</aside>

<script>
/* Sidebar: highlight the current page and keep the scroll position between pages. */
(function () {
  var side = document.querySelector('aside.sidebar');
  if (!side) return;
  var nav = side.querySelector('nav');
  var links = side.querySelectorAll('nav a');

  function clean(p) { return p.replace(/\/+$/, ''); }

  // 1. Find the link that matches the current page (exact match first, then path only)
  var here = clean(location.pathname) + location.search;
  var hereBase = clean(location.pathname).replace(/\.php$/, '');
  var active = null, i, u;
  for (i = 0; i < links.length && !active; i++) {
    try { u = new URL(links[i].getAttribute('href'), location.href); } catch (e) { continue; }
    if (clean(u.pathname) + u.search === here) active = links[i];
  }
  for (i = 0; i < links.length && !active; i++) {
    try { u = new URL(links[i].getAttribute('href'), location.href); } catch (e) { continue; }
    if (u.search === '' && clean(u.pathname) === hereBase) active = links[i];
  }
  if (active) active.classList.add('active');

  // 2. Which element has the scrollbar: the nav or the whole sidebar?
  function scroller() {
    var c = [nav, side];
    for (var k = 0; k < c.length; k++) {
      if (!c[k]) continue;
      var oy = getComputedStyle(c[k]).overflowY;
      if (oy === 'auto' || oy === 'scroll') return c[k];
    }
    return side;
  }
  var sc = scroller();
  var KEY = 'fc_sidebar_scroll';

  // 3. Restore the saved position (set before the page paints, so there is no jump)
  try {
    var saved = sessionStorage.getItem(KEY);
    if (saved !== null && !isNaN(saved)) sc.scrollTop = parseInt(saved, 10);
  } catch (e) {}

  // 4. If the current link is not visible, bring it to the middle
  if (active) {
    var r = active.getBoundingClientRect(), s = sc.getBoundingClientRect();
    if (r.top < s.top || r.bottom > s.bottom) {
      sc.scrollTop = Math.max(0, r.top - s.top + sc.scrollTop - sc.clientHeight / 2);
    }
  }

  // 5. Save the position when leaving the page
  function save() { try { sessionStorage.setItem(KEY, String(sc.scrollTop)); } catch (e) {} }
  side.addEventListener('click', save);
  window.addEventListener('pagehide', save);
  window.addEventListener('beforeunload', save);
})();
</script>

<main class="main">
<header class="topbar">
<div>
<small>FINANCIAL CONTROL CENTER</small>
<h1><?=h($pageTitle)?></h1>
</div>
<div class="top-right"><button type="button" id="afc-open" class="afc-btn">✦ Ask FinCon</button> FY 2026–27 <span class="avatar">FC</span></div>
</header>
<?php require __DIR__ . '/../askfincon.php'; ?>
<section class="content">