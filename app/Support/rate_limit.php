<?php
declare(strict_types=1);

/**
 * app/Support/rate_limit.php — pembatasan laju berbasis tabel rate_limits.
 *
 * Fungsi di sini dipanggil dari seluruh aplikasi; nama & tanda tangannya
 * sengaja tidak diubah.
 */

/** Peluang (1 dari N) membersihkan baris kedaluwarsa saat mencatat. */
const RATE_LIMIT_PURGE_ONE_IN = 100;

/** Baris rate_limits lebih tua dari ini (detik) dihapus; jauh di atas jendela terpanjang. */
const RATE_LIMIT_RETENTION_SECONDS = 86400;

/**
 * Rate limit generik berbasis tabel rate_limits: hitung entri `action` untuk
 * `identifier` (IP) dalam jendela `windowSeconds` detik.
 */
function rate_limit_ok(PDO $pdo, string $action, string $identifier, int $maxAttempts, int $windowSeconds): bool
{
    // Batas waktu dihitung database, bukan PHP: created_at ditulis NOW() sehingga
    // keduanya dijamin memakai zona waktu yang sama.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM rate_limits
         WHERE action = ? AND identifier = ?
           AND created_at > (NOW() - make_interval(secs => ?))'
    );
    $stmt->execute([$action, $identifier, $windowSeconds]);

    return (int) $stmt->fetchColumn() < $maxAttempts;
}

/**
 * Catat satu percobaan. $description dipertahankan agar pemanggil lama tidak
 * berubah; nilainya tidak disimpan (rate_limits bukan jejak audit).
 */
function rate_limit_record(PDO $pdo, string $action, string $identifier, string $description = ''): void
{
    $pdo->prepare('INSERT INTO rate_limits (action, identifier) VALUES (?, ?)')->execute([$action, $identifier]);

    if (random_int(1, RATE_LIMIT_PURGE_ONE_IN) === 1) {
        rate_limit_purge($pdo, RATE_LIMIT_RETENTION_SECONDS);
    }
}

/** Hapus baris rate_limits yang lebih tua dari $olderThanSeconds. Mengembalikan jumlah baris. */
function rate_limit_purge(PDO $pdo, int $olderThanSeconds): int
{
    $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE created_at < (NOW() - make_interval(secs => ?))');
    $stmt->execute([$olderThanSeconds]);

    return $stmt->rowCount();
}
