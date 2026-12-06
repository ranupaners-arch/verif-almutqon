<?php
declare(strict_types=1);

// tests/migrate_test.php — runner migrasi (app/Database/migrate.php): idempoten,
// transaksional, menolak nama berkas tidak valid. Dijalankan terakhir oleh tests/run.sh.

require __DIR__ . '/helpers.php';

$pdo = test_pdo();
$runner = escapeshellarg(dirname(__DIR__) . '/app/Database/migrate.php');

/** @return array{code:int, out:string} */
function run_migrate(string $runner, string $args = ''): array
{
    exec('php ' . $runner . ' ' . $args . ' 2>&1', $lines, $code);

    return ['code' => $code, 'out' => implode("\n", $lines)];
}

function table_exists(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare('SELECT to_regclass(?) IS NOT NULL');
    $stmt->execute([$name]);

    return (bool) $stmt->fetchColumn();
}

function temp_dir(array $files): string
{
    $dir = sys_get_temp_dir() . '/verif-mig-' . bin2hex(random_bytes(4));
    mkdir($dir);
    foreach ($files as $name => $sql) {
        file_put_contents("{$dir}/{$name}", $sql);
    }

    return $dir;
}

echo "Runner migrasi\n";
$r = run_migrate($runner);
check('tanpa migrasi: sukses dan system actor siap', $r['code'] === 0 && str_contains($r['out'], 'System actor ALMUTQON Bridge siap'), $r['out']);
check('tabel schema_migrations dibuat', table_exists($pdo, 'schema_migrations'));
$actors = (int) $pdo->query("SELECT COUNT(*) FROM system_actors WHERE actor_key = '" . getenv('VERIF_API_SYSTEM_ACTOR_KEY') . "' AND is_active = 1")->fetchColumn();
check('system actor tepat satu dan aktif (idempoten)', $actors === 1);

$suffix = bin2hex(random_bytes(3));
$dir = temp_dir([
    "0001_tabel_uji_{$suffix}.sql" => "CREATE TABLE mig_uji_{$suffix} (id INT);",
    "0002_tabel_uji_dua_{$suffix}.sql" => "CREATE TABLE mig_uji2_{$suffix} (id INT);",
]);
$r = run_migrate($runner, '--dir=' . escapeshellarg($dir));
check('migrasi baru diterapkan berurutan', $r['code'] === 0 && str_contains($r['out'], '2 migrasi diterapkan'), $r['out']);
check('tabel hasil migrasi ada', table_exists($pdo, "mig_uji_{$suffix}") && table_exists($pdo, "mig_uji2_{$suffix}"));
$r = run_migrate($runner, '--dir=' . escapeshellarg($dir));
check('dijalankan ulang: tidak ada migrasi baru', $r['code'] === 0 && str_contains($r['out'], 'Tidak ada migrasi baru'), $r['out']);

$dirGagal = temp_dir([
    "0003_gagal_{$suffix}.sql" => "CREATE TABLE mig_gagal_{$suffix} (id INT);\nSELECT * FROM tabel_yang_tidak_ada;",
    "0004_tidak_boleh_jalan_{$suffix}.sql" => "CREATE TABLE mig_setelah_gagal_{$suffix} (id INT);",
]);
$r = run_migrate($runner, '--dir=' . escapeshellarg($dirGagal));
check('migrasi gagal: kode keluar 1', $r['code'] === 1 && str_contains($r['out'], "0003_gagal_{$suffix}"), $r['out']);
check('migrasi gagal: dibatalkan seluruhnya', !table_exists($pdo, "mig_gagal_{$suffix}"));
check('migrasi gagal: tidak dicatat dan berikutnya tidak jalan', !table_exists($pdo, "mig_setelah_gagal_{$suffix}")
    && (int) $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE version LIKE '0003_gagal_%'")->fetchColumn() === 0);

$dirNama = temp_dir(['bad name.sql' => 'SELECT 1;']);
$r = run_migrate($runner, '--dir=' . escapeshellarg($dirNama));
check('nama berkas tidak valid ditolak', $r['code'] === 1 && str_contains($r['out'], 'Nama migrasi tidak valid'), $r['out']);
check('argumen tak dikenal ditolak (kode 2)', run_migrate($runner, '--aneh')['code'] === 2);

finish();
