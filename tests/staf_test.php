<?php
declare(strict_types=1);

// tests/staf_test.php — API staf v1 (almutqon -> verif), halaman staf, pencarian,
// dan alur password. Mengunci perilaku saat ini sebelum migrasi database.

require __DIR__ . '/helpers.php';

$pdo = test_pdo();
$password = (string) getenv('VERIF_TEST_ADMIN_PASSWORD');
$suffix = bin2hex(random_bytes(3));
$staf = '/api/v1/staf.php';

echo "API staf v1\n";
$link = random_int(100000, 900000);
$nip = "Api-{$suffix}";
$base = ['nip' => $nip, 'nama_lengkap' => 'Staf API', 'jabatan' => 'Pengajar', 'email' => "api-{$suffix}@example.test", 'role' => 'staff', 'almutqon_user_id' => $link];
$r = api($staf, ['action' => 'upsert'] + $base);
check('upsert baru: created:true', $r['status'] === 200 && ($r['json']['created'] ?? null) === true);
check('upsert: kunci data', array_keys($r['json']['data'] ?? []) === ['id', 'nip', 'nama_lengkap', 'role', 'is_active', 'almutqon_user_id'], json_encode(array_keys($r['json']['data'] ?? [])));
check('upsert: tipe data', ($r['json']['data']['almutqon_user_id'] ?? null) === $link && ($r['json']['data']['is_active'] ?? null) === 1);
$r = api($staf, ['action' => 'upsert', 'nama_lengkap' => 'Staf API Baru'] + $base);
check('upsert ulang: created:false, nama diperbarui', $r['status'] === 200 && ($r['json']['created'] ?? null) === false && ($r['json']['data']['nama_lengkap'] ?? '') === 'Staf API Baru');
$r = api($staf, ['action' => 'upsert', 'nip' => strtoupper($nip), 'almutqon_user_id' => ''] + $base);
check('NIP tidak peka huruf besar-kecil', $r['status'] === 200 && ($r['json']['created'] ?? null) === false);
check('upsert tanpa tautan melepas almutqon_user_id', array_key_exists('almutqon_user_id', $r['json']['data'] ?? []) && $r['json']['data']['almutqon_user_id'] === null);
$r = api($staf, ['action' => 'upsert'] + $base);
check('upsert dengan tautan memulihkan almutqon_user_id', ($r['json']['data']['almutqon_user_id'] ?? null) === $link);
check('upsert email tidak valid 400', api($staf, ['action' => 'upsert', 'email' => 'bukan-email'] + $base)['status'] === 400);
check('upsert role direktur 403', api($staf, ['action' => 'upsert', 'role' => 'direktur'] + $base)['status'] === 403);
check('NIP SYSTEM-* 403', api($staf, ['action' => 'upsert', 'nip' => 'SYSTEM-X'] + $base)['status'] === 403);
check('NIP kosong 400', api($staf, ['action' => 'upsert', 'nip' => ''] + $base)['status'] === 400);

$r = api($staf, ['action' => 'toggle', 'nip' => $nip, 'almutqon_user_id' => $link]);
check('toggle: nonaktif', $r['status'] === 200 && ($r['json']['data']['is_active'] ?? null) === 0);
$r = api($staf, ['action' => 'toggle', 'nip' => $nip, 'almutqon_user_id' => $link, 'is_active' => 1]);
check('toggle eksplisit: aktif', ($r['json']['data']['is_active'] ?? null) === 1);
check('toggle staf tak ada 404', api($staf, ['action' => 'toggle', 'nip' => "TAK-ADA-{$suffix}"])['status'] === 404);
check('toggle direktur 403', api($staf, ['action' => 'toggle', 'nip' => 'DIR-UJI'])['status'] === 403);

$r = api($staf, ['action' => 'update_email', 'nip' => $nip, 'almutqon_user_id' => $link, 'email' => "baru-{$suffix}@example.test"]);
check('update_email 200', $r['status'] === 200 && ($r['json']['action'] ?? '') === 'update_email');
check('update_email tidak valid 400', api($staf, ['action' => 'update_email', 'nip' => $nip, 'email' => 'x'])['status'] === 400);
check('update_password hash tidak valid 400', api($staf, ['action' => 'update_password', 'nip' => $nip, 'password_hash' => 'bukan-hash'])['status'] === 400);
$hash = password_hash('KataSandi123', PASSWORD_DEFAULT);
check('update_password 200', api($staf, ['action' => 'update_password', 'nip' => $nip, 'almutqon_user_id' => $link, 'password_hash' => $hash])['status'] === 200);
$r = api($staf, ['action' => 'update_profile', 'nip' => $nip, 'almutqon_user_id' => $link, 'nama_lengkap' => 'Profil Baru', 'email' => "profil-{$suffix}@example.test"]);
check('update_profile 200', $r['status'] === 200 && ($r['json']['data']['nama_lengkap'] ?? '') === 'Profil Baru');
check('update_profile nama kosong 400', api($staf, ['action' => 'update_profile', 'nip' => $nip, 'nama_lengkap' => '', 'email' => 'a@b.co'])['status'] === 400);

