<?php
declare(strict_types=1);

/**
 * app/Database/migrate.php — runner migrasi PostgreSQL.
 *
 * Pemakaian (hanya CLI):
 *   php app/Database/migrate.php              # terapkan migrasi yang belum jalan
 *   php app/Database/migrate.php --dir=PATH   # folder migrasi lain (untuk test)
 *
 * Alur database baru: jalankan app/Database/schema.sql (baseline), lalu skrip
 * ini. Perubahan struktur SETELAH baseline ditulis sebagai berkas
 * app/Database/migrations/NNNN_nama.sql (urut, huruf kecil, tanpa spasi) dan
 * tidak boleh diubah setelah dipakai di server mana pun. schema.sql tidak
 * diedit lagi agar instalasi baru dan database lama berakhir pada struktur
 * yang sama.
 *
 * Tiap migrasi berjalan dalam satu transaksi bersama pencatatannya di
 * `schema_migrations`; bila gagal, seluruhnya dibatalkan dan skrip berhenti
 * dengan kode keluar 1. Hindari perintah yang tidak boleh di dalam transaksi
 * (mis. CREATE INDEX CONCURRENTLY).
 *
 * Skrip ini juga memastikan system actor API internal (VERIF_API_SYSTEM_ACTOR_KEY)
 * ada dan aktif. Idempoten, aman diulang.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/Bootstrap.php';

$dir = __DIR__ . '/migrations';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--dir=')) {
        $dir = rtrim(substr($arg, 6), '/');
    } else {
        fwrite(STDERR, "Argumen tidak dikenal: {$arg}\n");
        exit(2);
    }
}

$schemaReady = (bool) $pdo->query("SELECT to_regclass('staff') IS NOT NULL")->fetchColumn();
if (!$schemaReady) {
    fwrite(STDERR, "Tabel belum ada. Jalankan app/Database/schema.sql terlebih dahulu.\n");
    exit(1);
}

$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) PRIMARY KEY,
    applied_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
)');

$applied = array_flip($pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));
$files = glob($dir . '/*.sql') ?: [];
sort($files);

$ran = 0;
foreach ($files as $file) {
    $version = basename($file, '.sql');
    if (preg_match('/^\d{4}_[a-z0-9_]+$/', $version) !== 1) {
        fwrite(STDERR, "Nama migrasi tidak valid: {$version}.sql (format NNNN_nama_huruf_kecil)\n");
        exit(1);
    }
    if (isset($applied[$version])) {
        continue;
    }

    try {
        $pdo->beginTransaction();
        $pdo->exec((string) file_get_contents($file));
        $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$version]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fwrite(STDERR, "Migrasi {$version} gagal dan dibatalkan: " . $e->getMessage() . "\n");
        exit(1);
    }
    echo "Diterapkan: {$version}\n";
    $ran++;
}
echo $ran === 0 ? "Tidak ada migrasi baru.\n" : "{$ran} migrasi diterapkan.\n";

$actorKey = trim((string) env_get('VERIF_API_SYSTEM_ACTOR_KEY', ''));
if ($actorKey === '') {
    fwrite(STDERR, "VERIF_API_SYSTEM_ACTOR_KEY belum dikonfigurasi; system actor tidak disiapkan.\n");
    exit(1);
}
$pdo->prepare('INSERT INTO system_actors (actor_key, display_name, is_active) VALUES (?, ?, 1)
    ON CONFLICT (actor_key) DO UPDATE SET display_name = EXCLUDED.display_name, is_active = 1')
    ->execute([$actorKey, 'ALMUTQON Bridge (sistem)']);
echo "System actor ALMUTQON Bridge siap.\n";
