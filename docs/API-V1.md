# API internal v1

Kontrak antara `almutqon` (klien) dan repo ini (server). Dokumen ini mencerminkan
perilaku yang dikunci oleh `tests/contract_test.php` dan `tests/staf_test.php`;
bila keduanya berubah, perbarui dokumen ini. Konteks integrasi ada di
[INTEGRASI-ALMUTQON.md](INTEGRASI-ALMUTQON.md).

## Umum

| | |
|---|---|
| Endpoint | `POST /api/v1/dokumen.php`, `POST /api/v1/staf.php` |
| Metode lain | `405` |
| Autentikasi | `Authorization: Bearer <VERIF_API_TOKEN>` (≥ 32 karakter, dibandingkan dengan `hash_equals`). Gagal: `401` |
| Body | `application/json`, atau form biasa / `multipart/form-data` bila ada berkas |
| Rate limit | `MAX_API_ATTEMPTS` permintaan per `API_RATE_WINDOW_SECONDS` per IP (bawaan 60 per 60 detik). Lewat batas: `429` |
| Pencatat | Semua aksi dicatat di audit log atas nama system actor `VERIF_API_SYSTEM_ACTOR_KEY` |

Envelope galat selalu `{"success": false, "message": "..."}` dengan kode HTTP yang sesuai.
Envelope sukses selalu memuat `"success": true` dan `"action"`.

| Kode | Arti |
|---|---|
| 200 | Berhasil (termasuk `create` yang idempoten) |
| 400 | Input tidak valid atau aksi tidak dikenal |
| 401 | Token hilang atau salah |
| 403 | Aksi dilarang oleh aturan integritas (staf) |
| 404 | Dokumen atau staf tidak ditemukan |
| 405 | Bukan `POST` |
| 409 | Konflik tautan atau NIP (staf) |
| 429 | Terlalu banyak permintaan |
| 500 | Galat server; pesan umum, rincian ada di log server |

## `/api/v1/dokumen.php`

Field `action`: `create` | `replace_pdf` | `revoke` | `restore`.

### Objek `data`

```json
{
  "id": 12,
  "no_surat": "INV-2026-0001",
  "jenis": "invoice",
  "token": "<64 hex>",
  "code_6digit": "A1B2C3",
  "verification_code": "A1B2C3",
  "verify_url": "https://verif.example/index.php?token=<64 hex>",
  "status": "active",
  "has_pdf": false
}
```

- `code_6digit` adalah alias lama untuk `verification_code` (nilainya sama). Alias tetap dikirim
  sampai `almutqon` memakai nama baru.
- `status`: `active` atau `revoked`.
- `verify_url` selalu berbentuk `APP_URL/index.php?token=<token>`.

### `create`

| Field | Wajib | Aturan |
|---|---|---|
| `no_surat` | ya | maks 255 karakter; kunci idempotensi (tidak peka huruf besar-kecil) |
| `perihal` | ya | maks 255 |
| `penerima` | ya | maks 255 |
| `tanggal_dokumen` | ya | `YYYY-MM-DD`, tanggal kalender valid |
| `jabatan_ttd` (atau `jabatan`) | ya | maks 255 |
| `jenis` | tidak | kode aktif di tabel `document_types`; bawaan `dokumen`; tak dikenal: `400` |
| `penandatangan` | tidak | maks 255; bawaan nama system actor |
| `pdf` | tidak | berkas PDF (multipart), ekstensi `.pdf`, isi `application/pdf`, ≤ `MAX_UPLOAD_BYTES` (10 MB) |

Respons `200`: `{"success": true, "action": "create", "created": true|false, "data": {...}}`.

- **Idempoten:** bila `no_surat` sudah ada, dikembalikan dokumen yang ada dengan `"created": false`
  (field lain pada permintaan diabaikan). Aman untuk retry.
- Jenis dengan `uses_sequence = 1` mendapat `nomor_urut` dari angka di awal `no_surat`, atau
  nomor berikutnya dalam urutan jenis itu bila tidak ada angka. Jenis lain tanpa nomor urut.
- `pdf` yang tidak valid mengembalikan `400` dan tidak membuat baris dokumen.

### `replace_pdf`

Pengenal: `token` (64 hex) **atau** `no_surat`. Wajib multipart field `pdf` dengan aturan sama seperti
`create`. Respons `200`: `{"success": true, "action": "replace_pdf", "data": {...}}`.
PDF lama dihapus setelah database berhasil diperbarui.

### `revoke` dan `restore`

Pengenal: `token` (64 hex) **atau** `no_surat`. `revoke` mengubah status ke `revoked` (halaman verifikasi
publik menolak dokumen itu), `restore` mengembalikan ke `active`.
Respons `200`: `{"success": true, "action": "revoke|restore", "data": {...}}`.
Tanpa pengenal: `400`. Token berformat salah: `400`. Tidak ditemukan: `404`.

> `almutqon` saat ini hanya memanggil `create`, `replace_pdf`, dan `revoke`. `restore` dipakai operator repo ini.

## `/api/v1/staf.php`

Field `action`: `upsert` | `toggle` | `rename_id` | `update_email` | `update_password` | `update_profile`.

Pengenal umum: `nip` (wajib, maks 100 karakter, tidak peka huruf besar-kecil) dan `almutqon_user_id`
(kunci utama tautan; `nip` dan `legacy_nip` menjadi cadangan). Staf lama dicari lewat tautan, lalu
`nip`, lalu `legacy_nip`.

Aturan integritas:
- `nip` berawalan `SYSTEM-` ditolak `403`.
- Baris dengan role `direktur` tidak bisa diubah lewat API (`403`), dan role `direktur` tidak bisa diberikan lewat API.
- Role yang diterima: `staff` atau `admin`.

### Objek `data`

```json
{"id": 5, "nip": "251234567", "nama_lengkap": "Nama", "role": "staff", "is_active": 1, "almutqon_user_id": 77}
```

`almutqon_user_id` bernilai `null` bila tidak tertaut.

### Aksi

| Aksi | Field | Respons khusus |
|---|---|---|
| `upsert` | `nama_lengkap` (atau `nama`), `jabatan`, `email` (valid), `role` (`staff`/`admin`, bawaan `staff`), `is_active`, `almutqon_user_id` | `created: true` untuk staf baru dengan password acak yang tidak diketahui siapa pun (aktivasi lewat reset oleh direktur/admin). Mengirim `almutqon_user_id` kosong **melepas** tautan. `409` bila tautan atau NIP dipakai baris lain |
| `toggle` | `is_active` (opsional; tanpa itu dibalik), `hapus_tautan` (opsional, melepas tautan) | `404` bila tidak ada |
| `rename_id` | `nip` baru dengan format `^[0-9]{2}90[0-9]{6}$`, `almutqon_user_id` wajib dan harus sudah cocok | `409` bila tautan belum cocok atau NIP baru sudah dipakai |
| `update_email` | `email` valid | `404` bila tidak ada |
| `update_password` | `password_hash` (hash `password_hash()` PHP yang sah; string lain `400`) | tidak mengirim password asli |
| `update_profile` | `nama_lengkap`, `email`, `avatar` (opsional, multipart; JPG/PNG/WebP ≤ 1 MB) | |

## Perubahan yang aman dan yang tidak

Aman (kompatibel): menambah field baru pada objek `data`, menambah jenis di `document_types`.

Merusak klien: mengganti nama aksi atau field, mengubah bentuk `verify_url`, mengubah arti kode HTTP
di atas, menghapus alias `code_6digit` sebelum `almutqon` beralih.
