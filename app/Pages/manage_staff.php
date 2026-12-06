<?php
require dirname(__DIR__) . '/Bootstrap.php';
require_once dirname(__DIR__) . '/Http/staff_actions.php';

if (!isset($_SESSION['is_staff'])) { header("Location: staff.php"); exit; }

$staff_id = $_SESSION['staff_id'];
$stmt = $pdo->prepare("SELECT role FROM staff WHERE id = ?");
$stmt->execute([$staff_id]);
$current_role = $stmt->fetchColumn();

if (!in_array($current_role, ['direktur', 'admin'])) {
    $_SESSION['manage_msg'] = 'Akses ditolak! Halaman ini hanya untuk Direktur dan Admin.';
    $_SESSION['manage_msg_type'] = 'error';
    header('Location: dashboard.php');
    exit;
}

$is_direktur = ($current_role === 'direktur');
$is_admin_or_direktur = in_array($current_role, ['direktur', 'admin']);
$akun = akun_ringkas($pdo, (int) $staff_id);

$msg = ''; 
$msg_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf()) {
    $msg = 'Permintaan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    $msg_type = 'error';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hasil = staf_proses_aksi($pdo, (int) $staff_id, $is_direktur, $is_admin_or_direktur);
    $msg = $hasil['msg'];
    $msg_type = $hasil['type'];

    if ($msg) {
        $_SESSION['manage_msg'] = $msg;
        $_SESSION['manage_msg_type'] = $msg_type;
        header("Location: manage_staff.php");
        exit;
    }
}

if (isset($_SESSION['manage_msg'])) {
    $msg = $_SESSION['manage_msg'];
    $msg_type = $_SESSION['manage_msg_type'];
    unset($_SESSION['manage_msg'], $_SESSION['manage_msg_type']);
}

$staff_list = $pdo->query("SELECT * FROM staff ORDER BY is_active DESC, CASE role WHEN 'staff' THEN 3 WHEN 'admin' THEN 2 ELSE 1 END DESC, nama_lengkap ASC")->fetchAll();

// Navigasi
$pageTitle = 'Manajemen Staff';
$pageTitleFull = null;
$navActive = 'manage_staff';
?>
<?php include __DIR__ . '/_head.php'; ?>

<?php include __DIR__ . '/_sidebar.php'; ?>
<?php include __DIR__ . '/_masthead.php'; ?>

