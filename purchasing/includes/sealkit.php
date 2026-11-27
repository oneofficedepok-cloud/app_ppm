<?php
/**
 * Modul SEAL MASTER (menu level-1 di antara Produksi & Master Data).
 *
 *  1. Seal Master / List Master Seal : master seal kit per cylinder & customer + revisi.
 *     No. Seal Kit = SEQ-KODECUSTOMER-TYPE-TAHUN-REVISI, mis. 0001-PPM-H-2026-00
 *     (SEQ urut global; "+ Revisi" memakai SEQ yang sama dengan revisi +1).
 *  2. Add PR Seal   : PR Seal Kit (No. SK0001) - item disalin dari Master Seal Kit / histori PR / WO.
 *  3. Report        : daftar PR Seal + status (DRAFT, SUBMITTED, APPROVED, ORDERED, COMPLETED, CANCEL).
 *  4. Master Produk : referensi Product / Type / Material untuk isian otomatis.
 *
 * Total PR Seal per WO (status selain DRAFT & CANCEL) ikut ke kolom "Total Seal CNC" WO,
 * Total Produksi / P/L dan Dashboard MTC (divisi CNC Seal).
 * Harga hanya dikirim ke admin & role berizin "Lihat Nilai PO"; user lain menyimpan tanpa
 * mengubah harga (harga diambil dari data lama / Master Seal Kit).
 * Semua tabel & kolom dibuat otomatis (tanpa import SQL).
 */

const SEALKIT_TYPES = ['H' => 'Hydraulic', 'P' => 'Pneumatic', 'O' => 'Other'];
const SEAL_PR_STATUSES = ['DRAFT', 'SUBMITTED', 'APPROVED', 'ORDERED', 'COMPLETED', 'CANCEL'];
/** Status PR Seal yang dihitung sebagai biaya WO. */
const SEAL_PR_COUNTED = "NOT IN ('DRAFT','CANCEL')";

