<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/wo_functions.php';
require_once __DIR__ . '/../includes/finance_calc.php';
require_once __DIR__ . '/../includes/accounting.php';

/**
 * API ACCOUNTING.
 *   resource=journals (default) : GET semua baris jurnal (header + baris), POST simpan voucher baru,
 *                                 PUT ?id= ubah voucher (baris diganti), DELETE ?id= / ?ids= (Admin).
 *   resource=coa                : Master No Akun (COA). GET, POST, PUT ?id=, DELETE ?id= (Admin, hanya bila belum dipakai).
 *   GET action=next_no&tanggal= : No Transaksi berikutnya (JV-YYYYMM-001).
 *   GET action=refs             : Data referensi terintegrasi Finance: Customer, Supplier, Invoice AR & AP
 *                                 (No PO, No PR, No WO otomatis, nilai, terbayar, sisa, jatuh tempo), daftar PR & WO.
 *   GET action=audit            : Log aktivitas modul Accounting.
 * Baca: salah satu menu Accounting. Ubah jurnal: menu Jurnal Umum. Ubah COA: menu Master Accounting.
 * Hapus: hanya Admin (aturan global DELETE). Semua perubahan dicatat di log aktivitas.
 */
$resource = ($_GET['resource'] ?? '') === 'coa' ? 'coa' : 'journals';
$action = $_GET['action'] ?? '';
$user = require_perm(ACC_MENUS, [$resource === 'coa' ? 'accmaster' : 'accjurnal']);
$method = http_method();
$pdo = db();
accounting_ensure($pdo);

