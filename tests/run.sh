#!/usr/bin/env bash
# tests/run.sh — jalankan test kontrak API v1 + verifikasi publik.
#
# Menyalakan PostgreSQL sementara di Docker (data di tmpfs, hanya 127.0.0.1) dan
# `php -S`, lalu menjalankan tests/contract_test.php. Semua kredensial dibuat
# acak per proses dan hanya hidup di environment proses ini (tidak ditulis ke
# disk, tidak menyentuh .env). Semua resource dibersihkan saat selesai.
#
# Pakai: tests/run.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DB_CONTAINER="verif-test-db"
DB_IMAGE="${VERIF_TEST_DB_IMAGE:-postgres:18}"
DB_PORT="${VERIF_TEST_DB_PORT:-5433}"
APP_PORT="${VERIF_TEST_APP_PORT:-8099}"

command -v docker >/dev/null || { echo "docker tidak ditemukan." >&2; exit 1; }
command -v php >/dev/null || { echo "php tidak ditemukan." >&2; exit 1; }

rand() { openssl rand -hex 24; }

export DB_HOST=127.0.0.1
export DB_PORT
export DB_DATABASE=verif_test
export DB_USERNAME=verif
export DB_PASSWORD="$(rand)"

export APP_ENV=testing
export APP_DEBUG=false
export APP_URL="http://127.0.0.1:${APP_PORT}"
export APP_SECRET_KEY="$(rand)"
export VERIF_API_TOKEN="$(rand)"
export VERIF_API_SYSTEM_ACTOR_KEY="almutqon-bridge"
export VERIF_TEST_ADMIN_PASSWORD="$(rand)"
export MAIL_ENABLED=true
export MAIL_FROM="noreply@example.test"
export MAX_API_ATTEMPTS=1000
export MAX_VERIFY_ATTEMPTS=1000

STORAGE_DIR="$(mktemp -d)"
mkdir -p "${STORAGE_DIR}/uploads" "${STORAGE_DIR}/logs"
export APP_STORAGE_PATH="${STORAGE_DIR}"
# Bila VERIF_TEST_APP_LOG diisi, log aplikasi (app_log) ikut disimpan di sebelahnya.
if [[ -n "${VERIF_TEST_APP_LOG:-}" ]]; then
    export APP_LOG_DIR="${VERIF_TEST_APP_LOG}.d"
    mkdir -p "${APP_LOG_DIR}"
fi

PHP_PID=""
cleanup() {
    [[ -n "${PHP_PID}" ]] && kill "${PHP_PID}" 2>/dev/null || true
    docker rm -f "${DB_CONTAINER}" >/dev/null 2>&1 || true
    rm -rf "${STORAGE_DIR}"
}
trap cleanup EXIT

docker rm -f "${DB_CONTAINER}" >/dev/null 2>&1 || true
docker run -d --rm --name "${DB_CONTAINER}" \
    -e POSTGRES_USER="${DB_USERNAME}" \
    -e POSTGRES_PASSWORD="${DB_PASSWORD}" \
    -e POSTGRES_DB="${DB_DATABASE}" \
    --tmpfs /var/lib/postgresql \
    -p "127.0.0.1:${DB_PORT}:5432" \
    "${DB_IMAGE}" >/dev/null

echo "Menunggu database siap..."
for _ in $(seq 1 60); do
    if php "${ROOT}/tests/db_setup.php" ping 2>/dev/null; then
        break
    fi
    sleep 1
done
php "${ROOT}/tests/db_setup.php" init
php "${ROOT}/app/Database/migrate.php"

if [[ "${VERIF_TARGET:-legacy}" == modern ]]; then
    export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    php -S "127.0.0.1:${APP_PORT}" -t "${ROOT}/modern/public" "${ROOT}/modern/public/index.php" >"${VERIF_TEST_APP_LOG:-/dev/null}" 2>&1 &
    PHP_PID=$!
    for _ in $(seq 1 30); do
        curl -fsS -o /dev/null "${APP_URL}/up" && break
        sleep 0.2
    done
    php "${ROOT}/tests/contract_test.php"
    if [[ -n "${ALMUTQON_CLIENT_PATH:-}" ]]; then
        php "${ROOT}/modern/scripts/cross-repo-contract.php"
    fi
    exit 0
fi

php -d sendmail_path=/bin/true -S "127.0.0.1:${APP_PORT}" -t "${ROOT}/public" >"${VERIF_TEST_APP_LOG:-/dev/null}" 2>&1 &
PHP_PID=$!
for _ in $(seq 1 30); do
    curl -s -o /dev/null "${APP_URL}/index.php" && break
    sleep 0.2
done

php "${ROOT}/tests/contract_test.php"
php "${ROOT}/tests/dashboard_test.php"
php "${ROOT}/tests/staf_test.php"
php "${ROOT}/tests/migrate_test.php"
php "${ROOT}/tests/ratelimit_test.php"

if [[ "${VERIF_MODERN_PILOT:-0}" == 1 ]]; then
    (
        cd "${ROOT}/modern"
        export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
        export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
        find app bootstrap config routes tests -name '*.php' -print0 | xargs -0 -n1 php -l
        composer test
    )
fi
