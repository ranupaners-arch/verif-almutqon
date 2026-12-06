<?php
declare(strict_types=1);

// app/Http/api_v1_dokumen.php — API internal v1 untuk integrasi ALMUTQON.
// Endpoint publik: POST /api/v1/dokumen.php (wrapper di public/api/v1/).
// Auth: header `Authorization: Bearer <VERIF_API_TOKEN>` (.env, JAGA RAHASIA).
// Aksi (field `action`): create | revoke | restore | replace_pdf. Selalu JSON.
// - replace_pdf: ganti/unggah PDF dokumen (by `token` atau `no_surat`), PDF wajib
//   via multipart field `pdf`. Dipakai almutqon untuk unggah struk BER-QR setelah
//   dokumen dibuat (URL verifikasi baru diketahui pasca-create).
//
// - create: idempoten by no_surat (sudah ada → kembalikan baris lama + created:false).
//   PDF opsional via multipart field `pdf` (aturan sama dengan dashboard:
//   .pdf + application/pdf + ≤ MAX_UPLOAD_BYTES, nama acak cert_*.pdf).
// - revoke/restore: cari by `token` (64 hex) atau `no_surat`; catat activity_log.
// Pencatat = system actor ALMUTQON Bridge, terpisah dari akun manusia.

require __DIR__ . '/api_v1_boot.php';

$svc = api_service_account($pdo);
$svcId = (int) $svc['id'];
$svcNama = (string) $svc['display_name'];

$input = api_input();

$action = (string) ($input['action'] ?? '');
if (!in_array($action, ['create', 'revoke', 'restore', 'replace_pdf'], true)) {
    api_respond(400, ['success' => false, 'message' => 'Aksi tidak dikenali (create|revoke|restore|replace_pdf).']);
}

$ip = api_ip();

function api_doc_payload(array $doc): array
{
    return [
        'id' => (int) $doc['id'],
        'no_surat' => (string) $doc['no_surat'],
        'jenis' => (string) ($doc['jenis'] ?? 'dokumen'),
        'token' => (string) $doc['token'],
        'code_6digit' => (string) $doc['verification_code'], // alias lama, dipakai almutqon
        'verification_code' => (string) $doc['verification_code'],
        'verify_url' => APP_URL . '/index.php?token=' . $doc['token'],
        'status' => (string) $doc['status'],
        'has_pdf' => !empty($doc['pdf_path']),
    ];
}

