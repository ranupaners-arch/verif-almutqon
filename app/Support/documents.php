<?php
declare(strict_types=1);

/**
 * app/Support/documents.php — lokasi berkas PDF di disk.
 *
 * Fungsi di sini dipanggil dari seluruh aplikasi; nama & tanda tangannya
 * sengaja tidak diubah.
 */

/**
 * Lokasi fisik file PDF dari nilai `pdf_path` di database.
 *
 * Nilai normal hanya berisi nama file (disimpan di storage/uploads).
 * Untuk kompatibilitas PDF lama, ikut mencari di lokasi legacy
 * (public/uploads, public/, storage/) sambil membatasi traversal ke
 * direktori yang diizinkan.
 */
function resolve_pdf_path(?string $pdf_path): ?string
{
    $raw = trim((string) $pdf_path);
    if ($raw === '') {
        return null;
    }

    $allowedBases = [];
    foreach ([UPLOAD_DIR, PUBLIC_PATH] as $base) {
        $real = realpath($base);
        if ($real !== false) {
            $allowedBases[] = $real;
        }
    }

    $candidates = [];
    $basename = basename($raw);
    $candidates[] = UPLOAD_DIR . '/' . $basename;
    $candidates[] = PUBLIC_PATH . '/uploads/' . $basename;
    $candidates[] = PUBLIC_PATH . '/' . $basename;
    if ($basename !== $raw) {
        $candidates[] = STORAGE_PATH . '/' . $raw;
        $candidates[] = PUBLIC_PATH . '/' . $raw;
        $candidates[] = BASE_PATH . '/' . $raw;
        $candidates[] = UPLOAD_DIR . '/' . $raw;
        $candidates[] = PUBLIC_PATH . '/uploads/' . $raw;
    }

    foreach ($candidates as $candidate) {
        $candidate = str_replace('\\', '/', $candidate);
        if (!is_file($candidate)) {
            continue;
        }
        $real = realpath($candidate);
        if ($real === false) {
            continue;
        }
        foreach ($allowedBases as $allowed) {
            if (str_starts_with($real, $allowed . '/')) {
                return $real;
            }
        }
    }

    return null;
}

/**
 * Periksa berkas PDF yang diunggah (entri $_FILES) tanpa memindahkannya.
 *
 * Urutan pemeriksaan: kode error upload, ukuran, lalu ekstensi + MIME.
 * Pemanggil yang menganggap berkas opsional cukup melewati pemeriksaan ini
 * bila tidak ada berkas sama sekali.
 *
 * Kunci pesan: no_file, too_big, partial, failed, format. $messages menimpa
 * teks bawaan per kunci (dashboard dan API memakai kalimat yang berbeda).
 *
 * @return array{error: string, tmp: string} error kosong bila berkas lolos.
 */