$nipBaru = '25' . '90' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
check('rename_id format salah 400', api($staf, ['action' => 'rename_id', 'nip' => 'abc', 'almutqon_user_id' => $link])['status'] === 400);
check('rename_id tanpa tautan 409', api($staf, ['action' => 'rename_id', 'nip' => $nipBaru])['status'] === 409);
$r = api($staf, ['action' => 'rename_id', 'nip' => $nipBaru, 'almutqon_user_id' => $link, 'legacy_nip' => $nip]);
check('rename_id 200, NIP berubah', $r['status'] === 200 && ($r['json']['data']['nip'] ?? '') === $nipBaru);
$stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_log WHERE action IN ('staff_add','staff_edit','staff_toggle','staff_password') AND system_actor_id IS NOT NULL");
$stmt->execute();
check('audit staf dicatat oleh system actor', (int) $stmt->fetchColumn() >= 6);

echo "Dokumen untuk pencarian dan halaman\n";
$noDok = "CARI-{$suffix}";
$noInv = "INVCARI-{$suffix}";
$dok = ['action' => 'create', 'perihal' => 'Perihal Campuran Huruf', 'penerima' => 'Penerima Cari', 'tanggal_dokumen' => '2026-03-01', 'jabatan_ttd' => 'Direktur'];
check('buat dokumen uji', api('/api/v1/dokumen.php', ['no_surat' => $noDok] + $dok)['status'] === 200);
$noBesar = '2000000000/SK-' . $suffix;
check('buat dokumen bernomor sangat besar', api('/api/v1/dokumen.php', ['no_surat' => $noBesar] + $dok)['status'] === 200);
check('buat invoice uji', api('/api/v1/dokumen.php', ['no_surat' => $noInv, 'jenis' => 'invoice'] + $dok)['status'] === 200);

echo "Pencarian tanpa login\n";
new_session();
check('search_documents tanpa sesi 401', web('GET', '/api/search_documents.php?q=x')['status'] === 401);
check('search_audit tanpa sesi 401', web('GET', '/api/search_audit.php?q=x')['status'] === 401);

echo "Halaman staf (direktur)\n";
check('login direktur', login('DIR-UJI', $password));
foreach (['dashboard', 'data_invoice', 'rekap_nomor', 'manage_staff', 'audit_log', 'profil', 'change_password'] as $page) {
    $r = web('GET', "/{$page}.php");
    check("GET {$page}.php 200 tanpa galat", $r['status'] === 200 && !str_contains($r['body'], 'Fatal error') && !str_contains($r['body'], 'Terjadi gangguan'), "status={$r['status']}");
}
$t0 = microtime(true);
$rekap = web('GET', '/rekap_nomor.php');
check('rekap_nomor memuat dokumen', str_contains($rekap['body'], $noDok));
check('rekap_nomor dengan nomor 2 miliar tetap cepat dan tidak merender miliaran baris', $rekap['status'] === 200 && str_contains($rekap['body'], $noBesar) && str_contains($rekap['body'], 'Rentang nomor terlalu besar') && (microtime(true) - $t0) < 5 && strlen($rekap['body']) < 2_000_000, 'status=' . $rekap['status']);
check('data_invoice memuat invoice', str_contains(web('GET', '/data_invoice.php')['body'], $noInv));
check('dashboard memuat dokumen, bukan invoice', ($b = web('GET', '/dashboard.php')['body']) && str_contains($b, $noDok) && !str_contains($b, $noInv));
check('audit_log memuat aktivitas API', str_contains(web('GET', '/audit_log.php')['body'], 'API v1'));

echo "Paginasi dan filter dashboard\n";
for ($i = 1; $i <= 11; $i++) {
    api('/api/v1/dokumen.php', ['no_surat' => "PAGE-{$suffix}-{$i}"] + $dok);
}
$r = web('GET', '/dashboard.php?page=999');
check('halaman di luar rentang dijepit ke halaman terakhir', preg_match('#(\d+) / (\d+)#', $r['body'], $pm) === 1 && $pm[1] === $pm[2] && (int) $pm[2] >= 2, json_encode($pm ?? []));
$r = web('GET', '/dashboard.php?q=' . rawurlencode("page-{$suffix}-1") . '&status=active');
check('pencarian + filter status di dashboard', str_contains($r['body'], "PAGE-{$suffix}-1") && !str_contains($r['body'], $noDok));
$r = web('GET', '/dashboard.php?q=' . rawurlencode("page-{$suffix}") . '&status=revoked');
check('filter dicabut tidak memuat dokumen aktif', !str_contains($r['body'], "PAGE-{$suffix}-1"));
$r = web('GET', '/dashboard.php?status=bukan-status&page=abc');
check('status dan page tidak valid tidak merusak halaman', $r['status'] === 200 && !str_contains($r['body'], 'Fatal error'));

