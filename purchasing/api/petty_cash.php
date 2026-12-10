<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/petty_cash.php';

/**
 * API Petty Cash.
 *   ?book=fin : Finance -> Petty Cash           (menu 'pettycash')
 *   ?book=pur : Purchasing -> Petty Cash Purch. (menu 'pcpur')
 *   &resource=entries (default) | accounts (akun biaya) | users (master user / pemohon)
 *   GET &action=next_no&tanggal=YYYY-MM-DD : No Surat berikutnya
 *   PUT &action=status (pur) : ubah status ON PROCESS / DONE
 * Hapus: hanya Admin (aturan global DELETE). Semua perubahan dicatat di log aktivitas.
 */
$book = ($_GET['book'] ?? '') === 'pur' ? 'pur' : 'fin';
$menu = $book === 'pur' ? 'pcpur' : 'pettycash';
// Baca: menu Petty Cash atau izin Report Petty Cash (report read-only). Ubah: menu Petty Cash.
$user = require_perm([$menu, $book === 'pur' ? 'rpt_pcpur' : 'rpt_pettycash'], [$menu]);
$resource = in_array($_GET['resource'] ?? '', ['accounts', 'users'], true) ? $_GET['resource'] : 'entries';
$action = $_GET['action'] ?? '';
$method = http_method();
$pdo = db();
petty_cash_ensure($pdo);
$table = $book === 'pur' ? 'petty_cash_pur' : 'petty_cash_fin';
$label = $book === 'pur' ? 'Petty Cash Purchasing' : 'Petty Cash';
$logModule = $table;

function pc_money($v): float
{
    // Terima angka atau teks "Rp 1.250.000" / "-50.000".
    if (is_numeric($v)) return round((float) $v, 2);
    $s = trim((string) $v);
    $neg = str_starts_with($s, '-');
    $d = preg_replace('/[^0-9]/', '', $s);
    return $d === '' ? 0.0 : ($neg ? -1 : 1) * (float) $d;
}
function pc_date($v, bool $required = true): ?string
{
    $s = trim((string) ($v ?? ''));
    if ($s === '') {
        if ($required) json_error('Tanggal wajib diisi.', 422);
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) json_error('Format tanggal tidak valid.', 422);
    return $s;
}

