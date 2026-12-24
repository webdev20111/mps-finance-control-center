# FinControl Enterprise — scope, current delivery, and production status

## This package is an implementation foundation, not a certified production ERP
The requested enterprise scope is large. This release retains the existing PHP application and its module catalogue/workbench and adds an additive relational schema foundation for customer/vendor/product masters, sales invoices and lines, customer receipts/allocation, credit notes, purchase orders/lines, GRNs, vendor bills/payments/allocation, expenses, bank statement lines/reconciliation runs, inventory movements, fixed assets/depreciation, budgets, employees/payroll, projects, audit events, document sequences and financial periods. It includes fictional demo masters and environment-driven DB configuration, and a balanced-journal posting utility.

**Not honestly represented as complete:** the existing module workbench is still generic and does not yet provide fully implemented workflows for every catalog item. The relational tables are not all wired to user interfaces, automatic postings, approval chains, tax computations, reporting, reconciliations, or permissions. Payroll/tax calculations are not statutory-certified. Do not use this release for live financial posting, tax filing, payroll, or production client records until implementation, security review, and accounting/tax validation are completed.

## Install / upgrade
1. Back up the database and files.
2. Create/select the database and import the existing `database/database.sql` **only for a fresh installation**. It is destructive to existing core tables; do not import into an existing installation.
3. Existing installation: import `database/production_foundation_upgrade.sql` (additive) into the selected database. This migration is intended not to drop existing tables.
4. Configure DB variables using environment variables `FC_DB_HOST`, `FC_DB_NAME`, `FC_DB_USER`, `FC_DB_PASS` or edit `config.php` for local XAMPP.
5. Confirm PHP PDO MySQL and MySQL/MariaDB versions support the SQL features used. Check import output for errors.
6. For production hosting: rotate any credentials previously shared, use HTTPS, set non-demo passwords, disable public registration if not required, and remove demo users/data. Restrict file permissions and configure backups.

## Demo data
The additive migration inserts fictional customer/vendor/product/employee/project rows marked `DEMO-`. Email addresses use `.invalid`. Demo GST/PAN-like identifiers are placeholders and must not be used for filings.

## Scope catalogue
The existing module catalogue contains sales/income, purchase/vendors, expenses, cash/bank, tax/compliance, inventory, fixed assets, budgets/CMA, audit/controls, and period closing module entries. See `modules_catalog.php`. These entries are not proof of complete implementation.

## Remaining acceptance requirements before production
- Wire each document workflow to its dedicated tables with input validation and authorization checks.
- Transactional posting, balancing, source-document idempotency, immutable posted documents and reversal workflows.
- Proper approval matrix/maker-checker; company and branch isolation enforced in every query.
- GST/TDS/TCS and payroll rule tables with effective dates, validated by professionals.
- Full bank/customer/vendor/ITC/stock reconciliation and exception handling.
- Reports sourced from posted ledgers; export controls and access permissions.
- Automated integration, negative-path, migration, security, load and backup-restore tests.
- Review HTTPS, CSRF protection on every POST, session rotation at login, rate limits, MFA options, secure password reset, least privilege, logs and file upload validation.

## Posting utility
`includes/posting_engine.php` offers a balanced, transactional journal creation function. It is not yet connected to all business workflows. Use only in development/testing until integration and tests are completed.