function api_find_doc(PDO $pdo, string $token, string $noSurat): array|false
{
    if ($token !== '') {
        $stmt = $pdo->prepare('SELECT * FROM dokumen WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        $doc = $stmt->fetch();
        if ($doc) {
            return $doc;
        }
    }
    if ($noSurat !== '') {
        $stmt = $pdo->prepare('SELECT * FROM dokumen WHERE no_surat = ? LIMIT 1');
        $stmt->execute([$noSurat]);
        $doc = $stmt->fetch();
        if ($doc) {
            return $doc;
        }
    }
    return false;
}

// ---------------------------------------------------------------- create ---
if ($action === 'create') {
    $noSurat = trim((string) ($input['no_surat'] ?? ''));
    $perihal = trim((string) ($input['perihal'] ?? ''));
    $penerima = trim((string) ($input['penerima'] ?? ''));
    $tanggal = trim((string) ($input['tanggal_dokumen'] ?? ''));
    $jabatanTtd = trim((string) ($input['jabatan_ttd'] ?? $input['jabatan'] ?? ''));
    $jenis = jenis_dokumen_from_input($input['jenis'] ?? null);
    if ($jenis === null) {
        api_respond(400, ['success' => false, 'message' => 'Jenis tidak dikenali (' . implode('|', jenis_dokumen_kode()) . ').']);
    }
    $penandatangan = trim((string) ($input['penandatangan'] ?? ''));
    if ($penandatangan === '') {
        $penandatangan = $svcNama;
    }

    $tanggalOk = false;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $tp)) {
        $tanggalOk = checkdate((int) $tp[2], (int) $tp[3], (int) $tp[1]);
    }

    // Nomor wajib valid sebelum pencarian idempoten.
    if ($noSurat === '' || strlen($noSurat) > 255) {
        api_respond(400, ['success' => false, 'message' => 'Nomor surat wajib diisi (maksimal 255 karakter).']);
    }

    // Retry hanya perlu nomor dokumen; data lama tetap menjadi sumber kebenaran.
    $existing = api_find_doc($pdo, '', $noSurat);
    if ($existing) {
        api_respond(200, [
            'success' => true, 'action' => 'create', 'created' => false,
            'data' => api_doc_payload($existing),
        ]);
    }

    // Validasi sama dengan form dashboard (batas 255 + tanggal kalender valid).
    if ($perihal === '' || strlen($perihal) > 255) {
        api_respond(400, ['success' => false, 'message' => 'Perihal wajib diisi (maksimal 255 karakter).']);
    } elseif ($penerima === '' || strlen($penerima) > 255) {
        api_respond(400, ['success' => false, 'message' => 'Penerima wajib diisi (maksimal 255 karakter).']);
    } elseif (!$tanggalOk) {
        api_respond(400, ['success' => false, 'message' => 'Tanggal dokumen tidak valid (Y-m-d).']);
    } elseif ($jabatanTtd === '' || strlen($jabatanTtd) > 255) {
        api_respond(400, ['success' => false, 'message' => 'Jabatan penandatangan wajib diisi (maksimal 255 karakter).']);
    } elseif (strlen($penandatangan) > 255) {
        api_respond(400, ['success' => false, 'message' => 'Nama penandatangan maksimal 255 karakter.']);
    }

    // PDF opsional: validasi dulu SEBELUM insert agar gagal-cepat tanpa baris yatim.
    $pdfOk = false;
    $pdfTmp = '';
    if (isset($_FILES['pdf']) && (int) ($_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $pdfCheck = pdf_upload_check($_FILES['pdf']);
        if ($pdfCheck['error'] !== '') {
            api_respond(400, ['success' => false, 'message' => $pdfCheck['error']]);
        }
        $pdfOk = true;
        $pdfTmp = $pdfCheck['tmp'];
    }

    try {
        $pdfName = null;
        $pdo->beginTransaction();

        $created = document_insert($pdo, [
            'no_surat' => $noSurat, 'perihal' => $perihal, 'penerima' => $penerima,
            'tanggal' => $tanggal, 'penandatangan' => $penandatangan, 'jabatan' => $jabatanTtd,
            'jenis' => $jenis, 'staff_id' => null, 'system_actor_id' => $svcId,
            'log_description' => 'Membuat dokumen via API v1: ' . $noSurat, 'ip' => $ip,
        ]);

        // Kecil kemungkinan no_surat disalip request lain di antara cek & insert:
        // perlakukan sebagai idempoten, bukan error.
        if ($created === null) {
            $existing = api_find_doc($pdo, '', $noSurat);
            if ($existing) {
                $pdo->rollBack();
                api_respond(200, [
                    'success' => true, 'action' => 'create', 'created' => false,
                    'data' => api_doc_payload($existing),
                ]);
            }
            throw new RuntimeException('Gagal membuat kode verifikasi unik.');
        }
        $docId = $created['id'];
        $token = $created['token'];
        $code = $created['code'];

        if ($pdfOk) {
            $pdfName = pdf_upload_store($pdfTmp);
            $pdo->prepare('UPDATE dokumen SET pdf_path = ? WHERE id = ?')->execute([$pdfName, $docId]);
        }

        $pdo->commit();

        $doc = api_find_doc($pdo, '', $noSurat);
        api_respond(200, [
            'success' => true, 'action' => 'create', 'created' => true,
            'data' => api_doc_payload($doc ?: ['id' => $docId, 'no_surat' => $noSurat, 'jenis' => $jenis, 'token' => $token, 'verification_code' => $code, 'status' => 'active', 'pdf_path' => $pdfName]),
        ]);
    } catch (\Throwable $t) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        pdf_upload_delete($pdfName ?? null);
        error_log('API v1 create gagal: ' . $t->getMessage());
        api_respond(500, ['success' => false, 'message' => 'Gagal menyimpan dokumen.']);
    }
}

