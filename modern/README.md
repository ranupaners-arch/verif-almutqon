# Verif Al-Mutqon — Laravel 13 pilot

Separate Laravel application for incremental verification migration. Existing
public/ and API endpoints remain authoritative. PHP 8.3+, Composer and
PostgreSQL (existing schema/migrations). Run tests/run.sh with
VERIF_MODERN_PILOT=1 after composer install in modern/. The script runs legacy
contract, dashboard, staff, migration and rate-limit tests plus the pilot.

For local development copy .env.example to .env, set disposable database
credentials, run composer install, php artisan key:generate, and php artisan
serve --host=127.0.0.1 --port=8012. Never point pilot at production.
Use modern/public only for a separate staging server.

Ported: public lookup at / and /index.php, token priority, code masking,
revocation and database rate limiting. Code-only mode masks the whole
recipient. No stored token, PDF path or download signature in HTML.
Remaining: exact UI and camera scan, HMAC downloads, staff login/RBAC,
document types/numbering, audit and full API contract (create, replace_pdf,
revoke, restore and staff sync). Keep old URLs, code alias, tokens, staff
IDs, database and APP_SECRET_KEY across cutover. Add cross-repo E2E tests,
rate-limit cleanup, concurrency compatibility and rollback. Commit lockfile
before release. Do not deploy or merge until these gates pass.
