<?php
/**
 * Tampilan modul SEAL MASTER (di-include dari index.php di dalam <main>).
 * Logika di assets/js/sealmaster.js, API di api/sealkits.php.
 * Elemen ber-class "sm-price" (Harga / Total) disembunyikan untuk user tanpa izin Lihat Nilai PO.
 */
if (!defined('APP_NAME')) exit;
$smInp = 'w-full px-3 py-2 text-sm rounded-xl border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500';
$smLbl = 'block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5';
$smItemHead = '<tr class="bg-slate-800 text-white text-[10px] font-bold uppercase tracking-wider">
  <th class="py-2.5 px-2 w-10 text-center">No</th><th class="py-2.5 px-2 min-w-[140px]">Product</th><th class="py-2.5 px-2 min-w-[100px]">Type</th>
  <th class="py-2.5 px-2 min-w-[120px]">Material</th><th class="py-2.5 px-2 min-w-[150px]">Dimensi</th><th class="py-2.5 px-2 w-20 text-right">Qty</th>
  <th class="py-2.5 px-2 w-24">Satuan</th><th class="sm-price py-2.5 px-2 min-w-[120px] text-right">Harga (Rp)</th><th class="sm-price py-2.5 px-2 min-w-[130px] text-right">Total Harga</th>
  <th class="py-2.5 px-2 min-w-[130px]">Keterangan</th><th class="py-2.5 px-2 min-w-[110px]">Remark</th><th class="py-2.5 px-2 w-12 text-center">Aksi</th></tr>';
