#!/usr/bin/env bash
# tests/run.sh — jalankan test kontrak API v1 + verifikasi publik.
#
# Menyalakan MariaDB sementara di Docker (data di tmpfs, hanya 127.0.0.1) dan
# `php -S`, lalu menjalankan tests/contract_test.php. Semua kredensial dibuat
# acak per proses dan hanya hidup di environment proses ini (tidak ditulis ke
# disk, tidak menyentuh .env). Semua resource dibersihkan saat selesai.
#
# Pakai: tests/run.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DB_CONTAINER="verif-test-db"
DB_IMAGE="${VERIF_TEST_DB_IMAGE:-mariadb:10.11}"
DB_PORT="${VERIF_TEST_DB_PORT:-3307}"
APP_PORT="${VERIF_TEST_APP_PORT:-8099}"

command -v docker >/dev/null || { echo "docker tidak ditemukan." >&2; exit 1; }
command -v php >/dev/null || { echo "php tidak ditemukan." >&2; exit 1; }

rand() { openssl rand -hex 24; }

export DB_HOST=127.0.0.1
export DB_PORT
export DB_DATABASE=verif_test
export DB_USERNAME=verif
export DB_PASSWORD="$(rand)"
DB_ROOT_PASSWORD="$(rand)"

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

PHP_PID=""
cleanup() {
    [[ -n "${PHP_PID}" ]] && kill "${PHP_PID}" 2>/dev/null || true
    docker rm -f "${DB_CONTAINER}" >/dev/null 2>&1 || true
    rm -rf "${STORAGE_DIR}"
}
trap cleanup EXIT

docker rm -f "${DB_CONTAINER}" >/dev/null 2>&1 || true
docker run -d --rm --name "${DB_CONTAINER}" \
    -e MARIADB_ROOT_PASSWORD="${DB_ROOT_PASSWORD}" \
    -e MARIADB_DATABASE="${DB_DATABASE}" \
    -e MARIADB_USER="${DB_USERNAME}" \
    -e MARIADB_PASSWORD="${DB_PASSWORD}" \
    --tmpfs /var/lib/mysql \
    -p "127.0.0.1:${DB_PORT}:3306" \
    "${DB_IMAGE}" >/dev/null

echo "Menunggu database siap..."
for _ in $(seq 1 60); do
    if php "${ROOT}/tests/db_setup.php" ping 2>/dev/null; then
        break
    fi
    sleep 1
done
php "${ROOT}/tests/db_setup.php" init

php -d sendmail_path=/bin/true -S "127.0.0.1:${APP_PORT}" -t "${ROOT}/public" >"${VERIF_TEST_APP_LOG:-/dev/null}" 2>&1 &
PHP_PID=$!
for _ in $(seq 1 30); do
    curl -s -o /dev/null "${APP_URL}/index.php" && break
    sleep 0.2
done

php "${ROOT}/tests/contract_test.php"
php "${ROOT}/tests/dashboard_test.php"
php "${ROOT}/tests/staf_test.php"
