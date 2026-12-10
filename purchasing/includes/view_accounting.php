<?php
/**
 * Tampilan modul ACCOUNTING (di-include dari index.php di dalam <main>):
 *   #tab-content-accjurnal   : Tabel Isian (Auto-Fill 6 kolom dari Finance) & Jurnal Umum
 *   #tab-content-accbuku     : Buku Besar & Neraca Saldo
 *   #tab-content-accinvoice  : Monitoring Invoice AR/AP & Aging (data Finance + status jurnal)
 *   #tab-content-acclaporan  : Laporan Keuangan (Laba Rugi, Neraca, Arus Kas)
 *   #tab-content-accanalisis : Analisis & Rasio Keuangan
 *   #tab-content-accmaster   : Master COA & Audit Log
 *   #tab-content-accref      : Referensi Pajak & PSAK
 * Logika di assets/js/accounting.js, API di api/accounting.php. Setiap menu punya tombol Export Excel.
 */
if (!defined('APP_NAME')) exit;
$aInp = 'w-full text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white';
$aLbl = 'block text-[10px] font-bold uppercase text-slate-500 mb-0.5';
$aDInp = 'w-full text-xs border border-slate-600 rounded-lg px-2 py-1.5 bg-slate-800 text-white';
$aDLbl = 'block text-[10px] font-bold uppercase text-slate-400 mb-0.5';
$aMonths = '<option value="ALL">Semua Bulan</option>' . implode('', array_map(fn($i, $n) => "<option value=\"$i\">$n</option>",
    range(1, 12), ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']));
$aXls = 'text-xs font-bold px-3 py-1.5 rounded-lg flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm';
$aBtn2 = 'text-xs font-semibold px-3 py-1.5 rounded-lg flex items-center gap-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200';
$aScroll = 'overflow-auto custom-scrollbar" style="max-height: calc(100vh - var(--app-top-h, 160px) - 90px); min-height: 200px;';
$aThead = 'bg-slate-900 text-slate-100 uppercase tracking-wider text-[10px] font-bold sticky top-0 z-20';
/** Judul kartu tab. */
$aHead = function (string $icon, string $title, string $sub, string $right = '') {
    return "<div class=\"bg-white p-3.5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-3\">
        <div class=\"flex items-center gap-2.5\"><span class=\"w-9 h-9 rounded-xl bg-slate-900 text-amber-400 flex items-center justify-center\"><i class=\"fa-solid $icon\"></i></span>
        <div><h2 class=\"text-base font-bold text-slate-800\">$title</h2><p class=\"text-[11px] text-slate-500\">$sub</p></div></div>
        <div class=\"flex flex-wrap items-center gap-2\">$right</div></div>";
};
/** Filter tanggal bersama: Dari, Sampai, Bulan, Tahun. */
$aDate = function (string $p, string $on) use ($aInp, $aLbl, $aMonths) {
    return "<div><label class=\"$aLbl\">Dari Tanggal</label><input type=\"date\" id=\"$p-from\" onchange=\"$on\" class=\"$aInp\"></div>
      <div><label class=\"$aLbl\">Sampai Tanggal</label><input type=\"date\" id=\"$p-to\" onchange=\"$on\" class=\"$aInp\"></div>
      <div><label class=\"$aLbl\">Bulan</label><select id=\"$p-month\" onchange=\"$on\" class=\"$aInp\">$aMonths</select></div>
      <div><label class=\"$aLbl\">Tahun</label><select id=\"$p-year\" onchange=\"$on\" class=\"$aInp\"><option value=\"ALL\">Semua Tahun</option></select></div>";
};
$aKpi = function (string $id, string $label, string $icon, string $color) {
    return "<div class=\"bg-white rounded-xl p-3 border border-slate-200 shadow-sm\"><div class=\"flex items-center justify-between text-[11px] font-semibold text-slate-500\"><span>$label</span>
      <i class=\"fa-solid $icon text-$color-600\"></i></div><div id=\"$id\" class=\"text-base font-extrabold text-$color-700 mt-1 font-mono tabular-nums\">-</div>
      <div id=\"$id-sub\" class=\"text-[10px] text-slate-400\"></div></div>";
};
?>
    <!-- ==================== ACCOUNTING -> TABEL ISIAN & JURNAL UMUM ==================== -->
    <div id="tab-content-accjurnal" class="hidden space-y-3">
      <?= $aHead('fa-book', 'Tabel Isian &amp; Jurnal Umum (Double Entry)', 'Auto-Fill 6 kolom terintegrasi Finance: Customer → Invoice AR, Supplier → Invoice AP, No PO / PR / WO otomatis.',
        "<button type=\"button\" onclick=\"accExport('jurnal')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Excel Jurnal</button>") ?>

      <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
        <?= $aKpi('acc-k-debit', 'Total Debit (sesuai filter)', 'fa-arrow-down', 'emerald') ?>
        <?= $aKpi('acc-k-kredit', 'Total Kredit (sesuai filter)', 'fa-arrow-up', 'rose') ?>
        <?= $aKpi('acc-k-balance', 'Status Keseimbangan', 'fa-scale-balanced', 'indigo') ?>
        <?= $aKpi('acc-k-voucher', 'Jumlah Voucher', 'fa-receipt', 'slate') ?>
      </div>

      <!-- Panel Auto-Fill 6 kolom + preset -->
      <div class="perm-edit-only bg-gradient-to-r from-slate-900 to-indigo-950 text-white rounded-2xl p-3.5 shadow-md space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full bg-amber-500 text-slate-950">Auto-Fill 6 Kolom</span>
            <h3 class="text-xs font-extrabold">Tabel Isian Pilihan di atas Tabel Jurnal — terintegrasi Finance (AR / AP / PR / WO)</h3>
          </div>
          <div class="flex flex-wrap items-center gap-2 text-[11px]">
            <label class="inline-flex items-center gap-1.5 bg-white/10 px-2 py-1 rounded-lg cursor-pointer"><input type="checkbox" id="acc-q-sync" checked class="rounded"> Auto-Sync ke semua baris</label>
            <button type="button" onclick="accQuickApply(true)" class="px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-500 font-bold">Terapkan ke Semua Baris</button>
            <button type="button" onclick="accQuickClear()" class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 font-semibold">Kosongkan Pilihan</button>
          </div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2">
          <div><label class="<?= $aDLbl ?>">Customer</label><select id="acc-q-customer" onchange="accQuickPartner('customer')" class="<?= $aDInp ?>"></select></div>
          <div><label class="<?= $aDLbl ?>">Supplier</label><select id="acc-q-supplier" onchange="accQuickPartner('supplier')" class="<?= $aDInp ?>"></select></div>
          <div><label class="<?= $aDLbl ?>">No Invoice <span id="acc-q-invhint" class="normal-case font-normal text-amber-300"></span></label><select id="acc-q-invoice" onchange="accQuickInvoice()" class="<?= $aDInp ?>"></select></div>
          <div><label class="<?= $aDLbl ?>">No PO <span class="normal-case font-normal text-emerald-300">(auto)</span></label><input type="text" id="acc-q-po" oninput="accQuickSync()" list="acc-dl-po" class="<?= $aDInp ?>" placeholder="Otomatis dari invoice"></div>
          <div><label class="<?= $aDLbl ?>">No PR</label><input type="text" id="acc-q-pr" oninput="accQuickSync()" list="acc-dl-pr" class="<?= $aDInp ?>" placeholder="Pilih / ketik No PR"></div>
          <div><label class="<?= $aDLbl ?>">No WO</label><input type="text" id="acc-q-wo" oninput="accQuickSync()" list="acc-dl-wo" class="<?= $aDInp ?>" placeholder="Pilih / ketik No WO"></div>
        </div>
        <div id="acc-q-invinfo" class="hidden text-[11px] bg-white/5 border border-white/10 rounded-lg px-2.5 py-1.5"></div>
        <div class="flex flex-col xl:flex-row xl:items-end gap-2 pt-2 border-t border-white/10">
          <div class="grid grid-cols-2 gap-2 xl:w-[420px] shrink-0">
            <div><label class="<?= $aDLbl ?>">Nominal DPP (Rp)</label><input type="number" id="acc-q-nominal" min="0" class="<?= $aDInp ?>" placeholder="0"></div>
            <div><label class="<?= $aDLbl ?>">Keterangan (opsional)</label><input type="text" id="acc-q-ket" class="<?= $aDInp ?>" placeholder="Deskripsi transaksi"></div>
          </div>
          <div class="flex flex-wrap gap-1.5 text-[11px] font-bold">
            <span class="self-center text-slate-400 font-semibold mr-1">Preset Jurnal &amp; Pajak 1-klik:</span>
            <button type="button" onclick="accPreset('penjualan_kredit')" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500">Penjualan Kredit + PPN 11%</button>
            <button type="button" onclick="accPreset('penjualan_jasa_pph23')" class="px-2.5 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-500">Jasa + PPN 11% − PPh23 2%</button>
            <button type="button" onclick="accPreset('pembelian_kredit')" class="px-2.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500">Pembelian Kredit + PPN</button>
            <button type="button" onclick="accPreset('pembelian_tunai')" class="px-2.5 py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500">Pembelian Tunai</button>
            <button type="button" onclick="accPreset('pelunasan_piutang')" class="px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500">Pelunasan Piutang</button>
            <button type="button" onclick="accPreset('pembayaran_utang')" class="px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500">Pembayaran Utang</button>
          </div>
        </div>
        <datalist id="acc-dl-po"></datalist><datalist id="acc-dl-pr"></datalist><datalist id="acc-dl-wo"></datalist><datalist id="acc-dl-akun"></datalist>
      </div>

      <!-- Form voucher multi-baris -->
      <div class="perm-edit-only bg-white rounded-2xl border border-slate-200 shadow-sm">
        <div class="px-3.5 py-2.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2"><i class="fa-solid fa-pen-to-square text-blue-600"></i> <span id="acc-f-title">Input Voucher Jurnal Baru</span></h3>
          <div class="flex flex-wrap gap-1.5">
            <button type="button" onclick="accAddLine()" class="<?= $aBtn2 ?>"><i class="fa-solid fa-plus"></i> Tambah Baris</button>
            <button type="button" onclick="accBalanceLine()" class="<?= $aBtn2 ?>"><i class="fa-solid fa-scale-balanced"></i> Baris Penyeimbang</button>
            <button type="button" onclick="accResetForm()" class="<?= $aBtn2 ?>"><i class="fa-solid fa-rotate-left"></i> Reset</button>
          </div>
        </div>
        <div class="p-3.5 space-y-3">
          <input type="hidden" id="acc-f-id">
          <div class="grid grid-cols-2 md:grid-cols-5 gap-2">
            <div><label class="<?= $aLbl ?>">Tanggal</label><input type="date" id="acc-f-tanggal" onchange="accOnDateChange()" class="<?= $aInp ?>"></div>
            <div><label class="<?= $aLbl ?>">No Transaksi</label><div class="flex gap-1"><input type="text" id="acc-f-no" class="<?= $aInp ?> font-mono" placeholder="JV-YYYYMM-001">
              <button type="button" onclick="accRegenNo()" title="Nomor otomatis" class="px-2 rounded-lg bg-slate-100 border border-slate-300 text-slate-600"><i class="fa-solid fa-rotate"></i></button></div></div>
            <div><label class="<?= $aLbl ?>">Divisi</label><input type="text" id="acc-f-divisi" list="acc-dl-divisi" class="<?= $aInp ?>"><datalist id="acc-dl-divisi"></datalist></div>
            <div><label class="<?= $aLbl ?>">User</label><input type="text" id="acc-f-user" class="<?= $aInp ?>"></div>
            <div class="col-span-2 md:col-span-1"><label class="<?= $aLbl ?>">Keterangan Voucher</label><input type="text" id="acc-f-ket" class="<?= $aInp ?>"></div>
          </div>
          <div class="overflow-x-auto custom-scrollbar border border-slate-200 rounded-xl">
            <table class="w-full text-[11px] text-left border-collapse whitespace-nowrap">
              <thead class="bg-slate-100 text-slate-600 uppercase text-[10px] font-bold">
                <tr>
                  <th class="py-2 px-2 w-8">#</th><th class="py-2 px-2 min-w-[110px]">No Akun</th><th class="py-2 px-2 min-w-[170px]">Jenis Biaya (auto)</th>
                  <th class="py-2 px-2 min-w-[220px]">Transaksi / Deskripsi</th><th class="py-2 px-2 w-16">Qty</th><th class="py-2 px-2 w-16">Satuan</th>
                  <th class="py-2 px-2 min-w-[120px]">Harga</th><th class="py-2 px-2 w-14">D/K</th><th class="py-2 px-2 text-right min-w-[110px] text-emerald-700">Debit</th>
                  <th class="py-2 px-2 text-right min-w-[110px] text-rose-700">Kredit</th><th class="py-2 px-2 min-w-[130px]">Customer</th><th class="py-2 px-2 min-w-[130px]">Supplier</th>
                  <th class="py-2 px-2 min-w-[120px]">No Invoice</th><th class="py-2 px-2 min-w-[110px]">No PO</th><th class="py-2 px-2 min-w-[110px]">No PR</th><th class="py-2 px-2 min-w-[110px]">No WO</th><th class="py-2 px-2"></th>
                </tr>
              </thead>
              <tbody id="acc-f-lines" class="divide-y divide-slate-100"></tbody>
            </table>
          </div>
          <div class="flex flex-col md:flex-row md:items-center justify-between gap-2">
            <div class="flex flex-wrap gap-2 text-xs font-bold">
              <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200">Debit: <span id="acc-f-td" class="font-mono">Rp 0</span></span>
              <span class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-800 border border-rose-200">Kredit: <span id="acc-f-tk" class="font-mono">Rp 0</span></span>
              <span id="acc-f-diff" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 border border-slate-200">Selisih: Rp 0</span>
            </div>
            <div class="flex gap-2">
              <button type="button" id="acc-f-cancel" onclick="accResetForm()" class="hidden <?= $aBtn2 ?>">Batal Edit</button>
              <button type="button" onclick="accSaveVoucher()" class="text-xs font-bold px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white shadow-sm flex items-center gap-1.5"><i class="fa-solid fa-floppy-disk"></i> Simpan Voucher Jurnal</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Tabel jurnal -->
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-3 space-y-2">
        <div class="flex items-center justify-between gap-2">
          <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-700"><i class="fa-solid fa-filter text-blue-600 mr-1"></i> Filter Tabel Jurnal</h4>
          <button type="button" onclick="accResetFilter('jv')" class="<?= $aBtn2 ?>"><i class="fa-solid fa-rotate-left"></i> Reset Filter</button>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-10 gap-2">
          <div class="col-span-2"><label class="<?= $aLbl ?>">Cari</label><input type="text" id="acc-jv-q" oninput="accRenderJurnal()" placeholder="No transaksi, deskripsi, invoice, PO, PR, WO..." class="<?= $aInp ?>"></div>
          <div><label class="<?= $aLbl ?>">No Akun</label><select id="acc-jv-akun" onchange="accRenderJurnal()" class="<?= $aInp ?>"></select></div>
          <div><label class="<?= $aLbl ?>">Customer</label><select id="acc-jv-cust" onchange="accRenderJurnal()" class="<?= $aInp ?>"></select></div>
          <div><label class="<?= $aLbl ?>">Supplier</label><select id="acc-jv-supp" onchange="accRenderJurnal()" class="<?= $aInp ?>"></select></div>
          <div><label class="<?= $aLbl ?>">Divisi</label><select id="acc-jv-div" onchange="accRenderJurnal()" class="<?= $aInp ?>"></select></div>
          <?= $aDate('acc-jv', 'accRenderJurnal()') ?>
        </div>
      </div>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="<?= $aScroll ?>">
          <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
            <thead class="<?= $aThead ?>">
              <tr>
                <th class="py-2.5 px-3 text-center sticky left-0 z-30 bg-slate-800">Aksi</th>
                <th class="py-2.5 px-3">Tanggal</th><th class="py-2.5 px-3">No Transaksi</th><th class="py-2.5 px-3">No Akun</th><th class="py-2.5 px-3">Jenis Biaya</th>
                <th class="py-2.5 px-3 min-w-[240px]">Transaksi / Deskripsi</th><th class="py-2.5 px-3">Customer</th><th class="py-2.5 px-3">Supplier</th>
                <th class="py-2.5 px-3">No Invoice</th><th class="py-2.5 px-3">No PO</th><th class="py-2.5 px-3">No PR</th><th class="py-2.5 px-3">No WO</th>
                <th class="py-2.5 px-3 text-right text-emerald-300">Debit</th><th class="py-2.5 px-3 text-right text-rose-300">Kredit</th>
                <th class="py-2.5 px-3">Divisi</th><th class="py-2.5 px-3">User</th>
              </tr>
            </thead>
            <tbody id="acc-jv-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
            <tfoot id="acc-jv-foot" class="bg-slate-100 font-bold text-slate-900 border-t-2 border-slate-300 sticky bottom-0 z-10"></tfoot>
          </table>
        </div>
      </div>
    </div>

    <!-- ==================== ACCOUNTING -> BUKU BESAR & NERACA SALDO ==================== -->
    <div id="tab-content-accbuku" class="hidden space-y-3">
      <?= $aHead('fa-book-open', 'Buku Besar (General Ledger) &amp; Neraca Saldo', 'Mutasi per akun dengan saldo berjalan, saldo awal otomatis sebelum periode filter.',
        "<button type=\"button\" onclick=\"accExport('bukubesar')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Buku Besar</button>
         <button type=\"button\" onclick=\"accExport('neracasaldo')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Neraca Saldo</button>") ?>
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-3 space-y-2">
        <div class="flex items-center justify-between gap-2">
          <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-700"><i class="fa-solid fa-filter text-blue-600 mr-1"></i> Filter Buku Besar</h4>
          <button type="button" onclick="accResetFilter('bb')" class="<?= $aBtn2 ?>"><i class="fa-solid fa-rotate-left"></i> Reset Filter</button>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-10 gap-2">
          <div class="col-span-2"><label class="<?= $aLbl ?>">Akun</label><select id="acc-bb-akun" onchange="accRenderBuku()" class="<?= $aInp ?>"></select></div>
          <div class="col-span-2"><label class="<?= $aLbl ?>">Cari</label><input type="text" id="acc-bb-q" oninput="accRenderBuku()" placeholder="Deskripsi, invoice, PO, PR, WO..." class="<?= $aInp ?>"></div>
          <div><label class="<?= $aLbl ?>">Customer</label><select id="acc-bb-cust" onchange="accRenderBuku()" class="<?= $aInp ?>"></select></div>
          <div><label class="<?= $aLbl ?>">Supplier</label><select id="acc-bb-supp" onchange="accRenderBuku()" class="<?= $aInp ?>"></select></div>
          <?= $aDate('acc-bb', 'accRenderBuku()') ?>
        </div>
      </div>
      <div class="bg-gradient-to-r from-slate-900 to-blue-950 text-white rounded-2xl p-3.5 grid grid-cols-2 md:grid-cols-5 gap-3 text-xs">
        <div class="col-span-2"><div class="text-slate-400 text-[10px] uppercase font-bold">Akun</div><div id="acc-bb-card-name" class="font-extrabold text-sm">-</div><div id="acc-bb-card-cat" class="text-[11px] text-slate-300"></div></div>
        <div><div class="text-slate-400 text-[10px] uppercase font-bold">Saldo Awal</div><div id="acc-bb-card-awal" class="font-mono font-bold">-</div></div>
        <div><div class="text-slate-400 text-[10px] uppercase font-bold">Mutasi Debit / Kredit</div><div id="acc-bb-card-mut" class="font-mono font-bold">-</div></div>
        <div><div class="text-slate-400 text-[10px] uppercase font-bold">Saldo Akhir</div><div id="acc-bb-card-akhir" class="font-mono font-extrabold text-amber-300 text-sm">-</div></div>
      </div>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="<?= $aScroll ?>">
          <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
            <thead class="<?= $aThead ?>">
              <tr>
                <th class="py-2.5 px-3 sticky left-0 z-30 bg-slate-800">Tanggal</th><th class="py-2.5 px-3">No Transaksi</th><th class="py-2.5 px-3">No Akun</th>
                <th class="py-2.5 px-3 min-w-[240px]">Deskripsi</th><th class="py-2.5 px-3">No Invoice</th><th class="py-2.5 px-3">Customer</th><th class="py-2.5 px-3">Supplier</th>
                <th class="py-2.5 px-3">No PO</th><th class="py-2.5 px-3">No PR</th><th class="py-2.5 px-3">No WO</th>
                <th class="py-2.5 px-3 text-right text-emerald-300">Debit</th><th class="py-2.5 px-3 text-right text-rose-300">Kredit</th><th class="py-2.5 px-3 text-right text-amber-300">Saldo Berjalan</th>
              </tr>
            </thead>
            <tbody id="acc-bb-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
            <tfoot id="acc-bb-foot" class="bg-slate-100 font-bold text-slate-900 border-t-2 border-slate-300 sticky bottom-0 z-10"></tfoot>
          </table>
        </div>
      </div>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-xs font-bold text-slate-800"><i class="fa-solid fa-table-list text-indigo-600 mr-1"></i> Neraca Saldo (Trial Balance) — sesuai filter tanggal</h3>
          <label class="text-[11px] text-slate-600 flex items-center gap-1.5"><input type="checkbox" id="acc-tb-zero" onchange="accRenderBuku()" class="rounded"> Tampilkan akun saldo nol</label>
        </div>
        <div class="<?= $aScroll ?>">
          <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
            <thead class="<?= $aThead ?>">
              <tr>
                <th class="py-2.5 px-3">No Akun</th><th class="py-2.5 px-3">Nama Akun</th><th class="py-2.5 px-3">Kategori</th>
                <th class="py-2.5 px-3 text-right">Mutasi Debit</th><th class="py-2.5 px-3 text-right">Mutasi Kredit</th>
                <th class="py-2.5 px-3 text-right text-emerald-300">Saldo Debit</th><th class="py-2.5 px-3 text-right text-rose-300">Saldo Kredit</th>
              </tr>
            </thead>
            <tbody id="acc-tb-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
            <tfoot id="acc-tb-foot" class="bg-slate-100 font-bold text-slate-900 border-t-2 border-slate-300 sticky bottom-0 z-10"></tfoot>
          </table>
        </div>
      </div>
    </div>

    <!-- ==================== ACCOUNTING -> MONITORING INVOICE & AGING ==================== -->
    <div id="tab-content-accinvoice" class="hidden space-y-3">
      <?= $aHead('fa-file-invoice-dollar', 'Monitoring Invoice Customer &amp; Supplier + Aging', 'Data invoice langsung dari Finance AR &amp; AP (3-way PO / PR / WO) + status pencatatan di Jurnal.',
        "<button type=\"button\" onclick=\"accExport('invoice')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Monitoring</button>
         <button type=\"button\" onclick=\"accExport('aging')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Aging</button>") ?>
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
        <?= $aKpi('acc-i-ar', 'Piutang Customer (Open)', 'fa-hand-holding-dollar', 'emerald') ?>
        <?= $aKpi('acc-i-ap', 'Utang Supplier (Open)', 'fa-receipt', 'amber') ?>
        <?= $aKpi('acc-i-total', 'Total Nilai Invoice', 'fa-layer-group', 'blue') ?>
        <?= $aKpi('acc-i-unjournal', 'Invoice Belum Dijurnal', 'fa-triangle-exclamation', 'rose') ?>
      </div>
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-3 space-y-2">
        <div class="flex items-center justify-between gap-2">
          <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-700"><i class="fa-solid fa-filter text-rose-600 mr-1"></i> Filter Monitoring Invoice</h4>
          <button type="button" onclick="accResetFilter('inv')" class="<?= $aBtn2 ?>"><i class="fa-solid fa-rotate-left"></i> Reset Filter</button>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-10 gap-2">
          <div class="col-span-2"><label class="<?= $aLbl ?>">Cari</label><input type="text" id="acc-inv-q" oninput="accRenderInvoice()" placeholder="No invoice, PO, PR, WO, partner..." class="<?= $aInp ?>"></div>
          <div><label class="<?= $aLbl ?>">Kategori</label><select id="acc-inv-type" onchange="accRenderInvoice()" class="<?= $aInp ?>"><option value="">Semua</option><option value="AR">Piutang Customer (AR)</option><option value="AP">Utang Supplier (AP)</option></select></div>
          <div><label class="<?= $aLbl ?>">Status Bayar</label><select id="acc-inv-status" onchange="accRenderInvoice()" class="<?= $aInp ?>"><option value="">Semua</option><option value="Open">Belum Lunas</option><option value="Sebagian">Dibayar Sebagian</option><option value="Lunas">Lunas</option></select></div>
          <div><label class="<?= $aLbl ?>">Jurnal</label><select id="acc-inv-jr" onchange="accRenderInvoice()" class="<?= $aInp ?>"><option value="">Semua</option><option value="Y">Sudah Dijurnal</option><option value="N">Belum Dijurnal</option></select></div>
          <div><label class="<?= $aLbl ?>">Customer / Supplier</label><select id="acc-inv-partner" onchange="accRenderInvoice()" class="<?= $aInp ?>"></select></div>
          <?= $aDate('acc-inv', 'accRenderInvoice()') ?>
        </div>
      </div>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="<?= $aScroll ?>">
          <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
            <thead class="<?= $aThead ?>">
              <tr>
                <th class="py-2.5 px-3 sticky left-0 z-30 bg-slate-800">No Invoice</th><th class="py-2.5 px-3">Tgl Invoice</th><th class="py-2.5 px-3">Jatuh Tempo</th>
                <th class="py-2.5 px-3">Kategori</th><th class="py-2.5 px-3">Customer / Supplier</th><th class="py-2.5 px-3">No PO</th><th class="py-2.5 px-3">No PR</th><th class="py-2.5 px-3">No WO</th>
                <th class="py-2.5 px-3 text-center">3-Way Match</th><th class="py-2.5 px-3 text-right">Total Tagihan</th><th class="py-2.5 px-3 text-right">Terbayar</th>
                <th class="py-2.5 px-3 text-right text-amber-300">Sisa</th><th class="py-2.5 px-3 text-center">Status</th><th class="py-2.5 px-3 text-center">Umur</th><th class="py-2.5 px-3 text-center">Jurnal</th>
              </tr>
            </thead>
            <tbody id="acc-inv-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
            <tfoot id="acc-inv-foot" class="bg-slate-100 font-bold text-slate-900 border-t-2 border-slate-300 sticky bottom-0 z-10"></tfoot>
          </table>
        </div>
      </div>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200">
          <h3 class="text-xs font-bold text-slate-800"><i class="fa-solid fa-hourglass-half text-amber-600 mr-1"></i> Analisis Umur Piutang &amp; Utang (AR / AP Aging Schedule)</h3>
          <p class="text-[11px] text-slate-500">Sisa tagihan belum lunas dikelompokkan berdasarkan umur jatuh tempo (sesuai filter di atas).</p>
        </div>
        <div class="overflow-x-auto custom-scrollbar">
          <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
            <thead class="bg-slate-800 text-white text-[10px] uppercase font-bold">
              <tr>
                <th class="py-2 px-3">Customer / Supplier</th><th class="py-2 px-3">Tipe</th><th class="py-2 px-3 text-right">Belum Jatuh Tempo</th>
                <th class="py-2 px-3 text-right">1 – 30 Hari</th><th class="py-2 px-3 text-right">31 – 60 Hari</th><th class="py-2 px-3 text-right">61 – 90 Hari</th>
                <th class="py-2 px-3 text-right">&gt; 90 Hari</th><th class="py-2 px-3 text-right bg-slate-950">Total Sisa</th>
              </tr>
            </thead>
            <tbody id="acc-aging-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
            <tfoot id="acc-aging-foot" class="bg-slate-100 font-bold text-slate-900 border-t-2 border-slate-300"></tfoot>
          </table>
        </div>
      </div>
    </div>

    <!-- ==================== ACCOUNTING -> LAPORAN KEUANGAN ==================== -->
    <div id="tab-content-acclaporan" class="hidden space-y-3">
      <?= $aHead('fa-file-invoice', 'Laporan Keuangan', 'Laba Rugi, Neraca &amp; Arus Kas otomatis dari Jurnal Umum — pilih beberapa bulan sekaligus.',
        "<button type=\"button\" onclick=\"accExport('laporan')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Excel Laporan</button>
         <button type=\"button\" onclick=\"accPrintReport()\" class=\"text-xs font-bold px-3 py-1.5 rounded-lg flex items-center gap-1.5 bg-slate-900 hover:bg-slate-800 text-white\"><i class=\"fa-solid fa-print\"></i> Cetak</button>") ?>
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-3 space-y-2.5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2">
          <div class="flex flex-wrap gap-1.5" id="acc-rep-types">
            <button type="button" data-rep="labarugi" onclick="accSetReport('labarugi')" class="px-3 py-1.5 text-xs font-bold rounded-lg"><i class="fa-solid fa-file-invoice mr-1"></i> Laba Rugi</button>
            <button type="button" data-rep="neraca" onclick="accSetReport('neraca')" class="px-3 py-1.5 text-xs font-bold rounded-lg"><i class="fa-solid fa-scale-balanced mr-1"></i> Neraca</button>
            <button type="button" data-rep="aruskas" onclick="accSetReport('aruskas')" class="px-3 py-1.5 text-xs font-bold rounded-lg"><i class="fa-solid fa-money-bill-transfer mr-1"></i> Arus Kas</button>
          </div>
          <div class="flex flex-wrap items-center gap-2 text-[11px]">
            <select id="acc-rep-year" onchange="accRenderLaporan()" class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white font-bold"></select>
            <select id="acc-rep-mode" onchange="accRenderLaporan()" class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white"><option value="lengkap">Tampilan Lengkap (Rincian Akun)</option><option value="ringkas">Tampilan Ringkas (Grup)</option></select>
            <label class="flex items-center gap-1 bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5"><input type="checkbox" id="acc-rep-code" checked onchange="accRenderLaporan()" class="rounded"> No. Akun</label>
            <label class="flex items-center gap-1 bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5"><input type="checkbox" id="acc-rep-zero" onchange="accRenderLaporan()" class="rounded"> Akun Saldo Nol</label>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
          <span class="font-bold text-slate-600 mr-1"><i class="fa-regular fa-calendar-check text-red-700"></i> Periode:</span>
          <?php foreach (['all' => 'Jan–Des', 'q1' => 'Q1', 'q2' => 'Q2', 'q3' => 'Q3', 'q4' => 'Q4', 's1' => 'Semester 1', 's2' => 'Semester 2'] as $k => $l): ?>
          <button type="button" onclick="accMonthPreset('<?= $k ?>')" class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 font-semibold text-slate-700"><?= $l ?></button>
          <?php endforeach; ?>
          <div id="acc-rep-months" class="flex flex-wrap gap-1 ml-1"></div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
          <input type="text" id="acc-rep-divisi" oninput="accRenderLaporan()" placeholder="Filter Divisi..." class="<?= $aInp ?>">
          <input type="text" id="acc-rep-invoice" oninput="accRenderLaporan()" placeholder="Filter No Invoice..." class="<?= $aInp ?>">
          <select id="acc-rep-cust" onchange="accRenderLaporan()" class="<?= $aInp ?>"></select>
          <select id="acc-rep-supp" onchange="accRenderLaporan()" class="<?= $aInp ?>"></select>
        </div>
      </div>
      <div id="acc-rep-sheet" class="bg-white rounded-2xl border border-slate-300 shadow-sm overflow-hidden"></div>
    </div>

    <!-- ==================== ACCOUNTING -> ANALISIS & RASIO ==================== -->
    <div id="tab-content-accanalisis" class="hidden space-y-3">
      <?= $aHead('fa-chart-pie', 'Analisis Kinerja &amp; Rasio Keuangan', 'Likuiditas, profitabilitas, solvabilitas &amp; aktivitas — dihitung otomatis dari Jurnal.',
        "<select id=\"acc-ana-year\" onchange=\"accRenderAnalisis()\" class=\"text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white font-bold\"></select>
         <select id=\"acc-ana-periode\" onchange=\"accRenderAnalisis()\" class=\"text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white\"><option value=\"ALL\">Akumulasi Jan–Des</option><option value=\"Q1\">Kuartal 1</option><option value=\"Q2\">Kuartal 2</option><option value=\"Q3\">Kuartal 3</option><option value=\"Q4\">Kuartal 4</option>"
         . implode('', array_map(fn($i, $n) => '<option value="' . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . "\">Bulan $n</option>", range(1, 12), ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']))
         . "</select>
         <button type=\"button\" onclick=\"accExport('analisis')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Rasio</button>") ?>
      <div id="acc-ana-kpi" class="grid grid-cols-2 lg:grid-cols-5 gap-2.5"></div>
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm p-3">
          <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-700 mb-2">Tren Bulanan: Pendapatan, Beban &amp; Laba Bersih</h4>
          <div class="h-60 relative"><canvas id="acc-chart-trend"></canvas></div>
        </div>
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm p-3">
          <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-700 mb-2">Komposisi Beban &amp; HPP</h4>
          <div class="h-60 relative"><canvas id="acc-chart-expense"></canvas></div>
        </div>
      </div>
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm p-3">
          <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-700 mb-2">Struktur Neraca (Aset vs Kewajiban &amp; Ekuitas)</h4>
          <div class="h-52 relative"><canvas id="acc-chart-balance"></canvas></div>
        </div>
        <div class="lg:col-span-7 bg-gradient-to-br from-slate-900 to-slate-800 text-white rounded-2xl shadow-md p-4">
          <div class="text-amber-400 text-[11px] font-bold uppercase tracking-wider"><i class="fa-solid fa-lightbulb mr-1"></i> Executive Summary &amp; Rekomendasi Otomatis</div>
          <div id="acc-ana-notes" class="mt-2 space-y-2 text-xs text-slate-200 leading-relaxed"></div>
        </div>
      </div>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200"><h3 class="text-xs font-bold text-slate-800">Matriks Analisis Rasio Keuangan</h3></div>
        <div class="overflow-x-auto custom-scrollbar">
          <table class="w-full text-xs text-left border-collapse">
            <thead class="bg-slate-900 text-white text-[10px] uppercase font-bold">
              <tr><th class="py-2 px-3">Kategori</th><th class="py-2 px-3">Rasio</th><th class="py-2 px-3">Rumus</th><th class="py-2 px-3 text-right">Hasil</th><th class="py-2 px-3 text-center">Standar Ideal</th><th class="py-2 px-3 text-center">Status</th><th class="py-2 px-3">Interpretasi</th></tr>
            </thead>
            <tbody id="acc-ana-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ==================== ACCOUNTING -> MASTER COA & AUDIT LOG ==================== -->
    <div id="tab-content-accmaster" class="hidden space-y-3">
      <?= $aHead('fa-folder-tree', 'Master No Akun (COA) &amp; Audit Log', 'Customer, Supplier, Invoice, PO, PR &amp; WO memakai data Master Data &amp; Finance yang sudah ada — tidak perlu input ulang.',
        "<button type=\"button\" onclick=\"accExport('coa')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export COA</button>
         <button type=\"button\" onclick=\"accExport('audit')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Audit Log</button>") ?>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2">
          <h3 class="text-xs font-bold text-slate-800 mr-auto">Master Data No Akun &amp; Jenis Biaya (COA)</h3>
          <input type="text" id="acc-coa-q" oninput="accRenderMaster()" placeholder="Cari kode / nama akun..." class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 w-56">
          <select id="acc-coa-kat" onchange="accRenderMaster()" class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white"></select>
          <button type="button" onclick="accOpenCoa()" class="perm-edit-only text-xs font-bold px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white flex items-center gap-1.5"><i class="fa-solid fa-plus"></i> Tambah Akun</button>
        </div>
        <div class="<?= $aScroll ?>">
          <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
            <thead class="<?= $aThead ?>">
              <tr><th class="py-2.5 px-3 text-center sticky left-0 z-30 bg-slate-800">Aksi</th><th class="py-2.5 px-3">No Akun</th><th class="py-2.5 px-3">Jenis Biaya / Nama Akun</th><th class="py-2.5 px-3">Kategori Laporan</th><th class="py-2.5 px-3 text-center">Saldo Normal</th><th class="py-2.5 px-3 text-center">Dipakai</th><th class="py-2.5 px-3 text-right">Saldo Saat Ini</th></tr>
            </thead>
            <tbody id="acc-coa-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
          </table>
        </div>
      </div>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2">
          <h3 class="text-xs font-bold text-slate-800 mr-auto"><i class="fa-solid fa-clock-rotate-left text-blue-600 mr-1"></i> Log Aktivitas &amp; Jejak Audit Accounting</h3>
          <input type="text" id="acc-audit-q" oninput="accRenderAudit()" placeholder="Cari aktivitas / operator..." class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 w-56">
          <button type="button" onclick="accLoadAudit(true)" class="<?= $aBtn2 ?>"><i class="fa-solid fa-rotate"></i> Muat Ulang</button>
        </div>
        <div class="<?= $aScroll ?>">
          <table class="w-full text-xs text-left border-collapse">
            <thead class="<?= $aThead ?>">
              <tr><th class="py-2.5 px-3 whitespace-nowrap">Waktu</th><th class="py-2.5 px-3">Modul</th><th class="py-2.5 px-3">Aksi</th><th class="py-2.5 px-3">Keterangan Detail</th><th class="py-2.5 px-3">Operator</th></tr>
            </thead>
            <tbody id="acc-audit-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ==================== ACCOUNTING -> REFERENSI PAJAK & PSAK ==================== -->
    <div id="tab-content-accref" class="hidden space-y-3">
      <?= $aHead('fa-scale-balanced', 'Referensi Pajak (PPN &amp; PPh), Jurnal Standar &amp; PSAK', 'Panduan praktis tim Finance, Accounting &amp; Purchasing PT Panca Putra Madani.',
        "<button type=\"button\" onclick=\"accExport('referensi')\" class=\"$aXls\"><i class=\"fa-solid fa-file-excel\"></i> Export Referensi</button>") ?>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto custom-scrollbar">
          <table id="acc-ref-table" class="w-full text-xs text-left border-collapse">
            <thead class="bg-slate-900 text-white text-[10px] uppercase font-bold">
              <tr><th class="py-2 px-3">Kelompok</th><th class="py-2 px-3">Topik</th><th class="py-2 px-3">Tarif / Akun</th><th class="py-2 px-3">Keterangan / Jurnal</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
              <?php
              $refs = [
                  ['Pajak', 'PPN (Pajak Pertambahan Nilai)', '11%', 'Penjualan: (K) 2-1201 PPN Keluaran. Pembelian: (D) 1-1501 PPN Masukan.'],
                  ['Pajak', 'PPh Pasal 23 (dengan NPWP)', '2% dari DPP', 'Dipotong atas jasa instalasi, fabrikasi, maintenance, servis mesin & sewa alat. Dipotong customer: (D) 1-1402. Dipotong ke vendor: (K) 2-1203.'],
                  ['Pajak', 'PPh Pasal 4 ayat (2) Final', '10% sewa tanah/bangunan', 'Sewa workshop & gudang serta jasa konstruksi sesuai kualifikasi SBU. Utang pajak: (K) 2-1203.'],
                  ['Pajak', 'PPh Pasal 22 Impor', '2,5% (API) / 7,5% (non-API)', 'Dari nilai impor (CIF + Bea Masuk) untuk komponen hydraulic/elektrik impor.'],
                  ['Pajak', 'PPh Pasal 21 Karyawan', 'Tarif progresif / TER', 'Dipotong dari gaji: (K) 2-1202 Utang PPh 21.'],
                  ['Jurnal Standar', 'A. Penjualan Kredit + PPN 11%', '1-1201 / 4-1101 / 2-1201', '(D) Piutang Usaha = DPP + PPN · (K) Pendapatan Usaha = DPP · (K) PPN Keluaran = 11% × DPP'],
                  ['Jurnal Standar', 'B. Jasa + PPN 11% − PPh 23 (2%)', '1-1201 / 1-1402 / 4-1102 / 2-1201', '(D) Piutang = DPP + PPN − PPh23 · (D) PPh 23 Dibayar Dimuka = 2% × DPP · (K) Pendapatan Jasa = DPP · (K) PPN Keluaran'],
                  ['Jurnal Standar', 'C. Pembelian Kredit + PPN Masukan', '5-1101 / 1-1501 / 2-1101', '(D) Material / HPP = DPP · (D) PPN Masukan = 11% × DPP · (K) Utang Usaha Supplier = DPP + PPN'],
                  ['Jurnal Standar', 'D. Pembelian Tunai', '5-1101 / 1-1102', '(D) Material / HPP · (K) Bank'],
                  ['Jurnal Standar', 'E. Pelunasan Piutang', '1-1102 / 1-1201', '(D) Bank · (K) Piutang Usaha'],
                  ['Jurnal Standar', 'F. Pembayaran Utang Supplier', '2-1101 / 1-1102', '(D) Utang Usaha · (K) Bank'],
                  ['PSAK', 'PSAK 72 – Pendapatan dari Kontrak dengan Pelanggan', '5 langkah', 'Identifikasi kontrak, kewajiban pelaksanaan, harga transaksi, alokasi harga, pengakuan saat kewajiban terpenuhi (serah terima / progres proyek).'],
                  ['PSAK', 'PSAK 14 – Persediaan', 'Biaya / NRV terendah', 'Material, WIP & barang jadi dicatat sebesar biaya atau nilai realisasi neto, mana yang lebih rendah.'],
                  ['PSAK', 'PSAK 16 – Aset Tetap', 'Penyusutan', 'Mesin, kendaraan & bangunan disusutkan sistematis: (D) 6-1401 Beban Penyusutan · (K) 1-2201/1-2202 Akumulasi Penyusutan.'],
                  ['PSAK', 'PSAK 71 – Instrumen Keuangan (ECL)', 'Cadangan piutang', 'Cadangan kerugian piutang berdasarkan expected credit loss: (D) Beban · (K) 1-1203 Cadangan Kerugian Piutang.'],
                  ['Kontrol Internal', '3-Way Matching', 'PR → PO → Invoice', 'Pastikan No PR, No PO & No Invoice cocok sebelum utang dibayar; nilai & qty sesuai penerimaan barang.'],
                  ['Kontrol Internal', 'Segregation of Duties', 'Pemisahan tugas', 'Pembuat PR, approver, purchasing, penerima barang & pembayar dipegang orang berbeda. Hapus data hanya Admin.'],
                  ['Kontrol Internal', 'Rekonsiliasi Bulanan', 'Bank, AR, AP, PPN', 'Cocokkan saldo Buku Besar dengan rekening koran, aging AR/AP & SPT Masa PPN setiap akhir bulan.'],
              ];
              foreach ($refs as [$g, $t, $r, $k]): ?>
              <tr class="hover:bg-slate-50"><td class="py-2 px-3 font-bold text-slate-500"><?= $g ?></td><td class="py-2 px-3 font-bold text-slate-800"><?= $t ?></td><td class="py-2 px-3 font-mono text-blue-700 whitespace-nowrap"><?= $r ?></td><td class="py-2 px-3"><?= $k ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Modal Master Akun (COA) -->
    <div id="acc-coa-modal" class="hidden fixed inset-0 z-[90] bg-slate-900/60 flex items-center justify-center p-4" onclick="if (event.target === this) accCloseCoa()">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
          <h3 id="acc-coa-title" class="text-sm font-bold text-slate-800">Tambah Akun</h3>
          <button type="button" onclick="accCloseCoa()" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="p-4 space-y-2.5">
          <input type="hidden" id="acc-coa-id">
          <div class="grid grid-cols-3 gap-2">
            <div><label class="<?= $aLbl ?>">No Akun</label><input type="text" id="acc-coa-kode" class="<?= $aInp ?> font-mono" placeholder="6-1501"></div>
            <div class="col-span-2"><label class="<?= $aLbl ?>">Saldo Normal</label><select id="acc-coa-normal" class="<?= $aInp ?>"><option>Debit</option><option>Kredit</option></select></div>
          </div>
          <div><label class="<?= $aLbl ?>">Jenis Biaya / Nama Akun</label><input type="text" id="acc-coa-nama" class="<?= $aInp ?>"></div>
          <div><label class="<?= $aLbl ?>">Kategori Laporan</label><select id="acc-coa-kategori" class="<?= $aInp ?>"></select></div>
          <p class="text-[10px] text-slate-500">Mengubah No Akun otomatis memperbarui baris jurnal yang memakai nomor lama.</p>
        </div>
        <div class="px-4 py-3 border-t border-slate-200 flex justify-end gap-2">
          <button type="button" onclick="accCloseCoa()" class="<?= $aBtn2 ?>">Batal</button>
          <button type="button" onclick="accSaveCoa()" class="text-xs font-bold px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Simpan</button>
        </div>
      </div>
    </div>
