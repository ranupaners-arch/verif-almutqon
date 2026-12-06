# Menjalankan di localhost

Panduan ini untuk mencoba aplikasi di komputer sendiri (Linux). Setiap langkah hanya satu perintah
pendek, tanpa menyalin blok panjang.

## Gambaran

Aplikasi butuh dua hal yang berjalan bersamaan:

| Bagian | Dijalankan oleh | Alamat |
|---|---|---|
| Database PostgreSQL | Docker (container `verif-dev-db`) | `127.0.0.1:5434` |
| Aplikasi PHP | `php -S` (server bawaan PHP) | `http://localhost:8000` |

Dua skrip di folder `scripts/` mengurus keduanya.

## Prasyarat

Cek dengan:

```bash
docker info
php -v
```

- `docker info` harus menampilkan informasi, bukan galat. Bila Docker mati: `sudo systemctl start docker`.
- PHP 8.1 atau lebih baru dengan ekstensi `pdo_pgsql`, `fileinfo`, `mbstring`, dan `gd`.
  Cek: `php -m | grep -E "pdo_pgsql|fileinfo|mbstring|gd"`.

## 1. Setup (sekali saja)

```bash
cd ~/Projects/verif-almutqon
scripts/dev-setup.sh
```

Skrip menjalankan lima langkah dan mencetak progresnya:

1. Menyalakan PostgreSQL di Docker. Data tersimpan di volume `verif-dev-pgdata`.
2. Menulis `.env` dengan secret acak. Berkas ini tidak ikut Git dan tidak pernah dicetak.
3. Membuat tabel dari `app/Database/schema.sql`.
4. Menerapkan migrasi (`php app/Database/migrate.php`) dan menyiapkan system actor API.
5. Membuat satu akun login `ADMIN-001` (role direktur) dengan password acak.

Hasil yang benar berakhir dengan `SELESAI.`

Skrip menolak jalan (tanpa mengubah apa pun) bila `.env` atau container sudah ada, atau bila port sudah
dipakai program lain. Untuk memakai port lain:

```bash
VERIF_DEV_APP_PORT=8001 scripts/dev-setup.sh
```

## 2. Jalankan aplikasi

```bash
scripts/dev-start.sh
```

Skrip menyalakan database (bila mati) lalu server PHP. Terminal akan terlihat "menggantung":
itu normal karena server sedang berjalan. Biarkan terminal terbuka. Tekan `Ctrl+C` untuk berhenti.

## 3. Buka di browser

1. Buka `http://localhost:8000` (atau port yang kamu pilih saat setup).
2. Klik tab **Portal Staff**.
3. Isi ID `ADMIN-001`. Password ada di berkas `~/.verif-dev-login`; tampilkan dengan:
   ```bash
   cat ~/.verif-dev-login
   ```
4. Coba: buat dokumen di dashboard, upload PDF, lalu buka link verifikasi di jendela *incognito*
   untuk melihat tampilan publik.

## Sehari-hari

| Mau | Perintah |
|---|---|
| Menyalakan lagi (setelah restart) | `scripts/dev-start.sh` |
| Mematikan server | `Ctrl+C` di terminalnya |
| Mematikan database | `docker stop verif-dev-db` |
| Masuk ke database | `docker exec -it verif-dev-db psql -U verif -d verif` |
| Menjalankan test | `tests/run.sh` (memakai database sementara sendiri, tidak menyentuh data lokalmu) |

## Mengulang dari nol

Menghapus **semua data lokal** (dokumen, akun, log), lalu setup ulang:

```bash
docker rm -f verif-dev-db
docker volume rm verif-dev-pgdata
rm .env
scripts/dev-setup.sh
```

## Mencoba API

Token dibaca dari `.env` tanpa dicetak. Satu perintah, satu baris:

```bash
curl -s -X POST http://localhost:8000/api/v1/dokumen.php -H "Authorization: Bearer $(grep ^VERIF_API_TOKEN= .env | cut -d= -f2)" -d action=create -d no_surat=INV-LOKAL-001 -d jenis=invoice -d perihal=Uji -d penerima="Nama Uji" -d tanggal_dokumen=2026-01-15 -d jabatan_ttd=Admin
```

Rincian kontrak ada di [API-V1.md](API-V1.md).

## Bila ada masalah

| Gejala | Penyebab dan solusi |
|---|---|
| `GAGAL: Port 8000 sudah dipakai` | Program lain memakai port itu. Setup dengan port lain: `VERIF_DEV_APP_PORT=8001 scripts/dev-setup.sh` |
| `GAGAL: .env sudah ada` | Setup sudah pernah jalan. Pakai `scripts/dev-start.sh`, atau ulang dari nol (bagian di atas) |
| `GAGAL: Docker tidak berjalan` | `sudo systemctl start docker` |
| Halaman "Konfigurasi server tidak lengkap" | `.env` hilang atau kosong. Ulang dari nol |
| Halaman "Terjadi gangguan koneksi database" | Database mati. Jalankan `scripts/dev-start.sh` atau `docker start verif-dev-db` |
| Upload PDF besar gagal | Jalankan lewat `scripts/dev-start.sh`; skrip itu menaikkan batas upload PHP ke 12 MB |
| Lupa password `ADMIN-001` | `cat ~/.verif-dev-login`. Bila berkas hilang, ulang dari nol |
| Galat lain | Lihat log aplikasi di `storage/logs/` (jangan bagikan isi `.env`) |

## Catatan keamanan

Setup ini hanya untuk komputer lokal: database hanya mendengar di `127.0.0.1`, `APP_ENV=development`
dan `APP_DEBUG=true`. Jangan memakai `.env` ini di server. Panduan produksi ada di
[DEPLOYMENT.md](DEPLOYMENT.md).
