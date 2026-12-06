<?php
declare(strict_types=1);

require dirname(__DIR__) . '/Bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['is_staff'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Sesi tidak ditemukan.']);
    exit;
}

$staffId = (int) ($_SESSION['staff_id'] ?? 0);
$roleStmt = $pdo->prepare('SELECT role FROM staff WHERE id = ?');
$roleStmt->execute([$staffId]);
$is_admin_or_direktur = in_array((string) $roleStmt->fetchColumn(), ['admin', 'direktur'], true);

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) > 255) {
    http_response_code(422);
    echo json_encode(['error' => 'Kata pencarian terlalu panjang.']);
    exit;
}
$status = (string) ($_GET['status'] ?? '');
$status = in_array($status, ['active', 'revoked'], true) ? $status : '';

$daftar = dokumen_daftar($pdo, 'dokumen', $q, $status, 100, 1);
$docs = $daftar['docs'];
$total = $daftar['total'];

ob_start();
if ($docs) {
    echo '<div class="doclist">';
    foreach ($docs as $doc) {
        include dirname(__DIR__) . '/Pages/_doc_item.php';
    }
    echo '</div>';
} else {
    echo '<div class="textc" style="padding:48px 0"><p class="faint">Tidak ada dokumen yang cocok dengan pencarian/filter.</p></div>';
}
$html = ob_get_clean();

echo json_encode([
    'total' => $total,
    'html' => $html,
    'limited' => $total > 100,
], JSON_UNESCAPED_UNICODE);
