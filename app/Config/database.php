<?php
declare(strict_types=1);

/** Database configuration. Seluruh nilai wajib berasal dari environment. */
$databaseKeys = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME'];
$databaseConfig = [];
foreach ($databaseKeys as $key) {
    $value = env_get($key, '');
    if ($value === false || trim((string) $value) === '') {
        config_fail($key . ' belum dikonfigurasi.');
    }
    $databaseConfig[$key] = trim((string) $value);
}

$dbPasswordValue = env_get('DB_PASSWORD', '');
if (APP_ENV === 'production' && $dbPasswordValue === '') {
    config_fail('DB_PASSWORD belum dikonfigurasi.');
}

if (!ctype_digit($databaseConfig['DB_PORT']) || (int) $databaseConfig['DB_PORT'] < 1 || (int) $databaseConfig['DB_PORT'] > 65535) {
    config_fail('DB_PORT tidak valid.');
}

$dbHost = $databaseConfig['DB_HOST'];
$dbPort = $databaseConfig['DB_PORT'];
$dbName = $databaseConfig['DB_DATABASE'];
$dbUser = $databaseConfig['DB_USERNAME'];
$dbPassword = (string) $dbPasswordValue;

// Mode TLS ke server database (untuk DB di host lain). Kosong = bawaan driver.
$dbSslMode = strtolower(trim((string) env_get('DB_SSLMODE', '')));
if ($dbSslMode !== '' && !in_array($dbSslMode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
    config_fail('DB_SSLMODE tidak valid.');
}
$dbDsn = "pgsql:host={$dbHost};port={$dbPort};dbname={$dbName}" . ($dbSslMode !== '' ? ";sslmode={$dbSslMode}" : '');

try {
    $pdo = new PDO(
        $dbDsn,
        $dbUser,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    app_log('error', 'Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Terjadi gangguan koneksi database. Silakan hubungi administrator.');
}

/**
 * Samakan zona waktu sesi PostgreSQL dengan APP_TIMEZONE.
 *
 * Tanpa ini NOW() dan DATE bergantung pada zona server database, sementara PHP
 * memakai APP_TIMEZONE, sehingga cap waktu dan label "WIB" tidak sinkron.
 * PostgreSQL mengenal nama zona IANA (mis. Asia/Jakarta) secara bawaan.
 */
try {
    $pdo->exec('SET TIME ZONE ' . $pdo->quote(APP_TIMEZONE));
} catch (Throwable $e) {
    app_log('warning', 'Gagal menyamakan zona waktu database: ' . $e->getMessage());
}
