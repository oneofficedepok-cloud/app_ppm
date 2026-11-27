<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/wo_functions.php';
require_once __DIR__ . '/../includes/sealkit.php';

// Baca: semua menu (WO jadi referensi PR, Gudang, Finance, MTC). Ubah: menu WO & Budget.
require_perm(array_keys(all_menus()), ['tracking']);

$method = http_method();
$pdo = db();
ensure_seal_transport_columns($pdo); // kolom status Seal dipakai rekap biaya
// Pembuat WO (= User Peminta di print WO).
db_ensure_columns($pdo, 'work_orders', ['created_by' => "INT UNSIGNED NULL COMMENT 'User pembuat WO (User Peminta)'"]);
sealkit_ensure($pdo); // kolom work_orders.sealkit_id (Master Sealkit untuk WO)

/** Simpan pilihan Master Sealkit WO (hanya bila dikirim form, supaya import/edit lain tidak menghapusnya). */
function wo_save_sealkit(PDO $pdo, int $woId, array $b): void
{
    if (!array_key_exists('sealkit_id', $b)) return;
    $sk = to_int_or_null($b['sealkit_id']);
    if ($sk) {
        $q = $pdo->prepare('SELECT COUNT(*) FROM sealkits WHERE id = :id');
        $q->execute([':id' => $sk]);
        if (!(int) $q->fetchColumn()) $sk = null;
    }
    $pdo->prepare('UPDATE work_orders SET sealkit_id = :sk WHERE id = :id')->execute([':sk' => $sk, ':id' => $woId]);
}

/** Approval Matrix WO wajib: Atasan Direct & Manager Head dari Master Karyawan. */
function wo_require_approval_matrix(array $b): void
{
    if (!to_int_or_null(arr_val($b, 'requester_karyawan_id')) || !to_int_or_null(arr_val($b, 'atasan_karyawan_id')) || !to_int_or_null(arr_val($b, 'manager_karyawan_id'))) {
        json_error('Approval Matrix wajib diisi: pilih User Peminta, Atasan Direct dan Manager Head.', 422);
    }
}
$action = $_GET['action'] ?? '';

/** Kolom nilai jual / PO / profit yang hanya boleh dilihat role berizin "Lihat Nilai PO". */
const WO_SENSITIVE_FIELDS = ['nilai_po', 'dpp_gross', 'harga_satuan', 'diskon', 'ppn', 'pph23', 'pph_lain', 'pph_lain_pct', 'wo_total', 'profit_loss', 'ar_terbayar'];

function fetch_wo_budget_items(PDO $pdo, int $woId): array
{
    $stmt = $pdo->prepare('SELECT * FROM work_order_budget_items WHERE wo_id = :wo ORDER BY id ASC');
    $stmt->execute([':wo' => $woId]);
    return $stmt->fetchAll();
}

/**
 * Simpan ulang seluruh baris "Item Pekerjaan" (hapus lalu insert baru - sama
 * seperti pola BOM Produksi) dan kembalikan total budget & actual-nya, yang
 * dipakai menimpa budget_prod/aktual_prod kalau baris item dikirim.
 * Return null kalau tidak ada array budget_items yang dikirim sama sekali
 * (artinya WO ini masih pakai input manual budget_prod/aktual_prod lama).
 */
function save_wo_budget_items(PDO $pdo, int $woId, $budgetItems): ?array
{
    if (!is_array($budgetItems)) return null;

    $pdo->prepare('DELETE FROM work_order_budget_items WHERE wo_id = :wo')->execute([':wo' => $woId]);
    $totalBudget = 0.0;
    $totalActual = 0.0;
    $stmt = $pdo->prepare(
        'INSERT INTO work_order_budget_items (wo_id, nama_item, qty, budget, actual, status) VALUES (:wo, :nama, :qty, :budget, :actual, :status)'
    );
    foreach ($budgetItems as $item) {
        $nama = clean_str($item['nama_item'] ?? '');
        if ($nama === '') continue;
        $budget = to_float($item['budget'] ?? 0);
        $actual = to_float($item['actual'] ?? 0);
        $stmt->execute([
            ':wo' => $woId, ':nama' => $nama, ':qty' => to_float($item['qty'] ?? 1),
            ':budget' => $budget, ':actual' => $actual,
            ':status' => in_array($item['status'] ?? '', ['ON PROCESS', 'FINISH'], true) ? $item['status'] : 'ON PROCESS',
        ]);
        $totalBudget += $budget;
        $totalActual += $actual;
    }
    return [$totalBudget, $totalActual];
}

