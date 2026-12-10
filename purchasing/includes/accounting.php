<?php
/**
 * ACCOUNTING (Sistem Akuntansi Double-Entry) - tabel dibuat otomatis (tanpa import SQL):
 *   acc_coa           : Master No Akun / Jenis Biaya (Chart of Accounts) + kategori laporan & saldo normal
 *   acc_journals      : Header voucher jurnal (No Transaksi JV-YYYYMM-001, tanggal, divisi, user)
 *   acc_journal_lines : Baris jurnal (No Akun, deskripsi, qty x harga, Debit/Kredit) + 6 kolom referensi
 *                       Customer, Supplier, No Invoice, No PO, No PR, No WO (terintegrasi Finance AR/AP, PR & WO).
 */

const ACC_CATEGORIES = [
    'Aset Lancar', 'Aset Tidak Lancar', 'Kewajiban Jangka Pendek', 'Kewajiban Jangka Panjang', 'Ekuitas',
    'Pendapatan Usaha', 'Harga Pokok Penjualan', 'Beban Operasional', 'Pendapatan/Beban Lain-lain',
];

/** Semua menu modul Accounting (untuk izin baca API). */
const ACC_MENUS = ['accjurnal', 'accbuku', 'accinvoice', 'acclaporan', 'accanalisis', 'accmaster', 'accref'];

