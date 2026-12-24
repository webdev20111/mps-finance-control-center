-- Additional balanced demo journal for cost of sales (safe to re-run)
INSERT INTO journal_entries(entry_date,reference,description,status,created_by)
SELECT '2026-04-23','JV-011','Recognize cost of goods sold for demo sales','Posted',2
WHERE NOT EXISTS (SELECT 1 FROM journal_entries WHERE reference='JV-011');
INSERT INTO journal_lines(entry_id,account_id,debit,credit,line_description)
SELECT je.id,a.id,20000,0,'Cost of goods sold sample'
FROM journal_entries je JOIN accounts a ON a.code='5000'
WHERE je.reference='JV-011' AND NOT EXISTS (SELECT 1 FROM journal_lines WHERE entry_id=je.id AND account_id=a.id);
INSERT INTO journal_lines(entry_id,account_id,debit,credit,line_description)
SELECT je.id,a.id,0,20000,'Inventory relieved for demo sales'
FROM journal_entries je JOIN accounts a ON a.code='1200'
WHERE je.reference='JV-011' AND NOT EXISTS (SELECT 1 FROM journal_lines WHERE entry_id=je.id AND account_id=a.id);

-- Phase 2: Financial intelligence and management accounting modules (additive)
CREATE TABLE IF NOT EXISTS budget_lines (
 id INT AUTO_INCREMENT PRIMARY KEY, period_month DATE NOT NULL, account_id INT NOT NULL,
 department VARCHAR(100) NOT NULL DEFAULT 'General', budget_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 UNIQUE KEY uq_budget(period_month,account_id,department), FOREIGN KEY(account_id) REFERENCES accounts(id)
);
CREATE TABLE IF NOT EXISTS cost_centres (
 id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(30) UNIQUE NOT NULL, name VARCHAR(120) NOT NULL,
 department VARCHAR(100) NOT NULL, active TINYINT DEFAULT 1
);
CREATE TABLE IF NOT EXISTS product_costs (
 id INT AUTO_INCREMENT PRIMARY KEY, product_code VARCHAR(30) UNIQUE NOT NULL, product_name VARCHAR(120) NOT NULL,
 period_month DATE NOT NULL, units_produced DECIMAL(12,2) NOT NULL DEFAULT 0, units_sold DECIMAL(12,2) NOT NULL DEFAULT 0,
 material_cost DECIMAL(15,2) NOT NULL DEFAULT 0, labour_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
 variable_overhead DECIMAL(15,2) NOT NULL DEFAULT 0, fixed_overhead DECIMAL(15,2) NOT NULL DEFAULT 0,
 sales_value DECIMAL(15,2) NOT NULL DEFAULT 0, standard_unit_cost DECIMAL(15,2) NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS closing_tasks (
 id INT AUTO_INCREMENT PRIMARY KEY, period_label VARCHAR(30) NOT NULL, task_name VARCHAR(180) NOT NULL,
 owner_name VARCHAR(100) NOT NULL DEFAULT 'Finance Team', due_date DATE, status ENUM('Pending','In Progress','Completed','Reviewed') DEFAULT 'Pending',
 notes TEXT, UNIQUE KEY uq_closing(period_label,task_name)
);
INSERT IGNORE INTO cost_centres(code,name,department) VALUES
('CC-PROD','Production','Manufacturing'),('CC-SALES','Sales & Marketing','Commercial'),('CC-ADMIN','Administration','Corporate'),('CC-FIN','Finance','Finance');
INSERT IGNORE INTO budget_lines(period_month,account_id,department,budget_amount)
SELECT '2026-04-01',id,'Manufacturing',70000 FROM accounts WHERE code='5000';
INSERT IGNORE INTO budget_lines(period_month,account_id,department,budget_amount)
SELECT '2026-04-01',id,'Corporate',55000 FROM accounts WHERE code='5100';
INSERT IGNORE INTO budget_lines(period_month,account_id,department,budget_amount)
SELECT '2026-04-01',id,'Corporate',20000 FROM accounts WHERE code='5200';
INSERT IGNORE INTO budget_lines(period_month,account_id,department,budget_amount)
SELECT '2026-04-01',id,'Corporate',4000 FROM accounts WHERE code='5300';
INSERT IGNORE INTO budget_lines(period_month,account_id,department,budget_amount)
SELECT '2026-04-01',id,'Finance',1000 FROM accounts WHERE code='5400';
INSERT IGNORE INTO product_costs(product_code,product_name,period_month,units_produced,units_sold,material_cost,labour_cost,variable_overhead,fixed_overhead,sales_value,standard_unit_cost) VALUES
('SKU-A','Industrial Component A','2026-04-01',500,450,90000,22000,12000,15000,165000,270),
('SKU-B','Industrial Component B','2026-04-01',300,280,72000,18000,9000,12000,128000,360),
('SKU-C','Industrial Component C','2026-04-01',200,180,50000,16000,8000,10000,69000,390);
INSERT IGNORE INTO closing_tasks(period_label,task_name,owner_name,due_date,status,notes) VALUES
('Apr-2026','Bank reconciliation','Finance Team','2026-05-05','Completed','Sample close checklist item'),
('Apr-2026','Customer balances confirmation','Accounts Receivable','2026-05-07','Completed','Sample close checklist item'),
('Apr-2026','Vendor statement reconciliation','Accounts Payable','2026-05-08','In Progress','Investigate supplier balances'),
('Apr-2026','GST input/output reconciliation','Tax Team','2026-05-10','In Progress','Review mismatch exceptions'),
('Apr-2026','Accruals and provisions review','CMA','2026-05-12','Pending','Identify unrecorded expenses'),
('Apr-2026','Depreciation calculation and posting','Accounts','2026-05-12','Pending','Review fixed asset schedule'),
('Apr-2026','P&L review and analytical review','CA Partner','2026-05-15','Pending','Review unusual movements'),
('Apr-2026','Final review and period lock','Finance Controller','2026-05-16','Pending','Lock period after approvals');
