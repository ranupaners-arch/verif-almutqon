#!/usr/bin/env bash
# scripts/dev-setup.sh — siapkan lingkungan lokal sekali jalan:
# PostgreSQL di Docker, .env, tabel, migrasi, dan satu akun login.
#
# Pakai:  scripts/dev-setup.sh
# Aman diulang: skrip berhenti tanpa mengubah apa pun bila .env atau container sudah ada.
#
# Bisa diatur lewat environment (semua opsional):
#   VERIF_DEV_APP_PORT=8000  VERIF_DEV_DB_PORT=5434  VERIF_DEV_CONTAINER=verif-dev-db
#   VERIF_DEV_VOLUME=verif-dev-pgdata  VERIF_DEV_LOGIN_FILE=~/.verif-dev-login
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT}"

CONTAINER="${VERIF_DEV_CONTAINER:-verif-dev-db}"
VOLUME="${VERIF_DEV_VOLUME:-verif-dev-pgdata}"
DB_PORT="${VERIF_DEV_DB_PORT:-5434}"
APP_PORT="${VERIF_DEV_APP_PORT:-8000}"
LOGIN_FILE="${VERIF_DEV_LOGIN_FILE:-${HOME}/.verif-dev-login}"

gagal() { echo "GAGAL: $*" >&2; exit 1; }

for cmd in docker php openssl; do
    command -v "${cmd}" >/dev/null || gagal "'${cmd}' tidak ditemukan."
done
docker info >/dev/null 2>&1 || gagal "Docker tidak berjalan. Coba: sudo systemctl start docker"

[[ ! -e .env ]] || gagal ".env sudah ada. Untuk mengulang dari nol lihat docs/SETUP-LOKAL.md bagian 'Mengulang dari nol'."
docker container inspect "${CONTAINER}" >/dev/null 2>&1 && gagal "Container '${CONTAINER}' sudah ada. Lihat docs/SETUP-LOKAL.md bagian 'Mengulang dari nol'."
for port in "${APP_PORT}" "${DB_PORT}"; do
    if ss -ltn 2>/dev/null | awk '{print $4}' | grep -qE "[:.]${port}$"; then
        gagal "Port ${port} sudah dipakai program lain. Pilih port lain, mis. VERIF_DEV_APP_PORT=8001 scripts/dev-setup.sh"
    fi
done

DB_PASS="$(openssl rand -hex 16)"
LOGIN_PASS="Lokal$(openssl rand -hex 4)9"

echo "1/5 Menyalakan PostgreSQL (container ${CONTAINER}, port ${DB_PORT})..."
docker run -d --name "${CONTAINER}" --restart unless-stopped \
    -e POSTGRES_USER=verif -e POSTGRES_PASSWORD="${DB_PASS}" -e POSTGRES_DB=verif \
    -v "${VOLUME}:/var/lib/postgresql" \
    -p "127.0.0.1:${DB_PORT}:5432" postgres:18 >/dev/null

for _ in $(seq 1 60); do
    docker exec "${CONTAINER}" pg_isready -U verif -q 2>/dev/null && break
    sleep 1
done
sleep 2
docker exec "${CONTAINER}" pg_isready -U verif -q || gagal "Database tidak siap. Cek: docker logs ${CONTAINER}"

echo "2/5 Menulis .env..."
umask 077
cat > .env <<EOF
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost:${APP_PORT}
APP_SECRET_KEY=$(openssl rand -hex 32)
DB_HOST=127.0.0.1
DB_PORT=${DB_PORT}
DB_DATABASE=verif
DB_USERNAME=verif
DB_PASSWORD=${DB_PASS}
VERIF_API_TOKEN=$(openssl rand -hex 32)
VERIF_API_SYSTEM_ACTOR_KEY=almutqon-bridge
MAIL_ENABLED=false
EOF

echo "3/5 Membuat tabel..."
docker exec -i "${CONTAINER}" psql -U verif -d verif -v ON_ERROR_STOP=1 -q < app/Database/schema.sql

echo "4/5 Menerapkan migrasi..."
php app/Database/migrate.php

echo "5/5 Membuat akun login..."
HASH="$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "${LOGIN_PASS}")"
docker exec -i "${CONTAINER}" psql -U verif -d verif -v ON_ERROR_STOP=1 -q -v hash="${HASH}" <<'SQL'
INSERT INTO staff (nip, nama_lengkap, jabatan, email, password, role)
VALUES ('ADMIN-001', 'Direktur Lokal', 'Direktur', 'direktur@example.test', :'hash', 'direktur');
SQL
printf 'ID: ADMIN-001\nPassword: %s\n' "${LOGIN_PASS}" > "${LOGIN_FILE}"

cat <<EOF

SELESAI.
  Jalankan aplikasi : scripts/dev-start.sh
  Buka di browser   : http://localhost:${APP_PORT}  (tab "Portal Staff")
  ID dan password   : cat ${LOGIN_FILE}
EOF
