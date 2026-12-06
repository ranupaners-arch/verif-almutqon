<?php
declare(strict_types=1);

/**
 * app/Support/staff.php — aturan data staf yang dipakai halaman manajemen staf
 * dan API internal v1.
 */

function validate_staff_input(string $nama, string $jabatan, string $email, string $role, ?string $nip = null): string
{
    if ($nip !== null && (trim($nip) === '' || strlen($nip) > 100)) {
        return 'NIP wajib diisi (maksimal 100 karakter).';
    }
    if (trim($nama) === '' || strlen($nama) > 255) {
        return 'Nama lengkap wajib diisi (maksimal 255 karakter).';
    }
    if (trim($jabatan) === '' || strlen($jabatan) > 255) {
        return 'Jabatan wajib diisi (maksimal 255 karakter).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        return 'Email tidak valid.';
    }
    if (!in_array($role, ['staff', 'admin', 'direktur'], true)) {
        return 'Role tidak valid.';
    }
    return '';
}

function count_active_direktur(PDO $pdo, array $excludedIds = []): int
{
    $excludedIds = array_map('intval', $excludedIds);
    $sql = "SELECT COUNT(*) FROM staff WHERE role = 'direktur' AND is_active = 1";
    if ($excludedIds !== []) {
        $sql .= ' AND id NOT IN (' . implode(',', $excludedIds) . ')';
    }
    return (int) $pdo->query($sql)->fetchColumn();
}
