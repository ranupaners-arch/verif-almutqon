# Perintah singkat untuk pengembangan lokal. Ketik `make` untuk daftar perintah.
.PHONY: help setup dev stop db test reset
.DEFAULT_GOAL := help

help:
	@echo "make setup  - sekali: PostgreSQL di Docker, .env, tabel, migrasi, akun login"
	@echo "make dev    - nyalakan database dan server (Ctrl+C untuk berhenti)"
	@echo "make stop   - matikan database"
	@echo "make db     - masuk ke psql"
	@echo "make test   - jalankan semua test (database sementara sendiri)"
	@echo "make reset YA=1 - HAPUS semua data lokal lalu setup ulang"

setup:
	@scripts/dev-setup.sh

dev:
	@scripts/dev-start.sh

stop:
	@docker stop verif-dev-db

db:
	@docker exec -it verif-dev-db psql -U verif -d verif

test:
	@tests/run.sh

reset:
	@if [ "$(YA)" != "1" ]; then echo "Ini menghapus SEMUA data lokal (dokumen, akun, log). Jalankan: make reset YA=1"; exit 1; fi
	-@docker rm -f verif-dev-db
	-@docker volume rm verif-dev-pgdata
	@rm -f .env
	@scripts/dev-setup.sh
