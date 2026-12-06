# Migrasi database

Berkas `NNNN_nama.sql` di folder ini dijalankan berurutan oleh
`php app/Database/migrate.php` setelah `app/Database/schema.sql` (baseline).

- Nama: empat digit, garis bawah, huruf kecil/angka/garis bawah. Contoh: `0001_tambah_document_types.sql`.
- Satu berkas berjalan dalam satu transaksi. Jangan pakai perintah yang melarang transaksi.
- Jangan ubah berkas yang sudah dipakai di server mana pun. Buat migrasi baru.
- Jangan edit `schema.sql` untuk perubahan baru; semua perubahan lewat migrasi.
- Backup (`pg_dump`) sebelum menerapkan migrasi di production.