// ------------------------------------------------------- revoke / restore ---
$tokenIn = strtolower(trim((string) ($input['token'] ?? '')));
$noIn = trim((string) ($input['no_surat'] ?? ''));
if ($tokenIn !== '' && (!ctype_xdigit($tokenIn) || strlen($tokenIn) !== 64)) {
    api_respond(400, ['success' => false, 'message' => 'Format token tidak valid.']);
}
if ($tokenIn === '' && $noIn === '') {
    api_respond(400, ['success' => false, 'message' => 'Sertakan `token` atau `no_surat`.']);
}

$doc = api_find_doc($pdo, $tokenIn, $noIn);
if (!$doc) {
    api_respond(404, ['success' => false, 'message' => 'Dokumen tidak ditemukan.']);
}

// ------------------------------------------------------------- replace_pdf ---
if ($action === 'replace_pdf') {
    $pdfCheck = pdf_upload_check($_FILES['pdf'] ?? null);
    if ($pdfCheck['error'] !== '') {
        api_respond(400, ['success' => false, 'message' => $pdfCheck['error']]);
    }
    try {
        $pdfName = pdf_upload_store($pdfCheck['tmp']);
    } catch (RuntimeException $e) {
        api_respond(500, ['success' => false, 'message' => $e->getMessage() === 'mkdir' ? 'Gagal menyiapkan penyimpanan PDF.' : 'Gagal menyimpan PDF.']);
    }
    try {
        $pdo->prepare('UPDATE dokumen SET pdf_path = ? WHERE id = ?')->execute([$pdfName, (int) $doc['id']]);
        $pdo->prepare("INSERT INTO activity_log (staff_id, system_actor_id, action, dokumen_id, description, ip_address) VALUES (NULL, ?, 'replace_pdf', ?, ?, ?)")
            ->execute([$svcId, (int) $doc['id'], 'Mengganti PDF dokumen via API v1: ' . $doc['no_surat'], $ip]);
    } catch (\Throwable $t) {
        pdf_upload_delete($pdfName);
        error_log('API v1 replace_pdf gagal: ' . $t->getMessage());
        api_respond(500, ['success' => false, 'message' => 'Gagal memperbarui PDF dokumen.']);
    }
    // Berkas lama dihapus setelah DB sukses (kegagalan unlink tak fatal).
    pdf_upload_delete($doc['pdf_path'] ?? null);
    $doc['pdf_path'] = $pdfName;
    api_respond(200, ['success' => true, 'action' => 'replace_pdf', 'data' => api_doc_payload($doc)]);
}

$newStatus = $action === 'revoke' ? 'revoked' : 'active';
try {
    $pdo->prepare('UPDATE dokumen SET status = ? WHERE id = ?')->execute([$newStatus, (int) $doc['id']]);
    $pdo->prepare('INSERT INTO activity_log (staff_id, system_actor_id, action, dokumen_id, description, ip_address) VALUES (NULL, ?, ?, ?, ?, ?)')
        ->execute([$svcId, $newStatus === 'revoked' ? 'revoke_document' : 'restore_document', (int) $doc['id'], ($newStatus === 'revoked' ? 'Mencabut' : 'Mengaktifkan kembali') . ' dokumen via API v1: ' . $doc['no_surat'], $ip]);
    $doc['status'] = $newStatus;
    api_respond(200, ['success' => true, 'action' => $action, 'data' => api_doc_payload($doc)]);
} catch (\Throwable $t) {
    error_log('API v1 ' . $action . ' gagal: ' . $t->getMessage());
    api_respond(500, ['success' => false, 'message' => 'Gagal memperbarui status dokumen.']);
}
