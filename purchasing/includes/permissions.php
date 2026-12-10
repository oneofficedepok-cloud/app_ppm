<?php
/**
 * Daftar MENU aplikasi yang bisa diberikan ke sebuah role, dikelompokkan
 * per modul (mirip policy editor AWS IAM). Admin mencentang per menu:
 *   - Lihat : menu tampil & datanya bisa dibaca
 *   - Ubah  : boleh tambah / edit / hapus / proses (otomatis termasuk Lihat)
 *
 * Key menu = key tab di assets/js/app.js (TAB_LOADERS), supaya server & UI
 * memakai nama yang sama. Disimpan di kolom roles.modules sebagai teks,
 * contoh: "dashboard:edit,transport:view,stok:edit".
 *
 * Menambah menu baru: tambah 1 baris di sini + pakai require_perm() di
 * endpoint API-nya + daftarkan tab-nya di app.js.
 *
 * Role dengan "Akses Admin Penuh" (roles.is_admin = 1) otomatis boleh
 * SEMUA menu dengan level Ubah.
 */
const APP_MODULES = [
    'purchasing' => ['label' => 'Purchasing', 'menus' => [
        'dashboard' => 'Purchase Request (PR)',
        'transport' => 'Transportasi',
        'pcpur'     => 'Petty Cash Purchasing',
    ]],
    'produksi' => ['label' => 'Produksi', 'menus' => [
        'tracking' => 'WO & Budget',
        'seal'     => 'Seal CNC',
    ]],
    'sealmaster' => ['label' => 'Seal Master', 'menus' => [
        'sealkit'  => 'Seal Master & List Master Seal',
        'sealpr'   => 'Add PR Seal',
        'sealrpt'  => 'Report PR Seal',
    ]],
    'masterdata' => ['label' => 'Master Data', 'menus' => [
        'customers' => 'Customer',
        'suppliers' => 'Supplier',
        'master'    => 'Master Directory (Product, Buyer, Karyawan)',
    ]],
    'gudang' => ['label' => 'Gudang & Produksi', 'menus' => [
        'stok'      => 'Stok Material',
        'incoming'  => 'Incoming Goods',
        'receiving' => 'Receiving Goods',
        'produksi'  => 'Produksi & BOM',
        'riwayat'   => 'Riwayat Pergerakan',
    ]],
    'finance' => ['label' => 'Finance', 'menus' => [
        'findash'  => 'Finance Dashboard',
        'cashflow' => 'Cash Flow',
        'ar'       => 'AR (Piutang)',
        'ap'       => 'AP (Hutang)',
        'sj'       => 'Surat Jalan (SJ)',
        'talangan' => 'Dana Talangan',
        'pettycash' => 'Petty Cash (Kas Kecil)',
    ]],
    'accounting' => ['label' => 'Accounting', 'menus' => [
        'accjurnal'   => 'Tabel Isian & Jurnal Umum',
        'accbuku'     => 'Buku Besar & Neraca Saldo',
        'accinvoice'  => 'Monitoring Invoice & Aging',
        'acclaporan'  => 'Laporan Keuangan (Laba Rugi, Neraca, Arus Kas)',
        'accanalisis' => 'Analisis & Rasio Keuangan',
        'accmaster'   => 'Master COA & Audit Log',
        'accref'      => 'Referensi Pajak & PSAK',
    ]],
    'mtc' => ['label' => 'MTC Produksi', 'menus' => [
        'mtcdash'   => 'Dashboard MTC',
        'mtcdivisi' => 'Modul Divisi Produksi',
        'mtcmaster' => 'Master Data MTC (Mesin & Tarif)',
    ]],
    // Report & Pivot Table dibagi per jenis report - Admin memilih report mana yang boleh dibuka tiap role.
    // Lihat = boleh melihat & export report tsb (termasuk datanya, read-only) + simpan favorit sendiri.
    // Ubah  = juga boleh membagikan report favorit jenis tsb ke pengguna lain.
    'report' => ['label' => 'Report', 'menus' => [
        'rpt_pr'       => 'Report Purchasing (PR)',
        'rpt_mtc'      => 'Report MTC Produksi',
        'rpt_ar'       => 'Report AR (Piutang)',
        'rpt_ap'       => 'Report AP (Hutang)',
        'rpt_cashflow' => 'Report Cash Flow',
        'rpt_pettycash' => 'Report Petty Cash (Finance)',
        'rpt_pcpur'    => 'Report Petty Cash Purchasing',
    ]],
];

/**
 * Izin KHUSUS (bukan menu) untuk data sensitif. Disimpan di kolom roles.modules
 * dengan format yang sama ("cap_nilai_po:view"). Role Admin otomatis punya semua.
 */