function acc_date($v): string
{
    $s = trim((string) ($v ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) json_error('Tanggal wajib diisi (format YYYY-MM-DD).', 422);
    return $s;
}
function acc_txt($v, int $max): string
{
    return mb_substr(clean_str($v ?? ''), 0, $max);
}

// =====================================================================
// GET action=refs : referensi Auto-Fill 6 kolom (Finance AR/AP + PR + WO)
// =====================================================================
if ($method === 'GET' && $action === 'refs') {
    $customers = $pdo->query('SELECT id, nama FROM customers ORDER BY nama')->fetchAll();
    $suppliers = $pdo->query('SELECT id, nama FROM suppliers ORDER BY nama')->fetchAll();

    // WO per AR (1 invoice bisa beberapa WO).
    $woList = ar_wo_link_ready($pdo)
        ? "COALESCE((SELECT GROUP_CONCAT(w2.wo_number ORDER BY w2.wo_number SEPARATOR ', ')
            FROM account_receivable_wo l JOIN work_orders w2 ON w2.id = l.wo_id WHERE l.ar_id = ar.id), wo.wo_number)"
        : 'wo.wo_number';
    $ar = $pdo->query("SELECT ar.id, ar.invoice_no, ar.tgl_invoice, ar.due_date, ar.po_no, ar.deskripsi, ar.penjualan, ar.is_ppn,
            ar.is_ppn030, ar.pph23, ar.biaya_lain, ar.terbayar, c.nama AS customer, $woList AS wo_numbers
        FROM account_receivable ar
        LEFT JOIN customers c ON c.id = ar.customer_id
        LEFT JOIN work_orders wo ON wo.id = ar.wo_id
        ORDER BY ar.tgl_invoice DESC, ar.id DESC")->fetchAll();
    // PR yang terkait WO invoice AR (lewat pr_items.wo_id).
    $prByWo = [];
    foreach ($pdo->query("SELECT DISTINCT w.wo_number, p.pr_number FROM pr_items p JOIN work_orders w ON w.id = p.wo_id
                          WHERE p.pr_number <> ''") as $r) {
        $prByWo[$r['wo_number']][] = $r['pr_number'];
    }
    $arOut = [];
    foreach ($ar as $a) {
        [$ppn, $ppn030, $sisa] = calc_ar((float) $a['penjualan'], (bool) $a['is_ppn'], (bool) $a['is_ppn030'],
            (float) $a['pph23'], (float) $a['biaya_lain'], (float) $a['terbayar']);
        $wos = array_values(array_filter(array_map('trim', explode(',', (string) $a['wo_numbers']))));
        $prs = [];
        foreach ($wos as $w) foreach ($prByWo[$w] ?? [] as $p) $prs[$p] = true;
        $arOut[] = [
            'id' => (int) $a['id'], 'tipe' => 'AR', 'invoice_no' => $a['invoice_no'], 'tgl_invoice' => $a['tgl_invoice'],
            'due_date' => $a['due_date'], 'partner' => $a['customer'] ?? '', 'po_no' => $a['po_no'] ?? '',
            'wo' => implode(', ', $wos), 'pr' => implode(', ', array_keys($prs)), 'deskripsi' => $a['deskripsi'] ?? '',
            'dpp' => (float) $a['penjualan'], 'ppn' => $ppn, 'pph23' => (float) $a['pph23'],
            'total' => (float) $a['penjualan'] + $ppn, 'terbayar' => (float) $a['terbayar'], 'sisa' => round($sisa, 2),
        ];
    }

    $ap = $pdo->query("SELECT ap.id, ap.invoice_no, ap.tgl_invoice, ap.due_date, ap.po_no, ap.deskripsi, ap.pembelian, ap.is_ppn,
            ap.is_pph23, ap.biaya_lain, ap.terbayar, s.nama AS supplier
        FROM account_payable ap LEFT JOIN suppliers s ON s.id = ap.supplier_id
        ORDER BY ap.tgl_invoice DESC, ap.id DESC")->fetchAll();
    // PR & WO dari item PR yang No Invoice / No PO-nya sama dengan invoice AP.
    $prRows = $pdo->query("SELECT p.pr_number, p.po_number, p.invoice_number, w.wo_number
        FROM pr_items p LEFT JOIN work_orders w ON w.id = p.wo_id
        WHERE COALESCE(p.invoice_number, '') <> '' OR COALESCE(p.po_number, '') <> ''")->fetchAll();
    $byInv = $byPo = [];
    foreach ($prRows as $r) {
        if ($r['invoice_number']) $byInv[strtolower(trim($r['invoice_number']))][] = $r;
        if ($r['po_number']) $byPo[strtolower(trim($r['po_number']))][] = $r;
    }
    $apOut = [];
    foreach ($ap as $a) {
        [$ppn, $pph23, $sisa] = calc_ap((float) $a['pembelian'], (bool) $a['is_ppn'], (bool) $a['is_pph23'],
            (float) $a['biaya_lain'], (float) $a['terbayar']);
        $po = trim((string) ($a['po_no'] ?? ''));
        $links = $byInv[strtolower(trim($a['invoice_no']))] ?? ($po !== '' ? ($byPo[strtolower($po)] ?? []) : []);
        if ($po === '' && $links) $po = (string) ($links[0]['po_number'] ?? '');
        $apOut[] = [
            'id' => (int) $a['id'], 'tipe' => 'AP', 'invoice_no' => $a['invoice_no'], 'tgl_invoice' => $a['tgl_invoice'],
            'due_date' => $a['due_date'], 'partner' => $a['supplier'] ?? '', 'po_no' => $po,
            'pr' => implode(', ', array_values(array_unique(array_filter(array_column($links, 'pr_number'))))),
            'wo' => implode(', ', array_values(array_unique(array_filter(array_column($links, 'wo_number'))))),
            'deskripsi' => $a['deskripsi'] ?? '', 'dpp' => (float) $a['pembelian'], 'ppn' => $ppn, 'pph23' => $pph23,
            'total' => (float) $a['pembelian'] + $ppn, 'terbayar' => (float) $a['terbayar'], 'sisa' => round($sisa, 2),
        ];
    }

    $prs = $pdo->query("SELECT p.pr_number, MAX(w.wo_number) AS wo_number, MAX(p.po_number) AS po_number
        FROM pr_items p LEFT JOIN work_orders w ON w.id = p.wo_id WHERE p.pr_number <> ''
        GROUP BY p.pr_number ORDER BY p.pr_number DESC")->fetchAll();
    $wos = $pdo->query("SELECT w.wo_number, w.po_no, c.nama AS customer FROM work_orders w
        LEFT JOIN customers c ON c.id = w.customer_id ORDER BY w.wo_number DESC")->fetchAll();
    $divisi = [];
    try {
        $divisi = $pdo->query("SELECT DISTINCT divisi FROM users WHERE COALESCE(divisi, '') <> '' ORDER BY divisi")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) { /* opsional */ }

    json_success([
        'customers' => $customers, 'suppliers' => $suppliers, 'ar' => $arOut, 'ap' => $apOut,
        'pr' => $prs, 'wo' => $wos, 'divisi' => $divisi,
        'me' => ['nama' => $user['full_name'] ?? ($user['username'] ?? ''), 'divisi' => $user['divisi'] ?? ''],
        'categories' => ACC_CATEGORIES,
    ]);
}

// =====================================================================
// GET action=audit : log aktivitas modul Accounting
// =====================================================================
if ($method === 'GET' && $action === 'audit') {
    $rows = $pdo->query("SELECT l.id, l.created_at, l.module, l.action, l.detail, COALESCE(u.full_name, u.username, '-') AS operator
        FROM activity_log l LEFT JOIN users u ON u.id = l.user_id
        WHERE l.module IN ('acc_journals', 'acc_coa') ORDER BY l.id DESC LIMIT 1000")->fetchAll();
    json_success($rows);
}

// =====================================================================
// MASTER NO AKUN (COA)
// =====================================================================
if ($resource === 'coa') {
    $readCoa = function () {
        $b = get_json_input();
        $kode = acc_txt(arr_val($b, 'kode', ''), 20);
        $nama = acc_txt(arr_val($b, 'nama', ''), 150);
        $kat = acc_txt(arr_val($b, 'kategori', ''), 50);
        $normal = arr_val($b, 'normal', 'Debit') === 'Kredit' ? 'Kredit' : 'Debit';
        if ($kode === '' || $nama === '') json_error('No Akun dan Nama Akun wajib diisi.', 422);
        if (!in_array($kat, ACC_CATEGORIES, true)) json_error('Kategori laporan tidak valid.', 422);
        return ['kode' => $kode, 'nama' => $nama, 'kategori' => $kat, 'normal' => $normal];
    };
    $find = function (int $id) use ($pdo) {
        $q = $pdo->prepare('SELECT * FROM acc_coa WHERE id = :id');
        $q->execute([':id' => $id]);
        return $q->fetch() ?: json_error('Akun tidak ditemukan.', 404);
    };
    switch ($method) {
        case 'GET':
            json_success($pdo->query('SELECT c.id, c.kode, c.nama, c.kategori, c.normal,
                (SELECT COUNT(*) FROM acc_journal_lines l WHERE l.no_akun = c.kode) AS dipakai
                FROM acc_coa c ORDER BY c.kode')->fetchAll());
            break;
        case 'POST':
            $d = $readCoa();
            try {
                $pdo->prepare('INSERT INTO acc_coa (kode, nama, kategori, normal) VALUES (:k, :n, :c, :o)')
                    ->execute([':k' => $d['kode'], ':n' => $d['nama'], ':c' => $d['kategori'], ':o' => $d['normal']]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') json_error("No Akun {$d['kode']} sudah ada.", 409);
                throw $e;
            }
            $id = (int) $pdo->lastInsertId();
            log_activity('create', 'acc_coa', $id, "Akun {$d['kode']} {$d['nama']} ({$d['kategori']}, normal {$d['normal']})");
            json_success(['id' => $id], "Akun {$d['kode']} ditambahkan.");
            break;
        case 'PUT':
            $old = $find((int) ($_GET['id'] ?? 0));
            $d = $readCoa();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE acc_coa SET kode = :k, nama = :n, kategori = :c, normal = :o WHERE id = :id')
                    ->execute([':k' => $d['kode'], ':n' => $d['nama'], ':c' => $d['kategori'], ':o' => $d['normal'], ':id' => $old['id']]);
                $moved = 0;
                if ($d['kode'] !== $old['kode']) {
                    $u = $pdo->prepare('UPDATE acc_journal_lines SET no_akun = :new WHERE no_akun = :old');
                    $u->execute([':new' => $d['kode'], ':old' => $old['kode']]);
                    $moved = $u->rowCount();
                }
                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                if ($e->getCode() === '23000') json_error("No Akun {$d['kode']} sudah dipakai akun lain.", 409);
                throw $e;
            }
            log_activity('update', 'acc_coa', (int) $old['id'], "Akun {$old['kode']} {$old['nama']} -> {$d['kode']} {$d['nama']} ({$d['kategori']}, normal {$d['normal']})"
                . ($moved ? " · $moved baris jurnal ikut diperbarui" : ''));
            json_success(['id' => (int) $old['id']], "Akun {$d['kode']} diperbarui.");
            break;
        case 'DELETE':
            $row = $find((int) ($_GET['id'] ?? 0));
            $q = $pdo->prepare('SELECT COUNT(*) FROM acc_journal_lines WHERE no_akun = :k');
            $q->execute([':k' => $row['kode']]);
            if ((int) $q->fetchColumn() > 0) json_error("Akun {$row['kode']} sudah dipakai di jurnal, tidak bisa dihapus.", 409);
            $pdo->prepare('DELETE FROM acc_coa WHERE id = :id')->execute([':id' => $row['id']]);
            log_activity('delete', 'acc_coa', (int) $row['id'], "Akun {$row['kode']} {$row['nama']}");
            json_success([], "Akun {$row['kode']} dihapus.");
            break;
        default:
            json_error('Method tidak didukung', 405);
    }
    exit;
}

// =====================================================================
// JURNAL UMUM (voucher + baris)
// =====================================================================
/** Validasi & normalisasi input voucher. */
function acc_read_voucher(PDO $pdo): array
{
    $b = get_json_input();
    $tanggal = acc_date(arr_val($b, 'tanggal'));
    $lines = arr_val($b, 'lines', []);
    if (!is_array($lines) || !$lines) json_error('Isi minimal 2 baris jurnal.', 422);
    $codes = array_flip($pdo->query('SELECT kode FROM acc_coa')->fetchAll(PDO::FETCH_COLUMN));
    $out = [];
    $td = $tk = 0.0;
    foreach (array_values($lines) as $i => $l) {
        if (!is_array($l)) continue;
        $akun = acc_txt($l['no_akun'] ?? '', 20);
        if ($akun === '') continue;
        if (!isset($codes[$akun])) json_error('Baris ' . ($i + 1) . ": No Akun $akun tidak ada di Master COA.", 422);
        $qty = to_float($l['qty'] ?? 1);
        $harga = to_float($l['harga'] ?? 0);
        $posisi = ($l['posisi'] ?? 'D') === 'K' ? 'K' : 'D';
        $nilai = round(($qty ?: 1) * $harga, 2);
        if ($nilai <= 0) json_error('Baris ' . ($i + 1) . ': nilai (Qty x Harga) harus lebih dari 0.', 422);
        $debit = $posisi === 'D' ? $nilai : 0.0;
        $kredit = $posisi === 'K' ? $nilai : 0.0;
        $td += $debit;
        $tk += $kredit;
        $out[] = [
            'no_akun' => $akun, 'deskripsi' => acc_txt($l['deskripsi'] ?? '', 255), 'qty' => $qty ?: 1,
            'satuan' => acc_txt($l['satuan'] ?? '', 30), 'harga' => $harga, 'posisi' => $posisi,
            'debit' => $debit, 'kredit' => $kredit,
            'customer' => acc_txt($l['customer'] ?? '', 150), 'supplier' => acc_txt($l['supplier'] ?? '', 150),
            'no_invoice' => acc_txt($l['no_invoice'] ?? '', 100), 'no_po' => acc_txt($l['no_po'] ?? '', 100),
            'no_pr' => acc_txt($l['no_pr'] ?? '', 255), 'no_wo' => acc_txt($l['no_wo'] ?? '', 255),
        ];
    }
    if (count($out) < 2) json_error('Jurnal double-entry minimal 2 baris (Debit & Kredit).', 422);
    if (abs($td - $tk) > 0.005) {
        json_error('Jurnal belum seimbang: Debit ' . number_format($td, 0, ',', '.') . ' vs Kredit ' . number_format($tk, 0, ',', '.') . '.', 422);
    }
    return [
        'tanggal' => $tanggal,
        'no_transaksi' => acc_txt(arr_val($b, 'no_transaksi', ''), 30),
        'divisi' => acc_txt(arr_val($b, 'divisi', ''), 100),
        'user_nama' => acc_txt(arr_val($b, 'user_nama', ''), 100),
        'keterangan' => acc_txt(arr_val($b, 'keterangan', ''), 255),
        'lines' => $out, 'total' => $td,
    ];
}
function acc_save_lines(PDO $pdo, int $jid, array $lines): void
{
    $pdo->prepare('DELETE FROM acc_journal_lines WHERE journal_id = :j')->execute([':j' => $jid]);
    $ins = $pdo->prepare('INSERT INTO acc_journal_lines (journal_id, line_no, no_akun, deskripsi, qty, satuan, harga, posisi, debit, kredit,
            customer, supplier, no_invoice, no_po, no_pr, no_wo)
        VALUES (:j, :n, :a, :d, :q, :s, :h, :p, :db, :kr, :c, :sp, :inv, :po, :pr, :wo)');
    foreach ($lines as $i => $l) {
        $ins->execute([
            ':j' => $jid, ':n' => $i + 1, ':a' => $l['no_akun'], ':d' => $l['deskripsi'], ':q' => $l['qty'], ':s' => $l['satuan'],
            ':h' => $l['harga'], ':p' => $l['posisi'], ':db' => $l['debit'], ':kr' => $l['kredit'], ':c' => $l['customer'],
            ':sp' => $l['supplier'], ':inv' => $l['no_invoice'], ':po' => $l['no_po'], ':pr' => $l['no_pr'], ':wo' => $l['no_wo'],
        ]);
    }
}
function acc_detail(array $d): string
{
    $inv = array_values(array_unique(array_filter(array_column($d['lines'], 'no_invoice'))));
    return "Tgl {$d['tanggal']} · " . count($d['lines']) . ' baris · Rp ' . number_format($d['total'], 0, ',', '.')
        . ($inv ? ' · Invoice ' . implode(', ', $inv) : '') . ($d['keterangan'] !== '' ? " · {$d['keterangan']}" : '');
}

switch ($method) {
    case 'GET':
        if ($action === 'next_no') {
            json_success(['no_transaksi' => accounting_next_no($pdo, acc_date($_GET['tanggal'] ?? date('Y-m-d')))]);
        }
        $rows = $pdo->query('SELECT l.id, l.journal_id, l.line_no, l.no_akun, l.deskripsi, l.qty, l.satuan, l.harga, l.posisi, l.debit, l.kredit,
                l.customer, l.supplier, l.no_invoice, l.no_po, l.no_pr, l.no_wo,
                j.no_transaksi, j.tanggal, j.divisi, j.user_nama, j.keterangan
            FROM acc_journal_lines l JOIN acc_journals j ON j.id = l.journal_id
            ORDER BY j.tanggal, j.no_transaksi, l.line_no')->fetchAll();
        foreach ($rows as &$r) {
            foreach (['qty', 'harga', 'debit', 'kredit'] as $k) $r[$k] = (float) $r[$k];
            foreach (['id', 'journal_id', 'line_no'] as $k) $r[$k] = (int) $r[$k];
        }
        unset($r);
        json_success($rows);
        break;

    case 'POST':
    case 'PUT':
        $d = acc_read_voucher($pdo);
        $id = $method === 'PUT' ? (int) ($_GET['id'] ?? 0) : 0;
        $old = null;
        if ($id) {
            $q = $pdo->prepare('SELECT * FROM acc_journals WHERE id = :id');
            $q->execute([':id' => $id]);
            $old = $q->fetch() ?: json_error('Voucher jurnal tidak ditemukan.', 404);
        }
        if ($d['no_transaksi'] === '') $d['no_transaksi'] = $old['no_transaksi'] ?? accounting_next_no($pdo, $d['tanggal']);
        $pdo->beginTransaction();
        try {
            if ($old) {
                $pdo->prepare('UPDATE acc_journals SET no_transaksi = :no, tanggal = :t, divisi = :dv, user_nama = :u, keterangan = :k, updated_by = :by WHERE id = :id')
                    ->execute([':no' => $d['no_transaksi'], ':t' => $d['tanggal'], ':dv' => $d['divisi'], ':u' => $d['user_nama'],
                        ':k' => $d['keterangan'], ':by' => $user['id'] ?? null, ':id' => $id]);
            } else {
                $pdo->prepare('INSERT INTO acc_journals (no_transaksi, tanggal, divisi, user_nama, keterangan, created_by) VALUES (:no, :t, :dv, :u, :k, :by)')
                    ->execute([':no' => $d['no_transaksi'], ':t' => $d['tanggal'], ':dv' => $d['divisi'], ':u' => $d['user_nama'],
                        ':k' => $d['keterangan'], ':by' => $user['id'] ?? null]);
                $id = (int) $pdo->lastInsertId();
            }
            acc_save_lines($pdo, $id, $d['lines']);
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($e->getCode() === '23000') json_error("No Transaksi {$d['no_transaksi']} sudah dipakai voucher lain.", 409);
            throw $e;
        }
        log_activity($old ? 'update' : 'create', 'acc_journals', $id, acc_detail($d));
        json_success(['id' => $id, 'no_transaksi' => $d['no_transaksi']], "Jurnal {$d['no_transaksi']} berhasil " . ($old ? 'diperbarui.' : 'disimpan.'));
        break;

    case 'DELETE':
        $ids = isset($_GET['id']) ? [(int) $_GET['id']] : array_map('intval', explode(',', (string) ($_GET['ids'] ?? '')));
        $ids = array_values(array_filter($ids));
        if (!$ids) json_error('Pilih voucher jurnal yang akan dihapus.', 422);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $q = $pdo->prepare("SELECT id, no_transaksi FROM acc_journals WHERE id IN ($ph)");
        $q->execute($ids);
        $rows = $q->fetchAll();
        if (!$rows) json_error('Voucher jurnal tidak ditemukan.', 404);
        $pdo->prepare("DELETE FROM acc_journals WHERE id IN ($ph)")->execute($ids);
        foreach ($rows as $r) log_activity('delete', 'acc_journals', (int) $r['id'], 'Voucher jurnal & semua barisnya dihapus');
        json_success([], count($rows) . ' voucher jurnal dihapus.');
        break;

    default:
        json_error('Method tidak didukung', 405);
}
