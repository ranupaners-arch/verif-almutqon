<?php
declare(strict_types=1);

/**
 * app/Support/jenis_dokumen.php — jenis dokumen, bersumber dari tabel `document_types`.
 *
 * Menambah jenis baru cukup menambah satu baris di `document_types` (lewat
 * migrasi) tanpa mengubah kode:
 *
 *   INSERT INTO document_types (code, label, uses_sequence, sort_order)
 *   VALUES ('kuitansi', 'Kuitansi', 0, 30);
 *
 * Kolom:
 *   code           nilai yang disimpan di `dokumen.jenis` (huruf kecil, angka, garis bawah)
 *   uses_sequence  1 = dokumen bernomor urut resmi (surat/sertifikat), 0 = tanpa nomor urut
 *   is_active      0 = tidak lagi diterima untuk dokumen baru; dokumen lama tetap valid
 *
 * Jenis bawaan: `dokumen` (bernomor urut) dan `invoice` (tanpa nomor urut).
 */

/** Nilai bawaan bila pemanggil tidak mengirim jenis sama sekali. */
const JENIS_DOKUMEN_DEFAULT = 'dokumen';

/**
 * Semua jenis dokumen aktif, urut sort_order, dikunci oleh code. Di-cache per request.
 *
 * @return array<string, array{code: string, label: string, uses_sequence: int}>
 */
function jenis_dokumen_semua(): array
{
    static $cache = null;
    if ($cache === null) {
        global $pdo;
        $cache = [];
        $rows = $pdo->query('SELECT code, label, uses_sequence FROM document_types WHERE is_active = 1 ORDER BY sort_order, code')->fetchAll();
        foreach ($rows as $row) {
            $cache[(string) $row['code']] = [
                'code' => (string) $row['code'],
                'label' => (string) $row['label'],
                'uses_sequence' => (int) $row['uses_sequence'],
            ];
        }
    }

    return $cache;
}

/** Daftar kode jenis aktif, mis. ['dokumen', 'invoice']. */
function jenis_dokumen_kode(): array
{
    return array_keys(jenis_dokumen_semua());
}

/**
 * Bersihkan input dari request: lowercase + trim.
 * Mengembalikan null bila nilainya di luar daftar jenis aktif.
 */
function jenis_dokumen_from_input(mixed $value): ?string
{
    $jenis = strtolower(trim((string) $value));
    if ($jenis === '') {
        $jenis = JENIS_DOKUMEN_DEFAULT;
    }

    return isset(jenis_dokumen_semua()[$jenis]) ? $jenis : null;
}

/**
 * Sama seperti jenis_dokumen_from_input(), tetapi memakai nilai bawaan bila
 * input tidak sah. Untuk kasus di mana jenis memang opsional.
 */
function jenis_dokumen_or_default(mixed $value): string
{
    return jenis_dokumen_from_input($value) ?? JENIS_DOKUMEN_DEFAULT;
}

function jenis_dokumen_valid(mixed $value): bool
{
    return jenis_dokumen_from_input($value) !== null;
}

/** Apakah jenis ini memakai nomor urut resmi? Jenis tak dikenal dianggap bernomor (perilaku lama). */
function jenis_dokumen_bernomor(string $jenis): bool
{
    $semua = jenis_dokumen_semua();
    $jenis = strtolower(trim($jenis));

    return !isset($semua[$jenis]) || $semua[$jenis]['uses_sequence'] === 1;
}