function sealkit_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `sealkits` (
           `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
           `sealkit_no`    VARCHAR(60) NOT NULL,
           `seq_no`        INT UNSIGNED NULL COMMENT 'Nomor urut global (sama untuk semua revisi)',
           `revisi`        CHAR(2) NOT NULL DEFAULT '00',
           `cyl_type`      CHAR(1) NOT NULL DEFAULT 'H' COMMENT 'H = Hydraulic, P = Pneumatic, O = Other',
           `customer_id`   INT UNSIGNED NULL,
           `tanggal`       DATE NULL,
           `cylinder_name` VARCHAR(200) NOT NULL DEFAULT '',
           `catatan`       TEXT NULL,
           `created_by`    INT UNSIGNED NULL,
           `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
           `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
           UNIQUE KEY uq_sealkit_no (`sealkit_no`),
           INDEX idx_sealkit_cust (`customer_id`)
         ) $opt"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `sealkit_items` (
           `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
           `sealkit_id` INT UNSIGNED NOT NULL,
           `urut`       INT UNSIGNED NOT NULL DEFAULT 1,
           `part_name`  VARCHAR(150) NOT NULL COMMENT 'Product',
           `part_type`  VARCHAR(100) NOT NULL DEFAULT '',
           `part_no`    VARCHAR(100) NOT NULL DEFAULT '',
           `material`   VARCHAR(100) NOT NULL DEFAULT '',
           `dimension`  VARCHAR(150) NOT NULL DEFAULT '',
           `qty`        DECIMAL(12,2) NOT NULL DEFAULT 1,
           `unit`       VARCHAR(30) NOT NULL DEFAULT 'PCS',
           `harga`      DECIMAL(18,2) NOT NULL DEFAULT 0,
           `keterangan` VARCHAR(255) NOT NULL DEFAULT '',
           `remark`     VARCHAR(255) NOT NULL DEFAULT '',
           INDEX idx_skitem_sk (`sealkit_id`),
           CONSTRAINT fk_skitem_sk FOREIGN KEY (`sealkit_id`) REFERENCES `sealkits`(`id`) ON DELETE CASCADE
         ) $opt"
    );
    // Tabel versi awal (Master Sealkit di menu Produksi) -> tambah kolom baru.
    db_ensure_columns($pdo, 'sealkits', [
        'seq_no' => "INT UNSIGNED NULL COMMENT 'Nomor urut global (sama untuk semua revisi)' AFTER `sealkit_no`",
        'revisi' => "CHAR(2) NOT NULL DEFAULT '00' AFTER `seq_no`",
    ]);
    db_ensure_columns($pdo, 'sealkit_items', [
        'harga'  => "DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER `unit`",
        'remark' => "VARCHAR(255) NOT NULL DEFAULT '' AFTER `keterangan`",
    ]);
    db_ensure_columns($pdo, 'work_orders', ['sealkit_id' => "INT UNSIGNED NULL COMMENT 'Master Seal Kit untuk WO ini'"]);

    $seedProducts = !$pdo->query("SHOW TABLES LIKE 'seal_products'")->fetch();
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `seal_products` (
           `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
           `product`    VARCHAR(150) NOT NULL,
           `type`       VARCHAR(100) NOT NULL DEFAULT '',
           `material`   VARCHAR(100) NOT NULL DEFAULT '',
           `created_by` INT UNSIGNED NULL,
           `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
           `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
           UNIQUE KEY uq_seal_product (`product`, `type`, `material`)
         ) $opt"
    );
    if ($seedProducts) {
        // Isi awal Master Produk (hanya saat tabel pertama kali dibuat).
        $ins = $pdo->prepare('INSERT IGNORE INTO seal_products (product, type, material) VALUES (?, ?, ?)');
        foreach ([['Rod Seal', 'IDI', 'PU'], ['Piston Seal', 'SPGW', 'PTFE + Bronze'], ['Wiper Seal', 'DKI', 'PU + Metal'],
                  ['O-Ring', 'NBR70', 'NBR'], ['Backup Ring', 'BRT', 'PTFE'], ['Piston Seal', 'UPH', 'NBR'],
                  ['Rod Seal', 'IUH', 'PU'], ['Wiper Seal', 'LBH', 'NBR'], ['Wear Ring', 'WR', 'PTFE + Bronze']] as $r) {
            $ins->execute($r);
        }
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `seal_prs` (
           `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
           `pr_no`         VARCHAR(30) NOT NULL,
           `tanggal`       DATE NOT NULL,
           `refer_from`    VARCHAR(5) NOT NULL DEFAULT '' COMMENT 'WO / PR / kosong',
           `no_refer`      VARCHAR(60) NOT NULL DEFAULT '',
           `wo_id`         INT UNSIGNED NULL,
           `sealkit_id`    INT UNSIGNED NULL,
           `customer_id`   INT UNSIGNED NULL,
           `cylinder_name` VARCHAR(200) NOT NULL DEFAULT '',
           `status`        VARCHAR(15) NOT NULL DEFAULT 'SUBMITTED',
           `created_by`    INT UNSIGNED NULL,
           `updated_by`    INT UNSIGNED NULL,
           `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
           `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
           UNIQUE KEY uq_seal_pr_no (`pr_no`),
           INDEX idx_seal_pr_wo (`wo_id`),
           INDEX idx_seal_pr_sk (`sealkit_id`)
         ) $opt"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `seal_pr_items` (
           `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
           `seal_pr_id` INT UNSIGNED NOT NULL,
           `urut`       INT UNSIGNED NOT NULL DEFAULT 1,
           `product`    VARCHAR(150) NOT NULL,
           `type`       VARCHAR(100) NOT NULL DEFAULT '',
           `material`   VARCHAR(100) NOT NULL DEFAULT '',
           `dimensi`    VARCHAR(150) NOT NULL DEFAULT '',
           `qty`        DECIMAL(12,2) NOT NULL DEFAULT 1,
           `satuan`     VARCHAR(30) NOT NULL DEFAULT 'PCS',
           `harga`      DECIMAL(18,2) NOT NULL DEFAULT 0,
           `keterangan` VARCHAR(255) NOT NULL DEFAULT '',
           `remark`     VARCHAR(255) NOT NULL DEFAULT '',
           INDEX idx_spi_pr (`seal_pr_id`),
           CONSTRAINT fk_spi_pr FOREIGN KEY (`seal_pr_id`) REFERENCES `seal_prs`(`id`) ON DELETE CASCADE
         ) $opt"
    );
    sealkit_migrate_legacy($pdo);
}

/** Sealkit versi awal (No. 0001.H.KODE.2026, tanpa urut global) -> format baru 0001-KODE-H-2026-00. */
function sealkit_migrate_legacy(PDO $pdo): void
{
    $old = $pdo->query('SELECT s.id, s.sealkit_no, s.cyl_type, s.tanggal, c.kode FROM sealkits s
                        LEFT JOIN customers c ON c.id = s.customer_id WHERE s.seq_no IS NULL ORDER BY s.created_at, s.id')->fetchAll();
    if (!$old) return;
    $seq = (int) $pdo->query('SELECT COALESCE(MAX(seq_no), 0) FROM sealkits')->fetchColumn();
    $upd = $pdo->prepare('UPDATE sealkits SET seq_no = :seq, revisi = :rev, sealkit_no = :no WHERE id = :id');
    foreach ($old as $r) {
        $seq++;
        $no = sealkit_format_no($seq, (string) $r['kode'], (string) $r['cyl_type'], substr((string) ($r['tanggal'] ?: date('Y')), 0, 4), '00');
        $upd->execute([':seq' => $seq, ':rev' => '00', ':no' => $no, ':id' => $r['id']]);
        log_activity('update', 'sealkits', (int) $r['id'], "Format nomor baru: {$r['sealkit_no']} -> $no");
    }
    // Kolom Part No. digabung ke Type (form baru tidak punya Part No.).
    $pdo->exec("UPDATE sealkit_items SET part_type = TRIM(BOTH ' / ' FROM CONCAT_WS(' / ', NULLIF(part_type, ''), part_no)), part_no = '' WHERE part_no <> ''");
}

function sealkit_kode_part(string $kode): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $kode)) ?: 'XXXX';
}

function sealkit_format_no(int $seq, string $kode, string $type, string $year, string $rev): string
{
    return str_pad((string) $seq, 4, '0', STR_PAD_LEFT) . '-' . sealkit_kode_part($kode) . '-' . $type . '-' . $year . '-' . $rev;
}

/** Revisi berikutnya untuk 1 nomor urut (00 -> 01 -> ...). */
function sealkit_next_revisi(PDO $pdo, int $seq): string
{
    $q = $pdo->prepare('SELECT COALESCE(MAX(CAST(revisi AS UNSIGNED)), -1) FROM sealkits WHERE seq_no = :s');
    $q->execute([':s' => $seq]);
    return str_pad((string) min(99, (int) $q->fetchColumn() + 1), 2, '0', STR_PAD_LEFT);
}

function seal_pr_next_number(PDO $pdo): string
{
    $max = 0;
    foreach ($pdo->query("SELECT pr_no FROM seal_prs WHERE pr_no LIKE 'SK%'")->fetchAll(PDO::FETCH_COLUMN) as $no) {
        if (preg_match('/^SK(\d+)$/i', $no, $m)) $max = max($max, (int) $m[1]);
    }
    return 'SK' . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
}

/** Kunci pencocokan item (untuk mempertahankan harga saat user tanpa izin harga menyimpan). */
function seal_item_key(array $it): string
{
    return mb_strtolower(trim($it['product']) . '|' . trim($it['type']) . '|' . trim($it['material']) . '|' . trim($it['dimensi']));
}

/** Isi harga item dari daftar referensi (item lama / Master Seal Kit) bila user tidak boleh melihat harga. */
function seal_keep_prices(array $items, array $ref): array
{
    $map = [];
    foreach ($ref as $r) $map[seal_item_key($r)] ??= (float) $r['harga'];
    foreach ($items as &$it) $it['harga'] = $map[seal_item_key($it)] ?? 0.0;
    return $items;
}

/** Baca & validasi item Seal (Master / PR) dari input. */
function seal_items_input($raw, bool $canPrice): array
{
    if (!is_array($raw)) $raw = [];
    if (count($raw) > 300) json_error('Maksimal 300 item.', 422);
    $items = [];
    foreach ($raw as $i => $it) {
        if (!is_array($it)) continue;
        $f = fn($k, $max) => mb_substr(clean_str(arr_val($it, $k, '')), 0, $max);
        $row = [
            'product' => $f('product', 150), 'type' => $f('type', 100), 'material' => $f('material', 100),
            'dimensi' => $f('dimensi', 150), 'satuan' => strtoupper($f('satuan', 30)) ?: 'PCS',
            'keterangan' => $f('keterangan', 255), 'remark' => $f('remark', 255),
            'qty' => round(to_float(arr_val($it, 'qty', 0)), 2),
            'harga' => $canPrice ? max(0, round(to_float(arr_val($it, 'harga', 0)), 2)) : 0.0,
        ];
        if ($row['product'] === '' && $row['type'] === '' && $row['material'] === '' && $row['dimensi'] === '') continue;
        $no = $i + 1;
        if ($row['product'] === '') json_error("Item ke-{$no}: Product wajib diisi.", 422);
        if ($row['qty'] <= 0) json_error("Item ke-{$no} ({$row['product']}): Qty harus lebih dari 0.", 422);
        $items[] = $row;
    }
    if (!$items) json_error('Isi minimal 1 item seal.', 422);
    return $items;
}

/** Item sebuah sealkit dalam format standar (product, type, material, dimensi, qty, satuan, harga, keterangan, remark). */
function sealkit_items_of(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT part_name AS product, part_type AS type, material, dimension AS dimensi, qty, unit AS satuan,
                               harga, keterangan, remark FROM sealkit_items WHERE sealkit_id = :id ORDER BY urut, id');
    $q->execute([':id' => $id]);
    return $q->fetchAll();
}

/** Harga disembunyikan untuk user tanpa izin. */
function seal_mask_items(array $items, bool $canPrice): array
{
    $total = 0.0;
    foreach ($items as &$it) {
        $it['qty'] = (float) $it['qty'];
        $line = round($it['qty'] * (float) $it['harga'], 2);
        $total += $line;
        $it['harga'] = $canPrice ? (float) $it['harga'] : null;
        $it['total'] = $canPrice ? $line : null;
    }
    return [$items, $canPrice ? round($total, 2) : null];
}

/** Semua Master Seal Kit + item. */
function sealkit_list(PDO $pdo, bool $canPrice): array
{
    sealkit_ensure($pdo);
    $rows = $pdo->query(
        "SELECT s.id, s.sealkit_no, s.seq_no, s.revisi, s.cyl_type, s.customer_id, s.tanggal, s.cylinder_name, s.catatan,
                s.created_at, c.kode AS customer_kode, c.nama AS customer_nama, u.full_name AS created_by_nama
         FROM sealkits s
         LEFT JOIN customers c ON c.id = s.customer_id
         LEFT JOIN users u ON u.id = s.created_by
         ORDER BY s.seq_no DESC, s.revisi DESC, s.id DESC"
    )->fetchAll();
    $items = [];
    foreach ($pdo->query('SELECT sealkit_id, part_name AS product, part_type AS type, material, dimension AS dimensi, qty,
                                 unit AS satuan, harga, keterangan, remark FROM sealkit_items ORDER BY sealkit_id, urut, id')->fetchAll() as $it) {
        $sid = (int) $it['sealkit_id'];
        unset($it['sealkit_id']);
        $items[$sid][] = $it;
    }
    foreach ($rows as &$r) {
        [$r['items'], $r['total']] = seal_mask_items($items[(int) $r['id']] ?? [], $canPrice);
    }
    return $rows;
}

/** Semua PR Seal + item. */
function seal_pr_list(PDO $pdo, bool $canPrice): array
{
    sealkit_ensure($pdo);
    $rows = $pdo->query(
        "SELECT p.*, w.wo_number, s.sealkit_no, c.kode AS customer_kode, c.nama AS customer_nama,
                u.full_name AS created_by_nama
         FROM seal_prs p
         LEFT JOIN work_orders w ON w.id = p.wo_id
         LEFT JOIN sealkits s ON s.id = p.sealkit_id
         LEFT JOIN customers c ON c.id = p.customer_id
         LEFT JOIN users u ON u.id = p.created_by
         ORDER BY p.tanggal DESC, p.id DESC"
    )->fetchAll();
    $items = [];
    foreach ($pdo->query('SELECT seal_pr_id, product, type, material, dimensi, qty, satuan, harga, keterangan, remark
                          FROM seal_pr_items ORDER BY seal_pr_id, urut, id')->fetchAll() as $it) {
        $pid = (int) $it['seal_pr_id'];
        unset($it['seal_pr_id']);
        $items[$pid][] = $it;
    }
    foreach ($rows as &$r) {
        unset($r['updated_by']);
        [$r['items'], $r['total']] = seal_mask_items($items[(int) $r['id']] ?? [], $canPrice);
    }
    return $rows;
}

/** SQL: total PR Seal (selain DRAFT & CANCEL) untuk 1 WO - dipakai kolom Total Seal CNC WO. */
function seal_pr_total_for_wo_sql(string $woCol): string
{
    return "COALESCE((SELECT SUM(spi.qty * spi.harga) FROM seal_pr_items spi JOIN seal_prs sp ON sp.id = spi.seal_pr_id
                      WHERE sp.wo_id = $woCol AND sp.status " . SEAL_PR_COUNTED . "), 0)";
}
