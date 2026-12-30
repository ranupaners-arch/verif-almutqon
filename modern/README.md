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

## Document API and downloads

Laravel pilot implements POST /api/v1/dokumen.php with existing Bearer token, system actor, rate limits, document types, idempotent create, replace_pdf, revoke, restore and audit. HMAC download uses the same APP_SECRET_KEY and path. Token-only access gets a signed link; code-only lookup never does. API and PDF tests run on disposable DB/storage. Staff API, staff dashboard, camera UI and cross-repository end-to-end parity are still pending. For local pilot set the same variables as legacy (using test-only secrets); don't copy production keys into Git. Existing legacy endpoint remains authoritative until parity and deployment review.

## Staff API pilot

The six v1 staff actions now have a Laravel implementation with transaction/audit handling, preserved response shape, link conflict checks and director/system-account protection. Director profile/password/email changes require an exact existing link. Avatar file cleanup is deliberately conservative. Human staff dashboard, reset flow, QR scanner, full cross-repo contract run and production cutover remain pending.

## Original HTTP and cross-repository contract gate

The unchanged legacy contract_test.php also runs against the Laravel server on a fresh disposable DB. The actual Almutqon VerifClient at the pinned migration commit exercises invoice create, idempotence, multipart PDF replacement, revoke and staff upsert. The Laravel public lookup uses legacy-compatible partial recipient masking. The human staff dashboard and camera UI still require migration and tests.
