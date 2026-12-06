<?php
declare(strict_types=1);

// app/Http/staff_actions.php — aksi manajemen staf (tambah, ubah, aktif/nonaktif,
// reset password) untuk manage_staff.php.
// Pemanggil wajib sudah: Bootstrap ($pdo), cek sesi + role admin/direktur, dan verify_csrf().

/**
 * Proses satu aksi dari $_POST['action'].
 *
 * @return array{msg: string, type: string} msg kosong bila tidak ada aksi yang cocok.
 */
function staf_proses_aksi(PDO $pdo, int $staff_id, bool $is_direktur, bool $is_admin_or_direktur): array
{
    $msg = '';
    $msg_type = '';

    $action = $_POST['action'] ?? '';
    
    // 1. Tambah Staff (Direktur & Admin)
    if ($action === 'add' && $is_admin_or_direktur) {
        $nip = trim($_POST['nip'] ?? '');
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $jabatan = trim($_POST['jabatan'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? '';
        $password = $_POST['password'] ?? '';

        $validasi = validate_staff_input($nama, $jabatan, $email, $role, $nip);
        if (!$is_direktur && $role === 'direktur') {
            $msg = 'Anda tidak memiliki hak untuk membuat role Direktur!';
            $msg_type = 'error';
        } elseif ($validasi !== '') {
            $msg = $validasi;
            $msg_type = 'error';
        } elseif (!password_is_valid($password)) {
            $msg = 'Password minimal 8 karakter dan harus mengandung huruf serta angka.';
            $msg_type = 'error';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO staff (nip, nama_lengkap, jabatan, email, password, role, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$nip, $nama, $jabatan, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
                $pdo->prepare("INSERT INTO activity_log (staff_id, action, description, ip_address) VALUES (?, 'staff_add', ?, ?)")
                    ->execute([$staff_id, "Menambahkan staff baru: $nama ($nip)", $_SERVER['REMOTE_ADDR']]);
                $msg = 'Staff baru berhasil ditambahkan!';
                $msg_type = 'success';
            } catch (PDOException $e) {
                error_log('Menambah staff gagal: ' . $e->getMessage());
                $msg = ($e->getCode() === '23505') ? 'NIP/email sudah terdaftar!' : 'Gagal menambahkan staff. Silakan coba lagi.';
                $msg_type = 'error';
            }
        }
    }
    
    // 2. Edit Staff
    if ($action === 'edit') {
        $id = (int) ($_POST['staff_id'] ?? 0);

        $stmt = $pdo->prepare("SELECT role FROM staff WHERE id = ?");
        $stmt->execute([$id]);
        $sasaran = $stmt->fetch();

        if (!$sasaran) {
            $msg = 'Staff tidak ditemukan.';
            $msg_type = 'error';
        } else {
            $nama = trim($_POST['nama_lengkap'] ?? '');
            $jabatan = trim($_POST['jabatan'] ?? '');
            $email = trim($_POST['email'] ?? '');

            $role = $sasaran['role'];
            if ($is_direktur && isset($_POST['role'])) {
                $role = $_POST['role'];
            }

            $validasi = validate_staff_input($nama, $jabatan, $email, $role);
            if (!$is_direktur && $sasaran['role'] === 'direktur') {
                $msg = 'Admin tidak dapat mengubah data direktur.';
                $msg_type = 'error';
            } elseif (!$is_direktur && isset($_POST['role']) && $role !== $sasaran['role']) {
                $msg = 'Hanya Direktur yang dapat mengubah role.';
                $msg_type = 'error';
            } elseif ($validasi !== '') {
                $msg = $validasi;
                $msg_type = 'error';
            } elseif ($sasaran['role'] === 'direktur' && $role !== 'direktur' && count_active_direktur($pdo, [$id]) === 0) {
                $msg = 'Tidak dapat menurunkan role Direktur terakhir yang aktif.';
                $msg_type = 'error';
            } else {
                try {
                    $pdo->prepare("UPDATE staff SET nama_lengkap=?, jabatan=?, email=?, role=? WHERE id=?")
                        ->execute([$nama, $jabatan, $email, $role, $id]);
                    $pdo->prepare("INSERT INTO activity_log (staff_id, action, description, ip_address) VALUES (?, 'staff_edit', ?, ?)")
                        ->execute([$staff_id, "Mengubah data staff ID: $id", $_SERVER['REMOTE_ADDR']]);
                    if ((int) $id === (int) $staff_id) {
                        $_SESSION['staff_nama'] = $nama;
                        $_SESSION['staff_jabatan'] = $jabatan;
                    }
                    $msg = 'Data staff berhasil diupdate!';
                    $msg_type = 'success';
                } catch (PDOException $e) {
                    error_log('Update staff gagal: ' . $e->getMessage());
                    $msg = 'Gagal mengubah data staff. Silakan coba lagi.';
                    $msg_type = 'error';
                }
            }
        }
    }
    
    // 3. Toggle Status Aktif (Hanya Direktur)
    if ($action === 'toggle_status' && $is_direktur) {
        $id = (int) ($_POST['staff_id'] ?? 0);
        if ($id === (int) $staff_id) {
            $msg = 'Anda tidak dapat menonaktifkan akun Anda sendiri!';
            $msg_type = 'error';
        } else {
            $stmt = $pdo->prepare("SELECT is_active, role, nama_lengkap FROM staff WHERE id = ?");
            $stmt->execute([$id]);
            $sasaran = $stmt->fetch();
            if (!$sasaran) {
                $msg = 'Staff tidak ditemukan.';
                $msg_type = 'error';
            } elseif ($sasaran['is_active'] && $sasaran['role'] === 'direktur' && count_active_direktur($pdo, [$id]) === 0) {
                $msg = 'Tidak dapat menonaktifkan Direktur terakhir yang aktif.';
                $msg_type = 'error';
            } else {
                try {
                    $pdo->prepare("UPDATE staff SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
                    $pdo->prepare("INSERT INTO activity_log (staff_id, action, description, ip_address) VALUES (?, 'staff_toggle', ?, ?)")
                        ->execute([$staff_id, "Mengubah status aktif staff: {$sasaran['nama_lengkap']} (ID: $id)", $_SERVER['REMOTE_ADDR']]);
                    $msg = 'Status akses staff berhasil diubah!';
                    $msg_type = 'success';
                } catch (PDOException $e) {
                    error_log('Toggle status staff gagal: ' . $e->getMessage());
                    $msg = 'Gagal mengubah status staff. Silakan coba lagi.';
                    $msg_type = 'error';
                }
            }
        }
    }
    
    // 4. Reset Password (Hanya Direktur)
    if ($action === 'reset_password' && $is_direktur) {
        $id = (int) ($_POST['staff_id'] ?? 0);
        $new_pass = $_POST['new_password'] ?? '';
        $stmt = $pdo->prepare("SELECT nama_lengkap FROM staff WHERE id = ?");
        $stmt->execute([$id]);
        $sasaran = $stmt->fetch();
        if (!$sasaran) {
            $msg = 'Staff tidak ditemukan.';
            $msg_type = 'error';
        } elseif (!password_is_valid($new_pass)) {
            $msg = 'Password minimal 8 karakter dan harus mengandung huruf serta angka.';
            $msg_type = 'error';
        } else {
            try {
                $pdo->prepare("UPDATE staff SET password = ? WHERE id = ?")->execute([password_hash($new_pass, PASSWORD_DEFAULT), $id]);
                $pdo->prepare("INSERT INTO activity_log (staff_id, action, description, ip_address) VALUES (?, 'staff_reset_password', ?, ?)")
                    ->execute([$staff_id, "Meriset password staff: {$sasaran['nama_lengkap']} (ID: $id)", $_SERVER['REMOTE_ADDR']]);
                $msg = 'Password berhasil direset!';
                $msg_type = 'success';
            } catch (PDOException $e) {
                error_log('Reset password staff gagal: ' . $e->getMessage());
                $msg = 'Gagal meriset password. Silakan coba lagi.';
                $msg_type = 'error';
            }
        }
    }

    return ['msg' => $msg, 'type' => $msg_type];
}
