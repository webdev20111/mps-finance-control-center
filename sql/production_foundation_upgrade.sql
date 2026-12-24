-- FinControl Enterprise: relational production-foundation upgrade (additive)
-- Import into the selected existing FinControl database. Does not DROP or replace existing tables.
-- Tax logic/fields are configurable; validate applicable rules with a qualified tax professional.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS fc_customers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1,
 customer_code VARCHAR(40) NOT NULL, name VARCHAR(180) NOT NULL, gstin VARCHAR(20), pan VARCHAR(20),
 email VARCHAR(160), phone VARCHAR(40), billing_address TEXT, shipping_address TEXT,
 credit_limit DECIMAL(15,2) NOT NULL DEFAULT 0, payment_terms_days INT NOT NULL DEFAULT 0,
 active TINYINT NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_customer_code(company_id,customer_code), KEY ix_customer_name(name)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_vendors (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1,
 vendor_code VARCHAR(40) NOT NULL, name VARCHAR(180) NOT NULL, gstin VARCHAR(20), pan VARCHAR(20),
 email VARCHAR(160), phone VARCHAR(40), address TEXT, credit_limit DECIMAL(15,2) DEFAULT 0,
 payment_terms_days INT DEFAULT 0, active TINYINT DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_vendor_code(company_id,vendor_code), KEY ix_vendor_name(name)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1,
 sku VARCHAR(50) NOT NULL, name VARCHAR(180) NOT NULL, item_type ENUM('Goods','Service') NOT NULL DEFAULT 'Goods',
 uom VARCHAR(20) NOT NULL DEFAULT 'Nos', hsn_sac VARCHAR(20), tax_rate DECIMAL(6,3) DEFAULT 0,
 cost_price DECIMAL(15,2) DEFAULT 0, selling_price DECIMAL(15,2) DEFAULT 0,
 reorder_level DECIMAL(15,3) DEFAULT 0, active TINYINT DEFAULT 1,
 UNIQUE KEY uq_sku(company_id,sku)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_sales_invoices (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, customer_id BIGINT UNSIGNED NOT NULL,
 invoice_no VARCHAR(50) NOT NULL, invoice_date DATE NOT NULL, due_date DATE, status ENUM('Draft','Approved','Posted','Partially Paid','Paid','Cancelled') DEFAULT 'Draft',
 place_of_supply VARCHAR(80), currency CHAR(3) DEFAULT 'INR', subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
 discount_total DECIMAL(15,2) NOT NULL DEFAULT 0, cgst DECIMAL(15,2) NOT NULL DEFAULT 0,
 sgst DECIMAL(15,2) NOT NULL DEFAULT 0, igst DECIMAL(15,2) NOT NULL DEFAULT 0,
 tcs DECIMAL(15,2) NOT NULL DEFAULT 0, grand_total DECIMAL(15,2) NOT NULL DEFAULT 0,
 posted_journal_id INT NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_sales_invoice(company_id,invoice_no), KEY ix_sales_customer(customer_id),
 CONSTRAINT fk_sales_customer FOREIGN KEY(customer_id) REFERENCES fc_customers(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_sales_invoice_lines (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NULL,
 description VARCHAR(255) NOT NULL, quantity DECIMAL(15,3) NOT NULL, unit_price DECIMAL(15,2) NOT NULL,
 discount DECIMAL(15,2) DEFAULT 0, taxable_value DECIMAL(15,2) NOT NULL, tax_rate DECIMAL(6,3) DEFAULT 0,
 cgst DECIMAL(15,2) DEFAULT 0, sgst DECIMAL(15,2) DEFAULT 0, igst DECIMAL(15,2) DEFAULT 0,
 line_total DECIMAL(15,2) NOT NULL, FOREIGN KEY(invoice_id) REFERENCES fc_sales_invoices(id),
 FOREIGN KEY(product_id) REFERENCES fc_products(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_customer_receipts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, customer_id BIGINT UNSIGNED NOT NULL,
 receipt_no VARCHAR(50) NOT NULL, receipt_date DATE NOT NULL, payment_mode ENUM('Bank','Cash','UPI','Cheque','Other') DEFAULT 'Bank',
 bank_account_code VARCHAR(30), reference_no VARCHAR(100), gross_amount DECIMAL(15,2) NOT NULL,
 tds_deducted DECIMAL(15,2) DEFAULT 0, received_amount DECIMAL(15,2) NOT NULL,
 status ENUM('Draft','Approved','Posted','Reversed') DEFAULT 'Draft', posted_journal_id INT NULL, created_by INT NULL,
 UNIQUE KEY uq_receipt(company_id,receipt_no), FOREIGN KEY(customer_id) REFERENCES fc_customers(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_receipt_allocations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, receipt_id BIGINT UNSIGNED NOT NULL, invoice_id BIGINT UNSIGNED NOT NULL,
 allocated_amount DECIMAL(15,2) NOT NULL, UNIQUE KEY uq_alloc(receipt_id,invoice_id),
 FOREIGN KEY(receipt_id) REFERENCES fc_customer_receipts(id), FOREIGN KEY(invoice_id) REFERENCES fc_sales_invoices(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_credit_notes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, customer_id BIGINT UNSIGNED NOT NULL,
 invoice_id BIGINT UNSIGNED NULL, credit_note_no VARCHAR(50) NOT NULL, note_date DATE NOT NULL, reason VARCHAR(255),
 taxable_amount DECIMAL(15,2) DEFAULT 0, tax_amount DECIMAL(15,2) DEFAULT 0, total DECIMAL(15,2) DEFAULT 0,
 status ENUM('Draft','Approved','Posted','Applied') DEFAULT 'Draft', posted_journal_id INT NULL,
 UNIQUE KEY uq_credit(company_id,credit_note_no), FOREIGN KEY(customer_id) REFERENCES fc_customers(id),
 FOREIGN KEY(invoice_id) REFERENCES fc_sales_invoices(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_purchase_orders (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, vendor_id BIGINT UNSIGNED NOT NULL,
 po_no VARCHAR(50) NOT NULL, order_date DATE NOT NULL, expected_date DATE, status ENUM('Draft','Submitted','Approved','Partially Received','Received','Closed','Cancelled') DEFAULT 'Draft',
 subtotal DECIMAL(15,2) DEFAULT 0, tax_total DECIMAL(15,2) DEFAULT 0, total DECIMAL(15,2) DEFAULT 0,
 UNIQUE KEY uq_po(company_id,po_no), FOREIGN KEY(vendor_id) REFERENCES fc_vendors(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_purchase_order_lines (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, po_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NULL,
 description VARCHAR(255), quantity DECIMAL(15,3) NOT NULL, unit_price DECIMAL(15,2) NOT NULL,
 received_qty DECIMAL(15,3) DEFAULT 0, tax_rate DECIMAL(6,3) DEFAULT 0,
 FOREIGN KEY(po_id) REFERENCES fc_purchase_orders(id), FOREIGN KEY(product_id) REFERENCES fc_products(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_grns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, po_id BIGINT UNSIGNED NULL,
 grn_no VARCHAR(50) NOT NULL, received_date DATE NOT NULL, status ENUM('Draft','Inspected','Accepted','Rejected','Posted') DEFAULT 'Draft',
 remarks TEXT, UNIQUE KEY uq_grn(company_id,grn_no), FOREIGN KEY(po_id) REFERENCES fc_purchase_orders(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_vendor_bills (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, vendor_id BIGINT UNSIGNED NOT NULL,
 po_id BIGINT UNSIGNED NULL, grn_id BIGINT UNSIGNED NULL, bill_no VARCHAR(50) NOT NULL, vendor_invoice_no VARCHAR(80) NOT NULL,
 bill_date DATE NOT NULL, due_date DATE, status ENUM('Draft','Pending Approval','Approved','Posted','Partially Paid','Paid','Rejected') DEFAULT 'Draft',
 taxable_amount DECIMAL(15,2) DEFAULT 0, cgst DECIMAL(15,2) DEFAULT 0, sgst DECIMAL(15,2) DEFAULT 0, igst DECIMAL(15,2) DEFAULT 0,
 tds DECIMAL(15,2) DEFAULT 0, total DECIMAL(15,2) DEFAULT 0, posted_journal_id INT NULL,
 UNIQUE KEY uq_bill(company_id,bill_no), KEY ix_vendor_invoice(vendor_id,vendor_invoice_no),
 FOREIGN KEY(vendor_id) REFERENCES fc_vendors(id), FOREIGN KEY(po_id) REFERENCES fc_purchase_orders(id), FOREIGN KEY(grn_id) REFERENCES fc_grns(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_vendor_payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, vendor_id BIGINT UNSIGNED NOT NULL,
 payment_no VARCHAR(50) NOT NULL, payment_date DATE NOT NULL, payment_mode VARCHAR(20), bank_account_code VARCHAR(30),
 reference_no VARCHAR(100), amount DECIMAL(15,2) NOT NULL, tds DECIMAL(15,2) DEFAULT 0,
 status ENUM('Draft','Approved','Posted','Reversed') DEFAULT 'Draft', posted_journal_id INT NULL,
 UNIQUE KEY uq_vendor_payment(company_id,payment_no), FOREIGN KEY(vendor_id) REFERENCES fc_vendors(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_vendor_payment_allocations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, payment_id BIGINT UNSIGNED NOT NULL, bill_id BIGINT UNSIGNED NOT NULL,
 allocated_amount DECIMAL(15,2) NOT NULL, FOREIGN KEY(payment_id) REFERENCES fc_vendor_payments(id), FOREIGN KEY(bill_id) REFERENCES fc_vendor_bills(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_expense_vouchers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, voucher_no VARCHAR(50) NOT NULL,
 expense_date DATE NOT NULL, payee VARCHAR(180), category VARCHAR(100), cost_centre VARCHAR(80), description TEXT,
 taxable_amount DECIMAL(15,2) DEFAULT 0, tax_amount DECIMAL(15,2) DEFAULT 0, total DECIMAL(15,2) DEFAULT 0,
 payment_account VARCHAR(50), status ENUM('Draft','Submitted','Approved','Posted','Paid','Rejected') DEFAULT 'Draft',
 created_by INT NULL, posted_journal_id INT NULL, UNIQUE KEY uq_expense(company_id,voucher_no)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_bank_statement_lines (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, bank_account_code VARCHAR(30) NOT NULL,
 statement_date DATE NOT NULL, reference_no VARCHAR(100), narration VARCHAR(255), debit DECIMAL(15,2) DEFAULT 0,
 credit DECIMAL(15,2) DEFAULT 0, matched_source_type VARCHAR(40), matched_source_id BIGINT NULL,
 reconciliation_id BIGINT NULL, match_status ENUM('Unmatched','Matched','Excluded') DEFAULT 'Unmatched',
 KEY ix_bank_date(bank_account_code,statement_date), KEY ix_bank_ref(reference_no)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_reconciliation_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, type ENUM('Bank','Customer','Vendor','GST','TDS','Inventory') NOT NULL,
 period_start DATE NOT NULL, period_end DATE NOT NULL, status ENUM('Draft','In Progress','Reviewed','Completed') DEFAULT 'Draft',
 book_balance DECIMAL(15,2) DEFAULT 0, external_balance DECIMAL(15,2) DEFAULT 0, difference DECIMAL(15,2) DEFAULT 0,
 reviewer_id INT NULL, reviewed_at DATETIME NULL, notes TEXT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_inventory_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, product_id BIGINT UNSIGNED NOT NULL,
 movement_date DATE NOT NULL, movement_type ENUM('Opening','Receipt','Issue','Transfer In','Transfer Out','Adjustment','Return') NOT NULL,
 quantity DECIMAL(15,3) NOT NULL, unit_cost DECIMAL(15,2) DEFAULT 0, warehouse VARCHAR(100), source_type VARCHAR(40), source_id BIGINT,
 FOREIGN KEY(product_id) REFERENCES fc_products(id), KEY ix_stock(product_id,movement_date)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_fixed_assets (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, asset_code VARCHAR(50) NOT NULL,
 asset_name VARCHAR(180) NOT NULL, category VARCHAR(100), acquisition_date DATE, acquisition_cost DECIMAL(15,2) NOT NULL,
 residual_value DECIMAL(15,2) DEFAULT 0, useful_life_months INT DEFAULT 0, depreciation_method ENUM('Straight Line','Written Down Value') DEFAULT 'Straight Line',
 accumulated_depreciation DECIMAL(15,2) DEFAULT 0, location VARCHAR(100), status ENUM('Active','Disposed','Impaired') DEFAULT 'Active',
 UNIQUE KEY uq_asset(company_id,asset_code)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_depreciation_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, period DATE NOT NULL,
 status ENUM('Draft','Calculated','Posted','Reversed') DEFAULT 'Draft', total_depreciation DECIMAL(15,2) DEFAULT 0,
 journal_entry_id INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_depr_period(company_id,period)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_budgets (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, budget_code VARCHAR(50) NOT NULL,
 budget_name VARCHAR(180) NOT NULL, fiscal_year VARCHAR(12) NOT NULL, department VARCHAR(100), cost_centre VARCHAR(100),
 account_code VARCHAR(20), period_start DATE NOT NULL, period_end DATE NOT NULL, amount DECIMAL(15,2) NOT NULL,
 version_no INT DEFAULT 1, status ENUM('Draft','Submitted','Approved','Revised') DEFAULT 'Draft',
 UNIQUE KEY uq_budget(company_id,budget_code,version_no)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_employees (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, employee_code VARCHAR(40) NOT NULL,
 full_name VARCHAR(180) NOT NULL, department VARCHAR(100), designation VARCHAR(100), date_joined DATE,
 email VARCHAR(160), status ENUM('Active','Inactive') DEFAULT 'Active', UNIQUE KEY uq_employee(company_id,employee_code)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_payroll_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, payroll_period DATE NOT NULL,
 status ENUM('Draft','Calculated','Approved','Posted','Paid') DEFAULT 'Draft', gross_pay DECIMAL(15,2) DEFAULT 0,
 deductions DECIMAL(15,2) DEFAULT 0, net_pay DECIMAL(15,2) DEFAULT 0, journal_entry_id INT NULL,
 UNIQUE KEY uq_payroll(company_id,payroll_period)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_payroll_lines (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, payroll_run_id BIGINT UNSIGNED NOT NULL, employee_id BIGINT UNSIGNED NOT NULL,
 basic_pay DECIMAL(15,2) DEFAULT 0, allowances DECIMAL(15,2) DEFAULT 0, deductions DECIMAL(15,2) DEFAULT 0,
 net_pay DECIMAL(15,2) DEFAULT 0, FOREIGN KEY(payroll_run_id) REFERENCES fc_payroll_runs(id), FOREIGN KEY(employee_id) REFERENCES fc_employees(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_projects (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, project_code VARCHAR(40) NOT NULL,
 project_name VARCHAR(180) NOT NULL, client_name VARCHAR(180), start_date DATE, end_date DATE,
 budget DECIMAL(15,2) DEFAULT 0, status ENUM('Planned','Active','On Hold','Completed','Cancelled') DEFAULT 'Planned',
 UNIQUE KEY uq_project(company_id,project_code)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_audit_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, user_id INT NULL,
 event_type VARCHAR(80) NOT NULL, entity_type VARCHAR(80), entity_id BIGINT, before_json JSON NULL, after_json JSON NULL,
 ip_address VARCHAR(45), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY ix_audit_entity(entity_type,entity_id), KEY ix_audit_date(created_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_document_sequences (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, document_type VARCHAR(40) NOT NULL,
 fiscal_year VARCHAR(12) NOT NULL, prefix VARCHAR(20) NOT NULL, next_number BIGINT NOT NULL DEFAULT 1,
 UNIQUE KEY uq_doc_seq(company_id,document_type,fiscal_year)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fc_financial_periods (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL DEFAULT 1, fiscal_year VARCHAR(12) NOT NULL,
 period_name VARCHAR(20) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL,
 status ENUM('Open','Soft Closed','Closed') DEFAULT 'Open', closed_by INT NULL, closed_at DATETIME NULL,
 UNIQUE KEY uq_period(company_id,start_date,end_date)
) ENGINE=InnoDB;
-- Sample data is fictional, clearly demo-labelled, and intended for an isolated training/demo company.
INSERT IGNORE INTO fc_customers(company_id,customer_code,name,gstin,pan,email,phone,credit_limit,payment_terms_days) VALUES
(1,'DEMO-C001','ABC Industries (Demo)','33ABCDE1234F1Z5','ABCDE1234F','accounts@abc-demo.invalid','9000000001',250000,30),
(1,'DEMO-C002','Chennai Retail Demo','33BCDEF2345G1Z6','BCDEF2345G','finance@retail-demo.invalid','9000000002',100000,15),
(1,'DEMO-C003','Southern Services Demo','33CDEFG3456H1Z7','CDEFG3456H','billing@services-demo.invalid','9000000003',75000,30);
INSERT IGNORE INTO fc_vendors(company_id,vendor_code,name,gstin,pan,email,phone,credit_limit,payment_terms_days) VALUES
(1,'DEMO-V001','Metro Office Supplies Demo','33DEFGH4567J1Z8','DEFGH4567J','vendor@office-demo.invalid','9000000011',100000,30),
(1,'DEMO-V002','Tech Components Demo','33EFGHI5678K1Z9','EFGHI5678K','ap@tech-demo.invalid','9000000012',300000,45),
(1,'DEMO-V003','Utilities Provider Demo','33FGHIJ6789L1Z0','FGHIJ6789L','billing@utilities-demo.invalid','9000000013',50000,15);
INSERT IGNORE INTO fc_products(company_id,sku,name,item_type,uom,hsn_sac,tax_rate,cost_price,selling_price,reorder_level) VALUES
(1,'DEMO-SKU001','Laptop Demo','Goods','Nos','847130',18,45000,56000,5),
(1,'DEMO-SKU002','Monitor Demo','Goods','Nos','852852',18,9000,12000,8),
(1,'DEMO-SKU003','IT Consulting Demo','Service','Hour','998313',18,0,1500,0),
(1,'DEMO-SKU004','Office Chair Demo','Goods','Nos','940130',18,6500,8500,10);
INSERT IGNORE INTO fc_employees(company_id,employee_code,full_name,department,designation,date_joined,email) VALUES
(1,'DEMO-E001','Demo Employee One','Finance','Accountant','2025-04-01','employee1@demo.invalid'),
(1,'DEMO-E002','Demo Employee Two','Operations','Analyst','2025-06-01','employee2@demo.invalid'),
(1,'DEMO-E003','Demo Employee Three','Sales','Executive','2025-08-01','employee3@demo.invalid');
INSERT IGNORE INTO fc_projects(company_id,project_code,project_name,client_name,start_date,end_date,budget,status) VALUES
(1,'DEMO-P001','ERP Implementation Demo','ABC Industries (Demo)','2026-04-01','2026-09-30',500000,'Active'),
(1,'DEMO-P002','Website Revamp Demo','Chennai Retail Demo','2026-05-01','2026-07-31',150000,'Planned');
