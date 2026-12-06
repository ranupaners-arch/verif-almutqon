<?php
// app/Pages/rekap_nomor.php — rekap penomoran dokumen (surat/sertifikat bernomor).
// Cakupan: HANYA jenis 'dokumen' bernomor_urut; invoice/struk TIDAK masuk rekap.
// Akses: staff login (semua role, read-only).
require dirname(__DIR__) . '/Bootstrap.php';

if (!isset($_SESSION['is_staff'])) {
    header('Location: staff.php');
    exit;
}

$staff_id = (int) ($_SESSION['staff_id'] ?? 0);
$akun = akun_ringkas($pdo, $staff_id);
$stmt = $pdo->prepare('SELECT nama_lengkap, jabatan FROM staff WHERE id = ?');
$stmt->execute([$staff_id]);
$me = $stmt->fetch();
$staff_nama = $me['nama_lengkap'] ?? ($_SESSION['staff_nama'] ?? '');
$staff_jabatan = $me['jabatan'] ?? ($_SESSION['staff_jabatan'] ?? '');

$rows = $pdo->query(
    "SELECT nomor_urut, no_surat, perihal, tanggal_dokumen, status, verification_code
     FROM dokumen WHERE jenis = 'dokumen' AND nomor_urut IS NOT NULL
     ORDER BY nomor_urut ASC"
)->fetchAll();

$byNomor = [];
$max = 0;
foreach ($rows as $r) {
    $n = (int) $r['nomor_urut'];
    $byNomor[$n] = $r;
    if ($n > $max) {
        $max = $n;
    }
}
// Rentang lebih besar dari batas ini (mis. nomor surat 999999999/SK) tidak digambar
// baris per baris agar halaman tidak menghabiskan memori; hanya nomor terpakai yang tampil.
const REKAP_BATAS_RENTANG = 5000;
$rentangPenuh = $max <= REKAP_BATAS_RENTANG;
$barisNomor = $rentangPenuh ? range(1, $max) : array_keys($byNomor);
$jumlahCelah = $max - count(array_filter(array_keys($byNomor), static fn (int $n): bool => $n >= 1));

// Navigasi
$pageTitle = 'Rekap Nomor';
$pageTitleFull = 'Rekap Nomor - AL MUTQON';
$navActive = 'rekap_nomor';
?>
<?php include __DIR__ . '/_head.php'; ?>

<?php include __DIR__ . '/_sidebar.php'; ?>
<?php include __DIR__ . '/_masthead.php'; ?>

<main class="page page--wide">
    <div class="grid3 u-mb-22">
        <div class="stat">
            <span class="stat__body">
                <span class="stat__value">#<?= str_pad((string) $max, 3, '0', STR_PAD_LEFT) ?></span>
                <span class="stat__label">Nomor Terakhir</span>
            </span>
        </div>
        <div class="stat">
            <span class="stat__body">
                <span class="stat__value"><?= count($byNomor) ?></span>
                <span class="stat__label">Nomor Terpakai</span>
            </span>
        </div>
        <div class="stat">
            <span class="stat__body">
                <span class="stat__value"><?= $jumlahCelah ?></span>
                <span class="stat__label">Lompat / Belum Terpakai</span>
            </span>
        </div>
    </div>

    <div class="panel">
        <div class="panel__hd">
            <h2 class="panel__title">Urutan Nomor Dokumen</h2>
            <span class="badge badge-forest"><?= count($byNomor) ?> nomor</span>
        </div>
        <div class="panel__bd">
            <?php if ($max > 0): ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:90px">Nomor</th>
                            <th>No. Surat</th>
                            <th>Perihal</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($barisNomor as $i): ?>
                            <?php if (isset($byNomor[$i])): $r = $byNomor[$i]; ?>
                            <tr>
                                <td><span class="badge badge-forest mono">#<?= str_pad((string) $i, 3, '0', STR_PAD_LEFT) ?></span></td>
                                <td><strong><?= htmlspecialchars($r['no_surat']) ?></strong><br><span class="faint mono u-font-12"><?= htmlspecialchars($r['verification_code']) ?></span></td>
                                <td><?= htmlspecialchars($r['perihal']) ?></td>
                                <td><?= date('d M Y', strtotime($r['tanggal_dokumen'])) ?></td>
                                <td>
                                    <?php if (($r['status'] ?? 'active') === 'active'): ?>
                                        <span class="badge badge-ok">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge badge-err">Dicabut</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php else: ?>
                            <tr>
                                <td><span class="badge badge-muted mono">#<?= str_pad((string) $i, 3, '0', STR_PAD_LEFT) ?></span></td>
                                <td colspan="4"><span class="faint">Belum terpakai</span></td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!$rentangPenuh): ?>
            <p class="faint" style="font-size:12.5px;margin:14px 0 0">Rentang nomor terlalu besar, jadi hanya nomor yang terpakai yang ditampilkan.</p>
            <?php endif; ?>
            <p class="faint" style="font-size:12.5px;margin:14px 0 0">Hanya dokumen bernomor (surat/sertifikat). Invoice/struk tidak memakai nomor urut dan tidak tampil di sini.</p>
            <?php else: ?>
            <div class="textc u-py-48">
                <p class="faint">Belum ada nomor terpakai.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<script src="assets/nav.js?v=<?= ASSET_VERSION ?>"></script>
<?php include __DIR__ . '/_foot.php'; ?>
