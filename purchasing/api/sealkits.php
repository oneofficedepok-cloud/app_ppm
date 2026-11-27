<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/sealkit.php';

/**
 * API modul SEAL MASTER.
 *   ?resource=kits     : Master Seal Kit (baca: semua user login - dipakai form WO/PR; ubah: menu Seal Master)
 *   ?resource=prs      : PR Seal Kit     (baca: Add PR Seal / Report; ubah: Add PR Seal; ubah status: juga Report)
 *   ?resource=products : Master Produk   (baca: semua user login; ubah: menu Master Produk Seal)
 * Hapus data: hanya Admin (aturan global DELETE di includes/auth.php).
 */
$resource = $_GET['resource'] ?? 'kits';
$action = $_GET['action'] ?? '';
$method = http_method();

if ($resource === 'prs') {
    $user = ($method === 'PUT' && $action === 'status') ? require_edit(['sealpr', 'sealrpt']) : require_perm(['sealpr', 'sealrpt'], ['sealpr']);
} elseif ($resource === 'products') {
    $user = require_perm(null, ['sealprod']);
} else {
    $resource = 'kits';
    $user = require_perm(null, ['sealkit']);
}

$pdo = db();
ensure_customer_kode($pdo);
sealkit_ensure($pdo);
$canPrice = can_see_nilai_po($user);

function seal_customer(PDO $pdo, ?int $id): ?array
{
    if (!$id) return null;
    $q = $pdo->prepare('SELECT id, kode, nama FROM customers WHERE id = :id');
    $q->execute([':id' => $id]);
    return $q->fetch() ?: null;
}

function seal_valid_date($v): string
{
    $d = (string) ($v ?: date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) json_error('Tanggal tidak valid.', 422);
    return $d;
}

function sealkit_save_items(PDO $pdo, int $id, array $items): void
{
    $pdo->prepare('DELETE FROM sealkit_items WHERE sealkit_id = :id')->execute([':id' => $id]);
    $ins = $pdo->prepare(
        'INSERT INTO sealkit_items (sealkit_id, urut, part_name, part_type, material, dimension, qty, unit, harga, keterangan, remark)
         VALUES (:sk, :urut, :p, :t, :m, :d, :q, :u, :h, :k, :r)'
    );
    foreach (array_values($items) as $i => $it) {
        $ins->execute([':sk' => $id, ':urut' => $i + 1, ':p' => $it['product'], ':t' => $it['type'], ':m' => $it['material'],
            ':d' => $it['dimensi'], ':q' => $it['qty'], ':u' => $it['satuan'], ':h' => $it['harga'], ':k' => $it['keterangan'], ':r' => $it['remark']]);
    }
}

function seal_pr_save_items(PDO $pdo, int $id, array $items): void
{
    $pdo->prepare('DELETE FROM seal_pr_items WHERE seal_pr_id = :id')->execute([':id' => $id]);
    $ins = $pdo->prepare(
        'INSERT INTO seal_pr_items (seal_pr_id, urut, product, type, material, dimensi, qty, satuan, harga, keterangan, remark)
         VALUES (:pr, :urut, :p, :t, :m, :d, :q, :s, :h, :k, :r)'
    );
    foreach (array_values($items) as $i => $it) {
        $ins->execute([':pr' => $id, ':urut' => $i + 1, ':p' => $it['product'], ':t' => $it['type'], ':m' => $it['material'],
            ':d' => $it['dimensi'], ':q' => $it['qty'], ':s' => $it['satuan'], ':h' => $it['harga'], ':k' => $it['keterangan'], ':r' => $it['remark']]);
    }
}

function seal_pr_items_of(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT product, type, material, dimensi, qty, satuan, harga, keterangan, remark FROM seal_pr_items WHERE seal_pr_id = :id ORDER BY urut, id');
    $q->execute([':id' => $id]);
    return $q->fetchAll();
}

function seal_items_total(array $items): float
{
    return round(array_sum(array_map(fn($i) => (float) $i['qty'] * (float) $i['harga'], $items)), 2);
}