<main class="page page--wide staff-management">
    <?php if ($msg): ?>
    <div class="alert <?= $msg_type === 'success' ? 'alert-ok' : 'alert-err' ?>">
        <span><?= htmlspecialchars($msg) ?></span>
    </div>
    <?php endif; ?>

    <?php if ($is_admin_or_direktur): ?>
    <section class="panel staff-create-panel">
        <div class="panel__hd">
            <div>
                <h2 class="panel__title">Tambah Staff Baru</h2>
                <p class="staff-create-panel__desc">Buat akun akses untuk pengelolaan dokumen Al Mutqon.</p>
            </div>
            <?php if (!$is_direktur): ?><span class="badge badge-warn">Sebagai Admin, Anda tidak dapat membuat akun dengan role Direktur</span><?php endif; ?>
        </div>
        <div class="panel__bd">
            <form method="POST" class="staff-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="add">
                <div class="field">
                    <label class="field__label" for="staff-nip">NIP / ID Pengguna</label>
                    <input class="input" id="staff-nip" type="text" name="nip" required placeholder="Nomor Induk Pegawai">
                </div>
                <div class="field">
                    <label class="field__label" for="staff-nama">Nama Lengkap</label>
                    <input class="input" id="staff-nama" type="text" name="nama_lengkap" required autocomplete="name">
                </div>
                <div class="field">
                    <label class="field__label" for="staff-jabatan">Jabatan</label>
                    <input class="input" id="staff-jabatan" type="text" name="jabatan" required>
                </div>
                <div class="field">
                    <label class="field__label" for="staff-email">Email</label>
                    <input class="input" id="staff-email" type="email" name="email" required autocomplete="email">
                </div>
                <div class="field">
                    <label class="field__label" for="staff-role">Role</label>
                    <select class="select" id="staff-role" name="role" required>
                        <option value="staff">Staff</option>
                        <option value="admin">Admin</option>
                        <?php if ($is_direktur): ?><option value="direktur">Direktur</option><?php endif; ?>
                    </select>
                    <?php if (!$is_direktur): ?><span class="faint u-font-12">*Hanya Direktur yang dapat membuat role Direktur.</span><?php endif; ?>
                </div>
                <div class="field">
                    <label class="field__label" for="staff-password">Password Awal</label>
                    <input class="input" id="staff-password" type="password" name="password" required minlength="8" placeholder="Min. 8 karakter (huruf &amp; angka)" autocomplete="new-password">
                </div>
                <div class="staff-form__actions">
                    <button class="btn btn-primary" type="submit">Tambahkan Staff</button>
                </div>
            </form>
        </div>
    </section>
    <?php endif; ?>

    <section class="panel staff-directory">
        <div class="panel__hd">
            <h2 class="panel__title">Daftar Staff &amp; Hak Akses</h2>
            <span class="badge badge-forest"><?= count($staff_list) ?> akun</span>
        </div>
        <div class="panel__bd">
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>NIP</th>
                            <th>Nama &amp; Jabatan</th>
                            <th>Role</th>
                            <th class="textc">Status</th>
                            <th class="textc">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($staff_list as $s): ?>
                        <tr class="<?= !$s['is_active'] ? 'is-off' : '' ?>">
                            <td><span class="mono u-font-12"><?= htmlspecialchars($s['nip']) ?></span></td>
                            <td>
                                <p style="font-weight:600"><?= htmlspecialchars($s['nama_lengkap']) ?></p>
                                <p class="faint u-font-12"><?= htmlspecialchars($s['jabatan']) ?></p>
                            </td>
                            <td>
                                <span class="badge <?= $s['role'] === 'direktur' ? 'badge-gold' : ($s['role'] === 'admin' ? 'badge-blue' : 'badge-muted') ?>">
                                    <?= htmlspecialchars($s['role'] === 'direktur' ? 'Direktur' : ucfirst($s['role'])) ?>
                                </span>
                            </td>
                            <td class="textc">
                                <?php if ($s['is_active']): ?>
                                    <span class="badge badge-ok">Aktif</span>
                                <?php else: ?>
                                    <span class="badge badge-err">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="row" style="justify-content:center">
                                    <?php if ($is_direktur || $s['role'] !== 'direktur'): ?>
                                    <button type="button" class="btn btn-soft btn-sm" onclick="openEditModal(<?= (int) $s['id'] ?>, <?= htmlspecialchars((string) json_encode($s['nama_lengkap']), ENT_QUOTES) ?>, <?= htmlspecialchars((string) json_encode($s['jabatan']), ENT_QUOTES) ?>, <?= htmlspecialchars((string) json_encode($s['email']), ENT_QUOTES) ?>, <?= htmlspecialchars((string) json_encode($s['role']), ENT_QUOTES) ?>)">Edit</button>
                                    <?php endif; ?>
                                    <?php if ($is_direktur): ?>
                                    <button type="button" class="btn btn-warn btn-sm" onclick="openResetModal(<?= (int) $s['id'] ?>, <?= htmlspecialchars((string) json_encode($s['nama_lengkap']), ENT_QUOTES) ?>)">Reset Pass</button>
                                    <?php if ($s['id'] != $staff_id): ?>
                                    <form method="POST" onsubmit="return confirm('Yakin ingin mengubah status akses staff ini?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="staff_id" value="<?= (int) $s['id'] ?>">
                                        <button type="submit" class="btn btn-sm <?= $s['is_active'] ? 'btn-danger' : 'btn-soft' ?>">
                                            <?= $s['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<!-- MODAL EDIT -->
<div id="modal-edit" class="modal-overlay hidden">
    <div class="modal">
        <h3>Edit Data Staff</h3>
        <p class="modal-desc">Perbarui informasi akun staff berikut.</p>
        <form method="POST" class="stack">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="staff_id" id="edit-id">
            <div class="field">
                <label class="field__label" for="edit-nama">Nama Lengkap</label>
                <input class="input" type="text" name="nama_lengkap" id="edit-nama" required>
            </div>
            <div class="field">
                <label class="field__label" for="edit-jabatan">Jabatan</label>
                <input class="input" type="text" name="jabatan" id="edit-jabatan" required>
            </div>
            <div class="field">
                <label class="field__label" for="edit-email">Email</label>
                <input class="input" type="email" name="email" id="edit-email" required>
            </div>
            <div class="field">
                <label class="field__label" for="edit-role">Role</label>
                <select name="role" id="edit-role" class="select" <?= !$is_direktur ? 'disabled' : '' ?>>
                    <option value="staff">Staff</option>
                    <option value="admin">Admin</option>
                    <?php if ($is_direktur): ?><option value="direktur">Direktur</option><?php endif; ?>
                </select>
                <?php if (!$is_direktur): ?><span class="faint u-font-12">*Hanya Direktur yang dapat mengubah role.</span><?php endif; ?>
            </div>
            <div class="btn-row">
                <button type="button" class="btn btn-light" onclick="closeModal('modal-edit')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL RESET PASSWORD -->
<div id="modal-reset" class="modal-overlay hidden">
    <div class="modal">
        <h3>Reset Password</h3>
        <p class="modal-desc">Untuk: <strong id="reset-nama"></strong></p>
        <form method="POST" class="stack">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="staff_id" id="reset-id">
            <div class="field">
                <label class="field__label" for="reset-pass">Password Baru</label>
                <input class="input" type="password" name="new_password" id="reset-pass" required minlength="8" placeholder="Min. 8 karakter (huruf &amp; angka)">
            </div>
            <div class="btn-row">
                <button type="button" class="btn btn-light" onclick="closeModal('modal-reset')">Batal</button>
                <button type="submit" class="btn btn-warn">Reset Password</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/_modal_shared.php'; ?>
<script>
function openEditModal(id, nama, jabatan, email, role) {
    document.getElementById('edit-id').value = id;
    document.getElementById('edit-nama').value = nama;
    document.getElementById('edit-jabatan').value = jabatan;
    document.getElementById('edit-email').value = email;
    document.getElementById('edit-role').value = role;
    openModal('modal-edit');
}
function openResetModal(id, nama) {
    document.getElementById('reset-id').value = id;
    document.getElementById('reset-nama').textContent = nama;
    document.getElementById('reset-pass').value = '';
    openModal('modal-reset');
}
</script>
<script src="assets/nav.js?v=<?= ASSET_VERSION ?>"></script>
<?php include __DIR__ . '/_foot.php'; ?>
