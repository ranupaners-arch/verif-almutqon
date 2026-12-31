# Verif Al-Mutqon — Laravel 13 migration pilot

Separate Laravel application for incremental migration; existing legacy public/ remains authoritative. PHP 8.3+, Composer and PostgreSQL using the existing SQL schema. No production routing change.

## Local development

Use a disposable database and storage. From modern/ copy .env.example to .env, configure disposable database and test-only verification credentials, run composer install, php artisan key:generate and php artisan serve --host=127.0.0.1 --port=8012. Use only modern/public as a staging document root. Never commit production credentials or point tests at live data.

## Verified scope

- Public verification at / and /index.php, token priority, legacy partial recipient masking for short codes, revocation and rate limiting.
- Document API at /api/v1/dokumen.php: create, replace_pdf, revoke and restore; legacy response shape, code_6digit alias, document types, numbering, audit and idempotent creation.
- Staff API at /api/v1/staf.php: upsert, toggle, rename_id, update_email, update_password, update_profile. Transactional updates, protected director/system accounts, exact-link checks and conservative avatar cleanup. Staff session dashboard now lists/searches document records, creates documents, uploads owned PDFs, and gates revoke/restore/delete actions by role.
- Signed /download.php PDF access preserves legacy HMAC contract; short code alone does not grant a download.
- Original HTTP contract suite runs unchanged against Laravel on a fresh disposable database; actual Almutqon VerifClient tests create, idempotence, upload, revoke and staff upsert.
- Composer lockfile committed and verified.

Checkpoint: revision 29bed81c9fe7ac0e7f6a673e4ccbc27cca79111a, GitHub Actions run 52776614248, successful. Original contract against Laravel: 50/50. Actual client contract: 5/5. Legacy regression suite also passes; that does not imply legacy staff UI was ported.

## Remaining production gates

Staff management, profile, password change and a gated email recovery pilot are implemented. Invoice listing/deletion and filtered audit are implemented; the legacy invoice page has no edit/update action. Continuous camera QR scanning is implemented with an explicit start/stop control, local BarcodeDetector decoding, and fake-browser tests. It still needs secure-context, device, permission, static .mjs MIME and visual/mobile checks on staging. Test concurrency, file/storage reconciliation, rate-limit cleanup, authorization, accessibility and production-sized staging data before cutover.

Preserve database IDs, existing public verification links, tokens, PDFs, staff links and the legacy APP_SECRET_KEY during actual deployment; staging must use test keys. Coordinate with the Almutqon migration ledger and its CUTOVER.md checklist. Obtain owner approval before production routing changes, rehearse backup/restore, and never run simultaneous conflicting legacy and Laravel writers. No live database, production server or secret was accessed by the pilot.

## QR photo pilot

Open /index.php#scan in a secure browser supporting BarcodeDetector (qr_code) and image bitmap decoding. Camera access begins only after choosing “Aktifkan kamera”; “Hentikan kamera”, page leave, page hide, errors and a valid QR all stop every media track. A still or chosen image up to 12 MB remains supported. Decode stays local and only the six-character code or 64-digit hexadecimal token goes to the existing verification endpoint. Manual entry remains available. Node’s offline fake-browser tests exercise start, failure, success and resource cleanup; real device permission and MIME behavior remain staging checks.

## Staff session pilot

Public page → /staff.php → /dashboard.php. Laravel web middleware applies only to staff pages. Active NIP/password login records audit events, rotates the session and rechecks active status on the read-only dashboard. Counts follow app/Support/dokumen_data.php. POST logout invalidates the session. Use isolated file sessions and a test APP_KEY. The legacy login_failed window defaults to five failures per IP in 900 seconds. Successful authentication releases its own reservation only. Document operator actions now include the staff dashboard, document creation/list/search, owned PDF upload, admin/director revoke/restore/delete, invoice listing and admin/director deletion, filtered admin/director audit, staff name/email/avatar changes, password change, and one-time 30-minute password reset links. Recovery is disabled by default with STAFF_RECOVERY_ENABLED=false; test mail is faked. Legacy data_invoice.php only lists and deletes invoices, so the pilot adds no invoice edit behavior. Broader reporting remains pending; the read-only numbered-document recap is now available to all active staff.


## Staff account pilot
The staff portal now includes /profil.php (name, avatar and email changes), /change_password.php,
and the legacy reset endpoints /lupa_password.php and /reset_password.php. Name, email,
avatar, password and reset writes are audited. Email changes require the current password;
avatar files are MIME and size checked and served through the authenticated owner route.
Reset requests are rate-limited, enumeration-neutral, use hashed one-time tokens with a
30-minute expiry, and update password hashes with the legacy letter-and-number rule.
Email recovery stays off unless STAFF_RECOVERY_ENABLED is explicitly enabled. CI uses a
fake mail transport; email delivery, staging configuration and SMTP were not tested.


## Number recap pilot
The read-only /rekap_nomor.php page follows the legacy rule: show only numbered
documents, include unused numbers through 5,000, count gaps, and omit invoices.
All active staff can view it. Synthetic PostgreSQL tests cover large-range handling, revoked
documents and invoice exclusion. Large ranges list used numbers only.
