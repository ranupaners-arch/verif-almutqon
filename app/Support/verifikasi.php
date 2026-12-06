<?php
declare(strict_types=1);

/**
 * app/Support/verifikasi.php — pencarian dan penilaian dokumen untuk verifikasi publik.
 *
 * Seluruh input diperlakukan sebagai untrusted: format divalidasi, query memakai
 * prepared statement, dan hanya kolom yang perlu ditampilkan yang dibaca.
 */

/** Kolom dokumen yang boleh sampai ke halaman verifikasi publik. */
const VERIFIKASI_KOLOM = 'id, token, verification_code, no_surat, perihal, penerima, tanggal_dokumen, '
    . 'penandatangan, jabatan, status, pdf_path, waktu_pengesahan';

/**
 * Cari dokumen berdasarkan token (64 hex, diprioritaskan) atau kode verifikasi (6 karakter).
 * Token sudah huruf kecil dan kode sudah huruf besar saat masuk ke sini.
 *
 * @return array{dokumen: ?array, valid: bool, error: string, http_status: int}
 *         valid hanya true bila dokumen ada dan berstatus active.
 */
function verifikasi_cari(PDO $pdo, string $token, string $code, string $ip): array
{
    $hasil = ['dokumen' => null, 'valid' => false, 'error' => '', 'http_status' => 200];
    if ($token === '' && $code === '') {
        return $hasil;
    }

    if (!rate_limit_ok($pdo, 'public_verify', $ip, MAX_VERIFY_ATTEMPTS, VERIFY_RATE_WINDOW_SECONDS)) {
        $hasil['http_status'] = 429;
        $hasil['error'] = 'Terlalu banyak percobaan verifikasi. Silakan coba lagi nanti.';
        return $hasil;
    }
    rate_limit_record($pdo, 'public_verify', $ip, 'Permintaan verifikasi dokumen publik');

    if ($token !== '') {
        if (strlen($token) !== 64 || !ctype_xdigit($token)) {
            $hasil['error'] = 'Format token tidak valid.';
            return $hasil;
        }
        $kolom = 'token';
        $nilai = $token;
        $tidakDitemukan = 'Token tidak ditemukan dalam sistem.';
    } else {
        if (strlen($code) !== 6 || !ctype_alnum($code)) {
            $hasil['error'] = 'Format kode verifikasi tidak valid.';
            return $hasil;
        }
        $kolom = 'verification_code';
        $nilai = $code;
        $tidakDitemukan = 'Kode 6-digit tidak valid.';
    }

    $stmt = $pdo->prepare('SELECT ' . VERIFIKASI_KOLOM . " FROM dokumen WHERE {$kolom} = ? LIMIT 1");
    $stmt->execute([$nilai]);
    $dokumen = $stmt->fetch();
    if (!$dokumen) {
        $hasil['error'] = $tidakDitemukan;
    } elseif ($dokumen['status'] === 'active') {
        $hasil['dokumen'] = $dokumen;
        $hasil['valid'] = true;
    } else {
        $hasil['dokumen'] = $dokumen;
        $hasil['error'] = 'Dokumen ini telah dicabut dan tidak lagi valid.';
    }

    return $hasil;
}