echo "Pencarian dengan sesi\n";
$r = web('GET', '/api/search_documents.php?q=' . rawurlencode('perihal campuran'));
check('search_documents: tidak peka huruf besar-kecil', $r['status'] === 200 && ($r['json']['total'] ?? 0) >= 1 && str_contains((string) ($r['json']['html'] ?? ''), $noDok));
$r = web('GET', '/api/search_documents.php?q=' . rawurlencode('PENERIMA CARI') . '&status=active');
check('search_documents: filter status + huruf besar', ($r['json']['total'] ?? 0) >= 1);
$r = web('GET', '/api/search_documents.php?q=' . rawurlencode("x' OR '1'='1"));
check('search_documents: kutip tidak merusak query', $r['status'] === 200 && ($r['json']['total'] ?? -1) === 0);
$r = web('GET', '/api/search_audit.php?q=' . rawurlencode('via api v1'));
check('search_audit: tidak peka huruf besar-kecil', $r['status'] === 200 && ($r['json']['total'] ?? 0) >= 1);
check('search_audit: q terlalu panjang 422', web('GET', '/api/search_audit.php?q=' . str_repeat('a', 300))['status'] === 422);

echo "Manajemen staf (direktur)\n";
$nipNew = "MS-{$suffix}";
$form = ['action' => 'add', 'nip' => $nipNew, 'nama_lengkap' => 'Staf Manual', 'jabatan' => 'Staf', 'email' => "ms-{$suffix}@example.test", 'role' => 'staff', 'password' => 'Passw0rdUji1'];
$r = post_form('/manage_staff.php', $form);
check('tambah staf: redirect', $r['status'] === 302 && str_contains($r['location'], 'manage_staff.php'));
check('tambah staf: pesan sukses', str_contains(web('GET', '/manage_staff.php')['body'], 'Staff baru berhasil ditambahkan'));
post_form('/manage_staff.php', ['email' => "lain-{$suffix}@example.test"] + $form);
check('tambah staf NIP ganda: pesan duplikat', str_contains(web('GET', '/manage_staff.php')['body'], 'NIP/email sudah terdaftar'));
post_form('/manage_staff.php', ['nip' => strtolower($nipNew), 'email' => "lain2-{$suffix}@example.test"] + $form);
check('tambah staf NIP beda huruf: dianggap ganda', str_contains(web('GET', '/manage_staff.php')['body'], 'NIP/email sudah terdaftar'));
post_form('/manage_staff.php', ['nip' => "MS2-{$suffix}", 'password' => 'pendek'] + $form);
check('tambah staf password lemah ditolak', str_contains(web('GET', '/manage_staff.php')['body'], 'Password minimal 8 karakter'));

$stmt = $pdo->prepare('SELECT id, is_active FROM staff WHERE nip = ?');
$stmt->execute([$nipNew]);
$msStaf = $stmt->fetch();
$msId = (int) ($msStaf['id'] ?? 0);
post_form('/manage_staff.php', ['action' => 'toggle_status', 'staff_id' => $msId]);
$stmt->execute([$nipNew]);
check('toggle_status menonaktifkan', (int) ($stmt->fetch()['is_active'] ?? 1) === 0);
post_form('/manage_staff.php', ['action' => 'reset_password', 'staff_id' => $msId, 'new_password' => 'BaruPass123']);
check('reset_password: pesan sukses', str_contains(web('GET', '/manage_staff.php')['body'], 'Password berhasil direset'));
post_form('/manage_staff.php', ['action' => 'edit', 'staff_id' => $msId, 'nama_lengkap' => 'Staf Manual Diubah', 'jabatan' => 'Staf', 'email' => "ms-{$suffix}@example.test"]);
$stmt = $pdo->prepare('SELECT nama_lengkap FROM staff WHERE id = ?');
$stmt->execute([$msId]);
check('edit staf menyimpan nama', $stmt->fetchColumn() === 'Staf Manual Diubah');

