<?php
/**
 * PETTY CASH (kas kecil) - 2 buku terpisah:
 *   fin : Finance -> Petty Cash (Control & Ledger 17 kolom: Dana Reload, Pengajuan BOP, Nilai BOP, Rembes/Refund,
 *         Nilai Rembes, Sisa, status SELESAI / BELUM SELESAI, kendaraan). No Surat: YYYYMM-XX.
 *   pur : Purchasing -> Petty Cash Purchasing (Deposit: Dana Reload (debit) & Pembelian (kredit), WO, supplier,
 *         status ON PROCESS / DONE). No Surat: PURYYMM-XXX.
 * Saldo berjalan dihitung urut Tanggal lalu urutan input (id).
 * Tabel dibuat otomatis (tanpa import SQL).
 */

const PC_BOOKS = ['fin', 'pur'];
const PC_DEFAULT_ACCOUNTS = [
    'fin' => ['Biaya Operasional', 'Pengajuan Dana', 'BBM & Tol', 'ATK & Perlengkapan', 'Konsumsi & Entertainment', 'Maintenance & Perbaikan'],
    'pur' => ['Biaya Operasional', 'Pengajuan Dana', 'ATK & Perlengkapan Kantor', 'Maintenance & Sparepart', 'Transportasi & Ekspedisi'],
];

function petty_cash_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $isNew = !$pdo->query("SHOW TABLES LIKE 'petty_cash_accounts'")->fetch();
    $pdo->exec("CREATE TABLE IF NOT EXISTS `petty_cash_accounts` (
        `id`   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `book` VARCHAR(5) NOT NULL COMMENT 'fin / pur',
        `nama` VARCHAR(100) NOT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pc_acc (`book`, `nama`)
      ) $opt");
    if ($isNew) {
        $ins = $pdo->prepare('INSERT IGNORE INTO petty_cash_accounts (book, nama) VALUES (?, ?)');
        foreach (PC_DEFAULT_ACCOUNTS as $book => $list) foreach ($list as $n) $ins->execute([$book, $n]);
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS `petty_cash_fin` (
        `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `tanggal`       DATE NOT NULL,
        `no_surat`      VARCHAR(30) NOT NULL,
        `akun_biaya`    VARCHAR(100) NOT NULL DEFAULT '',
        `aktivitas`     TEXT NOT NULL,
        `supplier`      VARCHAR(150) NOT NULL DEFAULT '',
        `dana_reload`   DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT 'Debit',
        `pengajuan_bop` DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT 'Kredit - dana diajukan / kasbon',
        `nilai_bop`     DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT 'Kredit - realisasi nota',
        `rembes_refund` DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT '(+) kembali ke kas, (-) tambah bayar',
        `user_nama`     VARCHAR(100) NOT NULL DEFAULT '',
        `kendaraan`     VARCHAR(100) NOT NULL DEFAULT '',
        `no_kendaraan`  VARCHAR(30) NOT NULL DEFAULT '',
        `tgl_rembes`    DATE NULL,
        `created_by`    INT UNSIGNED NULL,
        `updated_by`    INT UNSIGNED NULL,
        `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pcf_no (`no_surat`),
        INDEX idx_pcf_tgl (`tanggal`)
      ) $opt");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `petty_cash_pur` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `status`      VARCHAR(15) NOT NULL DEFAULT 'ON PROCESS' COMMENT 'ON PROCESS / DONE',
        `tanggal`     DATE NOT NULL,
        `no_surat`    VARCHAR(30) NOT NULL,
        `akun_biaya`  VARCHAR(100) NOT NULL DEFAULT '',
        `aktivitas`   TEXT NOT NULL,
        `wo_id`       INT UNSIGNED NULL,
        `wo_text`     VARCHAR(60) NOT NULL DEFAULT '' COMMENT 'No WO manual bila tidak ada di tabel WO',
        `supplier`    VARCHAR(150) NOT NULL DEFAULT '',
        `reload`      DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT 'Debit',
        `pembelian`   DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT 'Kredit',
        `user_nama`   VARCHAR(100) NOT NULL DEFAULT '',
        `created_by`  INT UNSIGNED NULL,
        `updated_by`  INT UNSIGNED NULL,
        `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pcp_no (`no_surat`),
        INDEX idx_pcp_tgl (`tanggal`),
        INDEX idx_pcp_wo (`wo_id`)
      ) $opt");
}

/** No Surat berikutnya: fin = YYYYMM-XX, pur = PURYYMM-XXX (urut per bulan). */
function petty_cash_next_no(PDO $pdo, string $book, string $tanggal): string
{
    $y = substr($tanggal, 0, 4);
    $m = substr($tanggal, 5, 2);
    [$prefix, $pad, $table] = $book === 'pur' ? ['PUR' . substr($y, 2) . $m . '-', 3, 'petty_cash_pur'] : [$y . $m . '-', 2, 'petty_cash_fin'];
    $q = $pdo->prepare("SELECT no_surat FROM `$table` WHERE no_surat LIKE :p");
    $q->execute([':p' => $prefix . '%']);
    $max = 0;
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $no) {
        $n = substr((string) $no, strlen($prefix));
        if (ctype_digit($n)) $max = max($max, (int) $n);
    }
    return $prefix . str_pad((string) ($max + 1), $pad, '0', STR_PAD_LEFT);
}
