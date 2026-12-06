<?php
declare(strict_types=1);

// app/Http/dokumen_actions.php — aksi mutasi dokumen bersama untuk dashboard.php
// dan data_invoice.php (agar tidak ada duplikasi logika otorisasi/audit).
// Pemanggil wajib sudah: Bootstrap ($pdo), cek sesi staff, dan verify_csrf().
// $kembali = halaman tujuan redirect sukses (mis. 'dashboard.php').
// Tiap fungsi mengembalikan ['success' => string, 'error' => string].

function dokumen_aksi_upload(PDO $pdo, int $staffId, bool $isAdminOrDirektur): array
{
    $success = '';
    $error = '';

    rate_limit_record($pdo, 'upload_attempt', (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'));

    if (!rate_limit_ok($pdo, 'upload_attempt', (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), MAX_UPLOAD_ATTEMPTS, UPLOAD_RATE_WINDOW_SECONDS)) {
        $error = 'Terlalu banyak unggahan dalam waktu singkat. Silakan coba lagi nanti.';
    } else {
        $doc_id = filter_input(INPUT_POST, 'doc_id', FILTER_VALIDATE_INT);
        if (!$doc_id) {
            $error = 'ID dokumen tidak valid.';
        } else {
            $stmt = $pdo->prepare('SELECT staff_id FROM dokumen WHERE id = ?');
            $stmt->execute([$doc_id]);
            $target = $stmt->fetch();

            if (!$target) {
                $error = 'Dokumen tidak ditemukan.';
            } elseif (!$isAdminOrDirektur && (int) $target['staff_id'] !== (int) $staffId) {
                $error = 'Anda hanya boleh mengunggah PDF pada dokumen yang Anda buat.';
            } else {
                $pdfCheck = pdf_upload_check($_FILES['file_surat'] ?? null, [
                    'no_file' => 'Silakan pilih file PDF terlebih dahulu.',
                    'too_big' => 'Ukuran file melebihi batas maksimal 10 MB.',
                    'partial' => 'File hanya terkirim sebagian. Silakan coba lagi.',
                    'failed' => 'Gagal mengupload file. Silakan coba lagi.',
                    'format' => 'Format file harus PDF!',
                ]);
                if ($pdfCheck['error'] !== '') {
                    $error = $pdfCheck['error'];
                } else {
                    try {
                        $new_filename = pdf_upload_store($pdfCheck['tmp']);
                    } catch (RuntimeException $e) {
                        $error = $e->getMessage() === 'mkdir'
                            ? 'Gagal membuat folder penyimpanan file.'
                            : 'Gagal memindahkan file. Cek permission folder uploads/.';
                    }
                    if ($error === '') {
                        try {
                            $stmt = $pdo->prepare('UPDATE dokumen SET pdf_path = ? WHERE id = ?');
                            $stmt->execute([$new_filename, $doc_id]);
                            $pdo->prepare("INSERT INTO activity_log (staff_id, action, dokumen_id, description, ip_address) VALUES (?, 'upload_pdf', ?, ?, ?)")
                                ->execute([$staffId, $doc_id, "Mengupload PDF untuk dokumen ID: $doc_id", $_SERVER['REMOTE_ADDR'] ?? 'cli']);
                            $success = 'File PDF berhasil diupload dan dilampirkan ke dokumen!';
                        } catch (PDOException $e) {
                            error_log('Upload PDF update DB gagal: ' . $e->getMessage());
                            pdf_upload_delete($new_filename);
                            $error = 'Gagal memperbarui data dokumen. Silakan coba lagi.';
                        }
                    }
                }
            }
        }
    }

    if ($error !== '') {
        $pdo->prepare("INSERT INTO activity_log (staff_id, action, dokumen_id, description, ip_address) VALUES (?, 'upload_failed', ?, ?, ?)")
            ->execute([$staffId, $doc_id ?? null, $error, $_SERVER['REMOTE_ADDR'] ?? 'cli']);
    }

    return ['success' => $success, 'error' => $error];
}

/**
 * Buat dokumen baru (tanpa PDF) dari $_POST milik form dashboard.
 * Pemanggil wajib sudah memeriksa sesi staf dan verify_csrf().
 *
 * @return array{success: string, error: string, token: string, code: string}
 */
function dokumen_aksi_buat(PDO $pdo, int $staffId, string $penandatangan): array
{
    $hasil = ['success' => '', 'error' => '', 'token' => '', 'code' => ''];

    $no_surat = trim((string) ($_POST['no_surat'] ?? ''));
    $perihal = trim((string) ($_POST['perihal'] ?? ''));
    $penerima = trim((string) ($_POST['penerima'] ?? ''));
    $tanggal = trim((string) ($_POST['tanggal_dokumen'] ?? ''));
    $jabatan_ttd = trim((string) ($_POST['jabatan_ttd'] ?? ''));

    $tanggal_ok = false;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $tp)) {
        $tanggal_ok = checkdate((int) $tp[2], (int) $tp[3], (int) $tp[1]);
    }

    if ($no_surat === '' || strlen($no_surat) > 255) {
        $hasil['error'] = 'Nomor surat wajib diisi (maksimal 255 karakter).';
    } elseif ($perihal === '' || strlen($perihal) > 255) {
        $hasil['error'] = 'Perihal wajib diisi (maksimal 255 karakter).';
    } elseif ($penerima === '' || strlen($penerima) > 255) {
        $hasil['error'] = 'Penerima wajib diisi (maksimal 255 karakter).';
    } elseif (!$tanggal_ok) {
        $hasil['error'] = 'Tanggal dokumen tidak valid.';
    } elseif ($jabatan_ttd === '' || strlen($jabatan_ttd) > 255) {
        $hasil['error'] = 'Jabatan penandatangan wajib diisi (maksimal 255 karakter).';
    }
    if ($hasil['error'] !== '') {
        return $hasil;
    }

    $stmt = $pdo->prepare('SELECT id FROM dokumen WHERE no_surat = ?');
    $stmt->execute([$no_surat]);
    if ($stmt->fetch()) {
        $hasil['error'] = "Nomor surat $no_surat sudah terdaftar!";
        return $hasil;
    }

    try {
        $pdo->beginTransaction();
        $created = document_insert($pdo, [
            'no_surat' => $no_surat, 'perihal' => $perihal, 'penerima' => $penerima,
            'tanggal' => $tanggal, 'penandatangan' => $penandatangan, 'jabatan' => $jabatan_ttd,
            'jenis' => 'dokumen', 'staff_id' => $staffId, 'system_actor_id' => null,
            'log_description' => "Membuat dokumen: $no_surat", 'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'),
        ]);
        if ($created === null) {
            $pdo->rollBack();
            $hasil['error'] = "Nomor surat $no_surat sudah terdaftar!";
            return $hasil;
        }
        $pdo->commit();
        $hasil['success'] = 'Dokumen dan QR Code berhasil dibuat! (File PDF dapat diupload nanti)';
        $hasil['token'] = $created['token'];
        $hasil['code'] = $created['code'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Membuat dokumen gagal: ' . $e->getMessage());
        $hasil['error'] = 'Gagal menyimpan dokumen. Silakan coba lagi.';
    }

    return $hasil;
}

