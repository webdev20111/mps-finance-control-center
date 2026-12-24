# FinControl Enterprise — Updated foundation package

Includes the current PHP/MySQL application, existing module catalogue, core accounting screens, demo dataset, additive relational schema foundation, environment-based DB config, and journal posting helper.


## Important scope honesty
This is **not yet a complete production-ready ERP**. The catalogue includes the requested modules, but not all modules are wired to dedicated relational workflows or accounting automation. Read `PRODUCTION_SCOPE_AND_STATUS.md` before deployment.

### Package files
- `database/database.sql` — fresh-install base (destructive DROP statements; use only on a new database)
- `database/production_foundation_upgrade.sql` — additive schema migration and sample master data for existing installation
- `includes/posting_engine.php` — balanced transaction posting helper (foundation only)
- `config.php` — environment-variable DB config and baseline session configuration
- `modules_catalog.php` — current module catalogue

### Demo credentials (fresh-install SQL only)
- Admin: `admin@fincontrol.local` / `Demo@123`
- Accountant: `accountant@fincontrol.local` / `Demo@123`
- CMA: `cma@fincontrol.local` / `Demo@123`
- Auditor: `auditor@fincontrol.local` / `Demo@123`
Change/remove all demo credentials before any public deployment.
