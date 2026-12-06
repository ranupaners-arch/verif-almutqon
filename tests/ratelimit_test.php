<?php
declare(strict_types=1);

// tests/ratelimit_test.php — rate limit memakai tabel rate_limits (bukan activity_log).
// Dijalankan terakhir oleh tests/run.sh: pengujian lockout login memblokir IP uji.

require __DIR__ . '/helpers.php';

$pdo = test_pdo();
$count = static function (string $sql, array $params = []) use ($pdo): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
};

echo "Rate limit terpisah dari audit\n";
check('verifikasi publik dicatat di rate_limits', $count("SELECT COUNT(*) FROM rate_limits WHERE action = 'public_verify'") > 0);
check('panggilan API dicatat di rate_limits', $count("SELECT COUNT(*) FROM rate_limits WHERE action = 'api_v1_request'") > 0);
check('upload dashboard dicatat di rate_limits', $count("SELECT COUNT(*) FROM rate_limits WHERE action = 'upload_attempt'") > 0);
check('activity_log bebas derau rate limit', $count("SELECT COUNT(*) FROM activity_log WHERE action IN ('public_verify', 'api_v1_request', 'upload_attempt', 'password_reset_request')") === 0);
check('login gagal tetap tercatat di audit', $count("SELECT COUNT(*) FROM activity_log WHERE action = 'login_failed'") > 0);

echo "Lockout login\n";
$message = '';
for ($i = 0; $i < 8 && !str_contains($message, 'Terlalu banyak percobaan masuk'); $i++) {
    web('POST', '/staff.php', ['nip' => 'ADM-UJI', 'password' => 'salah-terus-' . $i, 'csrf_token' => csrf_from('/index.php')]);
    $message = web('GET', '/index.php')['body'];
}
check('login diblokir setelah percobaan gagal berulang (batas bawaan 5)', str_contains($message, 'Terlalu banyak percobaan masuk') && $i <= 6, "iterasi={$i}");
check('login benar pun ditolak selama lockout', !login('ADM-UJI', (string) getenv('VERIF_TEST_ADMIN_PASSWORD')));

echo "Rate limit verifikasi publik\n";
$appDir = escapeshellarg(dirname(__DIR__) . '/app/Bootstrap.php');
$kode = "require {$appDir}; foreach ([1, 2, 3] as \$i) { \$h = verifikasi_cari(\$pdo, str_repeat('a', 64), '', '203.0.113.9'); echo \$h['http_status'], ' '; }";
exec('MAX_VERIFY_ATTEMPTS=2 php -r ' . escapeshellarg($kode) . ' 2>&1', $hasil429, $code429);
check('verifikasi_cari: percobaan ke-3 dalam jendela ditolak 429', $code429 === 0 && trim(implode('', $hasil429)) === '200 200 429', implode('', $hasil429));

echo "Pembersihan\n";
$pdo->exec("INSERT INTO rate_limits (action, identifier, created_at) VALUES ('uji_purge', '10.0.0.1', NOW() - INTERVAL '3 days'), ('uji_purge', '10.0.0.1', NOW())");
exec('php -r ' . escapeshellarg("require {$appDir}; echo rate_limit_purge(\$pdo, 86400);") . ' 2>&1', $out, $code);
check('purge menghapus hanya baris kedaluwarsa', $code === 0 && trim(implode('', $out)) !== '0' && $count("SELECT COUNT(*) FROM rate_limits WHERE action = 'uji_purge'") === 1, implode('', $out));

finish();