const APP_CAPABILITIES = [
    'cap_pr_proses' => [
        'label' => 'Proses PR (Staff Purchasing)',
        'short' => 'PROSES PR',
        'desc'  => 'Boleh mengisi / mengubah bagian Purchasing di PR: Harga, PPN, No PO, No Invoice, Supplier, Tanggal Beli/Datang, Penerima, Status PR, Buyer, Lampiran & Deskripsi. Bagian barang (No Item, Produk, Type, Dimensi, Material, Qty, Satuan) tetap hanya bisa diubah pembuat PR. Role bernama Purchasing / Buyer otomatis mendapat izin ini.',
    ],
    'cap_pr_approve_spv' => [
        'label' => 'Approval PR Tahap 1 (Supervisor)',
        'short' => 'APPROVE PR: SPV',
        'desc'  => 'Boleh mengecek & menyetujui/menolak PR yang berstatus "Menunggu Supervisor", lalu meneruskannya ke Manager Produksi. Termasuk approval massal.',
    ],
    'cap_pr_approve_mgr' => [
        'label' => 'Approval PR Tahap 2 / Final (Manager Produksi)',
        'short' => 'APPROVE PR: MANAGER',
        'desc'  => 'Boleh menyetujui (final) / menolak PR yang berstatus "Menunggu Manager Produksi". Termasuk approval massal.',
    ],
    'cap_nilai_po' => [
        'short' => 'NILAI PO',
        'label' => 'Lihat Nilai PO, Profit/Loss & Margin',
        'desc'  => 'Nilai PO / harga jual WO, DPP, PPN, Total Nilai Jual, Profit & Loss (WO & Budget), Total Nilai PO & Estimasi Margin (Dashboard MTC). Tanpa izin ini nilai tsb disembunyikan dan tidak dikirim ke browser.',
    ],
];

const PERM_NONE = 0;
const PERM_VIEW = 1;
const PERM_EDIT = 2;

/** Semua key menu: ['dashboard' => 'purchasing', 'transport' => 'purchasing', ...] */
function all_menus(): array
{
    static $menus = null;
    if ($menus === null) {
        $menus = [];
        foreach (APP_MODULES as $moduleKey => $module) {
            foreach ($module['menus'] as $menuKey => $label) {
                $menus[$menuKey] = $moduleKey;
            }
        }
    }
    return $menus;
}

/** Izin penuh (semua menu level Ubah) - untuk role Admin. */
function full_permissions(): array
{
    return array_fill_keys(array_merge(array_keys(all_menus()), array_keys(APP_CAPABILITIES)), PERM_EDIT);
}

/** Key menu ATAU izin khusus yang valid untuk disimpan di roles.modules. */
function is_permission_key(string $key): bool
{
    return isset(all_menus()[$key]) || isset(APP_CAPABILITIES[$key]);
}

/**
 * Baca isi kolom roles.modules jadi ['menu' => PERM_VIEW|PERM_EDIT].
 * Kompatibel dengan format lama (hanya nama modul, mis. "purchasing,gudang"):
 * modul lama dianggap semua menu di dalamnya level Ubah.
 * Key asing / typo dibuang supaya tidak bisa disisipkan nilai aneh.
 */
function parse_permissions($raw): array
{
    if (is_string($raw)) {
        $raw = $raw === '' ? [] : explode(',', $raw);
    }
    if (!is_array($raw)) {
        return [];
    }
    $menus = all_menus();
    $perms = [];
    foreach ($raw as $token) {
        $token = trim((string) $token);
        if (strpos($token, ':') === false) {
            // Format lama: nama modul -> semua menunya boleh diubah.
            if (isset(APP_MODULES[$token])) {
                foreach (APP_MODULES[$token]['menus'] as $menuKey => $_) {
                    $perms[$menuKey] = PERM_EDIT;
                }
            }
            continue;
        }
        [$menu, $level] = explode(':', $token, 2);
        if (!is_permission_key($menu)) continue;
        $lvl = $level === 'edit' ? PERM_EDIT : ($level === 'view' ? PERM_VIEW : PERM_NONE);
        if ($lvl > ($perms[$menu] ?? PERM_NONE)) {
            $perms[$menu] = $lvl;
        }
    }
    return $perms;
}

/**
 * Ubah input dari form Role Management ({"dashboard":"edit","stok":"view"})
 * jadi teks untuk disimpan di kolom roles.modules.
 */
function permissions_to_string($input): string
{
    if (!is_array($input)) return '';
    $menus = all_menus();
    $tokens = [];
    foreach ($input as $menu => $level) {
        if (!is_permission_key((string) $menu)) continue;
        if ($level === 'edit' || $level === 'view') {
            $tokens[] = "{$menu}:{$level}";
        }
    }
    return implode(',', $tokens);
}

/** Izin dalam format untuk dikirim ke browser: {"dashboard":"edit","stok":"view"} */
function permissions_for_client(array $perms): array
{
    $out = [];
    foreach ($perms as $menu => $lvl) {
        if ($lvl >= PERM_VIEW) {
            $out[$menu] = $lvl >= PERM_EDIT ? 'edit' : 'view';
        }
    }
    return $out;
}

/** Modul (grup menu level-1) yang punya minimal 1 menu boleh dilihat. */
function visible_modules(array $perms): array
{
    $menus = all_menus();
    $mods = [];
    foreach ($perms as $menu => $lvl) {
        if ($lvl >= PERM_VIEW && isset($menus[$menu]) && !in_array($menus[$menu], $mods, true)) {
            $mods[] = $menus[$menu];
        }
    }
    return $mods;
}

/** Sumber data Report -> izin menu Report yang dibutuhkan. */
const REPORT_SOURCE_MENU = [
    'pr' => 'rpt_pr', 'mtc_cost' => 'rpt_mtc', 'mtc_wo' => 'rpt_mtc',
    'ar' => 'rpt_ar', 'ap' => 'rpt_ap', 'cashflow' => 'rpt_cashflow',
    'pettycash' => 'rpt_pettycash', 'pcpur' => 'rpt_pcpur',
];