const ACC_DEFAULT_COA = [
    ['1-1101', 'Kas Besar & Kas Kecil (Petty Cash)', 'Aset Lancar', 'Debit'],
    ['1-1102', 'Bank Mandiri Giro Operasional', 'Aset Lancar', 'Debit'],
    ['1-1103', 'Bank BCA Giro Perusahaan', 'Aset Lancar', 'Debit'],
    ['1-1104', 'Bank BNI Escrow & Proyek', 'Aset Lancar', 'Debit'],
    ['1-1201', 'Piutang Usaha Customer', 'Aset Lancar', 'Debit'],
    ['1-1202', 'Piutang Retensi Proyek', 'Aset Lancar', 'Debit'],
    ['1-1203', 'Cadangan Kerugian Piutang', 'Aset Lancar', 'Kredit'],
    ['1-1301', 'Persediaan Material & Komponen Hydraulic', 'Aset Lancar', 'Debit'],
    ['1-1302', 'Persediaan Barang Dalam Proses (WIP)', 'Aset Lancar', 'Debit'],
    ['1-1303', 'Persediaan Barang Jadi & Panel', 'Aset Lancar', 'Debit'],
    ['1-1304', 'Persediaan Consumable Workshop', 'Aset Lancar', 'Debit'],
    ['1-1401', 'Uang Muka Pembelian Vendor', 'Aset Lancar', 'Debit'],
    ['1-1402', 'PPh Pasal 23 Dibayar Dimuka', 'Aset Lancar', 'Debit'],
    ['1-1403', 'Sewa & Asuransi Dibayar Dimuka', 'Aset Lancar', 'Debit'],
    ['1-1501', 'PPN Masukan (VAT In 11%)', 'Aset Lancar', 'Debit'],
    ['1-2101', 'Tanah & Bangunan Workshop', 'Aset Tidak Lancar', 'Debit'],
    ['1-2102', 'Mesin Fabrikasi, Bubut & Hydraulic Test Bench', 'Aset Tidak Lancar', 'Debit'],
    ['1-2103', 'Kendaraan Operasional & Truk Pengiriman', 'Aset Tidak Lancar', 'Debit'],
    ['1-2104', 'Peralatan Kantor & Komputer Engineering', 'Aset Tidak Lancar', 'Debit'],
    ['1-2201', 'Akumulasi Penyusutan Bangunan', 'Aset Tidak Lancar', 'Kredit'],
    ['1-2202', 'Akumulasi Penyusutan Mesin & Kendaraan', 'Aset Tidak Lancar', 'Kredit'],
    ['2-1101', 'Utang Usaha Supplier', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-1102', 'Utang Subkontraktor & Jasa', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-1201', 'PPN Keluaran (VAT Out 11%)', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-1202', 'Utang PPh Pasal 21 Karyawan', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-1203', 'Utang PPh Pasal 23 & 4(2)', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-1204', 'Utang PPh Pasal 25/29 Badan', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-1301', 'Uang Muka Penjualan Customer', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-1302', 'Biaya Yang Masih Harus Dibayar (Accrued)', 'Kewajiban Jangka Pendek', 'Kredit'],
    ['2-2101', 'Utang Bank Investasi Jangka Panjang', 'Kewajiban Jangka Panjang', 'Kredit'],
    ['2-2102', 'Utang Pembiayaan Kendaraan & Mesin', 'Kewajiban Jangka Panjang', 'Kredit'],
    ['3-1101', 'Modal Disetor Saham', 'Ekuitas', 'Kredit'],
    ['3-1201', 'Saldo Laba Ditahan (Retained Earnings)', 'Ekuitas', 'Kredit'],
    ['3-1202', 'Saldo Awal & Penyesuaian Ekuitas', 'Ekuitas', 'Kredit'],
    ['4-1101', 'Pendapatan Penjualan Sistem Hydraulic & Unit', 'Pendapatan Usaha', 'Kredit'],
    ['4-1102', 'Pendapatan Jasa Instalasi, Fabrikasi & Maintenance', 'Pendapatan Usaha', 'Kredit'],
    ['4-1103', 'Pendapatan Penjualan Sparepart & Komponen', 'Pendapatan Usaha', 'Kredit'],
    ['4-1201', 'Potongan & Retur Penjualan', 'Pendapatan Usaha', 'Debit'],
    ['5-1101', 'HPP Pembelian Material Baja, Pipa & Hose', 'Harga Pokok Penjualan', 'Debit'],
    ['5-1102', 'HPP Komponen Valve, Pump & Actuator', 'Harga Pokok Penjualan', 'Debit'],
    ['5-1201', 'Biaya Tenaga Kerja Langsung Produksi & Teknisi', 'Harga Pokok Penjualan', 'Debit'],
    ['5-1202', 'Biaya Subkontraktor Machining & Fabrikasi', 'Harga Pokok Penjualan', 'Debit'],
    ['5-1301', 'Biaya Pengiriman, Freight & Bea Masuk Impor', 'Harga Pokok Penjualan', 'Debit'],
    ['6-1101', 'Beban Gaji & Tunjangan Staf Kantor', 'Beban Operasional', 'Debit'],
    ['6-1102', 'Beban BPJS Kesehatan & Ketenagakerjaan', 'Beban Operasional', 'Debit'],
    ['6-1201', 'Beban Listrik, Air & Internet Workshop', 'Beban Operasional', 'Debit'],
    ['6-1202', 'Beban BBM, Tol & Perjalanan Dinas', 'Beban Operasional', 'Debit'],
    ['6-1203', 'Beban Pemeliharaan Mesin & Kendaraan', 'Beban Operasional', 'Debit'],
    ['6-1301', 'Beban ATK, Cetakan & Keperluan Kantor', 'Beban Operasional', 'Debit'],
    ['6-1302', 'Beban Pemasaran, Pameran & Jamuan Klien', 'Beban Operasional', 'Debit'],
    ['6-1401', 'Beban Penyusutan Aset Tetap', 'Beban Operasional', 'Debit'],
    ['6-1402', 'Beban Sewa Gudang & Peralatan', 'Beban Operasional', 'Debit'],
    ['7-1101', 'Pendapatan Jasa Giro & Bunga Bank', 'Pendapatan/Beban Lain-lain', 'Kredit'],
    ['7-2101', 'Beban Administrasi Bank & Bunga Pinjaman', 'Pendapatan/Beban Lain-lain', 'Debit'],
    ['7-2102', 'Selisih Kurs & Pembulatan', 'Pendapatan/Beban Lain-lain', 'Debit'],
];

function accounting_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $isNew = !$pdo->query("SHOW TABLES LIKE 'acc_coa'")->fetch();
    $pdo->exec("CREATE TABLE IF NOT EXISTS `acc_coa` (
        `id`        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `kode`      VARCHAR(20) NOT NULL,
        `nama`      VARCHAR(150) NOT NULL,
        `kategori`  VARCHAR(50) NOT NULL,
        `normal`    VARCHAR(6) NOT NULL DEFAULT 'Debit' COMMENT 'Debit / Kredit',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_acc_coa_kode (`kode`)
      ) $opt");
    if ($isNew) {
        $ins = $pdo->prepare('INSERT IGNORE INTO acc_coa (kode, nama, kategori, normal) VALUES (?, ?, ?, ?)');
        foreach (ACC_DEFAULT_COA as $r) $ins->execute($r);
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS `acc_journals` (
        `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `no_transaksi`  VARCHAR(30) NOT NULL,
        `tanggal`       DATE NOT NULL,
        `divisi`        VARCHAR(100) NOT NULL DEFAULT '',
        `user_nama`     VARCHAR(100) NOT NULL DEFAULT '',
        `keterangan`    VARCHAR(255) NOT NULL DEFAULT '',
        `created_by`    INT UNSIGNED NULL,
        `updated_by`    INT UNSIGNED NULL,
        `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_acc_jv_no (`no_transaksi`),
        INDEX idx_acc_jv_tgl (`tanggal`)
      ) $opt");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `acc_journal_lines` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `journal_id`  INT UNSIGNED NOT NULL,
        `line_no`     SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        `no_akun`     VARCHAR(20) NOT NULL,
        `deskripsi`   VARCHAR(255) NOT NULL DEFAULT '',
        `qty`         DECIMAL(18,4) NOT NULL DEFAULT 1,
        `satuan`      VARCHAR(30) NOT NULL DEFAULT '',
        `harga`       DECIMAL(18,2) NOT NULL DEFAULT 0,
        `posisi`      CHAR(1) NOT NULL DEFAULT 'D' COMMENT 'D = Debit, K = Kredit',
        `debit`       DECIMAL(18,2) NOT NULL DEFAULT 0,
        `kredit`      DECIMAL(18,2) NOT NULL DEFAULT 0,
        `customer`    VARCHAR(150) NOT NULL DEFAULT '',
        `supplier`    VARCHAR(150) NOT NULL DEFAULT '',
        `no_invoice`  VARCHAR(100) NOT NULL DEFAULT '',
        `no_po`       VARCHAR(100) NOT NULL DEFAULT '',
        `no_pr`       VARCHAR(255) NOT NULL DEFAULT '',
        `no_wo`       VARCHAR(255) NOT NULL DEFAULT '',
        INDEX idx_acc_jl_j (`journal_id`),
        INDEX idx_acc_jl_akun (`no_akun`),
        INDEX idx_acc_jl_inv (`no_invoice`),
        CONSTRAINT fk_acc_jl_j FOREIGN KEY (`journal_id`) REFERENCES `acc_journals`(`id`) ON DELETE CASCADE
      ) $opt");
}

/** No Transaksi berikutnya: JV-YYYYMM-001 (urut per bulan). */
function accounting_next_no(PDO $pdo, string $tanggal): string
{
    $prefix = 'JV-' . substr(str_replace('-', '', $tanggal), 0, 6) . '-';
    $q = $pdo->prepare('SELECT no_transaksi FROM acc_journals WHERE no_transaksi LIKE :p');
    $q->execute([':p' => $prefix . '%']);
    $max = 0;
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $no) {
        $n = (int) substr($no, strlen($prefix));
        if ($n > $max) $max = $n;
    }
    return $prefix . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
}