$dirId = (int) $pdo->query("SELECT id FROM staff WHERE nip = 'DIR-UJI'")->fetchColumn();
post_form('/manage_staff.php', ['action' => 'toggle_status', 'staff_id' => $dirId]);
check('direktur tidak bisa menonaktifkan akun sendiri', str_contains(web('GET', '/manage_staff.php')['body'], 'tidak dapat menonaktifkan akun Anda sendiri'));
post_form('/manage_staff.php', ['action' => 'edit', 'staff_id' => $dirId, 'nama_lengkap' => 'Direktur Uji', 'jabatan' => 'Direktur', 'email' => 'dir-uji@example.test', 'role' => 'staff']);
check('direktur terakhir tidak bisa diturunkan role-nya', str_contains(web('GET', '/manage_staff.php')['body'], 'Direktur terakhir yang aktif'));
post_form('/manage_staff.php', ['action' => 'edit', 'staff_id' => $msId, 'nama_lengkap' => 'X', 'jabatan' => 'Y', 'email' => 'bukan-email']);
check('edit staf dengan email tidak valid ditolak', str_contains(web('GET', '/manage_staff.php')['body'], 'Email tidak valid'));

echo "Profil dan ganti password\n";
$r = post_form('/profil.php', ['aksi' => 'simpan_nama', 'nama_lengkap' => 'Direktur Diubah']);
check('profil: simpan nama', str_contains($r['body'], 'Nama profil berhasil diperbarui'));
$r = post_form('/profil.php', ['aksi' => 'simpan_email', 'email_baru' => 'dir-baru@example.test', 'password_lama' => 'salah']);
check('profil: email dengan password salah ditolak', str_contains($r['body'], 'Password saat ini salah'));
$r = post_form('/profil.php', ['aksi' => 'simpan_email', 'email_baru' => 'dir-baru@example.test', 'password_lama' => $password]);
$stmt = $pdo->prepare("SELECT email FROM staff WHERE nip = 'DIR-UJI'");
$stmt->execute();
check('profil: email diubah dengan password benar', $stmt->fetchColumn() === 'dir-baru@example.test');
$r = post_form('/change_password.php', ['password_lama' => 'salah', 'password_baru' => 'GantiPass123', 'password_konfirmasi' => 'GantiPass123']);
check('ganti password: password lama salah', str_contains($r['body'], 'Password lama salah'));
$r = post_form('/change_password.php', ['password_lama' => $password, 'password_baru' => 'GantiPass123', 'password_konfirmasi' => 'GantiPass123']);
check('ganti password: sukses', str_contains($r['body'], 'Password berhasil diubah'));
new_session();
check('login dengan password baru', login('DIR-UJI', 'GantiPass123'));

echo "Lupa dan reset password\n";
new_session();
$pdo->prepare('UPDATE staff SET is_active = 1 WHERE id = ?')->execute([$msId]);
$r = post_form('/lupa_password.php', ['email' => "ms-{$suffix}@example.test"]);
check('lupa password: permintaan diterima', $r['status'] === 200 && !str_contains($r['body'], 'belum tersedia'));
$stmt = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE email = ?');
$stmt->execute(["ms-{$suffix}@example.test"]);
check('lupa password: token tersimpan untuk email terdaftar', (int) $stmt->fetchColumn() === 1);
$r = post_form('/lupa_password.php', ['email' => "tidak-ada-{$suffix}@example.test"]);
$stmt->execute(["tidak-ada-{$suffix}@example.test"]);
check('lupa password: email tak terdaftar tidak membuat token', (int) $stmt->fetchColumn() === 0 && $r['status'] === 200);

$token = bin2hex(random_bytes(32));
$expires = (new DateTimeImmutable('+30 minutes', new DateTimeZone('Asia/Jakarta')))->format('c');
$pdo->prepare('DELETE FROM password_resets WHERE email = ?')->execute(["ms-{$suffix}@example.test"]);
$pdo->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)')->execute(["ms-{$suffix}@example.test", hash('sha256', $token), $expires]);
check('reset: token sah menampilkan form', !str_contains(web('GET', '/reset_password.php?token=' . $token)['body'], 'Token tidak valid'));
check('reset: token acak ditolak', str_contains(web('GET', '/reset_password.php?token=' . bin2hex(random_bytes(32)))['body'], 'Token tidak valid'));
$r = web('POST', '/reset_password.php', ['token' => $token, 'password' => 'ResetPass123', 'konfirmasi_password' => 'ResetPass123', 'csrf_token' => csrf_from('/reset_password.php?token=' . $token)]);
check('reset: sukses', str_contains($r['body'], 'Password berhasil direset'));
check('reset: token sekali pakai', str_contains(web('GET', '/reset_password.php?token=' . $token)['body'], 'Token tidak valid'));
new_session();
check('login dengan password hasil reset', login($nipNew, 'ResetPass123'));

finish();