function pdf_upload_check(?array $file, array $messages = []): array
{
    $text = $messages + [
        'no_file' => 'Field PDF wajib diisi.',
        'too_big' => 'Ukuran PDF melebihi batas maksimal 10 MB.',
        'partial' => 'PDF hanya terkirim sebagian.',
        'failed' => 'Gagal menerima PDF.',
        'format' => 'Format file harus PDF.',
    ];

    $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        $key = match ($code) {
            UPLOAD_ERR_NO_FILE => 'no_file',
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'too_big',
            UPLOAD_ERR_PARTIAL => 'partial',
            default => 'failed',
        };

        return ['error' => $text[$key], 'tmp' => ''];
    }

    if ((int) ($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        return ['error' => $text['too_big'], 'tmp' => ''];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $mime = $tmp !== '' ? (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : false;
    if ($ext !== 'pdf' || $mime !== 'application/pdf') {
        return ['error' => $text['format'], 'tmp' => ''];
    }

    return ['error' => '', 'tmp' => $tmp];
}

/**
 * Pindahkan PDF yang sudah lolos pdf_upload_check() ke UPLOAD_DIR dengan nama
 * acak. Mengembalikan nama berkas (nilai untuk kolom `pdf_path`).
 *
 * @throws RuntimeException pesan 'mkdir' (folder gagal dibuat) atau 'move'
 *                          (berkas gagal dipindah).
 */
function pdf_upload_store(string $tmpPath): string
{
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        throw new RuntimeException('mkdir');
    }

    $name = uniqid('cert_') . '.pdf';
    if (!move_uploaded_file($tmpPath, UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('move');
    }

    return $name;
}

/** Hapus berkas PDF di UPLOAD_DIR berdasarkan nama; kegagalan tidak fatal. */
function pdf_upload_delete(?string $name): void
{
    $name = trim((string) $name);
    if ($name === '') {
        return;
    }
    $file = UPLOAD_DIR . '/' . basename($name);
    if (is_file($file)) {
        @unlink($file);
    }
}

/** Kunci advisory lock transaksi untuk menserialkan pembuatan nomor urut. */
const DOCUMENT_NOMOR_URUT_LOCK = 7310001;

/**
 * Sisipkan dokumen baru: hitung nomor urut, buat token + kode verifikasi,
 * insert, lalu catat activity_log.
 *
 * Wajib dipanggil di dalam transaksi milik pemanggil (nomor urut dikunci
 * dengan pg_advisory_xact_lock yang dilepas saat commit/rollback).
 * Commit/rollback tetap tanggung jawab pemanggil.
 *
 * Kunci $d: no_surat, perihal, penerima, tanggal, penandatangan, jabatan,
 * jenis, staff_id (?int), system_actor_id (?int), log_description, ip.
 *
 * @return array{id: int, token: string, code: string}|null null bila
 *         no_surat sudah dipakai (mis. disalip request lain).
 */
function document_insert(PDO $pdo, array $d): ?array
{
    $nomorUrut = null;
    if (jenis_dokumen_bernomor((string) $d['jenis'])) {
        if (preg_match('/^(\d+)/', (string) $d['no_surat'], $m)) {
            $nomorUrut = (int) $m[1];
        } else {
            // MAX() tidak boleh dikombinasikan dengan FOR UPDATE di PostgreSQL;
            // lock advisory menjaga dua request tidak mendapat nomor yang sama.
            // Tiap jenis bernomor memiliki urutan sendiri.
            $pdo->prepare('SELECT pg_advisory_xact_lock(?)')->execute([DOCUMENT_NOMOR_URUT_LOCK]);
            $lastStmt = $pdo->prepare('SELECT MAX(nomor_urut) AS max_urut FROM dokumen WHERE jenis = ?');
            $lastStmt->execute([$d['jenis']]);
            $nomorUrut = (int) ($lastStmt->fetch()['max_urut'] ?? 0) + 1;
        }
    }

    $token = hash_hmac('sha256', $d['no_surat'] . $d['penerima'] . $d['tanggal'] . time(), APP_SECRET_KEY);
    $stmt = $pdo->prepare("INSERT INTO dokumen (token, verification_code, nomor_urut, jenis, no_surat, perihal, penerima, tanggal_dokumen, penandatangan, jabatan, staff_id, system_actor_id, status, pdf_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NULL) RETURNING id");

    // Kode verifikasi UNIQUE: ulangi dengan kode baru bila yang bentrok adalah kode.
    // Di PostgreSQL galat unik membatalkan seluruh transaksi, jadi tiap percobaan
    // dibungkus SAVEPOINT agar transaksi pemanggil tetap bisa dilanjutkan.
    $attempts = 5;
    for ($i = 1; $i <= $attempts; $i++) {
        $code = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $pdo->exec('SAVEPOINT document_insert');
        try {
            $stmt->execute([$token, $code, $nomorUrut, $d['jenis'], $d['no_surat'], $d['perihal'], $d['penerima'], $d['tanggal'], $d['penandatangan'], $d['jabatan'], $d['staff_id'], $d['system_actor_id']]);
        } catch (PDOException $e) {
            $pdo->exec('ROLLBACK TO SAVEPOINT document_insert');
            if ($e->getCode() !== '23505') {
                throw $e;
            }
            if (!str_contains($e->getMessage(), 'verification_code')) {
                return null;
            }
            if ($i === $attempts) {
                throw $e;
            }
            continue;
        }
        $pdo->exec('RELEASE SAVEPOINT document_insert');

        $id = (int) $stmt->fetchColumn();
        $pdo->prepare("INSERT INTO activity_log (staff_id, system_actor_id, action, dokumen_id, description, ip_address) VALUES (?, ?, 'create_doc', ?, ?, ?)")
            ->execute([$d['staff_id'], $d['system_actor_id'], $id, $d['log_description'], $d['ip']]);

        return ['id' => $id, 'token' => $token, 'code' => $code];
    }

    return null;
}
