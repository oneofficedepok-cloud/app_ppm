<?php
/**
 * Tampilan PETTY CASH (di-include dari index.php di dalam <main>):
 *   #tab-content-pettycash : Finance -> Petty Cash (Control & Ledger)
 *   #tab-content-pcpur     : Purchasing -> Petty Cash Purchasing
 * Logika di assets/js/pettycash.js, API di api/petty_cash.php.
 */
if (!defined('APP_NAME')) exit;
$pcInp = 'w-full text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-slate-50';
$pcLbl = 'block text-[10px] font-bold uppercase text-slate-500 mb-0.5';
$pcFInp = 'w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 outline-none';
$pcFLbl = 'block text-[11px] font-bold text-slate-600 mb-1';
$pcMonths = '<option value="ALL">Semua Bulan</option>' . implode('', array_map(fn($i, $n) => "<option value=\"$i\">$n</option>",
    range(1, 12), ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']));
$pcBtn = 'text-xs font-semibold px-3 py-2 rounded-lg flex items-center gap-2 transition shadow-sm';
/** Filter bar bersama: Cari, Akun, (Supplier), User, Dari, Sampai, Bulan, Tahun. */
$pcFilters = function (string $p, bool $supplier) use ($pcInp, $pcLbl, $pcMonths) {
    $on = "pcRender('$p')";
    $h = "<div class=\"col-span-2\"><label class=\"$pcLbl\">Cari</label><input type=\"text\" id=\"pc-$p-q\" oninput=\"$on\" placeholder=\"No Surat, aktivitas, supplier, user" . ($p === 'pur' ? ', WO' : ', plat') . "...\" class=\"$pcInp\"></div>";
    $h .= "<div><label class=\"$pcLbl\">Akun Biaya</label><select id=\"pc-$p-akun\" onchange=\"$on\" class=\"$pcInp\"><option value=\"ALL\">Semua Akun</option></select></div>";
    if ($supplier) $h .= "<div><label class=\"$pcLbl\">Supplier</label><select id=\"pc-$p-supplier\" onchange=\"$on\" class=\"$pcInp\"><option value=\"ALL\">Semua Supplier</option></select></div>";
    $h .= "<div><label class=\"$pcLbl\">User</label><select id=\"pc-$p-user\" onchange=\"$on\" class=\"$pcInp\"><option value=\"ALL\">Semua User</option></select></div>";
    $h .= "<div><label class=\"$pcLbl\">Dari Tanggal</label><input type=\"date\" id=\"pc-$p-from\" onchange=\"$on\" class=\"$pcInp\"></div>";
    $h .= "<div><label class=\"$pcLbl\">Sampai Tanggal</label><input type=\"date\" id=\"pc-$p-to\" onchange=\"$on\" class=\"$pcInp\"></div>";
    $h .= "<div><label class=\"$pcLbl\">Bulan</label><select id=\"pc-$p-month\" onchange=\"$on\" class=\"$pcInp\">$pcMonths</select></div>";
    $h .= "<div><label class=\"$pcLbl\">Tahun</label><select id=\"pc-$p-year\" onchange=\"$on\" class=\"$pcInp\"><option value=\"ALL\">Semua Tahun</option></select></div>";
    return $h;
};
?>
    <!-- ==================== FINANCE -> PETTY CASH (CONTROL & LEDGER) ==================== -->
    <div id="tab-content-pettycash" class="hidden space-y-3">
      <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-bold text-slate-800">Petty Cash — Control &amp; Ledger (Kas Kecil)</h2>
          <p class="text-xs text-slate-500">Saldo berjalan, realisasi BOP, rembes / refund &amp; status penyelesaian dihitung otomatis.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <div class="flex bg-slate-100 p-0.5 rounded-lg border border-slate-200 text-xs font-bold">
            <button type="button" id="pc-fin-vbtn-ledger" onclick="pcView('fin', 'ledger')" class="px-3 py-1.5 rounded-md">Buku Besar</button>
            <button type="button" id="pc-fin-vbtn-report" onclick="pcView('fin', 'report')" class="px-3 py-1.5 rounded-md">Laporan &amp; Pivot</button>
          </div>
          <button type="button" onclick="pcExport('fin')" class="bg-emerald-600 hover:bg-emerald-700 text-white <?= $pcBtn ?>"><i class="fa-solid fa-file-excel"></i><span>Export Excel</span></button>
          <button type="button" onclick="pcResetFilters('fin')" class="bg-white hover:bg-rose-50 border border-rose-300 text-rose-600 <?= $pcBtn ?>"><i class="fa-solid fa-rotate-left"></i><span>Reset Filter</span></button>
          <button type="button" onclick="pcOpenForm('fin')" class="pc-edit bg-blue-700 hover:bg-blue-800 text-white <?= $pcBtn ?>"><i class="fa-solid fa-plus"></i><span>Tambah Transaksi</span></button>
        </div>
      </div>

      <div id="pc-fin-kpi" class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2"></div>

      <div id="pc-fin-view-ledger" class="space-y-3">
        <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-200 space-y-2.5">
          <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2.5"><?= $pcFilters('fin', false) ?></div>
          <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Status</span>
            <div id="pc-fin-status" class="flex flex-wrap gap-1.5"></div>
            <span id="pc-fin-count" class="ml-auto text-[11px] font-bold text-slate-500"></span>
          </div>
        </div>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
          <div class="overflow-auto custom-scrollbar" style="max-height: calc(100vh - var(--app-top-h, 160px) - 90px); min-height: 220px;">
            <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
              <thead class="bg-slate-900 text-slate-100 uppercase tracking-wider text-[10px] font-bold sticky top-0 z-20">
                <tr>
                  <th class="py-2.5 px-3 text-center sticky left-0 z-30 bg-slate-800">Aksi</th>
                  <th class="py-2.5 px-3 text-center">Status</th><th class="py-2.5 px-3">Tanggal</th><th class="py-2.5 px-3">No Surat</th>
                  <th class="py-2.5 px-3">Akun Biaya</th><th class="py-2.5 px-3 min-w-[260px]">Aktivitas</th><th class="py-2.5 px-3">Supplier / Customer</th>
                  <th class="py-2.5 px-3 text-right bg-slate-800">Saldo</th><th class="py-2.5 px-3 text-right text-emerald-300">Dana Reload (Debit)</th>
                  <th class="py-2.5 px-3 text-right text-indigo-300">Pengajuan BOP (Kredit)</th><th class="py-2.5 px-3 text-right text-amber-300">Nilai BOP (Kredit)</th>
                  <th class="py-2.5 px-3 text-right">Nilai Rembes</th><th class="py-2.5 px-3 text-right">Rembes / Refund</th><th class="py-2.5 px-3 text-right">Sisa</th>
                  <th class="py-2.5 px-3">User</th><th class="py-2.5 px-3">Kendaraan</th><th class="py-2.5 px-3">No Kendaraan</th><th class="py-2.5 px-3">Tgl Rembes / Refund</th>
                </tr>
              </thead>
              <tbody id="pc-fin-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
              <tfoot id="pc-fin-foot" class="bg-slate-100 font-bold text-slate-900 border-t-2 border-slate-300 sticky bottom-0 z-10"></tfoot>
            </table>
          </div>
          <div class="px-4 py-2 bg-slate-50 border-t border-slate-200 text-[11px] text-slate-500">
            <b>Rumus:</b> Saldo = saldo sebelumnya + Dana Reload − (Nilai BOP bila ada, selain itu Pengajuan BOP) ·
            Nilai Rembes = Pengajuan BOP − Nilai BOP · Sisa = Nilai Rembes − Rembes/Refund · Status SELESAI bila Sisa = 0.
            Sisa <span class="px-1 rounded bg-red-100 text-red-800 font-bold">(−) merah</span> <span class="px-1 rounded bg-amber-100 text-amber-900 font-bold">(+) kuning</span>.
          </div>
        </div>
      </div>

      <div id="pc-fin-view-report" class="hidden space-y-3">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div class="p-3 bg-slate-50 border-b border-slate-200 flex flex-col md:flex-row md:items-end justify-between gap-3">
            <div><h3 class="text-xs font-bold uppercase tracking-wider text-slate-700"><i class="fa-solid fa-table-cells text-blue-600 mr-1"></i>Tabel Pivot Dinamis</h3><p class="text-[11px] text-slate-500">Mengikuti filter di menu Buku Besar (tanggal, bulan, tahun, akun, user, status).</p></div>
            <div class="flex flex-wrap gap-2">
              <div><label class="<?= $pcLbl ?>">Baris Pivot</label><select id="pc-fin-prow" onchange="pcRenderReport('fin')" class="<?= $pcInp ?> font-semibold">
                <option value="akun_biaya">Akun Biaya</option><option value="user_nama">User / Pemohon</option><option value="period">Bulan (YYYY-MM)</option><option value="status">Status</option><option value="kendaraan">Kendaraan</option><option value="no_kendaraan">No Kendaraan</option><option value="supplier">Supplier / Customer</option></select></div>
              <div><label class="<?= $pcLbl ?>">Sub-Kelompok</label><select id="pc-fin-psub" onchange="pcRenderReport('fin')" class="<?= $pcInp ?> font-semibold">
                <option value="NONE">Tanpa Sub-Kelompok</option><option value="status">Status</option><option value="akun_biaya">Akun Biaya</option><option value="user_nama">User</option></select></div>
              <button type="button" onclick="pcExportPivot('fin')" class="self-end bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3 py-1.5 rounded-lg"><i class="fa-solid fa-file-excel"></i> Export Pivot</button>
            </div>
          </div>
          <div class="overflow-auto custom-scrollbar max-h-[420px]"><table id="pc-fin-pivot" class="w-full text-xs text-left border-collapse whitespace-nowrap"></table></div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-3"><h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Komposisi Nilai BOP per Akun</h3><div class="h-44"><canvas id="pc-fin-chart1"></canvas></div></div>
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-3"><h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Dana Reload vs Pengajuan vs Nilai BOP (per baris pivot)</h3><div class="h-44"><canvas id="pc-fin-chart2"></canvas></div></div>
        </div>
        <div class="bg-white rounded-2xl border border-rose-200 shadow-sm overflow-hidden">
          <div class="px-4 py-2.5 bg-rose-50 border-b border-rose-200 flex items-center justify-between gap-2">
            <div><h3 class="text-xs font-bold uppercase tracking-wider text-rose-900">Audit Transaksi Outstanding (BELUM SELESAI / Sisa ≠ 0)</h3><p class="text-[11px] text-rose-700">Perlu refund ke kas atau rembes (kurang bayar) ke user.</p></div>
            <span id="pc-fin-out-count" class="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-600 text-white">0</span>
          </div>
          <div class="overflow-auto custom-scrollbar max-h-[320px]"><table class="w-full text-[11px] text-left border-collapse whitespace-nowrap">
            <thead class="bg-slate-800 text-slate-100 uppercase text-[10px] sticky top-0"><tr><th class="py-2 px-3">Tanggal</th><th class="py-2 px-3">No Surat</th><th class="py-2 px-3">User</th><th class="py-2 px-3">Akun Biaya</th><th class="py-2 px-3 min-w-[220px]">Aktivitas</th><th class="py-2 px-3 text-right">Pengajuan BOP</th><th class="py-2 px-3 text-right">Nilai BOP</th><th class="py-2 px-3 text-right">Nilai Rembes</th><th class="py-2 px-3 text-right">Rembes/Refund</th><th class="py-2 px-3 text-right">Sisa</th><th class="py-2 px-3">Keterangan Audit</th></tr></thead>
            <tbody id="pc-fin-out" class="divide-y divide-slate-100"></tbody></table></div>
        </div>
      </div>
    </div>

    <!-- ==================== PURCHASING -> PETTY CASH PURCHASING ==================== -->
    <div id="tab-content-pcpur" class="hidden space-y-3">
      <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-bold text-slate-800">Petty Cash &amp; Deposit Purchasing</h2>
          <p class="text-xs text-slate-500">Saldo = saldo terakhir + Dana Reload (debit) − Pembelian (kredit). Klik status untuk ubah ON PROCESS ⇄ DONE.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <div class="flex bg-slate-100 p-0.5 rounded-lg border border-slate-200 text-xs font-bold">
            <button type="button" id="pc-pur-vbtn-ledger" onclick="pcView('pur', 'ledger')" class="px-3 py-1.5 rounded-md">Ledger</button>
            <button type="button" id="pc-pur-vbtn-report" onclick="pcView('pur', 'report')" class="px-3 py-1.5 rounded-md">Laporan &amp; Pivot</button>
          </div>
          <button type="button" onclick="pcExport('pur')" class="bg-emerald-600 hover:bg-emerald-700 text-white <?= $pcBtn ?>"><i class="fa-solid fa-file-excel"></i><span>Export Excel</span></button>
          <button type="button" onclick="pcResetFilters('pur')" class="bg-white hover:bg-rose-50 border border-rose-300 text-rose-600 <?= $pcBtn ?>"><i class="fa-solid fa-rotate-left"></i><span>Reset Filter</span></button>
          <button type="button" onclick="pcOpenForm('pur')" class="pc-edit bg-blue-600 hover:bg-blue-700 text-white <?= $pcBtn ?>"><i class="fa-solid fa-plus"></i><span>Tambah Transaksi</span></button>
        </div>
      </div>

      <div id="pc-pur-kpi" class="grid grid-cols-2 lg:grid-cols-4 gap-2"></div>

      <div id="pc-pur-view-ledger" class="space-y-3">
        <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-200 space-y-2.5">
          <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-9 gap-2.5"><?= $pcFilters('pur', true) ?></div>
          <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Status</span>
            <div id="pc-pur-status" class="flex flex-wrap gap-1.5"></div>
            <span id="pc-pur-count" class="ml-auto text-[11px] font-bold text-slate-500"></span>
          </div>
        </div>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
          <div class="overflow-auto custom-scrollbar" style="max-height: calc(100vh - var(--app-top-h, 160px) - 90px); min-height: 220px;">
            <table class="w-full text-xs text-left border-collapse whitespace-nowrap">
              <thead class="bg-slate-800 text-white uppercase tracking-wider text-[10px] font-bold sticky top-0 z-20">
                <tr>
                  <th class="py-2.5 px-3 text-center sticky left-0 z-30 bg-slate-700">Aksi</th><th class="py-2.5 px-2 text-center">No</th>
                  <th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3">Tanggal</th><th class="py-2.5 px-3">No Surat</th><th class="py-2.5 px-3">Akun Biaya</th>
                  <th class="py-2.5 px-3 min-w-[260px]">Aktivitas</th><th class="py-2.5 px-3">WO</th><th class="py-2.5 px-3">Supplier</th>
                  <th class="py-2.5 px-3 text-right text-emerald-300">Dana Reload (Debit)</th><th class="py-2.5 px-3 text-right text-rose-300">Pembelian (Kredit)</th>
                  <th class="py-2.5 px-3 text-right bg-slate-900">Saldo</th><th class="py-2.5 px-3">User</th>
                </tr>
              </thead>
              <tbody id="pc-pur-body" class="divide-y divide-slate-100 text-slate-700"></tbody>
              <tfoot id="pc-pur-foot" class="bg-slate-100 font-bold text-slate-900 border-t-2 border-slate-300 sticky bottom-0 z-10"></tfoot>
            </table>
          </div>
        </div>
      </div>

      <div id="pc-pur-view-report" class="hidden space-y-3">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div class="p-3 bg-slate-50 border-b border-slate-200 flex flex-col md:flex-row md:items-end justify-between gap-3">
            <div><h3 class="text-xs font-bold uppercase tracking-wider text-slate-700"><i class="fa-solid fa-table-cells text-blue-600 mr-1"></i>Tabel Pivot Dinamis</h3><p class="text-[11px] text-slate-500">Mengikuti filter di menu Ledger.</p></div>
            <div class="flex flex-wrap gap-2">
              <div><label class="<?= $pcLbl ?>">Baris</label><select id="pc-pur-prow" onchange="pcRenderReport('pur')" class="<?= $pcInp ?> font-semibold"><option value="akun_biaya">Akun Biaya</option><option value="supplier">Supplier</option><option value="user_nama">User</option><option value="status">Status</option><option value="wo">WO</option><option value="period">Bulan (YYYY-MM)</option></select></div>
              <div><label class="<?= $pcLbl ?>">Kolom</label><select id="pc-pur-pcol" onchange="pcRenderReport('pur')" class="<?= $pcInp ?> font-semibold"><option value="status">Status</option><option value="NONE">Tanpa Pemecah Kolom</option><option value="akun_biaya">Akun Biaya</option><option value="period">Bulan (YYYY-MM)</option><option value="user_nama">User</option></select></div>
              <div><label class="<?= $pcLbl ?>">Nilai</label><select id="pc-pur-pval" onchange="pcRenderReport('pur')" class="<?= $pcInp ?> font-semibold"><option value="pembelian">Total Pembelian (Rp)</option><option value="reload">Total Dana Reload (Rp)</option><option value="net">Selisih Netto (Reload − Pembelian)</option><option value="count">Jumlah Transaksi</option></select></div>
              <button type="button" onclick="pcExportPivot('pur')" class="self-end bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3 py-1.5 rounded-lg"><i class="fa-solid fa-file-excel"></i> Export Pivot</button>
            </div>
          </div>
          <div class="overflow-auto custom-scrollbar max-h-[420px]"><table id="pc-pur-pivot" class="w-full text-xs text-left border-collapse whitespace-nowrap"></table></div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
          <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm p-3"><h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Arus Kas Bulanan: Dana Reload vs Pembelian</h3><div class="h-44"><canvas id="pc-pur-chart1"></canvas></div></div>
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-3"><h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Distribusi Pembelian per Akun</h3><div class="h-44"><canvas id="pc-pur-chart2"></canvas></div></div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
          <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden"><div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase tracking-wider text-slate-700">Rekap per Akun Biaya</div>
            <div class="overflow-x-auto"><table class="w-full text-xs text-left"><thead class="bg-slate-100 text-slate-600 uppercase text-[10px]"><tr><th class="px-3 py-2">Akun Biaya</th><th class="px-3 py-2 text-center">Jml Trx</th><th class="px-3 py-2 text-right">Dana Reload</th><th class="px-3 py-2 text-right">Pembelian</th><th class="px-3 py-2 text-right">% Pembelian</th></tr></thead><tbody id="pc-pur-rekap-akun" class="divide-y divide-slate-100"></tbody></table></div></div>
          <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden"><div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase tracking-wider text-slate-700">Rekap per User &amp; Status</div>
            <div class="overflow-x-auto"><table class="w-full text-xs text-left"><thead class="bg-slate-100 text-slate-600 uppercase text-[10px]"><tr><th class="px-3 py-2">User</th><th class="px-3 py-2 text-center">DONE</th><th class="px-3 py-2 text-center">ON PROCESS</th><th class="px-3 py-2 text-right">Total Reload</th><th class="px-3 py-2 text-right">Total Pembelian</th></tr></thead><tbody id="pc-pur-rekap-user" class="divide-y divide-slate-100"></tbody></table></div></div>
        </div>
      </div>
    </div>

    <!-- ==================== MODAL KELOLA MASTER (Akun Biaya / User) ==================== -->
    <div id="pc-master-modal" class="hidden fixed inset-0 z-[70] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[80vh] flex flex-col overflow-hidden">
        <div class="px-4 py-3 bg-slate-900 text-white flex items-center justify-between">
          <div><h3 id="pc-master-title" class="font-bold text-sm">Kelola</h3><p class="text-[10px] text-slate-300">Ubah nama ikut memperbarui transaksi lama. Hapus hanya Admin.</p></div>
          <button type="button" onclick="pcCloseMaster()" class="text-slate-300 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="p-3 border-b border-slate-100 flex gap-2">
          <input type="text" id="pc-master-new" placeholder="Nama baru..." onkeydown="if (event.key === 'Enter') { event.preventDefault(); pcMasterAdd(); }" class="flex-1 px-3 py-1.5 text-sm border border-slate-300 rounded-lg">
          <button type="button" onclick="pcMasterAdd()" class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-3 rounded-lg"><i class="fa-solid fa-plus"></i> Tambah</button>
        </div>
        <div id="pc-master-list" class="overflow-y-auto custom-scrollbar divide-y divide-slate-100 text-sm"></div>
      </div>
    </div>

    <!-- ==================== MODAL FORM PETTY CASH (dipakai kedua buku) ==================== -->
    <div id="pc-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[92vh] flex flex-col overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
          <div><h3 id="pc-modal-title" class="font-bold">Tambah Transaksi Petty Cash</h3><p id="pc-modal-sub" class="text-[11px] text-slate-300"></p></div>
          <button type="button" onclick="pcCloseForm()" class="text-slate-300 hover:text-white text-lg"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="pc-form" onsubmit="pcSave(event)" class="p-5 space-y-4 overflow-y-auto custom-scrollbar text-sm">
          <input type="hidden" id="pc-f-id"><input type="hidden" id="pc-f-book">
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="pc-only-pur"><label class="<?= $pcFLbl ?>">Status *</label><select id="pc-f-status" class="<?= $pcFInp ?> font-bold"><option>ON PROCESS</option><option>DONE</option></select></div>
            <div><label class="<?= $pcFLbl ?>">Tanggal *</label><input type="date" id="pc-f-tanggal" required onchange="pcAutoNo()" class="<?= $pcFInp ?>"></div>
            <div><label class="<?= $pcFLbl ?> flex justify-between"><span>No Surat *</span><button type="button" onclick="pcAutoNo(true)" class="text-[10px] text-blue-600 hover:underline font-semibold"><i class="fa-solid fa-rotate"></i> Auto No</button></label>
              <input type="text" id="pc-f-nosurat" required oninput="this.dataset.manual = 1" class="<?= $pcFInp ?> font-mono font-bold uppercase"></div>
            <div><label class="<?= $pcFLbl ?> flex justify-between"><span>Akun Biaya *</span><button type="button" onclick="pcOpenMaster('accounts')" class="pc-edit text-[10px] text-blue-600 hover:underline font-semibold"><i class="fa-solid fa-list-check"></i> Kelola Akun</button></label>
              <select id="pc-f-akun" required class="<?= $pcFInp ?>"></select></div>
            <div><label class="<?= $pcFLbl ?> flex justify-between"><span>User / Pemohon *</span><button type="button" onclick="pcOpenMaster('users')" class="pc-edit text-[10px] text-blue-600 hover:underline font-semibold"><i class="fa-solid fa-users-gear"></i> Kelola User</button></label>
              <select id="pc-f-user" required class="<?= $pcFInp ?>"></select></div>
            <div class="pc-only-pur sm:col-span-2 relative"><label class="<?= $pcFLbl ?>">WO (Work Order) <span class="font-normal text-slate-400">— bisa pilih beberapa</span></label>
              <div id="pc-f-wo-box" onclick="pcWoOpen(event)" class="min-h-[38px] w-full px-2 py-1 border border-slate-300 rounded-lg bg-white flex flex-wrap items-center gap-1 cursor-text">
                <span id="pc-f-wo-chips" class="contents"></span>
                <input type="text" id="pc-f-wo-q" oninput="pcWoRenderList()" onfocus="pcWoOpen(event)" placeholder="Cari / pilih No WO..." autocomplete="off" class="flex-1 min-w-[120px] text-sm outline-none py-1 bg-transparent">
              </div>
              <div id="pc-f-wo-list" class="hidden absolute z-30 left-0 right-0 mt-1 max-h-56 overflow-y-auto custom-scrollbar bg-white border border-slate-300 rounded-lg shadow-lg text-sm"></div></div>
            <div><label class="<?= $pcFLbl ?>"><span class="pc-only-fin">Supplier / Customer</span><span class="pc-only-pur">Supplier</span></label><input type="text" id="pc-f-supplier" list="pc-dl-supplier" placeholder="Nama toko / vendor" class="<?= $pcFInp ?>"><datalist id="pc-dl-supplier"></datalist></div>
          </div>
          <div><label class="<?= $pcFLbl ?>">Aktivitas / Deskripsi *</label><textarea id="pc-f-aktivitas" rows="2" required placeholder="Rincian keperluan biaya, item yang dibeli, nomor nota, dll." class="<?= $pcFInp ?> resize-y"></textarea></div>

          <div class="pc-only-fin grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div><label class="<?= $pcFLbl ?> text-emerald-700">Dana Reload (Debit)</label><input type="text" id="pc-f-reload" inputmode="numeric" oninput="pcMoneyInput(this)" placeholder="Rp 0" class="<?= $pcFInp ?> font-mono font-semibold text-right text-emerald-800"><span class="text-[10px] text-slate-400">Penambahan saldo kas kecil</span></div>
            <div><label class="<?= $pcFLbl ?> text-indigo-700">Pengajuan BOP (Kredit)</label><input type="text" id="pc-f-pengajuan" inputmode="numeric" oninput="pcMoneyInput(this)" placeholder="Rp 0" class="<?= $pcFInp ?> font-mono font-semibold text-right text-indigo-800"><span class="text-[10px] text-slate-400">Dana diajukan / kasbon</span></div>
            <div><label class="<?= $pcFLbl ?>">Nilai BOP (Realisasi)</label><input type="text" id="pc-f-nilaibop" inputmode="numeric" oninput="pcMoneyInput(this)" placeholder="Rp 0" class="<?= $pcFInp ?> font-mono font-semibold text-right"><span class="text-[10px] text-slate-400">Nota / kwitansi aktual</span></div>
            <div><label class="<?= $pcFLbl ?>">Rembes / Refund <span class="font-normal text-slate-400">(bisa minus)</span></label><input type="text" id="pc-f-rembes" oninput="pcMoneyInput(this, true)" placeholder="Rp 0" class="<?= $pcFInp ?> font-mono font-semibold text-right"><span class="text-[10px] text-slate-400">(+) kembali ke kas · (−) tambah bayar</span></div>
          </div>
          <div class="pc-only-fin grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div><label class="<?= $pcFLbl ?>">Kendaraan</label><input type="text" id="pc-f-kendaraan" list="pc-dl-kendaraan" placeholder="Avanza / Grand Max / Motor" class="<?= $pcFInp ?>"><datalist id="pc-dl-kendaraan"></datalist></div>
            <div><label class="<?= $pcFLbl ?>">No Kendaraan (Plat)</label><input type="text" id="pc-f-nokendaraan" placeholder="B 1234 XYZ" class="<?= $pcFInp ?> font-mono uppercase"></div>
            <div><label class="<?= $pcFLbl ?>">Tgl Rembes / Refund</label><input type="date" id="pc-f-tglrembes" class="<?= $pcFInp ?>"></div>
          </div>
          <div class="pc-only-pur grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div><label class="<?= $pcFLbl ?> text-emerald-700">Dana Reload (Debit)</label><input type="text" id="pc-f-preload" inputmode="numeric" oninput="pcMoneyInput(this)" placeholder="Rp 0" class="<?= $pcFInp ?> font-mono font-semibold text-right text-emerald-800"></div>
            <div><label class="<?= $pcFLbl ?> text-rose-700">Pembelian (Kredit)</label><input type="text" id="pc-f-pembelian" inputmode="numeric" oninput="pcMoneyInput(this)" placeholder="Rp 0" class="<?= $pcFInp ?> font-mono font-semibold text-right text-rose-800"></div>
          </div>

          <div id="pc-f-preview" class="grid grid-cols-2 sm:grid-cols-4 gap-2"></div>
          <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" onclick="pcCloseForm()" class="px-4 py-2 text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg">Batal</button>
            <button type="submit" id="pc-f-save" class="px-5 py-2 text-sm font-bold text-white bg-blue-700 hover:bg-blue-800 rounded-lg flex items-center gap-2"><i class="fa-solid fa-floppy-disk"></i> Simpan Transaksi</button>
          </div>
        </form>
      </div>
    </div>