// =====================================================================
// MASTER: AKUN BIAYA (resource=accounts) & USER / PEMOHON (resource=users)
// Tambah & ubah nama: izin Ubah menu Petty Cash. Hapus: Admin (aturan global DELETE).
// Ubah nama ikut memperbarui transaksi yang memakai nama lama.
// =====================================================================
if (isset(PC_MASTERS[$resource])) {
    [$mTable, $mCol, $mLabel] = PC_MASTERS[$resource];
    $mFind = function (int $id) use ($pdo, $mTable, $book, $mLabel) {
        $q = $pdo->prepare("SELECT id, nama FROM `$mTable` WHERE id = :id AND book = :b");
        $q->execute([':id' => $id, ':b' => $book]);
        return $q->fetch() ?: json_error("$mLabel tidak ditemukan.", 404);
    };
    $mName = function () {
        $nama = mb_substr(clean_str(arr_val(get_json_input(), 'nama', '')), 0, 100);
        if ($nama === '') json_error('Nama wajib diisi.', 422);
        return $nama;
    };
    switch ($method) {
        case 'GET':
            $q = $pdo->prepare("SELECT m.id, m.nama, (SELECT COUNT(*) FROM `$table` t WHERE t.`$mCol` = m.nama) AS dipakai
                                FROM `$mTable` m WHERE m.book = :b ORDER BY m.nama");
            $q->execute([':b' => $book]);
            json_success($q->fetchAll());
            break;
        case 'POST':
            $nama = $mName();
            try {
                $pdo->prepare("INSERT INTO `$mTable` (book, nama) VALUES (:b, :n)")->execute([':b' => $book, ':n' => $nama]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') json_error("$mLabel \"$nama\" sudah ada.", 409);
                throw $e;
            }
            $id = (int) $pdo->lastInsertId();
            log_activity('create', $mTable, $id, "$label - $mLabel $nama");
            json_success(['id' => $id, 'nama' => $nama], "$mLabel \"$nama\" ditambahkan.");
            break;
        case 'PUT':
            $b = get_json_input();
            $old = $mFind(to_int_or_null(arr_val($b, 'id')) ?: json_error('ID wajib diisi.', 422));
            $nama = $mName();
            if ($nama === $old['nama']) json_success(['id' => (int) $old['id'], 'nama' => $nama], 'Tidak ada perubahan.');
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE `$mTable` SET nama = :n WHERE id = :id")->execute([':n' => $nama, ':id' => $old['id']]);
                $u = $pdo->prepare("UPDATE `$table` SET `$mCol` = :n WHERE `$mCol` = :o");
                $u->execute([':n' => $nama, ':o' => $old['nama']]);
                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                if ($e->getCode() === '23000') json_error("$mLabel \"$nama\" sudah ada.", 409);
                throw $e;
            }
            log_activity('update', $mTable, (int) $old['id'], "$label - $mLabel \"{$old['nama']}\" -> \"$nama\" ({$u->rowCount()} transaksi ikut diperbarui)");
            json_success(['id' => (int) $old['id'], 'nama' => $nama], "$mLabel diubah menjadi \"$nama\" ({$u->rowCount()} transaksi ikut diperbarui).");
            break;
        case 'DELETE':
            $row = $mFind(to_int_or_null($_GET['id'] ?? null) ?: json_error('ID wajib diisi.', 422));
            $pdo->prepare("DELETE FROM `$mTable` WHERE id = :id")->execute([':id' => $row['id']]);
            log_activity('delete', $mTable, (int) $row['id'], "$label - $mLabel {$row['nama']}");
            json_success([], "$mLabel \"{$row['nama']}\" dihapus dari pilihan (transaksi lama tetap memakai nama ini).");
            break;
        default:
            json_error('Method tidak didukung.', 405);
    }
}

// =====================================================================
// TRANSAKSI
// =====================================================================
/** Baca & validasi input transaksi sesuai buku. */
function pc_input(PDO $pdo, string $book, array $b): array
{
    $tanggal = pc_date(arr_val($b, 'tanggal'));
    $aktivitas = trim((string) arr_val($b, 'aktivitas', ''));
    if ($aktivitas === '') json_error('Aktivitas / deskripsi wajib diisi.', 422);
    $user = mb_substr(clean_str(arr_val($b, 'user_nama', '')), 0, 100);
    if ($user === '') json_error('User / pemohon wajib diisi.', 422);
    $akun = mb_substr(clean_str(arr_val($b, 'akun_biaya', '')), 0, 100);
    if ($akun === '') json_error('Akun biaya wajib dipilih.', 422);
    $d = [
        'tanggal' => $tanggal, 'no_surat' => mb_substr(strtoupper(clean_str(arr_val($b, 'no_surat', ''))), 0, 30),
        'akun_biaya' => $akun, 'aktivitas' => mb_substr($aktivitas, 0, 5000), 'user_nama' => $user,
        'supplier' => mb_substr(clean_str(arr_val($b, 'supplier', '')), 0, 150),
    ];
    if ($book === 'pur') {
        $d['status'] = arr_val($b, 'status') === 'DONE' ? 'DONE' : 'ON PROCESS';
        $d['reload'] = max(0, pc_money(arr_val($b, 'reload', 0)));
        $d['pembelian'] = max(0, pc_money(arr_val($b, 'pembelian', 0)));
        if ($d['reload'] <= 0 && $d['pembelian'] <= 0) json_error('Isi Dana Reload (debit) atau Pembelian (kredit).', 422);
        // 1 transaksi bisa untuk beberapa WO (wo_ids). wo_id = WO pertama (kompatibel data lama).
        $raw = arr_val($b, 'wo_ids', []);
        if (!is_array($raw)) $raw = explode(',', (string) $raw);
        $ids = array_values(array_unique(array_filter(array_map('intval', $raw))));
        if (count($ids) > 50) json_error('Maksimal 50 WO per transaksi.', 422);
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $q = $pdo->prepare("SELECT id FROM work_orders WHERE id IN ($ph)");
            $q->execute($ids);
            $ok = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
            $ids = array_values(array_filter($ids, fn($i) => in_array($i, $ok, true)));
        }
        $d['wo_id'] = $ids[0] ?? null;
        $d['wo_ids'] = implode(',', $ids);
        $d['wo_text'] = mb_substr(strtoupper(clean_str(arr_val($b, 'wo_text', ''))), 0, 60);
    } else {
        foreach (['dana_reload', 'pengajuan_bop', 'nilai_bop'] as $k) $d[$k] = max(0, pc_money(arr_val($b, $k, 0)));
        $d['rembes_refund'] = pc_money(arr_val($b, 'rembes_refund', 0));
        if ($d['dana_reload'] <= 0 && $d['pengajuan_bop'] <= 0 && $d['nilai_bop'] <= 0 && $d['rembes_refund'] == 0) {
            json_error('Isi minimal salah satu nominal: Dana Reload, Pengajuan BOP, Nilai BOP atau Rembes/Refund.', 422);
        }
        $d['kendaraan'] = mb_substr(clean_str(arr_val($b, 'kendaraan', '')), 0, 100);
        $d['no_kendaraan'] = mb_substr(strtoupper(clean_str(arr_val($b, 'no_kendaraan', ''))), 0, 30);
        $d['tgl_rembes'] = pc_date(arr_val($b, 'tgl_rembes'), false);
    }
    return $d;
}

