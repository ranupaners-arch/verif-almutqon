<?php
declare(strict_types=1);

// tests/db_setup.php — siapkan database uji. Hanya untuk CLI, dipanggil tests/run.sh.
// Konfigurasi dibaca dari environment proses (DB_*), bukan dari .env.
//   php tests/db_setup.php ping   keluar 0 bila database sudah menerima koneksi
//   php tests/db_setup.php init   impor schema.sql + system actor + admin & direktur uji

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function test_pdo(): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST'),
        getenv('DB_PORT'),
        getenv('DB_DATABASE')
    );

    return new PDO($dsn, (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

$command = $argv[1] ?? '';

if ($command === 'ping') {
    try {
        test_pdo();
    } catch (Throwable) {
        exit(1);
    }
    exit(0);
}

if ($command === 'init') {
    $pdo = test_pdo();
    $pdo->exec((string) file_get_contents(dirname(__DIR__) . '/app/Database/schema.sql'));
    $pdo->prepare('INSERT INTO system_actors (actor_key, display_name, is_active) VALUES (?, ?, 1)')
        ->execute([(string) getenv('VERIF_API_SYSTEM_ACTOR_KEY'), 'ALMUTQON Bridge (uji)']);
    $pdo->prepare("INSERT INTO staff (nip, nama_lengkap, jabatan, email, password, role, is_active) VALUES ('ADM-UJI', 'Admin Uji', 'Admin', 'admin-uji@example.test', ?, 'admin', 1)")
        ->execute([password_hash((string) getenv('VERIF_TEST_ADMIN_PASSWORD'), PASSWORD_DEFAULT)]);
    $pdo->prepare("INSERT INTO staff (nip, nama_lengkap, jabatan, email, password, role, is_active) VALUES ('DIR-UJI', 'Direktur Uji', 'Direktur', 'dir-uji@example.test', ?, 'direktur', 1)")
        ->execute([password_hash((string) getenv('VERIF_TEST_ADMIN_PASSWORD'), PASSWORD_DEFAULT)]);
    echo "Database uji siap.\n";
    exit(0);
}

fwrite(STDERR, "Pemakaian: php tests/db_setup.php ping|init\n");
exit(2);
