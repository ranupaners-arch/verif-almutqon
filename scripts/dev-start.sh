#!/usr/bin/env bash
# scripts/dev-start.sh — nyalakan database lokal dan server PHP.
# Pakai:  scripts/dev-start.sh        (hentikan server dengan Ctrl+C)
# Port server diambil dari APP_URL di .env; database dari VERIF_DEV_CONTAINER (bawaan verif-dev-db).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT}"

CONTAINER="${VERIF_DEV_CONTAINER:-verif-dev-db}"
gagal() { echo "GAGAL: $*" >&2; exit 1; }

[[ -f .env ]] || gagal ".env belum ada. Jalankan scripts/dev-setup.sh terlebih dahulu."
docker container inspect "${CONTAINER}" >/dev/null 2>&1 || gagal "Container '${CONTAINER}' belum ada. Jalankan scripts/dev-setup.sh terlebih dahulu."

docker start "${CONTAINER}" >/dev/null
for _ in $(seq 1 60); do
    docker exec "${CONTAINER}" pg_isready -U verif -q 2>/dev/null && break
    sleep 1
done
docker exec "${CONTAINER}" pg_isready -U verif -q || gagal "Database tidak siap. Cek: docker logs ${CONTAINER}"

PORT="$(grep -E '^APP_URL=' .env | sed -E 's|.*:([0-9]+)/?$|\1|')"
[[ "${PORT}" =~ ^[0-9]+$ ]] || gagal "Tidak bisa membaca port dari APP_URL di .env."
if ss -ltn 2>/dev/null | awk '{print $4}' | grep -qE "[:.]${PORT}$"; then
    gagal "Port ${PORT} sudah dipakai (mungkin server ini sudah jalan). Hentikan dulu: pkill -f 'localhost:${PORT}'"
fi

echo "Aplikasi: http://localhost:${PORT}  (Ctrl+C untuk berhenti)"
exec php -d upload_max_filesize=12M -d post_max_size=14M -S "localhost:${PORT}" -t public
