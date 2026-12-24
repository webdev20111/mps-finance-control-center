# FinControl Enterprise — PHP/MySQL Local Demo

A local-host financial control and reconciliation MVP intended for learning, portfolio demos and workflow review with CA/CMA professionals. It is **not production-ready accounting software**.

## Included modules
- Login and user register (role labels)
- Company/client register
- Chart of Accounts
- Balanced journal-entry posting
- General ledger
- Trial balance
- Basic Profit & Loss and balance-sheet presentation
- Bank/customer/vendor/GST/TDS reconciliation records
- Exception queue and resolve workflow
- Compliance tracker
- Audit/activity log
- Sample transactions and fictional demo company

## Requirements
- PHP 8.0+ (PDO MySQL extension enabled)
- MySQL 5.7+/8 or MariaDB
- XAMPP / WAMP / Laragon

## Local installation (XAMPP)
1. Copy folder `fincontrol_enterprise` into `C:\xampp\htdocs\`.
2. Start Apache and MySQL in XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`.
4. Import `database/database.sql`. It creates database `fincontrol_enterprise` and sample data.
5. If MySQL root password is set, edit `config.php` (`$user`, `$pass`).
6. Open `http://localhost/fincontrol_enterprise/login.php`.

## Demo logins
- Admin: `admin@fincontrol.local` / `Demo@123`
- Accountant: `accountant@fincontrol.local` / `Demo@123`
- CMA: `cma@fincontrol.local` / `Demo@123`
- Auditor: `auditor@fincontrol.local` / `Demo@123`

## Sample data
Demo Manufacturing Private Limited; fictional ledger entries for capital, equipment, sales, customer partial receipt/TDS, inventory purchase, supplier payment, rent, salaries, utilities and service income; sample reconciliations, exceptions and compliance tasks.

## Important limitations / next development stage
- Role labels exist, but permissions are not enforced yet. All authenticated users can access most pages.
- No multi-tenant isolation, CSRF protection, import/export, document evidence uploads, automated GST/TDS filing, bank feeds, recurring journals, period locks, reversing journals, adjustment posting, or full statutory report formatting.
- Reconciliation differences create exceptions only; no automatic adjustment journal is posted.
- The seeded example TDS receivable account is included as account code 1400. Tax calculations and applicability are illustrative only.
- P&L/Balance Sheet output is a demo presentation; production needs opening balances, closing entries, retained earnings roll-forward, reporting period filters and accountant-reviewed logic.
- Use fictional data only. Review security and accounting logic with qualified professionals before any live financial use.

## Phase 2 financial intelligence modules
Additional pages are located in `phase2/` and are linked in the main navigation:
- Profit & Loss statement (period filter and account detail)
- Balance Sheet (as-of date, current period result, balance check)
- Cash Flow (cash movement direct view; heuristic classification)
- Working Capital (liquidity balances and ratios)
- Financial Ratios
- Budget vs Actual (seeded monthly sample budget)
- Costing & Product Profitability (seeded product cost cards and cost centres)
- Month-End Closing checklist (status updates recorded in audit log)

### Database
Fresh local install: import the updated `database/database.sql` once.
Existing installation: import `database/phase2_upgrade.sql` only (additive migration; do not re-import the main database.sql because the starter SQL drops and recreates core tables).

### Phase 2 routes
`phase2/profit_loss.php`, `phase2/balance_sheet.php`, `phase2/cash_flow.php`, `phase2/working_capital.php`, `phase2/ratios.php`, `phase2/budget.php`, `phase2/costing.php`, `phase2/month_close.php`.

These are prototype financial calculations for demo data. Confirm accounting mappings, date windows, classifications, and tax/statutory treatment with a CA/CMA before using for professional work. Sample records are fictional.

## Phase 2 — Financial intelligence
The Phase 2 source now includes dedicated Profit & Loss, Balance Sheet, Cash Flow, Working Capital, Financial Ratios, Budget & Forecast, Costing & Profitability, and Month-End Closing pages. Navigation is updated and the executive dashboard from the dashboard upgrade is included.

**Existing database:** import `database/phase2_upgrade.sql` only. This is an additive migration; do not reimport the starter `database/database.sql` into a database that already contains your data, because the starter script recreates core tables.

**Fresh local install:** import `database/database.sql` once. It includes the Phase 2 tables and sample seeds.

See `PHASE2_STATUS.md` for the current implementation and prototype limitations.


## Enterprise operational modules update (Nov 2026)
This source archive adds an Operational Finance Workbench with shared record creation, search, status workflow updates, and workflow-event audit entries for Sales & Income, Purchase & Vendors, Expenses, Cash & Bank, Tax & Compliance, Inventory, Fixed Assets, Budgets, Cost Centres, Audit Findings and Closing Tasks. It includes fictional sample operational records. These workbench records are not yet fully auto-posted into the double-entry ledger; module screens are CRUD/workflow starter functionality and require accounting posting integration/testing before live use.

### Upgrade an existing database
1. Back up the existing database first.
2. If Phase 2 is already installed, import `database/enterprise_modules_upgrade.sql` only (it is additive).
3. If the existing database is Phase 1 only, import `database/phase2_upgrade.sql`, then `database/enterprise_modules_upgrade.sql`.
4. Configure `config.php`, then upload the source folder.

### Fresh installation
For a new database, import `database/FinControl_Enterprise_Fresh_Install.sql` (also copied as `database/database.sql`). Select your hosting-created database in phpMyAdmin before importing. **Fresh install SQL recreates the original core tables; do not import it over an existing database.**

### Added Workbench pages
- `modules.php`: module directory
- `workbench.php?module=<module_key>`: shared module record form, search/list and status workflow
- `modules_catalog.php`: module definitions/field labels/status choices

Demo data and tax values are illustrative. The new module workbench is an operational workflow scaffold; journal posting, detailed reconciliation matching, file attachment processing, statutory calculations and role permissions still need dedicated implementation and validation before production.

## AI Configuration (Ask FinCon & AI Assistant)
`ai_service.php` reads provider settings exclusively from environment variables (see `.env.example` for placeholders; never commit real keys).

| Variable | Default | Description |
| --- | --- | --- |
| `AI_PROVIDER` | `ollama` | AI backend to use: `ollama`, `gemini`, or `openai`. |
| `OLLAMA_URL` | `http://localhost:11434` | Ollama base URL when `AI_PROVIDER=ollama`. |
| `OLLAMA_MODEL` | `llama3.2` | Ollama model name (tool calling is supported for `ollama`). |
| `GEMINI_API_KEY` | _(unset)_ | Gemini API key when `AI_PROVIDER=gemini` (sent via `x-goog-api-key` header). |
| `GEMINI_MODEL` | `gemini-2.5-flash` | Gemini model for `generateContent`. |
| `AI_BASE_URL` | `https://api.openai.com/v1` | Base URL for any OpenAI-compatible `/v1/chat/completions` endpoint when `AI_PROVIDER=openai`. |
| `AI_API_KEY` | _(unset)_ | Bearer API key when `AI_PROVIDER=openai`. |
| `AI_MODEL` | `gpt-4o-mini` | Model name sent to the OpenAI-compatible endpoint. |

Note: Tool calling in the AI Assistant (`ai_chat()` with tools) is implemented for `ollama`. Selecting `gemini` or `openai` enables Ask FinCon text extraction (`ai_json()`), while tool-calling chat cleanly reports that the AI assistant is not available right now.