// ---------------------------------------------------------
// action=generate_wo_number : sarankan No. WO otomatis sesuai kategori
// ---------------------------------------------------------
if ($method === 'GET' && $action === 'generate_wo_number') {
    $category = in_array($_GET['category'] ?? '', ['PROJECT', 'MAINTENANCE', 'INVENTARIS'], true) ? $_GET['category'] : 'PROJECT';
    json_success(['wo_number' => generate_wo_number($pdo, $category)]);
    exit;
}

switch ($method) {

    case 'GET':
        // Semua kalkulasi (DPP aktual, total seal, total transport, total produksi,
        // P/L, status auto) dilakukan di SERVER supaya konsisten & tidak bisa
        // dimanipulasi dari browser - menggantikan logika yang dulu ada di client JS.
        $arWo = ar_for_wo_sql($pdo);
        $sql = "
            SELECT wo.*, c.nama AS customer_nama, skm.sealkit_no,
                   COALESCE(kr.nama, ucr.full_name) AS requester_nama, ka.nama AS atasan_nama, km.nama AS manager_nama,
                   COALESCE((SELECT SUM(pr.dpp) FROM pr_items pr WHERE pr.wo_id = wo.id AND pr.status != 'CANCEL'), 0) AS aktual_pem,
                   COALESCE((SELECT SUM(si.total) FROM seal_items si WHERE si.wo_id = wo.id AND si.status <> 'CANCEL'), 0)
                     + " . seal_pr_total_for_wo_sql('wo.id') . " AS total_seal,
                   COALESCE((SELECT SUM(ti.total) FROM transport_items ti WHERE ti.wo_id = wo.id), 0) AS total_transport,
                   (SELECT COUNT(*) FROM pr_items pr WHERE pr.wo_id = wo.id) AS pr_count,
                   (SELECT COUNT(*) FROM pr_items pr WHERE pr.wo_id = wo.id AND pr.status IN ('ON PROSES','PO ISSUED')) AS pr_on_proses_count,
                   (SELECT COALESCE(SUM(ar.terbayar),0) FROM $arWo) AS ar_terbayar,
                   (SELECT COUNT(*) FROM $arWo) AS ar_count,
                   (SELECT COUNT(*) FROM $arWo
                       AND (ar.penjualan + ar.ppn - ar.terbayar - ar.pph23 - ar.ppn030 - ar.biaya_lain) > 0.5) AS ar_unpaid_count
            FROM work_orders wo
            LEFT JOIN customers c ON c.id = wo.customer_id
            LEFT JOIN sealkits skm ON skm.id = wo.sealkit_id
            LEFT JOIN users ucr ON ucr.id = wo.created_by
            LEFT JOIN master_karyawan kr ON kr.id = wo.requester_karyawan_id
            LEFT JOIN master_karyawan ka ON ka.id = wo.atasan_karyawan_id
            LEFT JOIN master_karyawan km ON km.id = wo.manager_karyawan_id
            ORDER BY wo.created_at DESC
        ";
        $rows = $pdo->query($sql)->fetchAll();
        $sjByWo = sj_by_wo($pdo);
        $invByWo = ar_invoices_by_wo($pdo);
        $mtcDivByWo = mtc_divisi_totals_by_wo($pdo, MTC_DIVISI_LIST);

        foreach ($rows as &$w) {
            // Surat Jalan (modul Finance) & No Invoice AR yang memuat WO ini.
            $w['surat_jalan'] = $sjByWo[(int) $w['id']] ?? [];
            $w['sj_status'] = $w['surat_jalan'][0]['status'] ?? null; // status SJ terbaru
            $w['ar_invoices'] = $invByWo[(int) $w['id']] ?? [];
            // Other Exp (print WO) = data MTC WO ini, sama seperti Dashboard MTC:
            // input divisi di Modul Divisi Produksi + biaya otomatis menu Seal CNC / Transportasi.
            $md = $mtcDivByWo[(int) $w['id']] ?? [];
            $w['mtc_cnc_seal'] = (float) ($md['CNC Seal'] ?? 0) + (float) $w['total_seal'];
            $w['mtc_transport'] = (float) ($md['Transportasi'] ?? 0) + (float) $w['total_transport'];
            $w['mtc_divisi'] = (object) $md; // total MTC per divisi (Man Power di print WO)
            // Aktual tiap Item Pekerjaan = total rincian MTC (Modul Divisi Produksi) dengan
            // nama item yang sama; Aktual Produksi WO = jumlah semua Item Pekerjaan.
            $w['budget_items'] = apply_mtc_actuals(fetch_wo_budget_items($pdo, (int) $w['id']), mtc_totals_per_item($pdo, (int) $w['id']));
            if ($w['budget_items']) {
                $w['aktual_prod'] = array_sum(array_map(fn($it) => (float) $it['actual'], $w['budget_items']));
            }

            $totalProduksi = (float) $w['aktual_prod'] + (float) $w['aktual_pem'] + (float) $w['total_seal'] + (float) $w['total_transport'] + (float) $w['total_lain'];
            $w['total_produksi'] = $totalProduksi;

            // Nilai jual (sisi PO customer) untuk tabel WO:
            //   dpp_gross = Qty x Harga Satuan (sebelum diskon); data lama/import tanpa harga
            //   satuan memakai nilai_po + diskon (nilai_po = DPP setelah diskon).
            $gross = (float) $w['qty'] * (float) $w['harga_satuan'];
            $w['dpp_gross'] = $gross > 0 ? $gross : (float) $w['nilai_po'] + (float) $w['diskon'];
            // Profit/Loss = (DPP - Diskon) - semua aktual produksi. PPN TIDAK ikut dihitung
            // (PPN titipan pajak, bukan pendapatan).
            $w['profit_loss'] = ($w['dpp_gross'] - (float) $w['diskon']) - $totalProduksi;

            $hasOnProses = (int) $w['pr_on_proses_count'] > 0;
            $w['computed_status'] = ((int) $w['pr_count'] > 0 && !$hasOnProses) ? 'RECEIVED' : 'ON PROSES';

            // Status Budget: AMAN kalau total budget (produksi+pembelian+lain-lain) masih
            // cukup menutupi total aktual/realisasinya.
            $totalBudgetKeseluruhan = (float) $w['budget_prod'] + (float) $w['budget_pem'] + (float) $w['budget_lain'];
            $w['status_budget'] = ($totalBudgetKeseluruhan >= $totalProduksi) ? 'AMAN' : 'OVER BUDGET';

            // Status invoice (sisi Finance): dipakai badge "WO Pipeline" di dashboard.
            // 1 invoice bisa untuk beberapa WO (1 PO), jadi LUNAS = semua invoice yang
            // memuat WO ini sudah tidak bersisa piutang.
            if ((int) $w['ar_count'] === 0) {
                $w['invoice_status'] = 'BELUM INVOICE';
            } elseif ((int) $w['ar_unpaid_count'] === 0) {
                $w['invoice_status'] = 'LUNAS';
            } else {
                $w['invoice_status'] = 'PENDING';
            }
        }
        unset($w);

        // Role tanpa izin "Lihat Nilai PO": nilai sensitif TIDAK dikirim ke browser sama sekali.
        if (!can_see_nilai_po(current_user())) {
            foreach ($rows as &$w) {
                foreach (WO_SENSITIVE_FIELDS as $f) $w[$f] = null;
                $w['nilai_hidden'] = true;
            }
            unset($w);
        }

        json_success($rows);
        break;

    case 'POST':
        $b = get_json_input();
        $category = in_array(arr_val($b, 'wo_category', 'PROJECT'), ['PROJECT', 'MAINTENANCE', 'INVENTARIS'], true) ? arr_val($b, 'wo_category', 'PROJECT') : 'PROJECT';
        $woNumber = clean_str(arr_val($b, 'wo_number', '')) ?: generate_wo_number($pdo, $category);
        $project  = clean_str(arr_val($b, 'project', ''));
        if ($project === '') {
            json_error('Nama Project wajib diisi.', 422);
        }
        wo_require_approval_matrix($b);

        $qty = to_float(arr_val($b, 'qty', 1));
        $harga = to_float(arr_val($b, 'harga_satuan', 0));
        $diskon = to_float(arr_val($b, 'diskon', 0));
        if (!can_see_nilai_po(current_user())) {
            // Tidak berhak melihat nilai jual -> tidak boleh mengisinya juga (diisi role berizin).
            $harga = 0.0;
            $diskon = 0.0;
        }
        $isPpn = (bool) arr_val($b, 'is_ppn', true);
        $isPph23 = (bool) arr_val($b, 'is_pph23', true);
        $pphLainPct = to_float(arr_val($b, 'pph_lain_pct', 0));
        [$dpp, $ppn, $pph23, $pphLain, $woTotal] = calc_wo_finance($qty, $harga, $diskon, $isPpn, $isPph23, $pphLainPct);

        // Kalau daftar Item Pekerjaan (budget_items) dikirim, budget_prod/aktual_prod
        // dihitung sebagai SUM baris-baris itu, bukan dari input manual.
        $budgetItemsInput = $b['budget_items'] ?? null;
        $budgetProd = to_float(arr_val($b, 'budget_prod'));
        $aktualProd = to_float(arr_val($b, 'aktual_prod'));

        $stmt = $pdo->prepare(
            'INSERT INTO work_orders
             (wo_number, wo_category, project, customer_id, requester_karyawan_id, atasan_karyawan_id, manager_karyawan_id,
              est_kirim, nilai_po, budget_prod, aktual_prod, budget_pem, budget_lain, total_lain, status,
              po_no, qty, satuan, harga_satuan, diskon, is_ppn, ppn, is_pph23, pph23, pph_lain_pct, pph_lain, wo_total, created_by)
             VALUES (:wo, :cat, :proj, :cust, :req, :atasan, :manager,
              :est, :nilai, :bprod, :aprod, :bpem, :blain, :lain, :status,
              :pono, :qty, :satuan, :harga, :diskon, :isppn, :ppn, :ispph23, :pph23, :pphlainpct, :pphlain, :wototal, :createdby)'
        );
        try {
            $stmt->execute([
                ':createdby' => current_user()['id'] ?? null,
                ':wo'    => $woNumber,
                ':cat'   => $category,
                ':proj'  => $project,
                ':cust'  => to_int_or_null(arr_val($b, 'customer_id')),
                ':req'   => to_int_or_null(arr_val($b, 'requester_karyawan_id')),
                ':atasan'=> to_int_or_null(arr_val($b, 'atasan_karyawan_id')),
                ':manager' => to_int_or_null(arr_val($b, 'manager_karyawan_id')),
                ':est'   => arr_val($b, 'est_kirim') ?: null,
                ':nilai' => $dpp,
                ':bprod' => $budgetProd,
                ':aprod' => $aktualProd,
                ':bpem'  => to_float(arr_val($b, 'budget_pem')),
                ':blain' => to_float(arr_val($b, 'budget_lain')),
                ':lain'  => to_float(arr_val($b, 'total_lain')),
                ':status'=> in_array(arr_val($b, 'status', 'ON PROGRESS'), ['ON PROGRESS','HOLD','CANCEL','DELIVERY','FINISHED'], true) ? arr_val($b, 'status', 'ON PROGRESS') : 'ON PROGRESS',
                ':pono'      => arr_val($b, 'po_no', ''),
                ':qty'       => $qty,
                ':satuan'    => arr_val($b, 'satuan', 'Unit'),
                ':harga'     => $harga,
                ':diskon'    => $diskon,
                ':isppn'     => $isPpn ? 1 : 0,
                ':ppn'       => $ppn,
                ':ispph23'   => $isPph23 ? 1 : 0,
                ':pph23'     => $pph23,
                ':pphlainpct'=> $pphLainPct,
                ':pphlain'   => $pphLain,
                ':wototal'   => $woTotal,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') json_error('No. WO sudah pernah dipakai.', 409);
            throw $e;
        }

        $newId = (int) $pdo->lastInsertId();

        $sums = save_wo_budget_items($pdo, $newId, $budgetItemsInput);
        if ($sums !== null) {
            $pdo->prepare('UPDATE work_orders SET budget_prod = :b, aktual_prod = :a WHERE id = :id')
                ->execute([':b' => $sums[0], ':a' => $sums[1], ':id' => $newId]);
        }

        wo_save_sealkit($pdo, $newId, $b);
        sync_wo_actual_from_mtc($pdo, $newId);
        log_activity('create', 'work_orders', $newId, $woNumber);
        $seeNilai = can_see_nilai_po(current_user());
        json_success(['id' => $newId, 'wo_number' => $woNumber, 'dpp' => $seeNilai ? $dpp : null, 'wo_total' => $seeNilai ? $woTotal : null], 'Work Order berhasil ditambahkan.');
        break;

    case 'PUT':
        $b = get_json_input();
        $id = to_int_or_null(arr_val($b, 'id'));
        $category = in_array(arr_val($b, 'wo_category', 'PROJECT'), ['PROJECT', 'MAINTENANCE', 'INVENTARIS'], true) ? arr_val($b, 'wo_category', 'PROJECT') : 'PROJECT';
        $woNumber = clean_str(arr_val($b, 'wo_number', ''));
        $project  = clean_str(arr_val($b, 'project', ''));
        if (!$id || $woNumber === '' || $project === '') {
            json_error('ID, No. WO, dan Nama Project wajib diisi.', 422);
        }
        wo_require_approval_matrix($b);

        $qty = to_float(arr_val($b, 'qty', 1));
        $harga = to_float(arr_val($b, 'harga_satuan', 0));
        $diskon = to_float(arr_val($b, 'diskon', 0));
        if (!can_see_nilai_po(current_user())) {
            // Tidak berhak melihat nilai jual -> tidak boleh mengisinya juga (diisi role berizin).
            $harga = 0.0;
            $diskon = 0.0;
        }
        $isPpn = (bool) arr_val($b, 'is_ppn', true);
        $isPph23 = (bool) arr_val($b, 'is_pph23', true);
        $pphLainPct = to_float(arr_val($b, 'pph_lain_pct', 0));
        if (!can_see_nilai_po(current_user())) {
            // Form-nya tidak menampilkan nilai jual -> pakai nilai yang sudah tersimpan,
            // jangan sampai tertimpa 0 saat role tanpa izin menyimpan WO.
            $old = $pdo->prepare('SELECT qty, harga_satuan, diskon, is_ppn, is_pph23, pph_lain_pct FROM work_orders WHERE id = :id');
            $old->execute([':id' => $id]);
            if ($o = $old->fetch()) {
                $qty = (float) $o['qty']; $harga = (float) $o['harga_satuan']; $diskon = (float) $o['diskon'];
                $isPpn = (bool) $o['is_ppn']; $isPph23 = (bool) $o['is_pph23']; $pphLainPct = (float) $o['pph_lain_pct'];
            }
        }
        [$dpp, $ppn, $pph23, $pphLain, $woTotal] = calc_wo_finance($qty, $harga, $diskon, $isPpn, $isPph23, $pphLainPct);

        $budgetItemsInput = $b['budget_items'] ?? null;
        $sums = save_wo_budget_items($pdo, $id, $budgetItemsInput);
        $budgetProd = $sums !== null ? $sums[0] : to_float(arr_val($b, 'budget_prod'));
        $aktualProd = $sums !== null ? $sums[1] : to_float(arr_val($b, 'aktual_prod'));

        $stmt = $pdo->prepare(
            'UPDATE work_orders SET
                wo_number = :wo, wo_category = :cat, project = :proj, customer_id = :cust,
                requester_karyawan_id = :req, atasan_karyawan_id = :atasan, manager_karyawan_id = :manager,
                est_kirim = :est,
                nilai_po = :nilai, budget_prod = :bprod, aktual_prod = :aprod,
                budget_pem = :bpem, budget_lain = :blain, total_lain = :lain, status = :status,
                po_no = :pono, qty = :qty, satuan = :satuan, harga_satuan = :harga, diskon = :diskon,
                is_ppn = :isppn, ppn = :ppn, is_pph23 = :ispph23, pph23 = :pph23,
                pph_lain_pct = :pphlainpct, pph_lain = :pphlain, wo_total = :wototal
             WHERE id = :id'
        );
        try {
            $stmt->execute([
                ':wo'    => $woNumber,
                ':cat'   => $category,
                ':proj'  => $project,
                ':cust'  => to_int_or_null(arr_val($b, 'customer_id')),
                ':req'   => to_int_or_null(arr_val($b, 'requester_karyawan_id')),
                ':atasan'=> to_int_or_null(arr_val($b, 'atasan_karyawan_id')),
                ':manager' => to_int_or_null(arr_val($b, 'manager_karyawan_id')),
                ':est'   => arr_val($b, 'est_kirim') ?: null,
                ':nilai' => $dpp,
                ':bprod' => $budgetProd,
                ':aprod' => $aktualProd,
                ':bpem'  => to_float(arr_val($b, 'budget_pem')),
                ':blain' => to_float(arr_val($b, 'budget_lain')),
                ':lain'  => to_float(arr_val($b, 'total_lain')),
                ':status'=> in_array(arr_val($b, 'status', 'ON PROGRESS'), ['ON PROGRESS','HOLD','CANCEL','DELIVERY','FINISHED'], true) ? arr_val($b, 'status', 'ON PROGRESS') : 'ON PROGRESS',
                ':pono'      => arr_val($b, 'po_no', ''),
                ':qty'       => $qty,
                ':satuan'    => arr_val($b, 'satuan', 'Unit'),
                ':harga'     => $harga,
                ':diskon'    => $diskon,
                ':isppn'     => $isPpn ? 1 : 0,
                ':ppn'       => $ppn,
                ':ispph23'   => $isPph23 ? 1 : 0,
                ':pph23'     => $pph23,
                ':pphlainpct'=> $pphLainPct,
                ':pphlain'   => $pphLain,
                ':wototal'   => $woTotal,
                ':id'    => $id,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') json_error('No. WO sudah dipakai WO lain.', 409);
            throw $e;
        }

        wo_save_sealkit($pdo, $id, $b);
        sync_wo_actual_from_mtc($pdo, $id);
        log_activity('update', 'work_orders', $id, $woNumber);
        $seeNilai = can_see_nilai_po(current_user());
        json_success(['id' => $id, 'dpp' => $seeNilai ? $dpp : null, 'wo_total' => $seeNilai ? $woTotal : null], 'Work Order berhasil diperbarui.');
        break;

    case 'DELETE':
        // Hapus massal: ?ids=1,2,3. WO yang masih punya PR / AR terkait DILEWATI
        // (aturan sama dengan hapus satuan), lalu dilaporkan balik ke user.
        if (!isset($_GET['id'])) {
            $ids = parse_id_list();
            if (!$ids) json_error('Tidak ada data yang dipilih.', 422);
            $ph = implode(',', array_fill(0, count($ids), '?'));

            $blocked = [];
            $q = $pdo->prepare("
                SELECT wo.id, wo.wo_number,
                       (SELECT COUNT(*) FROM pr_items p WHERE p.wo_id = wo.id) AS pr_count,
                       (SELECT COUNT(*) FROM " . ar_for_wo_sql($pdo) . ") AS ar_count
                FROM work_orders wo WHERE wo.id IN ($ph)
            ");
            $q->execute($ids);
            $toDelete = [];
            foreach ($q->fetchAll() as $r) {
                if ((int) $r['pr_count'] > 0 || (int) $r['ar_count'] > 0) {
                    $blocked[] = $r['wo_number'] . ((int) $r['pr_count'] > 0 ? ' (ada PR)' : ' (ada AR)');
                } else {
                    $toDelete[] = (int) $r['id'];
                }
            }

            $deleted = 0;
            if ($toDelete) {
                $ph2 = implode(',', array_fill(0, count($toDelete), '?'));
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("DELETE FROM work_orders WHERE id IN ($ph2)");
                $stmt->execute($toDelete);
                $deleted = $stmt->rowCount();
                $pdo->commit();
                log_activity('bulk_delete', 'work_orders', null, 'IDs: ' . implode(',', $toDelete));
            }

            $msg = "$deleted Work Order berhasil dihapus.";
            if ($blocked) $msg .= ' ' . count($blocked) . ' WO dilewati karena masih punya data PR/AR terkait: ' . implode(', ', array_slice($blocked, 0, 10)) . (count($blocked) > 10 ? ', ...' : '') . '.';
            json_success(['deleted' => $deleted, 'skipped' => $blocked], $msg);
        }

        $id = to_int_or_null($_GET['id'] ?? null);
        if (!$id) json_error('ID wajib diisi.', 422);

        $check = $pdo->prepare('SELECT COUNT(*) c FROM pr_items WHERE wo_id = :id');
        $check->execute([':id' => $id]);
        if ((int) $check->fetch()['c'] > 0) {
            json_error('WO ini masih punya data PR terkait, tidak bisa dihapus.', 409);
        }

        $checkAr = $pdo->prepare('SELECT COUNT(*) c FROM work_orders wo WHERE wo.id = :id AND EXISTS (SELECT 1 FROM ' . ar_for_wo_sql($pdo) . ')');
        $checkAr->execute([':id' => $id]);
        if ((int) $checkAr->fetch()['c'] > 0) {
            json_error('WO ini masih punya data AR (invoice) terkait, tidak bisa dihapus.', 409);
        }

        $stmt = $pdo->prepare('DELETE FROM work_orders WHERE id = :id');
        $stmt->execute([':id' => $id]);

        log_activity('delete', 'work_orders', $id, '');
        json_success([], 'Work Order berhasil dihapus.');
        break;

    default:
        json_error('Method tidak didukung.', 405);
}