?>
    <!-- ===== SEAL MASTER 1: FORM ADD / EDIT MASTER SEAL KIT ===== -->
    <div id="tab-content-sealkit" class="hidden space-y-5">
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div>
            <div class="flex items-center gap-2">
              <span class="px-2 py-0.5 text-xs font-mono font-bold bg-blue-100 text-blue-800 rounded-md">1.B</span>
              <h2 id="sm-kit-title" class="text-base sm:text-lg font-bold text-slate-900">ADD MASTER SEAL KIT (NO SEALKIT)</h2>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">Nomor Seal Kit otomatis: <span class="font-mono font-semibold text-slate-700">000X-KODE CUSTOMER-TYPE(H/P/O)-TAHUN-REVISI</span></p>
          </div>
          <button type="button" id="sm-kit-cancel" onclick="resetSealKitForm()" class="hidden px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700">Batal Edit / Reset Form</button>
        </div>
        <div class="p-5 space-y-5">
          <input type="hidden" id="sm-kit-id"><input type="hidden" id="sm-kit-revisi-of"><input type="hidden" id="sm-kit-seq">
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
            <div><label class="<?= $smLbl ?>">Tanggal <span class="text-rose-500">*</span></label><input type="date" id="sm-kit-tanggal" onchange="refreshSealKitNo()" class="<?= $smInp ?>"></div>
            <div><label class="<?= $smLbl ?>">Customer (Kode) <span class="text-rose-500">*</span></label><select id="sm-kit-cust" onchange="refreshSealKitNo()" class="<?= $smInp ?> font-mono font-bold"></select>
              <p id="sm-kit-cust-nama" class="text-[11px] text-slate-500 mt-1 truncate">-</p></div>
            <div><label class="<?= $smLbl ?>">Type <span class="text-rose-500">*</span></label>
              <select id="sm-kit-type" onchange="refreshSealKitNo()" class="<?= $smInp ?> font-semibold"><option value="H">HYDRAULIC (H)</option><option value="P">PNEUMATIC (P)</option><option value="O">OTHER (O)</option></select></div>
            <div><label class="<?= $smLbl ?>">Revisi (XX)</label><input type="text" id="sm-kit-revisi" value="00" maxlength="2" inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, ''); refreshSealKitNo()" onblur="this.value = (this.value || '0').padStart(2, '0'); refreshSealKitNo()" class="<?= $smInp ?> font-mono font-bold text-center">
              <p class="text-[11px] text-slate-400 mt-1 text-center">2 digit (00, 01, ...)</p></div>
            <div class="sm:col-span-2"><label class="<?= $smLbl ?>">Cylinder Name <span class="text-rose-500">*</span></label><input type="text" id="sm-kit-cyl" placeholder="Contoh: Hydraulic Cylinder Boom 100x60x850" class="<?= $smInp ?>"></div>
          </div>
          <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-7 bg-slate-900 text-white rounded-xl p-4 flex items-center justify-between gap-2">
              <div><span class="text-[11px] font-bold uppercase tracking-wider text-blue-400 block">NO SEAL KIT (Auto-Generated)</span>
                <div id="sm-kit-no" class="text-lg sm:text-xl font-mono font-bold tracking-wide mt-0.5">0001-XXXX-H-2026-00</div></div>
              <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800 text-[11px] font-mono text-slate-300 border border-slate-700"><span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span> Live Code</span>
            </div>
            <div class="lg:col-span-5 bg-emerald-50 border border-emerald-200 rounded-xl p-4 flex items-center justify-between">
              <div class="sm-price"><span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 block">TOTAL HARGA SEAL KIT</span>
                <div id="sm-kit-total-head" class="text-lg sm:text-xl font-mono font-extrabold text-emerald-900 mt-0.5">Rp 0</div></div>
              <div class="text-right"><span class="text-[11px] text-emerald-700 font-medium block">Jumlah Item</span><span id="sm-kit-count" class="text-sm font-mono font-bold text-emerald-800">0 Item</span></div>
            </div>
          </div>
          <div class="space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
              <div class="flex items-center gap-2"><span class="px-2 py-0.5 text-xs font-mono font-bold bg-blue-100 text-blue-800 rounded-md">1.C</span>
                <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Rincian Item Seal Kit (Isi Manual / Master Produk)</h3></div>
              <button type="button" onclick="smAddRow('kit')" class="sm-edit-kit inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-xl bg-blue-600 hover:bg-blue-700 text-white shadow-sm"><i class="fa-solid fa-plus"></i> Tambah Item (+)</button>
            </div>
            <div class="overflow-x-auto custom-scrollbar rounded-xl border border-slate-200">
              <table class="w-full text-left border-collapse min-w-[1220px]">
                <thead><?= $smItemHead ?></thead>
                <tbody id="sm-kit-items" class="divide-y divide-slate-200 text-xs bg-white"></tbody>
                <tfoot class="sm-price"><tr class="bg-slate-100 border-t-2 border-slate-300 font-bold text-slate-900">
                  <td colspan="8" class="py-3 px-3 text-right text-xs uppercase tracking-wider">** TOTAL HARGA</td>
                  <td id="sm-kit-total" class="py-3 px-2 text-right font-mono text-sm font-extrabold text-emerald-700">Rp 0</td><td colspan="3"></td></tr></tfoot>
              </table>
            </div>
            <div><label class="<?= $smLbl ?>">Catatan</label><textarea id="sm-kit-note" rows="2" placeholder="Catatan tambahan..." class="<?= $smInp ?>"></textarea></div>
            <div class="flex justify-end pt-1">
              <button type="button" id="sm-kit-save" onclick="saveSealKit()" class="sm-edit-kit inline-flex items-center gap-2 px-6 py-3 text-sm font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm"><i class="fa-solid fa-check"></i> <span id="sm-kit-save-text">Simpan Master Seal</span></button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== SEAL MASTER 1.A: LIST MASTER SEAL ===== -->
    <div id="tab-content-sealkitlist" class="hidden space-y-5">
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
          <div>
            <div class="flex items-center gap-2"><span class="px-2 py-0.5 text-xs font-mono font-bold bg-slate-800 text-white rounded-md">1.A</span><h2 class="text-base sm:text-lg font-bold text-slate-900">LIST MASTER SEAL</h2></div>
            <p class="text-xs text-slate-500 mt-0.5">Daftar Master Seal Kit. Klik Detail / Edit untuk mengubah, atau + Revisi untuk membuat revisi baru.</p>
          </div>
          <div class="flex flex-wrap items-center gap-2 text-xs">
            <input type="text" id="sm-list-q" oninput="smListPage = 1; renderSealKitList()" placeholder="Cari No Sealkit / Cylinder / Customer..." class="px-3 py-2 rounded-xl border border-slate-300 bg-white min-w-[220px]">
            <select id="sm-list-type" onchange="smListPage = 1; renderSealKitList()" class="px-3 py-2 font-semibold rounded-xl border border-slate-300 bg-white"><option value="">Semua Type (H/P/O)</option><option value="H">Hydraulic (H)</option><option value="P">Pneumatic (P)</option><option value="O">Other (O)</option></select>
            <select id="sm-list-cust" onchange="smListPage = 1; renderSealKitList()" class="px-3 py-2 font-semibold rounded-xl border border-slate-300 bg-white"><option value="">Semua Customer</option></select>
            <label class="flex items-center gap-1.5 bg-white px-2.5 py-1.5 rounded-xl border border-slate-300 font-bold text-slate-600">Tampilkan:
              <select id="sm-list-size" onchange="smListPage = 1; renderSealKitList()" class="font-mono bg-transparent"><option>5</option><option selected>10</option><option>25</option><option>50</option><option>100</option></select></label>
          </div>
        </div>
        <div class="overflow-x-auto custom-scrollbar">
          <table class="w-full text-left border-collapse min-w-[900px]">
            <thead><tr class="bg-slate-100 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-600">
              <th class="py-3 px-4 w-12 text-center">No</th><th class="py-3 px-4">A. No Sealkit</th><th class="py-3 px-4">B. Nama Cylinder</th><th class="py-3 px-4">Customer &amp; Type</th>
              <th class="sm-price py-3 px-4 text-right">C. Harga</th><th class="py-3 px-4">Dipakai di WO</th><th class="py-3 px-4 text-center">Tanggal</th><th class="py-3 px-4 text-center">Aksi</th></tr></thead>
            <tbody id="sm-list-body" class="divide-y divide-slate-200 text-xs"></tbody>
          </table>
        </div>
        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div id="sm-list-info" class="text-xs font-medium text-slate-600"></div>
          <div id="sm-list-pages" class="flex flex-wrap items-center gap-1.5"></div>
        </div>
      </div>
    </div>

    <!-- ===== SEAL MASTER 2: ADD PR SEAL ===== -->
    <div id="tab-content-sealpr" class="hidden space-y-5">
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div>
            <div class="flex items-center gap-2"><span class="px-2 py-0.5 text-xs font-mono font-bold bg-emerald-100 text-emerald-800 rounded-md">2.A</span><h2 id="sm-pr-title" class="text-base sm:text-lg font-bold text-slate-900">ADD PR SEAL KIT (+)</h2></div>
            <p class="text-xs text-slate-500 mt-0.5">Buat Purchase Request Seal Kit dari Master Seal Kit, Work Order (WO), atau histori PR / WO.</p>
          </div>
          <button type="button" id="sm-pr-cancel" onclick="resetSealPRForm()" class="hidden px-3 py-1.5 text-xs font-semibold rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900">Batal Edit / Buat PR Baru</button>
        </div>
        <div class="p-5 space-y-5">
          <input type="hidden" id="sm-pr-id">
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div><label class="<?= $smLbl ?>">No PR Seal Kit</label><input type="text" id="sm-pr-no" readonly class="<?= $smInp ?> font-mono font-bold bg-slate-100"><p class="text-[11px] text-slate-400 mt-1">Otomatis saat disimpan</p></div>
            <div><label class="<?= $smLbl ?>">Tanggal <span class="text-rose-500">*</span></label><input type="date" id="sm-pr-tanggal" class="<?= $smInp ?>"></div>
            <div><label class="<?= $smLbl ?>">Refer From <span class="text-slate-400 font-normal normal-case">(Opsional)</span></label>
              <select id="sm-pr-refer-from" onchange="handleSealReferFrom()" class="<?= $smInp ?> font-semibold"><option value="">— Tidak Ada —</option><option value="WO">WO</option><option value="PR">PR</option></select></div>
            <div><label class="<?= $smLbl ?>">No Refer <span class="text-slate-400 font-normal normal-case">(Histori PR / WO)</span></label>
              <input type="text" id="sm-pr-no-refer" list="sm-dl-refer" placeholder="Kosongkan jika tidak ada" onchange="applySealRefer()" class="<?= $smInp ?> font-mono"><datalist id="sm-dl-refer"></datalist></div>
            <div class="sm:col-span-2"><label class="<?= $smLbl ?>">WO (Ambil Data dari Tabel WO)</label><select id="sm-pr-wo" onchange="handleSealPRWo()" class="<?= $smInp ?> font-semibold"></select></div>
            <div class="sm:col-span-2"><label class="<?= $smLbl ?>">No Sealkit (Ambil Data dari Master Sealkit)</label><select id="sm-pr-sealkit" onchange="handleSealPRKit()" class="<?= $smInp ?> font-mono font-semibold border-blue-300 bg-blue-50/50"></select></div>
            <div class="sm:col-span-2"><label class="<?= $smLbl ?>">Customer <span class="text-rose-500">*</span></label><select id="sm-pr-cust" class="<?= $smInp ?> font-semibold"></select></div>
            <div><label class="<?= $smLbl ?>">Nama Cylinder</label><input type="text" id="sm-pr-cyl" placeholder="Nama Cylinder" class="<?= $smInp ?>"></div>
            <div><label class="<?= $smLbl ?>">Status PR</label><select id="sm-pr-status" class="<?= $smInp ?> font-bold">
              <option>DRAFT</option><option selected>SUBMITTED</option><option>APPROVED</option><option>ORDERED</option><option>COMPLETED</option><option>CANCEL</option></select></div>
          </div>
          <div class="space-y-3 pt-2 border-t border-slate-200">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
              <div><h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Daftar Item Purchase Request (PR) Seal Kit</h3>
                <p class="text-xs text-slate-500">Edit langsung setiap kolom, tambah baris baru, atau hapus item sesuai kebutuhan.</p></div>
              <button type="button" onclick="smAddRow('pr')" class="sm-edit-pr inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-xl bg-blue-600 hover:bg-blue-700 text-white shadow-sm"><i class="fa-solid fa-plus"></i> Tambah Item (+)</button>
            </div>
            <div class="overflow-x-auto custom-scrollbar rounded-xl border border-slate-200">
              <table class="w-full text-left border-collapse min-w-[1220px]">
                <thead><?= $smItemHead ?></thead>
                <tbody id="sm-pr-items" class="divide-y divide-slate-200 text-xs bg-white"></tbody>
                <tfoot class="sm-price"><tr class="bg-slate-100 border-t-2 border-slate-300 font-bold text-slate-900">
                  <td colspan="8" class="py-3 px-3 text-right text-xs uppercase tracking-wider">** TOTAL HARGA</td>
                  <td id="sm-pr-total" class="py-3 px-2 text-right font-mono text-sm font-extrabold text-emerald-700">Rp 0</td><td colspan="3"></td></tr></tfoot>
              </table>
            </div>
            <p class="text-[11px] text-indigo-700 bg-indigo-50 border border-indigo-100 rounded-lg px-3 py-2"><i class="fa-solid fa-circle-info"></i> Total PR Seal (status selain DRAFT / CANCEL) otomatis masuk ke kolom <b>Total Seal CNC</b> WO yang dipilih.</p>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-end gap-3 pt-1">
              <button type="button" onclick="printSealPR(null)" class="inline-flex items-center justify-center gap-2 px-5 py-3 text-sm font-bold rounded-xl bg-slate-800 hover:bg-slate-900 text-white shadow-sm"><i class="fa-solid fa-print text-blue-300"></i> PRINT PR SEALKIT</button>
              <button type="button" id="sm-pr-save" onclick="saveSealPR()" class="sm-edit-pr inline-flex items-center justify-center gap-2 px-6 py-3 text-sm font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm"><i class="fa-solid fa-check"></i> <span id="sm-pr-save-text">SIMPAN PR SEAL KIT</span></button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== SEAL MASTER 3: REPORT PR SEAL ===== -->
    <div id="tab-content-sealrpt" class="hidden space-y-5">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm"><span class="text-xs font-bold uppercase tracking-wider text-slate-500">Total PR Seal Kit</span><div id="sm-kpi-total" class="text-2xl font-extrabold text-slate-900 mt-2 font-mono">0</div><p class="text-[11px] text-slate-500 mt-1">Dokumen Purchase Request</p></div>
        <div class="sm-price bg-white rounded-2xl border border-slate-200 p-4 shadow-sm"><span class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Nilai PR</span><div id="sm-kpi-value" class="text-xl sm:text-2xl font-extrabold text-emerald-700 mt-2 font-mono">Rp 0</div><p class="text-[11px] text-slate-500 mt-1">Akumulasi nilai PR (tanpa CANCEL)</p></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm"><span class="text-xs font-bold uppercase tracking-wider text-slate-500">Pending / Submitted</span><div id="sm-kpi-pending" class="text-2xl font-extrabold text-amber-600 mt-2 font-mono">0</div><p class="text-[11px] text-slate-500 mt-1">Status Draft &amp; Submitted</p></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm"><span class="text-xs font-bold uppercase tracking-wider text-slate-500">Approved / Completed</span><div id="sm-kpi-approved" class="text-2xl font-extrabold text-indigo-600 mt-2 font-mono">0</div><p class="text-[11px] text-slate-500 mt-1">Approved, Ordered &amp; Completed</p></div>
      </div>
      <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
          <input type="text" id="sm-rpt-q" oninput="renderSealReport()" placeholder="Cari No PR, No WO, No Sealkit, atau Customer..." class="w-full max-w-md px-3 py-2 text-xs rounded-xl border border-slate-300 bg-white">
          <div id="sm-rpt-status" class="flex flex-wrap items-center gap-1.5"></div>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 pt-2 border-t border-slate-100">
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mr-1">Slicer Customer:</span>
          <div id="sm-rpt-cust" class="flex flex-wrap items-center gap-1.5"></div>
        </div>
      </div>
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
          <div><div class="flex items-center gap-2"><span class="px-2 py-0.5 text-xs font-mono font-bold bg-indigo-600 text-white rounded-md">3</span><h2 class="text-base sm:text-lg font-bold text-slate-900">REPORT PURCHASE REQUEST (PR) SEAL KIT</h2></div>
            <p class="text-xs text-slate-500 mt-0.5">Cetak dokumen A4, edit kembali di menu Add PR Seal, ubah status, atau hapus (Admin).</p></div>
          <button type="button" onclick="resetSealPRForm(); switchTab('sealpr')" class="sm-new-pr inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-xl bg-blue-600 hover:bg-blue-700 text-white">+ Buat PR Baru</button>
        </div>
        <div class="overflow-x-auto custom-scrollbar">
          <table class="w-full text-left border-collapse min-w-[1000px]">
            <thead><tr class="bg-slate-800 text-white text-[11px] font-bold uppercase tracking-wider">
              <th class="py-3 px-3 w-12 text-center">No</th><th class="py-3 px-3">Tanggal</th><th class="py-3 px-3">No PR Seal Kit</th><th class="py-3 px-3">Customer</th><th class="py-3 px-3">No WO</th>
              <th class="py-3 px-3">No Sealkit<span class="sm-price"> &amp; Total Harga</span></th><th class="py-3 px-3 text-center">Status</th><th class="py-3 px-3 text-center">Aksi (Print / Edit / Hapus)</th></tr></thead>
            <tbody id="sm-rpt-body" class="divide-y divide-slate-200 text-xs"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ===== SEAL MASTER 4: MASTER PRODUK ===== -->
    <div id="tab-content-sealprod" class="hidden space-y-5">
      <div class="sm-edit-prod bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div><div class="flex items-center gap-2"><span class="px-2 py-0.5 text-xs font-mono font-bold bg-amber-100 text-amber-800 rounded-md">4.A</span><h2 id="sm-prod-title" class="text-base sm:text-lg font-bold text-slate-900">MASTER PRODUK (PRODUCT / TYPE / MATERIAL)</h2></div>
            <p class="text-xs text-slate-500 mt-0.5">Referensi Product, Type dan Material - otomatis muncul di tabel Seal Master &amp; Add PR Seal.</p></div>
          <button type="button" id="sm-prod-cancel" onclick="resetSealProdForm()" class="hidden px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700">Batal Edit / Reset Form</button>
        </div>
        <div class="p-5 space-y-4">
          <input type="hidden" id="sm-prod-id">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div><label class="<?= $smLbl ?>">Product <span class="text-rose-500">*</span></label><input type="text" id="sm-prod-product" placeholder="Contoh: Rod Seal, Piston Seal, O-Ring" class="<?= $smInp ?>"></div>
            <div><label class="<?= $smLbl ?>">Type <span class="text-rose-500">*</span></label><input type="text" id="sm-prod-type" placeholder="Contoh: IDI, SPGW, DKI, NBR70" class="<?= $smInp ?> font-mono font-semibold"></div>
            <div><label class="<?= $smLbl ?>">Material <span class="text-rose-500">*</span></label><input type="text" id="sm-prod-material" placeholder="Contoh: PU, NBR, PTFE + Bronze" class="<?= $smInp ?>"></div>
          </div>
          <div class="flex justify-end"><button type="button" onclick="saveSealProd()" class="inline-flex items-center gap-2 px-6 py-2.5 text-sm font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm"><i class="fa-solid fa-check"></i> <span id="sm-prod-save-text">Simpan Master Produk</span></button></div>
        </div>
      </div>
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div><div class="flex items-center gap-2"><span class="px-2 py-0.5 text-xs font-mono font-bold bg-slate-800 text-white rounded-md">4.B</span><h3 class="text-base font-bold text-slate-900">DAFTAR MASTER PRODUK</h3></div></div>
          <input type="text" id="sm-prod-q" oninput="renderSealProdTable()" placeholder="Cari Product / Type / Material..." class="w-full sm:w-72 px-3 py-2 text-xs rounded-xl border border-slate-300 bg-white">
        </div>
        <div class="overflow-x-auto custom-scrollbar">
          <table class="w-full text-left border-collapse min-w-[640px]">
            <thead><tr class="bg-slate-800 text-white text-[11px] font-bold uppercase tracking-wider"><th class="py-3 px-4 w-14 text-center">No</th><th class="py-3 px-4">Product</th><th class="py-3 px-4">Type</th><th class="py-3 px-4">Material</th><th class="py-3 px-4 w-36 text-center">Aksi</th></tr></thead>
            <tbody id="sm-prod-body" class="divide-y divide-slate-200 text-xs"></tbody>
          </table>
        </div>
      </div>
    </div>

    <datalist id="sm-dl-product"></datalist><datalist id="sm-dl-type"></datalist><datalist id="sm-dl-material"></datalist>