function dokumen_aksi_hapus(PDO $pdo, int $staffId, bool $isAdminOrDirektur, string $kembali): void
{
    $error_msg = '';
    $id_hapus = filter_input(INPUT_POST, 'doc_id', FILTER_VALIDATE_INT);
    if (!$isAdminOrDirektur) {
        $error_msg = 'Hanya admin/direktur yang boleh menghapus dokumen.';
    } elseif (!$id_hapus) {
        $error_msg = 'ID dokumen tidak valid.';
    } else {
        $stmt = $pdo->prepare("SELECT pdf_path, no_surat FROM dokumen WHERE id = ?");
        $stmt->execute([$id_hapus]);
        $doc = $stmt->fetch();
        if (!$doc) {
            $error_msg = 'Dokumen tidak ditemukan.';
        } else {
            // Log ditulis sebelum DELETE (dokumen_id NULL: baris dokumen akan hilang,
            // nomor surat tetap ada di deskripsi) dalam satu transaksi dengan DELETE,
            // supaya tidak ada keadaan setengah jadi. Berkas PDF dihapus terakhir,
            // hanya setelah database berhasil.
            try {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO activity_log (staff_id, action, dokumen_id, description, ip_address) VALUES (?, 'delete_document', NULL, ?, ?)")
                    ->execute([$staffId, "Menghapus dokumen: " . $doc['no_surat'], $_SERVER['REMOTE_ADDR'] ?? 'cli']);
                $pdo->prepare("DELETE FROM dokumen WHERE id = ?")->execute([$id_hapus]);
                $pdo->commit();
                pdf_upload_delete($doc['pdf_path'] ?? null);
                header("Location: {$kembali}?msg=deleted");
                exit;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Menghapus dokumen gagal: ' . $e->getMessage());
                $error_msg = 'Gagal menghapus dokumen. Silakan coba lagi.';
            }
        }
    }
    $_SESSION['aksi_error'] = $error_msg;
    header("Location: {$kembali}");
    exit;
}

function dokumen_aksi_status(PDO $pdo, int $staffId, bool $isAdminOrDirektur, string $kembali): void
{
    $aksi = (string) ($_POST['action'] ?? '');
    if (!in_array($aksi, ['revoke_document', 'restore_document'], true) || !$isAdminOrDirektur) {
        $_SESSION['aksi_error'] = 'Aksi tidak diizinkan.';
        header("Location: {$kembali}");
        exit;
    }
    $id_cabut = filter_input(INPUT_POST, 'doc_id', FILTER_VALIDATE_INT);
    $status_baru = ($aksi === 'revoke_document') ? 'revoked' : 'active';
    if (!$id_cabut) {
        $_SESSION['aksi_error'] = 'ID dokumen tidak valid.';
        header("Location: {$kembali}");
        exit;
    }
    try {
        $pdo->prepare("UPDATE dokumen SET status = ? WHERE id = ?")->execute([$status_baru, $id_cabut]);
        $desc = $status_baru === 'revoked'
            ? "Mencabut dokumen ID: $id_cabut"
            : "Mengaktifkan kembali dokumen ID: $id_cabut";
        $pdo->prepare("INSERT INTO activity_log (staff_id, action, dokumen_id, description, ip_address) VALUES (?, ?, ?, ?, ?)")
            ->execute([$staffId, $status_baru === 'revoked' ? 'revoke_document' : 'restore_document', $id_cabut, $desc, $_SERVER['REMOTE_ADDR'] ?? 'cli']);
        header('Location: ' . $kembali . '?msg=' . ($status_baru === 'revoked' ? 'revoked' : 'restored'));
        exit;
    } catch (PDOException $e) {
        error_log('Update status dokumen gagal: ' . $e->getMessage());
        $_SESSION['aksi_error'] = 'Gagal memperbarui status dokumen. Silakan coba lagi.';
        header("Location: {$kembali}");
        exit;
    }
}

// Pesan error yang dititipkan via redirect (aksi hapus/status) → pindahkan ke $error_msg.
function dokumen_ambil_pesan(): string
{
    $msg = (string) ($_SESSION['aksi_error'] ?? '');
    unset($_SESSION['aksi_error']);
    return $msg;
}
