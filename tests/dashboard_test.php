<?php
declare(strict_types=1);

// tests/dashboard_test.php — alur staf di dashboard: login, buat dokumen, upload
// PDF, cabut/aktifkan, hapus. Dijalankan oleh tests/run.sh setelah contract_test.php.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/db_setup.php';

$base = rtrim((string) getenv('APP_URL'), '/');
$pdo = test_pdo();
$jar = tempnam(sys_get_temp_dir(), 'verifjar');
$passed = 0;
$failed = [];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  ok   {$name}\n";
        return;
    }
    $failed[] = $name;
    echo "  FAIL {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

/** @return array{status:int, location:string, body:string} */
function web(string $method, string $path, array $fields = []): array
{
    global $base, $jar;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    }
    $raw = (string) curl_exec($ch);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headers = substr($raw, 0, $headerSize);
    $location = preg_match('/^Location:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : '';

    return ['status' => $status, 'location' => $location, 'body' => substr($raw, $headerSize)];
}

function csrf_from(string $path): string
{
    $page = web('GET', $path);

    return preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $page['body'], $m) ? $m[1] : '';
}

function doc_row(string $noSurat): array|false
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT id, status, pdf_path FROM dokumen WHERE no_surat = ?');
    $stmt->execute([$noSurat]);

    return $stmt->fetch();
}

const PDF_BYTES = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

function upload(string $content, string $name): CURLFile
{
    $path = tempnam(sys_get_temp_dir(), 'verif');
    file_put_contents($path, $content);

    return new CURLFile($path, 'application/pdf', $name);
}

echo "Login staf\n";
$r = web('GET', '/dashboard.php');
check('dashboard tanpa login diarahkan', $r['status'] === 302 && str_contains($r['location'], 'staff.php'));
$r = web('POST', '/staff.php', ['nip' => 'ADM-UJI', 'password' => 'salah-sekali', 'csrf_token' => csrf_from('/index.php')]);
check('login salah ditolak', $r['status'] === 303 && str_contains($r['location'], 'index.php'));
$r = web('POST', '/staff.php', ['nip' => 'ADM-UJI', 'password' => (string) getenv('VERIF_TEST_ADMIN_PASSWORD'), 'csrf_token' => csrf_from('/index.php')]);
check('login benar -> dashboard', $r['status'] === 303 && str_contains($r['location'], 'dashboard.php'));

$suffix = bin2hex(random_bytes(3));
$noSurat = "DB-{$suffix}/SK/2026";
$fields = ['no_surat' => $noSurat, 'perihal' => 'Uji dashboard', 'penerima' => 'Penerima Dashboard', 'tanggal_dokumen' => '2026-02-01', 'jabatan_ttd' => 'Admin'];

echo "Buat dokumen\n";
$r = web('POST', '/dashboard.php', $fields + ['csrf_token' => csrf_from('/dashboard.php')]);
check('buat dokumen berhasil', str_contains($r['body'], 'berhasil dibuat'));
$doc = doc_row($noSurat);
check('dokumen tersimpan aktif tanpa pdf', $doc && $doc['status'] === 'active' && $doc['pdf_path'] === null);
$r = web('POST', '/dashboard.php', $fields + ['csrf_token' => csrf_from('/dashboard.php')]);
check('nomor surat ganda ditolak', str_contains($r['body'], 'sudah terdaftar'));
$r = web('POST', '/dashboard.php', ['perihal' => '', 'no_surat' => "DB-{$suffix}/X"] + $fields + ['csrf_token' => csrf_from('/dashboard.php')]);
check('perihal kosong ditolak', str_contains($r['body'], 'Perihal wajib diisi'));
$docId = (int) ($doc['id'] ?? 0);

echo "Upload PDF\n";
$r = web('POST', '/dashboard.php', ['action' => 'upload_pdf', 'doc_id' => $docId, 'file_surat' => upload('bukan pdf', 'a.pdf'), 'csrf_token' => csrf_from('/dashboard.php')]);
check('upload bukan PDF ditolak', str_contains($r['body'], 'Format file harus PDF!'));
$r = web('POST', '/dashboard.php', ['action' => 'upload_pdf', 'doc_id' => $docId, 'file_surat' => upload(PDF_BYTES, 'a.pdf'), 'csrf_token' => csrf_from('/dashboard.php')]);
check('upload PDF berhasil', str_contains($r['body'], 'berhasil diupload'));
$doc = doc_row($noSurat);
$pdfFile = getenv('APP_STORAGE_PATH') . '/uploads/' . ($doc['pdf_path'] ?? '-');
check('pdf tersimpan di storage', $doc && $doc['pdf_path'] !== null && is_file($pdfFile));

echo "Cabut / aktifkan\n";
$r = web('POST', '/dashboard.php', ['action' => 'revoke_document', 'doc_id' => $docId, 'csrf_token' => csrf_from('/dashboard.php')]);
check('cabut: redirect msg=revoked, status revoked', str_contains($r['location'], 'msg=revoked') && (doc_row($noSurat)['status'] ?? '') === 'revoked');
$r = web('POST', '/dashboard.php', ['action' => 'restore_document', 'doc_id' => $docId, 'csrf_token' => csrf_from('/dashboard.php')]);
check('aktifkan: redirect msg=restored, status active', str_contains($r['location'], 'msg=restored') && (doc_row($noSurat)['status'] ?? '') === 'active');
$r = web('POST', '/dashboard.php', ['action' => 'revoke_document', 'doc_id' => $docId, 'csrf_token' => 'palsu']);
check('cabut tanpa CSRF valid tidak mengubah status', (doc_row($noSurat)['status'] ?? '') === 'active');

echo "Hapus\n";
$r = web('POST', '/dashboard.php', ['action' => 'delete_document', 'doc_id' => $docId, 'csrf_token' => csrf_from('/dashboard.php')]);
check('hapus: redirect msg=deleted', str_contains($r['location'], 'msg=deleted'), "status={$r['status']} alert=" . (preg_match('/alert[^>]*>([^<]+)</', $r['body'], $am) ? trim($am[1]) : '-') . " file=" . (is_file($pdfFile) ? 'ada' : 'tidak'));
check('hapus: baris dokumen hilang', doc_row($noSurat) === false);
clearstatcache();
check('hapus: berkas pdf hilang', !is_file($pdfFile));
$stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_log WHERE action = 'delete_document' AND description LIKE ?");
$stmt->execute(['%' . $noSurat . '%']);
check('hapus: tercatat di audit log', (int) $stmt->fetchColumn() === 1);

echo "\n{$passed} lolos, " . count($failed) . " gagal\n";
exit($failed === [] ? 0 : 1);