// =====================================================================
// MASTER SEAL KIT
// =====================================================================
if ($resource === 'kits') {
    switch ($method) {
        case 'GET':
            if ($action === 'next_number') {
                // Pratinjau nomor di form (nomor final dibuat server saat simpan).
                $type = isset(SEALKIT_TYPES[$_GET['type'] ?? '']) ? $_GET['type'] : 'H';
                $year = preg_match('/^\d{4}$/', (string) ($_GET['year'] ?? '')) ? $_GET['year'] : date('Y');
                $rev = preg_match('/^\d{1,2}$/', (string) ($_GET['revisi'] ?? '')) ? str_pad($_GET['revisi'], 2, '0', STR_PAD_LEFT) : '00';
                $seq = (int) ($_GET['seq'] ?? 0) ?: (int) $pdo->query('SELECT COALESCE(MAX(seq_no), 0) + 1 FROM sealkits')->fetchColumn();
                $cust = seal_customer($pdo, to_int_or_null($_GET['customer_id'] ?? null));
                json_success(['sealkit_no' => sealkit_format_no($seq, (string) ($cust['kode'] ?? ''), $type, $year, $rev), 'seq_no' => $seq,
                    'next_revisi' => !empty($_GET['seq']) ? sealkit_next_revisi($pdo, $seq) : null]);
            }
            json_success(sealkit_list($pdo, $canPrice));
            break;

        case 'POST':
        case 'PUT':
            $b = get_json_input();
            $id = $method === 'PUT' ? to_int_or_null(arr_val($b, 'id')) : null;
            $old = null;
            if ($method === 'PUT') {
                if (!$id) json_error('ID Master Seal Kit wajib diisi.', 422);
                $q = $pdo->prepare('SELECT * FROM sealkits WHERE id = :id');
                $q->execute([':id' => $id]);
                $old = $q->fetch() ?: json_error('Master Seal Kit tidak ditemukan.', 404);
            }
            $type = strtoupper((string) arr_val($b, 'cyl_type', ''));
            if (!isset(SEALKIT_TYPES[$type])) json_error('Pilih Type: H (Hydraulic), P (Pneumatic) atau O (Other).', 422);
            $cust = seal_customer($pdo, to_int_or_null(arr_val($b, 'customer_id')));
            if (!$cust) json_error('Customer (Kode) wajib dipilih.', 422);
            if (trim((string) $cust['kode']) === '') json_error("Customer {$cust['nama']} belum punya Kode Customer. Isi dulu di Master Data -> Customer.", 422);
            $cyl = mb_substr(clean_str(arr_val($b, 'cylinder_name', '')), 0, 200);
            if ($cyl === '') json_error('Cylinder Name wajib diisi.', 422);
            $tgl = seal_valid_date(arr_val($b, 'tanggal'));
            $revIn = (string) arr_val($b, 'revisi', '');
            if ($revIn !== '' && !preg_match('/^\d{1,2}$/', $revIn)) json_error('Revisi harus 2 digit angka (00 - 99).', 422);
            $items = seal_items_input(arr_val($b, 'items', []), $canPrice);

            // Revisi baru dari sealkit lain: nomor urut sama, revisi +1.
            $src = null;
            if (!$old && ($srcId = to_int_or_null(arr_val($b, 'revisi_of')))) {
                $q = $pdo->prepare('SELECT * FROM sealkits WHERE id = :id');
                $q->execute([':id' => $srcId]);
                $src = $q->fetch() ?: json_error('Master Seal Kit sumber revisi tidak ditemukan.', 404);
            }
            if (!$canPrice) {
                $ref = $old ? sealkit_items_of($pdo, $id) : ($src ? sealkit_items_of($pdo, (int) $src['id']) : []);
                $items = seal_keep_prices($items, $ref);
            }

            $pdo->beginTransaction();
            try {
                if ($old) {
                    $seq = (int) $old['seq_no'];
                    $rev = $revIn !== '' ? str_pad($revIn, 2, '0', STR_PAD_LEFT) : $old['revisi'];
                } elseif ($src) {
                    $seq = (int) $src['seq_no'];
                    $rev = $revIn !== '' ? str_pad($revIn, 2, '0', STR_PAD_LEFT) : sealkit_next_revisi($pdo, $seq);
                } else {
                    $seq = (int) $pdo->query('SELECT COALESCE(MAX(seq_no), 0) + 1 FROM sealkits FOR UPDATE')->fetchColumn();
                    $rev = $revIn !== '' ? str_pad($revIn, 2, '0', STR_PAD_LEFT) : '00';
                }
                $no = sealkit_format_no($seq, (string) $cust['kode'], $type, substr($tgl, 0, 4), $rev);
                $params = [':no' => $no, ':seq' => $seq, ':rev' => $rev, ':t' => $type, ':c' => $cust['id'], ':tgl' => $tgl,
                    ':cyl' => $cyl, ':cat' => mb_substr(trim((string) arr_val($b, 'catatan', '')), 0, 2000)];
                if ($old) {
                    $pdo->prepare('UPDATE sealkits SET sealkit_no = :no, seq_no = :seq, revisi = :rev, cyl_type = :t, customer_id = :c,
                                   tanggal = :tgl, cylinder_name = :cyl, catatan = :cat WHERE id = :id')->execute($params + [':id' => $id]);
                } else {
                    $pdo->prepare('INSERT INTO sealkits (sealkit_no, seq_no, revisi, cyl_type, customer_id, tanggal, cylinder_name, catatan, created_by)
                                   VALUES (:no, :seq, :rev, :t, :c, :tgl, :cyl, :cat, :by)')->execute($params + [':by' => $user['id'] ?? null]);
                    $id = (int) $pdo->lastInsertId();
                }
                sealkit_save_items($pdo, $id, $items);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                if ($e instanceof PDOException && $e->getCode() === '23000') {
                    json_error("No. Seal Kit $no sudah ada. Ganti Revisi atau gunakan tombol + Revisi.", 409);
                }
                throw $e;
            }
            $detail = "$no - $cyl (" . count($items) . ' item'
                . ($canPrice ? ', total ' . number_format(seal_items_total($items), 0, ',', '.') : '') . ')'
                . ($old && $old['sealkit_no'] !== $no ? ' | No. lama: ' . $old['sealkit_no'] : '')
                . ($src ? ' | revisi dari ' . $src['sealkit_no'] : '');
            log_activity($old ? 'update' : 'create', 'sealkits', $id, $detail);
            json_success(['id' => $id, 'sealkit_no' => $no], "Master Seal Kit $no berhasil " . ($old ? 'diperbarui.' : 'disimpan.'));
            break;

        case 'DELETE':
            $id = to_int_or_null($_GET['id'] ?? null) ?: json_error('ID wajib diisi.', 422);
            $q = $pdo->prepare('SELECT sealkit_no FROM sealkits WHERE id = :id');
            $q->execute([':id' => $id]);
            $no = $q->fetchColumn();
            if ($no === false) json_error('Master Seal Kit tidak ditemukan.', 404);
            $u = $pdo->prepare('SELECT GROUP_CONCAT(wo_number SEPARATOR ", ") FROM work_orders WHERE sealkit_id = :id');
            $u->execute([':id' => $id]);
            if ($wos = $u->fetchColumn()) json_error("Seal Kit $no masih dipakai di WO: $wos. Lepas dulu dari WO tsb.", 409);
            $u = $pdo->prepare('SELECT GROUP_CONCAT(pr_no SEPARATOR ", ") FROM seal_prs WHERE sealkit_id = :id');
            $u->execute([':id' => $id]);
            if ($prs = $u->fetchColumn()) json_error("Seal Kit $no masih dipakai di PR Seal: $prs.", 409);
            $pdo->prepare('DELETE FROM sealkits WHERE id = :id')->execute([':id' => $id]);
            log_activity('delete', 'sealkits', $id, (string) $no);
            json_success([], "Master Seal Kit $no berhasil dihapus.");
            break;

        default:
            json_error('Method tidak didukung.', 405);
    }
}

// =====================================================================
// PR SEAL KIT
// =====================================================================
if ($resource === 'prs') {
    switch ($method) {
        case 'GET':
            if ($action === 'next_number') json_success(['pr_no' => seal_pr_next_number($pdo)]);
            json_success(seal_pr_list($pdo, $canPrice));
            break;

        case 'PUT':
            if ($action === 'status') {
                $b = get_json_input();
                $id = to_int_or_null(arr_val($b, 'id')) ?: json_error('ID wajib diisi.', 422);
                $st = strtoupper((string) arr_val($b, 'status', ''));
                if (!in_array($st, SEAL_PR_STATUSES, true)) json_error('Status tidak valid.', 422);
                $q = $pdo->prepare('SELECT pr_no, status FROM seal_prs WHERE id = :id');
                $q->execute([':id' => $id]);
                $pr = $q->fetch() ?: json_error('PR Seal tidak ditemukan.', 404);
                $pdo->prepare('UPDATE seal_prs SET status = :s, updated_by = :u WHERE id = :id')->execute([':s' => $st, ':u' => $user['id'] ?? null, ':id' => $id]);
                log_activity('update', 'seal_prs', $id, "PR Seal {$pr['pr_no']} status {$pr['status']} -> $st");
                json_success(['id' => $id, 'status' => $st], "Status PR Seal {$pr['pr_no']} -> $st.");
            }
            // lanjut ke simpan PR (edit)
        case 'POST':
            $b = get_json_input();
            $id = $method === 'PUT' ? (to_int_or_null(arr_val($b, 'id')) ?: json_error('ID PR Seal wajib diisi.', 422)) : null;
            $old = null;
            if ($id) {
                $q = $pdo->prepare('SELECT * FROM seal_prs WHERE id = :id');
                $q->execute([':id' => $id]);
                $old = $q->fetch() ?: json_error('PR Seal tidak ditemukan.', 404);
            }
            $tgl = seal_valid_date(arr_val($b, 'tanggal'));
            $status = strtoupper((string) arr_val($b, 'status', 'SUBMITTED'));
            if (!in_array($status, SEAL_PR_STATUSES, true)) json_error('Status tidak valid.', 422);
            $referFrom = strtoupper((string) arr_val($b, 'refer_from', ''));
            if (!in_array($referFrom, ['', 'WO', 'PR'], true)) $referFrom = '';
            $noRefer = $referFrom === '' ? '' : mb_substr(clean_str(arr_val($b, 'no_refer', '')), 0, 60);

            $wo = null;
            if ($woId = to_int_or_null(arr_val($b, 'wo_id'))) {
                $q = $pdo->prepare('SELECT id, wo_number, customer_id FROM work_orders WHERE id = :id');
                $q->execute([':id' => $woId]);
                $wo = $q->fetch() ?: json_error('WO tidak ditemukan.', 422);
            }
            $sk = null;
            if ($skId = to_int_or_null(arr_val($b, 'sealkit_id'))) {
                $q = $pdo->prepare('SELECT id, sealkit_no, customer_id FROM sealkits WHERE id = :id');
                $q->execute([':id' => $skId]);
                $sk = $q->fetch() ?: json_error('Master Seal Kit tidak ditemukan.', 422);
            }
            $cust = seal_customer($pdo, to_int_or_null(arr_val($b, 'customer_id')) ?: ($wo['customer_id'] ?? null) ?: ($sk['customer_id'] ?? null));
            if (!$cust) json_error('Customer wajib diisi (otomatis dari WO / Master Seal Kit).', 422);
            $items = seal_items_input(arr_val($b, 'items', []), $canPrice);
            if (!$canPrice) {
                // Harga tetap dari data lama / histori PR yang dirujuk / Master Seal Kit.
                $ref = $old ? seal_pr_items_of($pdo, $id) : [];
                if ($referFrom === 'PR' && $noRefer !== '') {
                    $q = $pdo->prepare('SELECT id FROM seal_prs WHERE pr_no = :n');
                    $q->execute([':n' => $noRefer]);
                    if ($rid = $q->fetchColumn()) $ref = array_merge($ref, seal_pr_items_of($pdo, (int) $rid));
                }
                if ($sk) $ref = array_merge($ref, sealkit_items_of($pdo, (int) $sk['id']));
                $items = seal_keep_prices($items, $ref);
            }

            $params = [':tgl' => $tgl, ':rf' => $referFrom, ':nr' => $noRefer, ':wo' => $wo['id'] ?? null, ':sk' => $sk['id'] ?? null,
                ':c' => $cust['id'], ':cyl' => mb_substr(clean_str(arr_val($b, 'cylinder_name', '')), 0, 200), ':st' => $status, ':u' => $user['id'] ?? null];
            $pdo->beginTransaction();
            try {
                if ($old) {
                    $prNo = $old['pr_no'];
                    $pdo->prepare('UPDATE seal_prs SET tanggal = :tgl, refer_from = :rf, no_refer = :nr, wo_id = :wo, sealkit_id = :sk,
                                   customer_id = :c, cylinder_name = :cyl, status = :st, updated_by = :u WHERE id = :id')->execute($params + [':id' => $id]);
                } else {
                    $prNo = seal_pr_next_number($pdo);
                    $pdo->prepare('INSERT INTO seal_prs (pr_no, tanggal, refer_from, no_refer, wo_id, sealkit_id, customer_id, cylinder_name, status, created_by)
                                   VALUES (:no, :tgl, :rf, :nr, :wo, :sk, :c, :cyl, :st, :u)')->execute($params + [':no' => $prNo]);
                    $id = (int) $pdo->lastInsertId();
                }
                seal_pr_save_items($pdo, $id, $items);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                if ($e instanceof PDOException && $e->getCode() === '23000') json_error('No. PR Seal bentrok, silakan simpan ulang.', 409);
                throw $e;
            }
            $detail = "PR Seal $prNo · {$cust['kode']}" . ($wo ? " · WO {$wo['wo_number']}" : '') . ($sk ? " · {$sk['sealkit_no']}" : '')
                . " · $status · " . count($items) . ' item' . ($canPrice ? ' · total ' . number_format(seal_items_total($items), 0, ',', '.') : '')
                . ($old && $old['status'] !== $status ? " (status {$old['status']} -> $status)" : '');
            log_activity($old ? 'update' : 'create', 'seal_prs', $id, $detail);
            json_success(['id' => $id, 'pr_no' => $prNo], "PR Seal $prNo berhasil " . ($old ? 'diperbarui.' : 'disimpan.'));
            break;

        case 'DELETE':
            $id = to_int_or_null($_GET['id'] ?? null) ?: json_error('ID wajib diisi.', 422);
            $q = $pdo->prepare('SELECT pr_no, status FROM seal_prs WHERE id = :id');
            $q->execute([':id' => $id]);
            $pr = $q->fetch() ?: json_error('PR Seal tidak ditemukan.', 404);
            $pdo->prepare('DELETE FROM seal_prs WHERE id = :id')->execute([':id' => $id]);
            log_activity('delete', 'seal_prs', $id, "PR Seal {$pr['pr_no']} ({$pr['status']})");
            json_success([], "PR Seal {$pr['pr_no']} berhasil dihapus.");
            break;

        default:
            json_error('Method tidak didukung.', 405);
    }
}

// =====================================================================
// MASTER PRODUK SEAL
// =====================================================================
if ($resource === 'products') {
    switch ($method) {
        case 'GET':
            json_success($pdo->query('SELECT id, product, type, material FROM seal_products ORDER BY product, type, material')->fetchAll());
            break;

        case 'POST':
        case 'PUT':
            $b = get_json_input();
            $id = $method === 'PUT' ? (to_int_or_null(arr_val($b, 'id')) ?: json_error('ID wajib diisi.', 422)) : null;
            $p = mb_substr(clean_str(arr_val($b, 'product', '')), 0, 150);
            $t = mb_substr(clean_str(arr_val($b, 'type', '')), 0, 100);
            $m = mb_substr(clean_str(arr_val($b, 'material', '')), 0, 100);
            if ($p === '' || $t === '' || $m === '') json_error('Product, Type dan Material wajib diisi.', 422);
            try {
                if ($id) {
                    $pdo->prepare('UPDATE seal_products SET product = :p, type = :t, material = :m WHERE id = :id')
                        ->execute([':p' => $p, ':t' => $t, ':m' => $m, ':id' => $id]);
                } else {
                    $pdo->prepare('INSERT INTO seal_products (product, type, material, created_by) VALUES (:p, :t, :m, :by)')
                        ->execute([':p' => $p, ':t' => $t, ':m' => $m, ':by' => $user['id'] ?? null]);
                    $id = (int) $pdo->lastInsertId();
                }
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') json_error("Produk $p / $t / $m sudah ada.", 409);
                throw $e;
            }
            log_activity($method === 'PUT' ? 'update' : 'create', 'seal_products', $id, "$p / $t / $m");
            json_success(['id' => $id], "Master Produk $p berhasil disimpan.");
            break;

        case 'DELETE':
            $id = to_int_or_null($_GET['id'] ?? null) ?: json_error('ID wajib diisi.', 422);
            $q = $pdo->prepare("SELECT CONCAT(product, ' / ', type, ' / ', material) FROM seal_products WHERE id = :id");
            $q->execute([':id' => $id]);
            $name = $q->fetchColumn();
            if ($name === false) json_error('Produk tidak ditemukan.', 404);
            $pdo->prepare('DELETE FROM seal_products WHERE id = :id')->execute([':id' => $id]);
            log_activity('delete', 'seal_products', $id, (string) $name);
            json_success([], "Master Produk $name dihapus.");
            break;

        default:
            json_error('Method tidak didukung.', 405);
    }
}
