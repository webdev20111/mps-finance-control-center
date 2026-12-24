# Upgrade existing FinControl Enterprise

**Back up your current database before import.** The upgrade is additive and should not drop existing core tables.

## Existing database with Phase 2 installed
1. Select the existing FinControl database in phpMyAdmin.
2. Import `database/enterprise_modules_upgrade.sql`.
3. Upload/replace the source with this updated project folder (retain your real `config.php` database credentials).
4. Login and open **Enterprise Modules** from the sidebar.

## Existing Phase 1-only database
Import `database/phase2_upgrade.sql` first, then `database/enterprise_modules_upgrade.sql`.

## Fresh database
Select the hosting-created database in phpMyAdmin and import `database/FinControl_Enterprise_Fresh_Install.sql`.
**Do not run fresh-install SQL over your existing data.** It recreates the starter core tables.

## Demo accounts
The original demo accounts remain from the base installer. Password: `Demo@123` (change after testing).

## Scope notes
The new Workbench supports sample record creation, search/listing and status updates with workflow history. It does not yet automatically create balanced journals from every operational module; advanced invoice-line items, bank-match algorithms, tax-rule calculations, attachment storage, role enforcement and statutory filing integrations are not yet implemented. Treat it as a functional module workbench, not production-ready accounting software.
