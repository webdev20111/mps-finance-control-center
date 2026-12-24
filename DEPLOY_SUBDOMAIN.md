# FinControl Enterprise — Complete deployment package

## Recommended subdomain
**finance.mpssoftware.in**

Purpose: demo/portfolio subdomain for FinControl Enterprise.

## Hosting deployment (cPanel/shared hosting)
1. In your hosting control panel, create subdomain `finance.mpssoftware.in` and set its document root to a dedicated folder, e.g. `public_html/finance` (or the hosting provider's subdomain root).
2. Upload and extract this complete project into that document root. Ensure `index.php`, `login.php`, `config.php`, `assets/`, `phase2/`, `includes/`, and `database/` are at the root of the document root—not nested inside another `fincontrol_enterprise` directory.
3. Create a MySQL database and database user in the hosting panel. Grant the user privileges to the new database.
4. Import `database/database.sql` into the new database using phpMyAdmin. This is for a fresh installation only; it recreates starter tables. Do not import it into an existing populated database.
5. Edit `config.php` with the database host/name/user/password supplied by your hosting provider. For production, use the provider's database hostname (not necessarily `localhost`).
6. Confirm PHP 8+ and PDO MySQL are enabled, and set the domain/subdomain SSL certificate to active.
7. Visit `https://finance.mpssoftware.in/login.php` and sign in with a demo account below. Change/remove demo accounts before public use.

## Demo credentials (change before public deployment)
- Admin: `admin@fincontrol.local` / `Demo@123`
- Accountant: `accountant@fincontrol.local` / `Demo@123`
- CMA: `cma@fincontrol.local` / `Demo@123`
- Auditor: `auditor@fincontrol.local` / `Demo@123`

## Existing Phase 1 database upgrade
If an existing FinControl database already has Phase 1 installed, back it up first and import `database/phase2_upgrade.sql` only. Do not import `database/database.sql` into an existing database.

## Security / accounting warning
This is a prototype for demonstration and evaluation. Before making it publicly accessible or using actual client data, it requires security review and upgrades including enforced role permissions, tenant isolation, CSRF protection, secure cookie/session settings, rate limiting, stronger password policy, backup/restore testing, private document storage, input validation review, period locking, reviewed accounting/tax rules and professional validation. Use fictional sample data only until these are implemented.

## Suggested DNS
Create a DNS record at your domain/DNS provider:
- Type: `A` (if hosting gives an IP) or `CNAME` (if host specifies a target)
- Name/Host: `finance`
- Target: the hosting IP or target hostname given by your host

DNS target values depend on the hosting provider; do not guess them. After DNS and subdomain setup, issue SSL for the subdomain.
