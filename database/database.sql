-- FinControl Enterprise: combined full database installer
-- Includes Phase 1 + Dashboard sample data + Phase 2 financial intelligence modules.
-- IMPORTANT: In phpMyAdmin, select your hosting-created database before importing.
-- This file intentionally contains no CREATE DATABASE or USE statement because
-- shared hosting normally does not grant permission to create/select databases by SQL.
-- FRESH INSTALL ONLY: core tables are dropped and recreated by this script.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS audit_logs,compliance_items,exceptions,reconciliations,journal_lines,journal_entries,accounts,companies,users;
SET FOREIGN_KEY_CHECKS=1;
CREATE TABLE companies(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(180) NOT NULL,cin VARCHAR(30),gst_no VARCHAR(20),pan VARCHAR(20),industry VARCHAR(100),created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE users(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,email VARCHAR(150) UNIQUE NOT NULL,password_hash VARCHAR(255) NOT NULL,role VARCHAR(50) NOT NULL,active TINYINT DEFAULT 1,created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE accounts(id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(20) UNIQUE NOT NULL,name VARCHAR(120) NOT NULL,type ENUM('Asset','Liability','Equity','Revenue','Expense') NOT NULL,subtype VARCHAR(80),normal_balance ENUM('Debit','Credit') NOT NULL,active TINYINT DEFAULT 1);
CREATE TABLE journal_entries(id INT AUTO_INCREMENT PRIMARY KEY,entry_date DATE NOT NULL,reference VARCHAR(40) NOT NULL,description VARCHAR(255) NOT NULL,status ENUM('Draft','Posted','Reversed') DEFAULT 'Posted',created_by INT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(created_by) REFERENCES users(id));
CREATE TABLE journal_lines(id INT AUTO_INCREMENT PRIMARY KEY,entry_id INT NOT NULL,account_id INT NOT NULL,debit DECIMAL(15,2) DEFAULT 0,credit DECIMAL(15,2) DEFAULT 0,line_description VARCHAR(255),FOREIGN KEY(entry_id) REFERENCES journal_entries(id),FOREIGN KEY(account_id) REFERENCES accounts(id));
CREATE TABLE reconciliations(id INT AUTO_INCREMENT PRIMARY KEY,type ENUM('bank','customer','vendor','gst','tds') NOT NULL,transaction_date DATE NOT NULL,reference VARCHAR(60),description VARCHAR(255),book_amount DECIMAL(15,2) DEFAULT 0,statement_amount DECIMAL(15,2) DEFAULT 0,difference DECIMAL(15,2) DEFAULT 0,reason VARCHAR(100),status VARCHAR(30) DEFAULT 'Pending',created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE exceptions(id INT AUTO_INCREMENT PRIMARY KEY,title VARCHAR(255),amount DECIMAL(15,2) DEFAULT 0,priority ENUM('Low','Medium','High') DEFAULT 'Medium',status ENUM('Open','In Progress','Resolved') DEFAULT 'Open',source_type VARCHAR(30),source_id INT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,resolved_at DATETIME NULL);
CREATE TABLE compliance_items(id INT AUTO_INCREMENT PRIMARY KEY,client_name VARCHAR(180),compliance_name VARCHAR(180),period VARCHAR(50),due_date DATE,assigned_to VARCHAR(100),status ENUM('Pending','In Progress','Completed') DEFAULT 'Pending',notes TEXT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,action VARCHAR(80),details TEXT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(user_id) REFERENCES users(id));
INSERT INTO companies(name,cin,gst_no,pan,industry) VALUES('Demo Manufacturing Private Limited','U28999TN2020PTC000001','33ABCDE1234F1Z5','ABCDE1234F','Manufacturing');
INSERT INTO users(name,email,password_hash,role) VALUES('Demo Administrator','admin@fincontrol.local','$2y$12$z4Y/RSgs7uuXB1EyvCtSX.57sMFOZL.ZBy34f.cxhmoYhooychr8G','Admin'),('Demo Accountant','accountant@fincontrol.local','$2y$12$z4Y/RSgs7uuXB1EyvCtSX.57sMFOZL.ZBy34f.cxhmoYhooychr8G','Accountant'),('Demo CMA','cma@fincontrol.local','$2y$12$z4Y/RSgs7uuXB1EyvCtSX.57sMFOZL.ZBy34f.cxhmoYhooychr8G','CMA'),('Demo Auditor','auditor@fincontrol.local','$2y$12$z4Y/RSgs7uuXB1EyvCtSX.57sMFOZL.ZBy34f.cxhmoYhooychr8G','Auditor');
INSERT INTO accounts(code,name,type,subtype,normal_balance) VALUES
('1000','Main Bank Account','Asset','Bank','Debit'),('1010','Cash on Hand','Asset','Cash','Debit'),('1100','Accounts Receivable','Asset','Trade Receivables','Debit'),('1200','Inventory','Asset','Inventory','Debit'),('1300','Input GST','Asset','GST Input Credit','Debit'),('1500','Equipment','Asset','Fixed Asset','Debit'),('2000','Accounts Payable','Liability','Trade Payables','Credit'),('2100','GST Payable','Liability','GST Output','Credit'),('2200','TDS Payable','Liability','TDS','Credit'),('2300','Loan Payable','Liability','Borrowings','Credit'),('3000','Share Capital','Equity','Capital','Credit'),('3100','Retained Earnings','Equity','Retained Earnings','Credit'),('4000','Sales Revenue','Revenue','Operating Revenue','Credit'),('4100','Service Revenue','Revenue','Service Revenue','Credit'),('5000','Cost of Goods Sold','Expense','Direct Cost','Debit'),('5100','Salaries Expense','Expense','Employee Cost','Debit'),('5200','Rent Expense','Expense','Operating Expense','Debit'),('5300','Utilities Expense','Expense','Operating Expense','Debit'),('5400','Bank Charges','Expense','Finance Expense','Debit');
-- Sample transactions: each journal is balanced.
INSERT INTO journal_entries(entry_date,reference,description,status,created_by) VALUES
('2026-04-01','JV-001','Initial capital introduced','Posted',1),('2026-04-03','JV-002','Purchase equipment paid by bank','Posted',1),('2026-04-05','INV-001','Sales invoice issued','Posted',2),('2026-04-08','RCPT-001','Customer partial receipt with TDS','Posted',2),('2026-04-10','PUR-001','Inventory purchase on credit','Posted',2),('2026-04-12','PAY-001','Supplier partial payment','Posted',2),('2026-04-15','EXP-001','Monthly rent payment','Posted',2),('2026-04-18','EXP-002','Salary payment','Posted',2),('2026-04-20','EXP-003','Utility bill payment','Posted',2),('2026-04-22','INV-002','Service revenue received in bank','Posted',2);
INSERT INTO journal_lines(entry_id,account_id,debit,credit,line_description) VALUES
(1,1,500000,0,'Capital funding'),(1,11,0,500000,'Capital funding'),
(2,6,120000,0,'Equipment purchase'),(2,1,0,120000,'Equipment purchase'),
(3,3,59000,0,'Invoice including GST'),(3,13,0,50000,'Sales revenue'),(3,8,0,9000,'Output GST'),
(4,1,49500,0,'Customer received less TDS'),(4,9,500,0,'TDS receivable on customer'),(4,3,0,50000,'Customer settlement'),
(5,4,40000,0,'Inventory purchase'),(5,5,7200,0,'Input GST credit'),(5,7,0,47200,'Supplier invoice'),
(6,7,30000,0,'Supplier partial payment'),(6,1,0,30000,'Supplier payment'),
(7,17,25000,0,'Rent expense'),(7,1,0,25000,'Rent paid'),
(8,16,60000,0,'Salary expense'),(8,1,0,60000,'Salary payment'),
(9,18,5000,0,'Utility expense'),(9,1,0,5000,'Utility payment'),
(10,1,30000,0,'Service received'),(10,14,0,30000,'Service income');
-- TDS receivable account added separately before journal-line relation for demonstration.
INSERT INTO accounts(code,name,type,subtype,normal_balance) VALUES('1400','TDS Receivable','Asset','Tax Deducted at Source','Debit');
UPDATE journal_lines SET account_id=(SELECT id FROM accounts WHERE code='1400') WHERE entry_id=4 AND account_id=9;
INSERT INTO reconciliations(type,transaction_date,reference,description,book_amount,statement_amount,difference,reason,status) VALUES
('bank','2026-04-08','RCPT-001','Customer receipt bank statement match',50000,49500,500,'TDS deducted','Pending'),('customer','2026-04-08','ABC-INV-001','ABC Industries partial payment',50000,49500,500,'TDS deducted','Pending'),('vendor','2026-04-12','SUP-001','Supplier invoice and partial payment',47200,30000,17200,'Short payment','Pending'),('gst','2026-04-30','GST-APR','Input vs output GST review',7200,9000,-1800,'GST mismatch','Pending'),('tds','2026-04-08','TDS-ABC','TDS receivable entry',500,500,0,'TDS deducted','Matched');
INSERT INTO exceptions(title,amount,priority,status,source_type,source_id) VALUES('Bank receipt short by TDS deduction',500,'Medium','Open','bank',1),('Vendor invoice unpaid balance',17200,'High','Open','vendor',3),('GST input/output reconciliation difference',1800,'Medium','Open','gst',4),('Duplicate supplier payment review',2500,'High','Open','vendor',NULL);
INSERT INTO compliance_items(client_name,compliance_name,period,due_date,assigned_to,status,notes) VALUES('Demo Manufacturing Private Limited','GST return review','Apr 2026','2026-05-20','Demo Accountant','In Progress','Sample task, confirm applicable deadline'),('Demo Manufacturing Private Limited','TDS return preparation','Q1 FY 2026-27','2026-07-31','Demo Accountant','Pending','Sample due date for workflow demonstration'),('Demo Manufacturing Private Limited','Internal audit follow-up','Q1 FY 2026-27','2026-06-15','Demo Auditor','Pending','Review open purchase control issue');
INSERT INTO audit_logs(user_id,action,details) VALUES(1,'DEMO_DATA_LOADED','Sample seed records imported');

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

-- Phase 2 additive migration and sample records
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


-- Enterprise modules extension + demo operational sample records
-- FinControl Enterprise additive upgrade. Run this against the existing FinControl database.
-- Does not DROP or recreate existing tables. Compatible with MySQL 5.7+/MariaDB with JSON support.
CREATE TABLE IF NOT EXISTS finance_records (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 module_key VARCHAR(50) NOT NULL,
 record_no VARCHAR(60) NOT NULL,
 record_date DATE NULL,
 party_name VARCHAR(180) NULL,
 title VARCHAR(255) NOT NULL,
 amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 status VARCHAR(40) NOT NULL DEFAULT 'Draft',
 due_date DATE NULL,
 payload JSON NULL,
 created_by INT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_finance_record(module_key,record_no),
 KEY idx_finance_module_date(module_key,record_date),
 KEY idx_finance_status(module_key,status),
 KEY idx_finance_party(module_key,party_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS finance_workflow_events (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 record_id BIGINT NOT NULL,
 action VARCHAR(40) NOT NULL,
 from_status VARCHAR(40) NULL,
 to_status VARCHAR(40) NULL,
 remarks TEXT NULL,
 performed_by INT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_workflow_record(record_id),
 CONSTRAINT fk_finance_workflow_record FOREIGN KEY(record_id) REFERENCES finance_records(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS finance_attachments (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 record_id BIGINT NOT NULL,
 file_name VARCHAR(255) NOT NULL,
 storage_path VARCHAR(500) NOT NULL,
 mime_type VARCHAR(120) NULL,
 uploaded_by INT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_finance_attachment_record(record_id),
 CONSTRAINT fk_finance_attachment_record FOREIGN KEY(record_id) REFERENCES finance_records(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Seed operational sample data. The fictional company and transactions are illustrative.
INSERT IGNORE INTO finance_records(module_key,record_no,record_date,party_name,title,amount,tax_amount,status,due_date,payload) VALUES
('customers','CUS-001','2026-04-01','ABC Retail Solutions','Corporate customer master',0,0,'Active',NULL,'{"category":"Corporate","credit_limit":500000,"gstin":"33ABCDE1234F1Z5","payment_terms":"30 days"}'),
('customers','CUS-002','2026-04-01','GreenLeaf Healthcare','Healthcare customer master',0,0,'Active',NULL,'{"category":"Corporate","credit_limit":300000,"opening_balance":25000}'),
('customers','CUS-003','2026-04-01','Nova Digital Pvt Ltd','Technology customer master',0,0,'Active',NULL,'{"category":"Corporate","credit_limit":1000000}'),
('customers','CUS-004','2026-04-01','Chennai Business Centre','SME customer master',0,0,'Active',NULL,'{"category":"SME","credit_limit":200000,"opening_balance":15000}'),
('customers','CUS-005','2026-04-01','BrightTech Solutions','Corporate customer master',0,0,'Active',NULL,'{"category":"Corporate","credit_limit":500000}'),
('vendors','VEN-001','2026-04-01','Cloud Hosting Services','Hosting vendor master',0,0,'Active',NULL,'{"category":"Hosting","payment_terms":"30 days"}'),
('vendors','VEN-002','2026-04-01','Tech Hardware India','Hardware supplier',0,0,'Active',NULL,'{"category":"Hardware","opening_balance":35000}'),
('vendors','VEN-003','2026-04-01','Office Supplies Chennai','Office supplies vendor',0,0,'Active',NULL,'{"category":"Office Supplies","opening_balance":5000}'),
('vendors','VEN-004','2026-04-01','Digital Marketing Agency','Marketing vendor',0,0,'Active',NULL,'{"category":"Marketing","opening_balance":20000}'),
('vendors','VEN-005','2026-04-01','Professional Consulting Services','Consulting vendor',0,0,'Active',NULL,'{"category":"Consultancy","opening_balance":10000}'),
('sales_invoices','INV-2026-001','2026-04-05','ABC Retail Solutions','Web application development invoice',100000,18000,'Posted','2026-05-05','{"currency":"INR","gst_rate_sample":18,"invoice_total":118000,"payment_status":"Paid"}'),
('sales_invoices','INV-2026-002','2026-04-07','GreenLeaf Healthcare','Website maintenance invoice',75000,13500,'Posted','2026-05-07','{"currency":"INR","gst_rate_sample":18,"invoice_total":88500,"payment_status":"Partial"}'),
('sales_invoices','INV-2026-003','2026-04-10','Nova Digital Pvt Ltd','Software services invoice',200000,36000,'Posted','2026-05-10','{"currency":"INR","gst_rate_sample":18,"invoice_total":236000}'),
('sales_invoices','INV-2026-004','2026-04-12','Chennai Business Centre','Consulting invoice',50000,9000,'Posted','2026-05-12','{"currency":"INR","gst_rate_sample":18,"invoice_total":59000}'),
('sales_invoices','INV-2026-005','2026-04-15','BrightTech Solutions','Support services invoice',150000,27000,'Posted','2026-05-15','{"currency":"INR","gst_rate_sample":18,"invoice_total":177000}'),
('customer_receipts','REC-001','2026-04-08','ABC Retail Solutions','Receipt against INV-2026-001',118000,0,'Allocated',NULL,'{"invoice_ref":"INV-2026-001","bank_ref":"BNK-001"}'),
('customer_receipts','REC-002','2026-04-12','GreenLeaf Healthcare','Partial receipt against INV-2026-002',50000,0,'Partially Allocated',NULL,'{"invoice_ref":"INV-2026-002","unallocated":0}'),
('customer_receipts','REC-003','2026-04-18','Nova Digital Pvt Ltd','Receipt against INV-2026-003',236000,0,'Allocated',NULL,'{"invoice_ref":"INV-2026-003","bank_ref":"BNK-002"}'),
('vendor_bills','BILL-001','2026-04-04','Cloud Hosting Services','Cloud hosting monthly bill',10000,1800,'Approved','2026-05-04','{"invoice_total":11800,"po_ref":"PO-001","grn_ref":"GRN-001"}'),
('vendor_bills','BILL-002','2026-04-09','Tech Hardware India','Equipment and accessories',50000,9000,'Approved','2026-05-09','{"invoice_total":59000,"po_ref":"PO-002","grn_ref":"GRN-002"}'),
('vendor_bills','BILL-003','2026-04-11','Office Supplies Chennai','Stationery bill',5000,900,'Pending Approval','2026-05-11','{"invoice_total":5900}'),
('vendor_bills','BILL-004','2026-04-13','Digital Marketing Agency','Marketing campaign invoice',25000,4500,'Approved','2026-05-13','{"invoice_total":29500}'),
('vendor_payments','PAY-001','2026-04-15','Cloud Hosting Services','Payment against BILL-001',11800,0,'Paid',NULL,'{"bank_account":"Main Bank","bill_ref":"BILL-001"}'),
('expense_vouchers','EXP-001','2026-04-01','Landlord','Monthly office rent',30000,0,'Approved','2026-04-05','{"category":"Rent","payment_method":"Bank"}'),
('expense_vouchers','EXP-002','2026-04-05','Utilities Provider','Electricity and utilities',5000,0,'Paid',NULL,'{"category":"Utilities"}'),
('expense_vouchers','EXP-003','2026-04-08','Employee','Travel reimbursement',8500,0,'Pending Approval','2026-04-15','{"category":"Travel","claimant":"Sample Employee"}'),
('bank_transactions','BNK-001','2026-04-08','ABC Retail Solutions','Customer bank credit',0,118000,'Matched',NULL,'{"bank":"Demo Current Account","statement_ref":"ST-001"}'),
('bank_transactions','BNK-002','2026-04-18','Nova Digital Pvt Ltd','Customer bank credit',0,236000,'Matched',NULL,'{"bank":"Demo Current Account","statement_ref":"ST-002"}'),
('bank_transactions','BNK-003','2026-04-20','Bank','Bank charges',590,0,'Unmatched',NULL,'{"statement_ref":"ST-003","recon_reason":"Bank charges not booked"}'),
('gst_reconciliation','GST-001','2026-04-30','GST Portal','April GST reconciliation',22500,0,'Pending Review',NULL,'{"review":"Compare books with portal data","sample_only":true}'),
('tds_reconciliation','TDS-001','2026-04-30','Customer TDS','TDS credit reconciliation',500,0,'Pending Review',NULL,'{"review":"Verify certificate and tax credit","sample_only":true}'),
('compliance_calendar','CMP-001','2026-04-30','Finance Team','GST return review - sample due date',0,0,'Pending','2026-05-20','{"compliance_type":"GST","responsible":"Finance Team"}'),
('quotations','QUO-001','2026-04-02','ABC Retail Solutions','Website development quotation',100000,18000,'Approved','2026-04-15','{"validity_days":15,"sample":true}'),
('sales_orders','SO-001','2026-04-03','ABC Retail Solutions','Confirmed web development order',100000,18000,'Confirmed','2026-04-20','{"quotation_ref":"QUO-001"}'),
('purchase_orders','PO-001','2026-04-02','Cloud Hosting Services','Cloud hosting purchase order',10000,1800,'Approved','2026-04-30','{"requisition_ref":"PR-001"}'),
('grn','GRN-001','2026-04-04','Cloud Hosting Services','Goods/service receipt confirmation',10000,1800,'Received',NULL,'{"po_ref":"PO-001","quantity_received":1}'),
('purchase_requisitions','PR-001','2026-04-01','IT Department','Hosting subscription request',10000,0,'Approved','2026-04-02','{"requester":"IT Team"}'),
('employee_claims','CLM-001','2026-04-08','Sample Employee','Business travel claim',8500,0,'Pending Approval','2026-04-15','{"expense_category":"Travel","receipt_attached":false}'),
('petty_cash','PC-001','2026-04-10','Office','Small office purchase',2500,0,'Approved',NULL,'{"cash_account":"Petty Cash"}'),
('recurring_expenses','RE-001','2026-04-01','Office Landlord','Monthly rent recurring setup',30000,0,'Active',NULL,'{"frequency":"Monthly","next_run":"2026-05-01"}'),
('fund_transfers','FT-001','2026-04-16','Main Bank to Petty Cash','Cash withdrawal / fund transfer',10000,0,'Posted',NULL,'{"from":"Main Bank","to":"Petty Cash"}'),
('cash_accounts','CASH-001','2026-04-01','Petty Cash','Petty cash account master',0,0,'Active',NULL,'{"opening_balance":10000}'),
('bank_accounts','BANK-001','2026-04-01','Demo Current Account','Bank account master',0,0,'Active',NULL,'{"bank_name":"Sample Bank","account_last4":"0001","opening_balance":500000}'),
('tax_payments','TAX-001','2026-04-25','GST','Sample GST payment tracking',22500,0,'Scheduled','2026-05-20','{"payment_status":"scheduled","sample":true}'),
('tcs','TCS-001','2026-04-20','Sample Customer','Illustrative TCS transaction',1000,0,'Pending Review',NULL,'{"rule":"review applicability","sample":true}'),
('itc_review','ITC-001','2026-04-30','Cloud Hosting Services','Input tax credit review',1800,0,'Pending Review',NULL,'{"invoice_ref":"BILL-001","eligibility":"Review"}'),
('audit_findings','AUD-001','2026-04-30','Internal Audit','Unmatched bank charge requires evidence',590,0,'Open',NULL,'{"severity":"Low","control":"Bank reconciliation review"}'),
('budgets','BUD-001','2026-04-01','Finance Department','Monthly operating budget',150000,0,'Approved',NULL,'{"period":"2026-04","revenue_budget":500000,"expense_budget":150000}'),
('inventory_items','ITEM-001','2026-04-01','IT Equipment','Laptop inventory item',55000,0,'Active',NULL,'{"sku":"IT-001","opening_qty":10,"unit_cost":55000,"valuation":"Weighted Average"}'),
('fixed_assets','FA-001','2026-04-03','Office','Office laptop asset',75000,0,'Active',NULL,'{"useful_life_years":3,"residual_value":5000,"depreciation_method":"Straight Line"}'),
('cost_centres','CC-001','2026-04-01','IT Department','Technology cost centre',0,0,'Active',NULL,'{"code":"IT","department":"Technology"}'),
('closing_tasks','CLS-001','2026-04-30','Finance Team','April bank reconciliation review',0,0,'Pending','2026-05-05','{"period":"2026-04","checklist_type":"Month End"}');
