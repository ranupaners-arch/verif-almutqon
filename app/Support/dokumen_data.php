<?php
declare(strict_types=1);

/**
 * app/Support/dokumen_data.php — query baca untuk daftar dan ringkasan dokumen.
 *
 * Dipakai dashboard.php dan api/search_documents.php agar filter, pencarian,
 * dan urutan daftar dokumen hanya ditulis satu kali.
 */

/**
 * Daftar dokumen satu jenis dengan pencarian, filter status, dan paginasi.
 *
 * @param string $q      kata kunci (no_surat / perihal / penerima), kosong = semua
 * @param string $status 'active' | 'revoked' | '' (semua); nilai lain diabaikan
 * @return array{docs: list<array>, total: int, pages: int, page: int, q: string, status: string}
 */
function dokumen_daftar(PDO $pdo, string $jenis, string $q, string $status, int $perPage, int $page): array
{
    $status = in_array($status, ['active', 'revoked'], true) ? $status : '';
    $perPage = max(1, $perPage);

    $where = ['d.jenis = ?'];
    $params = [$jenis];
    if ($q !== '') {
        $where[] = '(d.no_surat ILIKE ? OR d.perihal ILIKE ? OR d.penerima ILIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like);
    }
    if ($status !== '') {
        $where[] = 'd.status = ?';
        $params[] = $status;
    }
    $whereSql = implode(' AND ', $where);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM dokumen d WHERE $whereSql");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT d.*, COALESCE(s.nama_lengkap, sa.display_name) AS staff_name
         FROM dokumen d
         LEFT JOIN staff s ON d.staff_id = s.id
         LEFT JOIN system_actors sa ON d.system_actor_id = sa.id
         WHERE $whereSql
         ORDER BY (d.nomor_urut IS NULL), d.nomor_urut DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);

    return ['docs' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page, 'q' => $q, 'status' => $status];
}

/** Statistik umum: nomor urut terakhir, jumlah dokumen bernomor, dan jumlah invoice. */
function dokumen_statistik(PDO $pdo): array
{
    return $pdo->query(
        "SELECT MAX(CASE WHEN jenis = 'dokumen' THEN nomor_urut END) AS last_num,
                COUNT(*) FILTER (WHERE jenis = 'dokumen') AS total,
                COUNT(*) FILTER (WHERE jenis = 'invoice') AS invoice
         FROM dokumen"
    )->fetch();
}

/** Jumlah dokumen bernomor yang dibuat oleh satu staf. */
function dokumen_jumlah_milik_staf(PDO $pdo, int $staffId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM dokumen WHERE staff_id = ? AND jenis = 'dokumen'");
    $stmt->execute([$staffId]);

    return (int) $stmt->fetchColumn();
}

/**
 * Ringkasan operasional untuk pengelola: dokumen tanpa PDF, dicabut, dan dibuat hari ini.
 *
 * @return array{missing_pdf: int|string, revoked: int|string, today: int|string}
 */
function dokumen_ringkasan_operasional(PDO $pdo): array
{
    $row = $pdo->query(
        "SELECT
            SUM(CASE WHEN jenis = 'dokumen' AND status = 'active' AND (pdf_path IS NULL OR pdf_path = '') THEN 1 ELSE 0 END) AS missing_pdf,
            SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) AS revoked,
            SUM(CASE WHEN created_at::date = CURRENT_DATE THEN 1 ELSE 0 END) AS today
         FROM dokumen"
    )->fetch();

    return $row ?: ['missing_pdf' => 0, 'revoked' => 0, 'today' => 0];
}

/** Enam staf aktif dengan dokumen terbanyak (untuk direktur). */
function dokumen_ringkasan_per_staf(PDO $pdo): array
{
    return $pdo->query(
        "SELECT s.nama_lengkap, s.jabatan,
            SUM(CASE WHEN d.jenis = 'dokumen' THEN 1 ELSE 0 END) AS document_count,
            SUM(CASE WHEN d.jenis = 'invoice' THEN 1 ELSE 0 END) AS invoice_count,
            MAX(d.created_at) AS last_document_at
         FROM staff s
         LEFT JOIN dokumen d ON d.staff_id = s.id
         WHERE s.is_active = 1
         GROUP BY s.id, s.nama_lengkap, s.jabatan
         ORDER BY document_count DESC, last_document_at DESC NULLS LAST, s.nama_lengkap ASC
         LIMIT 6"
    )->fetchAll();
}
