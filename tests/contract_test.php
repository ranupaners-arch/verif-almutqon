<?php
declare(strict_types=1);

// tests/contract_test.php — kontrak API v1 (almutqon -> verif) dan verifikasi publik.
// Dijalankan oleh tests/run.sh. Test ini mengunci perilaku yang SAAT INI dipakai
// almutqon; refactor tidak boleh mengubah bentuk response di sini.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/db_setup.php';

$base = rtrim((string) getenv('APP_URL'), '/');
$apiToken = (string) getenv('VERIF_API_TOKEN');
$pdo = test_pdo();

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

/** @return array{status:int, json:?array, body:string} */
function http(string $method, string $path, array $fields = [], ?string $token = null, array $files = []): array
{
    global $base;
    $ch = curl_init($base . $path);
    $headers = [];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($method === 'POST') {
        foreach ($files as $name => $file) {
            $fields[$name] = $file;
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    }
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $json = json_decode($body, true);

    return ['status' => $status, 'json' => is_array($json) ? $json : null, 'body' => $body];
}

function api(array $fields, ?string $token = null, array $files = [], string $endpoint = '/api/v1/dokumen.php'): array
{
    global $apiToken;
    return http('POST', $endpoint, $fields, $token ?? $apiToken, $files);
}

function tmp_file(string $content, string $name, string $mime): CURLFile
{
    $path = tempnam(sys_get_temp_dir(), 'verif');
    file_put_contents($path, $content);
    return new CURLFile($path, $mime, $name);
}

const PDF_BYTES = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

$suffix = bin2hex(random_bytes(3));
$noSurat = "TEST-{$suffix}/SK/2026";
$docFields = [
    'action' => 'create',
    'no_surat' => $noSurat,
    'perihal' => 'Uji kontrak',
    'penerima' => 'Penerima Uji',
    'tanggal_dokumen' => '2026-01-15',
    'jabatan_ttd' => 'Direktur',
];

echo "Autentikasi & metode\n";
$r = http('GET', '/api/v1/dokumen.php');
check('GET ditolak 405', $r['status'] === 405 && ($r['json']['success'] ?? null) === false);
$r = http('POST', '/api/v1/dokumen.php', ['action' => 'create']);
check('tanpa token 401', $r['status'] === 401 && ($r['json']['success'] ?? null) === false);
$r = api(['action' => 'create'], str_repeat('x', 40));
check('token salah 401', $r['status'] === 401);
$r = api(['action' => 'hapus_semua']);
check('aksi tak dikenal 400', $r['status'] === 400 && ($r['json']['success'] ?? null) === false);
$r = api(['action' => 'hapus_semua'], null, [], '/api/v1/staf.php');
check('staf: aksi tak dikenal 400', $r['status'] === 400);
$r = http('POST', '/api/v1/staf.php', ['action' => 'upsert']);
check('staf: tanpa token 401', $r['status'] === 401);

echo "create\n";
$r = api($docFields);
$d = $r['json']['data'] ?? [];
check('create 200 + created:true', $r['status'] === 200 && ($r['json']['success'] ?? null) === true && ($r['json']['created'] ?? null) === true);
check('create: action echo', ($r['json']['action'] ?? '') === 'create');
check('create: kunci data lengkap', array_keys($d) === ['id', 'no_surat', 'jenis', 'token', 'code_6digit', 'verification_code', 'verify_url', 'status', 'has_pdf'], json_encode(array_keys($d)));
check('create: token 64 hex', isset($d['token']) && strlen($d['token']) === 64 && ctype_xdigit($d['token']));
check('create: kode 6 karakter', isset($d['code_6digit']) && strlen($d['code_6digit']) === 6);
check('create: verification_code sama dengan alias code_6digit', ($d['verification_code'] ?? '') === ($d['code_6digit'] ?? '-'));
check('create: verify_url memuat token', isset($d['verify_url']) && str_ends_with($d['verify_url'], '/index.php?token=' . ($d['token'] ?? '?')));
check('create: status active, tanpa pdf', ($d['status'] ?? '') === 'active' && ($d['has_pdf'] ?? null) === false && ($d['jenis'] ?? '') === 'dokumen');
$token = (string) ($d['token'] ?? '');
$code = (string) ($d['code_6digit'] ?? '');

$r = api($docFields);
check('create idempoten: created:false, token sama', $r['status'] === 200 && ($r['json']['created'] ?? null) === false && ($r['json']['data']['token'] ?? '') === $token);

check('create: perihal kosong 400', api(['perihal' => '', 'no_surat' => "TEST-{$suffix}/A"] + $docFields)['status'] === 400);
check('create: tanggal tidak valid 400', api(['tanggal_dokumen' => '2026-02-31', 'no_surat' => "TEST-{$suffix}/B"] + $docFields)['status'] === 400);
check('create: jenis tak dikenal 400', api(['jenis' => 'kuitansi', 'no_surat' => "TEST-{$suffix}/C"] + $docFields)['status'] === 400);
check('create: no_surat kosong 400', api(['no_surat' => ''] + $docFields)['status'] === 400);

$noInvoice = "INV-{$suffix}";
$r = api(['jenis' => 'invoice', 'no_surat' => $noInvoice] + $docFields);
check('create invoice 200, jenis invoice', $r['status'] === 200 && ($r['json']['data']['jenis'] ?? '') === 'invoice');
$stmt = $pdo->prepare('SELECT nomor_urut, system_actor_id, staff_id FROM dokumen WHERE no_surat = ?');
$stmt->execute([$noInvoice]);
$row = $stmt->fetch();
check('invoice: nomor_urut NULL, dicatat system actor', $row && $row['nomor_urut'] === null && $row['system_actor_id'] !== null && $row['staff_id'] === null);

echo "Jenis dokumen dari tabel document_types\n";
$pdo->exec("INSERT INTO document_types (code, label, uses_sequence, sort_order) VALUES ('kuitansi', 'Kuitansi', 0, 30), ('sertifikat', 'Sertifikat', 1, 40), ('arsip', 'Arsip lama', 0, 50)");
$pdo->exec("UPDATE document_types SET is_active = 0 WHERE code = 'arsip'");
$r = api(['jenis' => 'kuitansi', 'no_surat' => "KW-{$suffix}"] + $docFields);
check('jenis baru tanpa ubah kode: kuitansi diterima', $r['status'] === 200 && ($r['json']['data']['jenis'] ?? '') === 'kuitansi');
$stmt->execute(["KW-{$suffix}"]);
$rowKw = $stmt->fetch();
check('kuitansi (uses_sequence=0): nomor_urut NULL', is_array($rowKw) && array_key_exists('nomor_urut', $rowKw) && $rowKw['nomor_urut'] === null);
$r = api(['jenis' => 'sertifikat', 'no_surat' => "SERT-A-{$suffix}"] + $docFields);
$stmt->execute(["SERT-A-{$suffix}"]);
$urutA = (int) ($stmt->fetch()['nomor_urut'] ?? 0);
api(['jenis' => 'sertifikat', 'no_surat' => "SERT-B-{$suffix}"] + $docFields);
$stmt->execute(["SERT-B-{$suffix}"]);
$urutB = (int) ($stmt->fetch()['nomor_urut'] ?? 0);
check('sertifikat (uses_sequence=1): urutan sendiri, terpisah dari dokumen', $urutA === 1 && $urutB === 2, "A={$urutA} B={$urutB}");
check('jenis nonaktif ditolak 400', api(['jenis' => 'arsip', 'no_surat' => "AR-{$suffix}"] + $docFields)['status'] === 400);
check('pesan galat jenis memuat daftar dari tabel', str_contains((string) (api(['jenis' => 'zzz', 'no_surat' => "ZZ-{$suffix}"] + $docFields)['json']['message'] ?? ''), 'kuitansi'));

$noSuratBernomor = '7001/SK/2026';
api(['no_surat' => $noSuratBernomor] + $docFields);
$stmt->execute([$noSuratBernomor]);
$row = $stmt->fetch();
check('dokumen bernomor: nomor_urut dari awalan no_surat', $row && (int) $row['nomor_urut'] === 7001);

$r = api(['no_surat' => "TEST-{$suffix}/PDF"] + $docFields, null, ['pdf' => tmp_file(PDF_BYTES, 'a.pdf', 'application/pdf')]);
check('create + pdf: has_pdf true', $r['status'] === 200 && ($r['json']['data']['has_pdf'] ?? null) === true);
$r = api(['no_surat' => "TEST-{$suffix}/BADPDF"] + $docFields, null, ['pdf' => tmp_file('bukan pdf', 'a.pdf', 'application/pdf')]);
check('create + file palsu 400', $r['status'] === 400);
$stmt2 = $pdo->prepare('SELECT COUNT(*) FROM dokumen WHERE no_surat = ?');
$stmt2->execute(["TEST-{$suffix}/BADPDF"]);
check('create + file palsu: tidak ada baris yatim', (int) $stmt2->fetchColumn() === 0);

echo "replace_pdf\n";
$r = api(['action' => 'replace_pdf', 'token' => $token]);
check('replace_pdf tanpa file 400', $r['status'] === 400);
$r = api(['action' => 'replace_pdf', 'token' => $token], null, ['pdf' => tmp_file('<?php echo 1;', 'x.pdf', 'application/pdf')]);
check('replace_pdf konten bukan PDF 400', $r['status'] === 400);
$r = api(['action' => 'replace_pdf', 'token' => $token], null, ['pdf' => tmp_file(PDF_BYTES, 'x.php', 'application/pdf')]);
check('replace_pdf ekstensi bukan .pdf 400', $r['status'] === 400);
$r = api(['action' => 'replace_pdf', 'token' => $token], null, ['pdf' => tmp_file(PDF_BYTES, 'struk.pdf', 'application/pdf')]);
check('replace_pdf 200, has_pdf true', $r['status'] === 200 && ($r['json']['data']['has_pdf'] ?? null) === true && ($r['json']['action'] ?? '') === 'replace_pdf');
$r = api(['action' => 'replace_pdf', 'no_surat' => $noSurat], null, ['pdf' => tmp_file(PDF_BYTES, 'struk.pdf', 'application/pdf')]);
check('replace_pdf by no_surat 200', $r['status'] === 200);
$stmt = $pdo->prepare('SELECT pdf_path FROM dokumen WHERE token = ?');
$stmt->execute([$token]);
$pdfPath = (string) $stmt->fetchColumn();
check('replace_pdf: file ada di storage, nama acak', $pdfPath !== '' && preg_match('/^cert_[a-z0-9]+\.pdf$/', $pdfPath) === 1 && is_file(getenv('APP_STORAGE_PATH') . '/uploads/' . $pdfPath));

echo "revoke / restore\n";
$r = api(['action' => 'revoke']);
check('revoke tanpa pengenal 400', $r['status'] === 400);
$r = api(['action' => 'revoke', 'token' => 'zz']);
check('revoke token format salah 400', $r['status'] === 400);
$r = api(['action' => 'revoke', 'token' => str_repeat('a', 64)]);
check('revoke dokumen tak ada 404', $r['status'] === 404);
$r = api(['action' => 'revoke', 'token' => $token]);
check('revoke 200 -> revoked', $r['status'] === 200 && ($r['json']['data']['status'] ?? '') === 'revoked');

echo "verifikasi publik\n";
$page = http('GET', '/index.php?token=' . $token);
check('token dicabut: pesan dicabut', str_contains($page['body'], 'telah dicabut'));
$r = api(['action' => 'restore', 'no_surat' => $noSurat]);
check('restore by no_surat 200 -> active', $r['status'] === 200 && ($r['json']['data']['status'] ?? '') === 'active');
$page = http('GET', '/index.php?token=' . $token);
check('token aktif: dokumen tampil, tanpa pesan galat', str_contains($page['body'], 'Penerima Uji') && !str_contains($page['body'], 'telah dicabut'));
$page = http('GET', '/index.php?code=' . $code);
check('kode 6 karakter aktif: dokumen tampil, penerima disamarkan', str_contains($page['body'], $noSurat) && !str_contains($page['body'], 'Penerima Uji') && str_contains($page['body'], 'P******* U**'));
check('kode 6 karakter: tidak ada tautan unduh PDF', !str_contains($page['body'], 'download.php') && str_contains($page['body'], 'pindai QR'));
$page = http('GET', '/index.php?token=' . $token);
check('token: penerima lengkap dan tautan unduh PDF tersedia', str_contains($page['body'], 'Penerima Uji') && str_contains($page['body'], 'download.php?id='));
$page = http('GET', '/index.php?token=' . str_repeat('b', 64));
check('token tak ada: pesan tidak ditemukan', str_contains($page['body'], 'tidak ditemukan'));
$page = http('GET', '/index.php?token=bukan-token');
check('token format salah: pesan format', str_contains($page['body'], 'Format token tidak valid'));
$page = http('GET', "/index.php?code=%27%20OR%201");
check('kode berisi karakter aneh ditolak', str_contains($page['body'], 'Format kode verifikasi tidak valid'));

echo "audit log\n";
$stmt = $pdo->prepare("SELECT action FROM activity_log WHERE dokumen_id = (SELECT id FROM dokumen WHERE token = ?) AND system_actor_id IS NOT NULL ORDER BY id");
$stmt->execute([$token]);
$actions = $stmt->fetchAll(PDO::FETCH_COLUMN);
check('audit: create/replace/revoke/restore tercatat', $actions === ['create_doc', 'replace_pdf', 'replace_pdf', 'revoke_document', 'restore_document'], json_encode($actions));

echo "\n{$passed} lolos, " . count($failed) . " gagal\n";
exit($failed === [] ? 0 : 1);