function pc_detail(string $book, array $d): string
{
    $rp = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    return $book === 'pur'
        ? "{$d['no_surat']} · {$d['status']} · {$d['akun_biaya']} · reload {$rp($d['reload'])} · pembelian {$rp($d['pembelian'])}"
        : "{$d['no_surat']} · {$d['akun_biaya']} · reload {$rp($d['dana_reload'])} · pengajuan {$rp($d['pengajuan_bop'])} · BOP {$rp($d['nilai_bop'])} · rembes {$rp($d['rembes_refund'])}";
}

switch ($method) {
    case 'GET':
        if ($action === 'next_no') {
            json_success(['no_surat' => petty_cash_next_no($pdo, $book, pc_date($_GET['tanggal'] ?? date('Y-m-d')))]);
        }
        $sql = $book === 'pur'
            ? "SELECT p.*, w.wo_number, u.full_name AS created_by_nama FROM petty_cash_pur p
               LEFT JOIN work_orders w ON w.id = p.wo_id LEFT JOIN users u ON u.id = p.created_by ORDER BY p.tanggal, p.id"
            : "SELECT p.*, u.full_name AS created_by_nama FROM petty_cash_fin p LEFT JOIN users u ON u.id = p.created_by ORDER BY p.tanggal, p.id";
        $rows = $pdo->query($sql)->fetchAll();
        if ($book === 'pur') {
            // No WO untuk daftar wo_ids (multi WO).
            $woNo = array_column($pdo->query('SELECT id, wo_number FROM work_orders')->fetchAll(), 'wo_number', 'id');
            foreach ($rows as &$r) {
                $ids = array_filter(array_map('intval', explode(',', (string) ($r['wo_ids'] ?: $r['wo_id']))));
                $r['wo_ids'] = array_values($ids);
                $r['wo_numbers'] = implode(', ', array_filter(array_map(fn($i) => $woNo[$i] ?? null, $ids)));
            }
            unset($r);
        }
        json_success($rows);
        break;

    case 'PUT':
        if ($action === 'status' && $book === 'pur') {
            $b = get_json_input();
            $id = to_int_or_null(arr_val($b, 'id')) ?: json_error('ID wajib diisi.', 422);
            $st = arr_val($b, 'status') === 'DONE' ? 'DONE' : 'ON PROCESS';
            $q = $pdo->prepare('SELECT no_surat, status FROM petty_cash_pur WHERE id = :id');
            $q->execute([':id' => $id]);
            $row = $q->fetch() ?: json_error('Transaksi tidak ditemukan.', 404);
            $pdo->prepare('UPDATE petty_cash_pur SET status = :s, updated_by = :u WHERE id = :id')->execute([':s' => $st, ':u' => $user['id'] ?? null, ':id' => $id]);
            log_activity('update', $logModule, $id, "{$row['no_surat']} status {$row['status']} -> $st");
            json_success(['id' => $id, 'status' => $st], "Status {$row['no_surat']} -> $st.");
        }
        // lanjut: simpan perubahan transaksi
    case 'POST':
        $b = get_json_input();
        $id = $method === 'PUT' ? (to_int_or_null(arr_val($b, 'id')) ?: json_error('ID wajib diisi.', 422)) : null;
        $old = null;
        if ($id) {
            $q = $pdo->prepare("SELECT * FROM `$table` WHERE id = :id");
            $q->execute([':id' => $id]);
            $old = $q->fetch() ?: json_error('Transaksi tidak ditemukan.', 404);
        }
        $d = pc_input($pdo, $book, $b);
        if ($d['no_surat'] === '') $d['no_surat'] = $old ? $old['no_surat'] : petty_cash_next_no($pdo, $book, $d['tanggal']);
        // Akun biaya / user baru otomatis masuk daftar master.
        $pdo->prepare('INSERT IGNORE INTO petty_cash_accounts (book, nama) VALUES (:b, :n)')->execute([':b' => $book, ':n' => $d['akun_biaya']]);
        $pdo->prepare('INSERT IGNORE INTO petty_cash_users (book, nama) VALUES (:b, :n)')->execute([':b' => $book, ':n' => $d['user_nama']]);
        $cols = array_keys($d);
        try {
            if ($old) {
                $set = implode(', ', array_map(fn($c) => "`$c` = :$c", $cols));
                $params = array_combine(array_map(fn($c) => ":$c", $cols), array_values($d)) + [':id' => $id, ':ub' => $user['id'] ?? null];
                $pdo->prepare("UPDATE `$table` SET $set, updated_by = :ub WHERE id = :id")->execute($params);
            } else {
                $params = array_combine(array_map(fn($c) => ":$c", $cols), array_values($d)) + [':cb' => $user['id'] ?? null];
                $pdo->prepare("INSERT INTO `$table` (`" . implode('`, `', $cols) . "`, created_by) VALUES (:" . implode(', :', $cols) . ", :cb)")->execute($params);
                $id = (int) $pdo->lastInsertId();
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') json_error("No Surat {$d['no_surat']} sudah dipakai transaksi lain.", 409);
            throw $e;
        }
        log_activity($old ? 'update' : 'create', $logModule, $id, pc_detail($book, $d));
        json_success(['id' => $id, 'no_surat' => $d['no_surat']], "Transaksi {$d['no_surat']} berhasil " . ($old ? 'diperbarui.' : 'disimpan.'));
        break;

    case 'DELETE':
        $id = to_int_or_null($_GET['id'] ?? null) ?: json_error('ID wajib diisi.', 422);
        $q = $pdo->prepare("SELECT * FROM `$table` WHERE id = :id");
        $q->execute([':id' => $id]);
        $row = $q->fetch() ?: json_error('Transaksi tidak ditemukan.', 404);
        $pdo->prepare("DELETE FROM `$table` WHERE id = :id")->execute([':id' => $id]);
        log_activity('delete', $logModule, $id, pc_detail($book, $row));
        json_success([], "Transaksi {$row['no_surat']} dihapus.");
        break;

    default:
        json_error('Method tidak didukung.', 405);
}
