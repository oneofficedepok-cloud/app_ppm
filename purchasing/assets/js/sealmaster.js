/**
 * Modul SEAL MASTER (menu level-1 di antara Produksi & Master Data).
 *   sealkit     : 1   Seal Master (form Add/Edit Master Seal Kit)
 *   sealkitlist : 1.A List Master Seal (Detail/Edit, + Revisi, Print, Hapus)
 *   sealpr      : 2   Add PR Seal (No SK0001, dari Master Seal Kit / WO / histori PR)
 *   sealrpt     : 3   Report PR Seal (KPI, slicer status & customer, ubah status, print, edit, hapus)
 *   sealprod    : 4   Master Produk (Product / Type / Material)
 * Juga: pilihan No. Seal Kit di form WO + isi otomatis item PR Purchasing dari Seal Kit WO.
 * Harga (class .sm-price) hanya untuk admin & role berizin Lihat Nilai PO (CAN_NILAI) - server juga tidak mengirimnya.
 * Helper dari app.js: api, esc, opt, showToast, showConfirm, canEdit, formatRupiah, customers, workOrders, currentUser.
 */
let sealkits = [];
let sealPRs = [];
let sealProducts = [];
let smLoaded = { kits: false, prs: false, prods: false };
let smListPage = 1;
let smRptStatus = 'ALL';
let smRptCust = 'ALL';
let smKitInit = false;
let smPRInit = false;
let smLastRefer = ''; // refer (PR/WO) terakhir yang sudah disalin, supaya tidak diterapkan 2x

const SM_TYPES = { H: 'Hydraulic', P: 'Pneumatic', O: 'Other' };
const SM_TYPE_CLS = { H: 'bg-blue-50 text-blue-700 border-blue-200', P: 'bg-cyan-50 text-cyan-700 border-cyan-200', O: 'bg-slate-100 text-slate-700 border-slate-300' };
const SM_STATUS_CLS = {
  DRAFT: 'bg-slate-100 text-slate-700 border-slate-300', SUBMITTED: 'bg-amber-50 text-amber-800 border-amber-300',
  APPROVED: 'bg-indigo-50 text-indigo-700 border-indigo-300', ORDERED: 'bg-sky-50 text-sky-700 border-sky-300',
  COMPLETED: 'bg-emerald-50 text-emerald-700 border-emerald-300', CANCEL: 'bg-rose-50 text-rose-700 border-rose-300',
};
const SM_STATUSES = Object.keys(SM_STATUS_CLS);
const SM_UNITS = ['PCS', 'SET', 'UNIT', 'BH'];
const smRp = v => (typeof formatRupiah === 'function' ? formatRupiah(Number(v) || 0) : 'Rp ' + (Number(v) || 0).toLocaleString('id-ID'));
const smDate = d => (d ? String(d).slice(0, 10).split('-').reverse().join('/') : '-');
const smToday = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const smCust = id => customers.find(c => String(c.id) === String(id));
const smWo = id => (workOrders || []).find(w => String(w.id) === String(id));
const smCanPrice = () => typeof CAN_NILAI === 'undefined' ? true : CAN_NILAI;

// ===================== LOAD DATA =====================
async function loadSealkits(force = false) {
  if (smLoaded.kits && !force) return sealkits;
  try { sealkits = await api('api/sealkits.php?resource=kits'); smLoaded.kits = true; } catch (e) { console.warn('Seal Kit:', e.message); }
  smUpdateBadges();
  return sealkits;
}
async function loadSealPRs(force = false) {
  if (!canView('sealpr', 'sealrpt')) return sealPRs;
  if (smLoaded.prs && !force) return sealPRs;
  try { sealPRs = await api('api/sealkits.php?resource=prs'); smLoaded.prs = true; } catch (e) { console.warn('PR Seal:', e.message); }
  smUpdateBadges();
  return sealPRs;
}
async function loadSealProducts(force = false) {
  if (smLoaded.prods && !force) return sealProducts;
  try { sealProducts = await api('api/sealkits.php?resource=products'); smLoaded.prods = true; } catch (e) { console.warn('Master Produk Seal:', e.message); }
  smFillDatalists();
  smUpdateBadges();
  return sealProducts;
}
function smUpdateBadges() {
  const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
  set('sm-badge-kits', sealkits.length);
  set('sm-badge-prs', sealPRs.length);
  set('sm-badge-prod', sealProducts.length);
}
function smFillDatalists() {
  const uniq = k => [...new Set(sealProducts.map(p => p[k]).filter(Boolean))].sort();
  const fill = (id, arr) => { const el = document.getElementById(id); if (el) el.innerHTML = arr.map(v => `<option value="${esc(v)}"></option>`).join(''); };
  fill('sm-dl-product', uniq('product'));
  fill('sm-dl-type', uniq('type'));
  fill('sm-dl-material', uniq('material'));
}
function smApplyPriceVisibility() {
  document.querySelectorAll('.sm-price').forEach(el => el.classList.toggle('hidden', !smCanPrice()));
}
document.addEventListener('DOMContentLoaded', () => {
  loadSealkits();
  const woCust = document.getElementById('wo-form-customer-select');
  if (woCust) woCust.addEventListener('change', () => fillWOSealkitSelect(document.getElementById('wo-form-sealkit-select').value));
  const woSk = document.getElementById('wo-form-sealkit-select');
  if (woSk) woSk.addEventListener('change', updateWOSealkitInfo);
});

// ===================== TABEL ITEM (dipakai Seal Master & Add PR Seal) =====================
function smRowHTML(it = {}) {
  const v = { product: '', type: '', material: '', dimensi: '', qty: 1, satuan: 'PCS', harga: 0, keterangan: '', remark: '', ...it };
  const unit = String(v.satuan || 'PCS').toUpperCase();
  const units = SM_UNITS.includes(unit) ? SM_UNITS : [unit, ...SM_UNITS];
  const inp = 'w-full px-2 py-1.5 rounded-lg border border-slate-300 focus:border-blue-500 focus:outline-none';
  return `<tr class="hover:bg-blue-50/30">
    <td class="py-2 px-2 text-center font-mono font-semibold text-slate-500 sm-no"></td>
    <td class="py-1.5 px-1"><input data-k="product" list="sm-dl-product" value="${esc(v.product)}" placeholder="Rod Seal..." oninput="smProductInput(this)" class="${inp} font-semibold"></td>
    <td class="py-1.5 px-1"><input data-k="type" list="sm-dl-type" value="${esc(v.type)}" placeholder="IDI / SPGW" oninput="this.dataset.manual = 1" class="${inp}"></td>
    <td class="py-1.5 px-1"><input data-k="material" list="sm-dl-material" value="${esc(v.material)}" placeholder="PU / NBR" oninput="this.dataset.manual = 1" class="${inp}"></td>
    <td class="py-1.5 px-1"><input data-k="dimensi" value="${esc(v.dimensi)}" placeholder="60x75x10 mm" class="${inp} font-mono"></td>
    <td class="py-1.5 px-1"><input data-k="qty" type="number" min="0" step="any" value="${esc(Number(v.qty) || 0)}" oninput="smRecalc(this)" class="${inp} text-right font-mono font-semibold"></td>
    <td class="py-1.5 px-1"><select data-k="satuan" class="${inp} bg-white font-semibold">${units.map(u => `<option ${u === unit ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select></td>
    <td class="sm-price py-1.5 px-1"><input data-k="harga" type="number" min="0" step="any" value="${esc(Number(v.harga) || 0)}" oninput="smRecalc(this)" class="${inp} text-right font-mono"></td>
    <td class="sm-price py-1.5 px-2 text-right font-mono font-bold text-slate-800 whitespace-nowrap sm-line">Rp 0</td>
    <td class="py-1.5 px-1"><input data-k="keterangan" value="${esc(v.keterangan)}" placeholder="Keterangan..." class="${inp}"></td>
    <td class="py-1.5 px-1"><input data-k="remark" value="${esc(v.remark)}" placeholder="Remark..." class="${inp}"></td>
    <td class="py-1.5 px-1 text-center"><button type="button" onclick="smRemoveRow(this)" title="Hapus baris (-)" class="sm-row-del inline-flex items-center justify-center w-7 h-7 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white border border-rose-200 font-bold">&minus;</button></td>
  </tr>`;
}
const smBody = which => document.getElementById(which === 'kit' ? 'sm-kit-items' : 'sm-pr-items');
function smSetRows(which, items) {
  const body = smBody(which);
  body.innerHTML = (items && items.length ? items : [{}]).map(smRowHTML).join('');
  smAfterRows(which);
}
function smAddRow(which) {
  smBody(which).insertAdjacentHTML('beforeend', smRowHTML());
  smAfterRows(which);
  smBody(which).lastElementChild.querySelector('input').focus({ preventScroll: true });
}
function smRemoveRow(btn) {
  const body = btn.closest('tbody');
  const which = body.id === 'sm-kit-items' ? 'kit' : 'pr';
  if (body.rows.length <= 1) { smSetRows(which, []); showToast('Minimal 1 baris item (baris dikosongkan).'); return; }
  btn.closest('tr').remove();
  smAfterRows(which);
}
function smAfterRows(which) {
  [...smBody(which).rows].forEach((r, i) => { r.querySelector('.sm-no').textContent = i + 1; });
  smApplyPriceVisibility();
  smRecalcAll(which);
}
function smRecalc(el) { smRecalcAll(el.closest('tbody').id === 'sm-kit-items' ? 'kit' : 'pr'); }
function smRecalcAll(which) {
  let total = 0;
  [...smBody(which).rows].forEach(r => {
    const line = (parseFloat(r.querySelector('[data-k=qty]').value) || 0) * (parseFloat(r.querySelector('[data-k=harga]').value) || 0);
    total += line;
    r.querySelector('.sm-line').textContent = smRp(line);
  });
  if (which === 'kit') {
    document.getElementById('sm-kit-total').textContent = smRp(total);
    document.getElementById('sm-kit-total-head').textContent = smRp(total);
    document.getElementById('sm-kit-count').textContent = `${smBody('kit').rows.length} Item`;
  } else {
    document.getElementById('sm-pr-total').textContent = smRp(total);
  }
  return total;
}
/** Ketik Product -> Type & Material terisi dari Master Produk (kalau belum diubah manual). */
function smProductInput(el) {
  const name = el.value.trim().toLowerCase();
  const p = sealProducts.find(x => x.product.toLowerCase() === name);
  if (!p) return;
  const tr = el.closest('tr');
  const t = tr.querySelector('[data-k=type]'), m = tr.querySelector('[data-k=material]');
  if (!t.dataset.manual || (!t.value && !m.value)) { t.value = p.type; m.value = p.material; }
}
function smReadRows(which) {
  return [...smBody(which).rows].map(r => {
    const o = {};
    r.querySelectorAll('[data-k]').forEach(i => { o[i.dataset.k] = i.value.trim(); });
    return o;
  }).filter(o => o.product || o.type || o.material || o.dimensi);
}
function smLockForm(rootId, editable, editCls) {
  const root = document.getElementById(rootId);
  root.querySelectorAll('input, select, textarea').forEach(el => {
    if (['sm-pr-no'].includes(el.id)) return;
    el.disabled = !editable;
  });
  root.querySelectorAll(`.${editCls}, .sm-row-del`).forEach(el => el.classList.toggle('hidden', !editable));
}
function smCustomerOptions(sel, selected, withEmpty = '-- Pilih Customer --') {
  const list = customers.filter(c => (c.kode || '').trim() && (c.status !== 'NON AKTIF' || String(c.id) === String(selected)))
    .sort((a, b) => String(a.kode).localeCompare(String(b.kode)));
  sel.innerHTML = `<option value="">${withEmpty}</option>` + list.map(c => opt(c.id, `${c.kode} - ${c.nama}`)).join('');
  sel.value = selected || '';
}

// ===================== 1. SEAL MASTER (FORM) =====================
async function renderSealKitForm() {
  await Promise.all([loadSealkits(), loadSealProducts()]);
  if (!smKitInit) { smKitInit = true; resetSealKitForm(); } else smApplyPriceVisibility();
}
function resetSealKitForm() {
  ['sm-kit-id', 'sm-kit-revisi-of', 'sm-kit-seq'].forEach(id => { document.getElementById(id).value = ''; });
  document.getElementById('sm-kit-title').textContent = 'ADD MASTER SEAL KIT (NO SEALKIT)';
  document.getElementById('sm-kit-save-text').textContent = 'Simpan Master Seal';
  document.getElementById('sm-kit-cancel').classList.add('hidden');
  document.getElementById('sm-kit-tanggal').value = smToday();
  smCustomerOptions(document.getElementById('sm-kit-cust'), '', '-- Pilih Kode Customer --');
  document.getElementById('sm-kit-type').value = 'H';
  document.getElementById('sm-kit-revisi').value = '00';
  document.getElementById('sm-kit-cyl').value = '';
  document.getElementById('sm-kit-note').value = '';
  smSetRows('kit', []);
  smLockForm('tab-content-sealkit', canEdit('sealkit'), 'sm-edit-kit');
  refreshSealKitNo();
}
/** Pratinjau No. Seal Kit (nomor final dibuat server saat simpan). */
function refreshSealKitNo() {
  const c = smCust(document.getElementById('sm-kit-cust').value);
  document.getElementById('sm-kit-cust-nama').textContent = c ? c.nama : '-';
  const maxSeq = sealkits.reduce((m, s) => Math.max(m, Number(s.seq_no) || 0), 0);
  const seq = Number(document.getElementById('sm-kit-seq').value) || maxSeq + 1;
  const year = (document.getElementById('sm-kit-tanggal').value || smToday()).slice(0, 4);
  const rev = (document.getElementById('sm-kit-revisi').value || '0').padStart(2, '0').slice(-2);
  const kode = c ? String(c.kode).toUpperCase().replace(/[^A-Z0-9]/g, '') : 'XXXX';
  document.getElementById('sm-kit-no').textContent = `${String(seq).padStart(4, '0')}-${kode}-${document.getElementById('sm-kit-type').value}-${year}-${rev}`;
}
function smLoadKitToForm(s, mode) {
  smKitInit = true;
  const isRev = mode === 'revisi';
  document.getElementById('sm-kit-id').value = isRev ? '' : s.id;
  document.getElementById('sm-kit-revisi-of').value = isRev ? s.id : '';
  document.getElementById('sm-kit-seq').value = s.seq_no || '';
  const nextRev = String(Math.min(99, sealkits.filter(x => x.seq_no === s.seq_no).reduce((m, x) => Math.max(m, parseInt(x.revisi, 10) || 0), 0) + 1)).padStart(2, '0');
  document.getElementById('sm-kit-title').textContent = isRev ? `BUAT REVISI BARU (Rev ${nextRev}) — ${s.cylinder_name}` : `${canEdit('sealkit') ? 'EDIT' : 'DETAIL'} MASTER SEAL KIT — ${s.sealkit_no}`;
  document.getElementById('sm-kit-save-text').textContent = isRev ? 'Simpan Revisi Master Seal' : 'Update Master Seal';
  document.getElementById('sm-kit-cancel').classList.remove('hidden');
  document.getElementById('sm-kit-tanggal').value = isRev ? smToday() : String(s.tanggal || '').slice(0, 10);
  smCustomerOptions(document.getElementById('sm-kit-cust'), s.customer_id, '-- Pilih Kode Customer --');
  document.getElementById('sm-kit-type').value = s.cyl_type;
  document.getElementById('sm-kit-revisi').value = isRev ? nextRev : s.revisi;
  document.getElementById('sm-kit-cyl').value = s.cylinder_name;
  document.getElementById('sm-kit-note').value = s.catatan || '';
  smSetRows('kit', s.items);
  smLockForm('tab-content-sealkit', canEdit('sealkit'), 'sm-edit-kit');
  refreshSealKitNo();
  switchTab('sealkit');
  window.scrollTo({ top: 0, behavior: 'smooth' });
  if (isRev) showToast(`Revisi ${nextRev} disiapkan dari ${s.sealkit_no}. Sesuaikan lalu simpan.`);
}
function editSealKit(id) { const s = sealkits.find(x => x.id === id); if (s) smLoadKitToForm(s, 'edit'); }
function reviseSealKit(id) { const s = sealkits.find(x => x.id === id); if (s) smLoadKitToForm(s, 'revisi'); }

async function saveSealKit() {
  const cust = document.getElementById('sm-kit-cust').value;
  const cyl = document.getElementById('sm-kit-cyl').value.trim();
  if (!document.getElementById('sm-kit-tanggal').value) return showToast('Tanggal wajib diisi.', 'error');
  if (!cust) return showToast('Customer (Kode) wajib dipilih.', 'error');
  if (!cyl) return showToast('Cylinder Name wajib diisi.', 'error');
  const items = smReadRows('kit');
  if (!items.length) return showToast('Isi minimal 1 item seal pada tabel 1.C.', 'error');
  const bad = items.findIndex(o => !o.product);
  if (bad >= 0) return showToast(`Item ke-${bad + 1}: Product wajib diisi.`, 'error');
  const id = document.getElementById('sm-kit-id').value;
  const body = {
    cyl_type: document.getElementById('sm-kit-type').value, customer_id: cust, tanggal: document.getElementById('sm-kit-tanggal').value,
    revisi: (document.getElementById('sm-kit-revisi').value || '0').padStart(2, '0'), cylinder_name: cyl,
    catatan: document.getElementById('sm-kit-note').value, items, revisi_of: document.getElementById('sm-kit-revisi-of').value || null,
  };
  const btn = document.getElementById('sm-kit-save');
  btn.disabled = true;
  try {
    const r = id ? await api('api/sealkits.php?resource=kits', 'PUT', { id: Number(id), ...body }) : await api('api/sealkits.php?resource=kits', 'POST', body);
    showToast(`Master Seal Kit ${r.sealkit_no} tersimpan (${items.length} item).`);
    await loadSealkits(true);
    resetSealKitForm();
    switchTab('sealkitlist');
  } catch (e) { showToast(e.message, 'error'); } finally { btn.disabled = false; }
}

async function deleteSealKit(id) {
  const s = sealkits.find(x => x.id === id);
  if (!s || !(await showConfirm(`Hapus Master Seal Kit ${s.sealkit_no} (${s.cylinder_name})?`))) return;
  try {
    await api(`api/sealkits.php?resource=kits&id=${id}`, 'DELETE');
    showToast(`Master Seal Kit ${s.sealkit_no} dihapus.`);
    await loadSealkits(true);
    renderSealKitList();
  } catch (e) { showToast(e.message, 'error'); }
}

// ===================== 1.A LIST MASTER SEAL =====================
async function renderSealKitListTab() {
  await loadSealkits(true);
  renderSealKitList();
}
function renderSealKitList() {
  smApplyPriceVisibility();
  const fc = document.getElementById('sm-list-cust');
  const cur = fc.value;
  const used = [...new Set(sealkits.map(s => String(s.customer_id)))];
  fc.innerHTML = '<option value="">Semua Customer</option>' + customers.filter(c => used.includes(String(c.id))).map(c => opt(c.id, `${c.kode || '-'} - ${c.nama}`)).join('');
  fc.value = cur;
  const q = document.getElementById('sm-list-q').value.trim().toLowerCase();
  const ft = document.getElementById('sm-list-type').value;
  const woBy = {};
  (workOrders || []).forEach(w => { if (w.sealkit_id) (woBy[w.sealkit_id] = woBy[w.sealkit_id] || []).push(w.wo_number); });
  const rows = sealkits.filter(s => (!ft || s.cyl_type === ft) && (!fc.value || String(s.customer_id) === fc.value)
    && (!q || `${s.sealkit_no} ${s.cylinder_name} ${s.customer_kode} ${s.customer_nama}`.toLowerCase().includes(q)));
  const size = Number(document.getElementById('sm-list-size').value) || 10;
  const pages = Math.max(1, Math.ceil(rows.length / size));
  smListPage = Math.min(Math.max(1, smListPage), pages);
  const start = (smListPage - 1) * size;
  const view = rows.slice(start, start + size);
  const ed = canEdit('sealkit');
  const btn = 'px-2.5 py-1.5 text-[11px] font-bold rounded-lg border transition';
  document.getElementById('sm-list-body').innerHTML = view.map((s, i) => `
    <tr class="hover:bg-slate-50">
      <td class="py-3 px-4 text-center font-mono text-slate-500 font-semibold">${start + i + 1}</td>
      <td class="py-3 px-4"><div class="font-mono font-bold text-slate-900 text-xs sm:text-sm">${esc(s.sealkit_no)}</div><span class="text-[11px] text-slate-500">${s.items.length} item seal</span></td>
      <td class="py-3 px-4 font-semibold text-slate-800">${esc(s.cylinder_name)}</td>
      <td class="py-3 px-4"><div class="flex flex-wrap items-center gap-1.5">
        <span class="px-2 py-0.5 font-mono font-bold text-[11px] rounded bg-slate-800 text-white" title="${esc(s.customer_nama || '')}">${esc(s.customer_kode || '-')}</span>
        <span class="px-2 py-0.5 font-semibold text-[11px] rounded border ${SM_TYPE_CLS[s.cyl_type] || SM_TYPE_CLS.O}">${SM_TYPES[s.cyl_type] || 'Other'} (${esc(s.cyl_type)})</span></div></td>
      <td class="sm-price py-3 px-4 text-right font-mono font-extrabold text-emerald-700 whitespace-nowrap">${smRp(s.total)}</td>
      <td class="py-3 px-4 text-slate-600">${esc((woBy[s.id] || []).join(', ') || '-')}</td>
      <td class="py-3 px-4 text-center font-mono text-slate-600">${smDate(s.tanggal)}</td>
      <td class="py-3 px-4"><div class="flex items-center justify-center gap-1.5 whitespace-nowrap">
        <button type="button" onclick="editSealKit(${s.id})" class="${btn} bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white border-blue-200">${ed ? 'Detail / Edit' : 'Detail'}</button>
        ${ed ? `<button type="button" onclick="reviseSealKit(${s.id})" class="${btn} bg-amber-50 hover:bg-amber-500 text-amber-800 hover:text-white border-amber-200">+ Revisi</button>` : ''}
        <button type="button" onclick="printSealKit(${s.id})" class="${btn} bg-slate-50 hover:bg-slate-700 text-slate-700 hover:text-white border-slate-300" title="Print"><i class="fa-solid fa-print"></i></button>
        <button type="button" onclick="deleteSealKit(${s.id})" class="${btn} bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border-rose-200">Hapus</button>
      </div></td>
    </tr>`).join('') || `<tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada Master Seal Kit yang cocok.<br><span class="text-xs">Tambah data baru di menu 1. SEAL MASTER atau ubah filter.</span></td></tr>`;
  document.getElementById('sm-list-info').textContent = rows.length ? `Menampilkan ${start + 1}–${start + view.length} dari ${rows.length} No Master Seal` : 'Menampilkan 0 dari 0 No Master Seal';
  const pb = (p, label, dis, act) => `<button type="button" ${dis ? 'disabled' : ''} onclick="smListPage = ${p}; renderSealKitList()" class="min-w-[32px] px-2.5 py-1.5 text-xs font-bold rounded-lg border ${act ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'} disabled:opacity-40">${label}</button>`;
  let html = pb(smListPage - 1, '‹', smListPage <= 1);
  for (let p = 1; p <= pages; p++) {
    if (pages > 7 && p > 2 && p < pages - 1 && Math.abs(p - smListPage) > 1) { if (!html.endsWith('…</span>')) html += '<span class="px-1 text-slate-400">…</span>'; continue; }
    html += pb(p, p, false, p === smListPage);
  }
  document.getElementById('sm-list-pages').innerHTML = html + pb(smListPage + 1, '›', smListPage >= pages);
}

// ===================== 2. ADD PR SEAL =====================
async function renderSealPRTab() {
  await Promise.all([loadSealkits(), loadSealPRs(), loadSealProducts()]);
  if (!smPRInit) { smPRInit = true; await resetSealPRForm(); } else smApplyPriceVisibility();
}
function smFillPRSelects(woId = '', skId = '', custId = '') {
  const woSel = document.getElementById('sm-pr-wo');
  const wos = [...(workOrders || [])].sort((a, b) => String(b.wo_number).localeCompare(String(a.wo_number), 'id', { numeric: true }));
  woSel.innerHTML = '<option value="">— Pilih No WO (Opsional) —</option>' + wos.map(w => opt(w.id, `${w.wo_number}${w.customer_nama ? ' | ' + w.customer_nama : ''}${w.project ? ' — ' + w.project : ''}`)).join('');
  woSel.value = woId || '';
  const skSel = document.getElementById('sm-pr-sealkit');
  skSel.innerHTML = '<option value="">— Pilih No Seal Kit untuk Salin Item Otomatis —</option>' +
    sealkits.map(s => opt(s.id, `${s.sealkit_no} — ${s.cylinder_name}${smCanPrice() ? ' (' + smRp(s.total) + ')' : ''}`)).join('');
  skSel.value = skId || '';
  smCustomerOptions(document.getElementById('sm-pr-cust'), custId);
}
async function resetSealPRForm() {
  document.getElementById('sm-pr-id').value = '';
  document.getElementById('sm-pr-title').textContent = 'ADD PR SEAL KIT (+)';
  document.getElementById('sm-pr-save-text').textContent = 'SIMPAN PR SEAL KIT';
  document.getElementById('sm-pr-cancel').classList.add('hidden');
  document.getElementById('sm-badge-pr-edit')?.classList.add('hidden');
  document.getElementById('sm-pr-tanggal').value = smToday();
  document.getElementById('sm-pr-refer-from').value = '';
  document.getElementById('sm-pr-no-refer').value = '';
  document.getElementById('sm-pr-cyl').value = '';
  document.getElementById('sm-pr-status').value = 'SUBMITTED';
  smFillPRSelects();
  handleSealReferFrom();
  smSetRows('pr', []);
  smLockForm('tab-content-sealpr', canEdit('sealpr'), 'sm-edit-pr');
  document.getElementById('sm-pr-no').value = '…';
  try { document.getElementById('sm-pr-no').value = (await api('api/sealkits.php?resource=prs&action=next_number')).pr_no; } catch (e) { document.getElementById('sm-pr-no').value = '(otomatis)'; }
}
function smPRHasData() {
  return smReadRows('pr').length > 0;
}
/** Salin item Seal Kit ke tabel PR (Qty x Qty WO bila WO dipilih). */
async function smCopyKitToPR(s, askIfFilled = true) {
  const w = smWo(document.getElementById('sm-pr-wo').value);
  const mult = w && Number(w.qty) > 0 ? Number(w.qty) : 1;
  if (askIfFilled && smPRHasData() && !(await showConfirm(`Ganti item di tabel dengan ${s.items.length} item dari Seal Kit ${s.sealkit_no}?`,
    { title: 'Salin item Master Seal Kit', yesText: 'GANTI ITEM', noText: 'BATAL', danger: false }))) return false;
  smSetRows('pr', s.items.map(it => ({ ...it, qty: Math.round(Number(it.qty) * mult * 100) / 100 })));
  document.getElementById('sm-pr-cyl').value = s.cylinder_name;
  if (!document.getElementById('sm-pr-cust').value) document.getElementById('sm-pr-cust').value = s.customer_id || '';
  showToast(`${s.items.length} item disalin dari ${s.sealkit_no}${mult !== 1 ? ` (Qty x ${mult} sesuai Qty WO)` : ''}.`);
  return true;
}
async function handleSealPRWo() {
  const w = smWo(document.getElementById('sm-pr-wo').value);
  if (!w) return;
  if (w.customer_id) document.getElementById('sm-pr-cust').value = w.customer_id;
  const skSel = document.getElementById('sm-pr-sealkit');
  const s = w.sealkit_id && sealkits.find(x => String(x.id) === String(w.sealkit_id));
  if (s && skSel.value !== String(s.id)) {
    skSel.value = s.id;
    await smCopyKitToPR(s);
  } else {
    showToast(`WO ${w.wo_number} dipilih${w.customer_nama ? ' (Customer: ' + w.customer_nama + ')' : ''}.`);
  }
}
async function handleSealPRKit() {
  const s = sealkits.find(x => String(x.id) === document.getElementById('sm-pr-sealkit').value);
  if (s) await smCopyKitToPR(s);
}
function handleSealReferFrom() {
  const rf = document.getElementById('sm-pr-refer-from').value;
  const inp = document.getElementById('sm-pr-no-refer');
  smLastRefer = '';
  inp.disabled = !rf || !canEdit('sealpr');
  if (!rf) inp.value = '';
  inp.placeholder = rf === 'WO' ? 'Pilih / ketik No WO histori...' : rf === 'PR' ? 'Pilih / ketik No PR histori (SK000X)...' : 'Kosongkan jika tidak ada';
  const opts = [];
  if (rf === 'PR') sealPRs.forEach(p => opts.push(`<option value="${esc(p.pr_no)}">PR | ${esc(p.customer_kode || '')} — ${esc(p.cylinder_name || p.sealkit_no || '')}</option>`));
  if (rf === 'WO') {
    const seen = new Set();
    sealPRs.forEach(p => { if (p.wo_number && !seen.has(p.wo_number)) { seen.add(p.wo_number); opts.push(`<option value="${esc(p.wo_number)}">WO (Histori ${esc(p.pr_no)}) | ${esc(p.customer_kode || '')} — ${esc(p.cylinder_name || '')}</option>`); } });
    (workOrders || []).forEach(w => { if (!seen.has(w.wo_number)) { seen.add(w.wo_number); opts.push(`<option value="${esc(w.wo_number)}">WO | ${esc(w.customer_nama || '')} — ${esc(w.project || '')}</option>`); } });
  }
  document.getElementById('sm-dl-refer').innerHTML = opts.join('');
}
/** No Refer dipilih: salin item dari histori PR / PR terakhir WO tsb. */
async function applySealRefer() {
  const rf = document.getElementById('sm-pr-refer-from').value;
  const val = document.getElementById('sm-pr-no-refer').value.trim().toLowerCase();
  if (!rf || !val || smLastRefer === `${rf}:${val}`) return;
  smLastRefer = `${rf}:${val}`;
  const curId = document.getElementById('sm-pr-id').value;
  let src = null;
  if (rf === 'PR') src = sealPRs.find(p => p.pr_no.toLowerCase() === val && String(p.id) !== curId);
  else src = sealPRs.find(p => (p.wo_number || '').toLowerCase() === val && String(p.id) !== curId);
  if (src) {
    if (smPRHasData() && !(await showConfirm(`Ganti item di tabel dengan ${src.items.length} item dari ${src.pr_no}?`,
      { title: 'Salin dari histori', yesText: 'GANTI ITEM', noText: 'BATAL', danger: false }))) { smLastRefer = ''; return; }
    document.getElementById('sm-pr-cust').value = src.customer_id || '';
    document.getElementById('sm-pr-cyl').value = src.cylinder_name || '';
    if (src.sealkit_id) document.getElementById('sm-pr-sealkit').value = src.sealkit_id;
    if (src.wo_id) document.getElementById('sm-pr-wo').value = src.wo_id;
    smSetRows('pr', src.items);
    showToast(`${src.items.length} item disalin dari histori ${rf === 'PR' ? 'PR' : 'WO ' + src.wo_number + ' ('} ${src.pr_no}${rf === 'PR' ? '' : ')'}.`);
    return;
  }
  if (rf === 'WO') {
    const w = (workOrders || []).find(x => String(x.wo_number).toLowerCase() === val);
    if (w) { document.getElementById('sm-pr-wo').value = w.id; await handleSealPRWo(); return; }
  }
  smLastRefer = '';
  showToast('No Refer tidak ditemukan di histori.', 'error');
}
function smPRFormData() {
  return {
    tanggal: document.getElementById('sm-pr-tanggal').value, refer_from: document.getElementById('sm-pr-refer-from').value,
    no_refer: document.getElementById('sm-pr-no-refer').value.trim(), wo_id: document.getElementById('sm-pr-wo').value || null,
    sealkit_id: document.getElementById('sm-pr-sealkit').value || null, customer_id: document.getElementById('sm-pr-cust').value || null,
    cylinder_name: document.getElementById('sm-pr-cyl').value.trim(), status: document.getElementById('sm-pr-status').value, items: smReadRows('pr'),
  };
}
async function saveSealPR() {
  const d = smPRFormData();
  if (!d.tanggal) return showToast('Tanggal wajib diisi.', 'error');
  if (!d.customer_id) return showToast('Customer wajib diisi (otomatis dari WO / Master Seal Kit).', 'error');
  if (!d.items.length) return showToast('Isi minimal 1 item PR Seal.', 'error');
  const bad = d.items.findIndex(o => !o.product);
  if (bad >= 0) return showToast(`Item ke-${bad + 1}: Product wajib diisi.`, 'error');
  const id = document.getElementById('sm-pr-id').value;
  const btn = document.getElementById('sm-pr-save');
  btn.disabled = true;
  try {
    const r = id ? await api('api/sealkits.php?resource=prs', 'PUT', { id: Number(id), ...d }) : await api('api/sealkits.php?resource=prs', 'POST', d);
    showToast(`PR Seal ${r.pr_no} tersimpan (${d.items.length} item).`);
    await loadSealPRs(true);
    if (d.wo_id && typeof refresh === 'function') refresh('workOrders'); // Total Seal CNC WO ikut berubah
    await resetSealPRForm();
    if (canView('sealrpt')) switchTab('sealrpt');
  } catch (e) { showToast(e.message, 'error'); } finally { btn.disabled = false; }
}
async function editSealPR(id) {
  await Promise.all([loadSealkits(), loadSealProducts()]);
  const p = sealPRs.find(x => x.id === id);
  if (!p) return;
  smPRInit = true;
  document.getElementById('sm-pr-id').value = p.id;
  document.getElementById('sm-pr-no').value = p.pr_no;
  document.getElementById('sm-pr-title').textContent = `${canEdit('sealpr') ? 'EDIT' : 'DETAIL'} PR SEAL KIT — ${p.pr_no}`;
  document.getElementById('sm-pr-save-text').textContent = 'UPDATE PR SEAL KIT';
  document.getElementById('sm-pr-cancel').classList.remove('hidden');
  document.getElementById('sm-badge-pr-edit')?.classList.remove('hidden');
  document.getElementById('sm-pr-tanggal').value = String(p.tanggal).slice(0, 10);
  document.getElementById('sm-pr-refer-from').value = p.refer_from || '';
  smFillPRSelects(p.wo_id, p.sealkit_id, p.customer_id);
  handleSealReferFrom();
  document.getElementById('sm-pr-no-refer').value = p.no_refer || '';
  smLastRefer = p.refer_from && p.no_refer ? `${p.refer_from}:${String(p.no_refer).toLowerCase()}` : '';
  document.getElementById('sm-pr-cyl').value = p.cylinder_name || '';
  document.getElementById('sm-pr-status').value = p.status;
  smSetRows('pr', p.items);
  smLockForm('tab-content-sealpr', canEdit('sealpr'), 'sm-edit-pr');
  document.getElementById('sm-pr-no-refer').disabled = !p.refer_from || !canEdit('sealpr');
  switchTab('sealpr');
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// ===================== 3. REPORT =====================
async function renderSealReportTab() {
  await loadSealPRs(true);
  renderSealReport();
}
function renderSealReport() {
  smApplyPriceVisibility();
  const live = sealPRs.filter(p => p.status !== 'CANCEL');
  document.getElementById('sm-kpi-total').textContent = sealPRs.length;
  document.getElementById('sm-kpi-value').textContent = smRp(live.reduce((t, p) => t + (Number(p.total) || 0), 0));
  document.getElementById('sm-kpi-pending').textContent = sealPRs.filter(p => ['DRAFT', 'SUBMITTED'].includes(p.status)).length;
  document.getElementById('sm-kpi-approved').textContent = sealPRs.filter(p => ['APPROVED', 'ORDERED', 'COMPLETED'].includes(p.status)).length;

  const sb = (v, label, act) => `<button type="button" onclick="${v.fn}" class="px-2.5 py-1 text-xs font-bold rounded-lg border transition ${act ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'}">${label}</button>`;
  document.getElementById('sm-rpt-status').innerHTML = '<span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mr-1">Filter Status:</span>' +
    ['ALL', ...SM_STATUSES].map(s => sb({ fn: `smRptStatus='${s}'; renderSealReport()` }, s === 'ALL' ? 'SEMUA' : s, smRptStatus === s)).join('');
  const custs = [...new Map(sealPRs.map(p => [String(p.customer_id), p.customer_kode || '-'])).entries()];
  document.getElementById('sm-rpt-cust').innerHTML = [['ALL', 'SEMUA'], ...custs].map(([id, k]) =>
    `<button type="button" onclick="smRptCust='${esc(id)}'; renderSealReport()" class="px-2.5 py-1 text-xs font-mono font-bold rounded-full border transition ${smRptCust === id ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'}">${esc(k)}</button>`).join('');

  const q = document.getElementById('sm-rpt-q').value.trim().toLowerCase();
  const rows = sealPRs.filter(p => (smRptStatus === 'ALL' || p.status === smRptStatus) && (smRptCust === 'ALL' || String(p.customer_id) === smRptCust)
    && (!q || `${p.pr_no} ${p.wo_number || ''} ${p.sealkit_no || ''} ${p.customer_kode || ''} ${p.customer_nama || ''} ${p.cylinder_name || ''}`.toLowerCase().includes(q)));
  const canSt = canEdit('sealpr', 'sealrpt');
  const ed = canEdit('sealpr');
  const btn = 'px-2.5 py-1.5 text-[11px] font-bold rounded-lg border transition';
  document.getElementById('sm-rpt-body').innerHTML = rows.map((p, i) => `
    <tr class="hover:bg-slate-50">
      <td class="py-3 px-3 text-center font-mono text-slate-500">${i + 1}</td>
      <td class="py-3 px-3 font-mono">${smDate(p.tanggal)}</td>
      <td class="py-3 px-3 font-mono font-extrabold text-slate-900">${esc(p.pr_no)}${p.refer_from ? `<div class="text-[10px] text-slate-500 font-normal">Refer ${esc(p.refer_from)}: ${esc(p.no_refer)}</div>` : ''}</td>
      <td class="py-3 px-3"><span class="px-2 py-0.5 font-mono font-bold text-[11px] rounded bg-slate-800 text-white">${esc(p.customer_kode || '-')}</span><div class="text-[10px] text-slate-500 mt-0.5">${esc(p.customer_nama || '')}</div></td>
      <td class="py-3 px-3 font-mono font-semibold">${esc(p.wo_number || '-')}</td>
      <td class="py-3 px-3"><div class="font-mono font-semibold">${esc(p.sealkit_no || '-')}</div><div class="text-[10px] text-slate-500">${esc(p.cylinder_name || '')} · ${p.items.length} item</div>
        <div class="sm-price font-mono font-extrabold text-emerald-700">${smRp(p.total)}</div></td>
      <td class="py-3 px-3 text-center">${canSt
        ? `<select onchange="quickSealPRStatus(${p.id}, this.value)" class="px-2 py-1 text-[11px] font-bold rounded-lg border ${SM_STATUS_CLS[p.status] || ''}">${SM_STATUSES.map(s => `<option ${s === p.status ? 'selected' : ''}>${s}</option>`).join('')}</select>`
        : `<span class="px-2 py-1 text-[11px] font-bold rounded-lg border ${SM_STATUS_CLS[p.status] || ''}">${esc(p.status)}</span>`}</td>
      <td class="py-3 px-3"><div class="flex items-center justify-center gap-1.5 whitespace-nowrap">
        <button type="button" onclick="printSealPR(${p.id})" class="${btn} bg-slate-50 hover:bg-slate-800 text-slate-700 hover:text-white border-slate-300"><i class="fa-solid fa-print"></i> Print</button>
        ${canView('sealpr') ? `<button type="button" onclick="editSealPR(${p.id})" class="${btn} bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white border-blue-200">${ed ? 'Edit' : 'Detail'}</button>` : ''}
        <button type="button" onclick="deleteSealPR(${p.id})" class="${btn} bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border-rose-200">Hapus</button>
      </div></td>
    </tr>`).join('') || '<tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada PR Seal yang cocok dengan filter.</td></tr>';
  document.querySelectorAll('#tab-content-sealrpt .sm-new-pr').forEach(b => b.classList.toggle('hidden', !canEdit('sealpr')));
}
async function quickSealPRStatus(id, status) {
  try {
    await api('api/sealkits.php?resource=prs&action=status', 'PUT', { id, status });
    const p = sealPRs.find(x => x.id === id);
    if (p) p.status = status;
    showToast(`Status ${p ? p.pr_no : 'PR Seal'} -> ${status}.`);
    renderSealReport();
    if (p && p.wo_id && typeof refresh === 'function') refresh('workOrders');
  } catch (e) { showToast(e.message, 'error'); renderSealReport(); }
}
async function deleteSealPR(id) {
  const p = sealPRs.find(x => x.id === id);
  if (!p || !(await showConfirm(`Hapus PR Seal ${p.pr_no} (${p.customer_kode || ''}, ${p.items.length} item)?`))) return;
  try {
    await api(`api/sealkits.php?resource=prs&id=${id}`, 'DELETE');
    showToast(`PR Seal ${p.pr_no} dihapus.`);
    await loadSealPRs(true);
    renderSealReport();
    if (p.wo_id && typeof refresh === 'function') refresh('workOrders');
  } catch (e) { showToast(e.message, 'error'); }
}

// ===================== 4. MASTER PRODUK =====================
async function renderSealProdTab() {
  await loadSealProducts(true);
  document.querySelectorAll('#tab-content-sealprod .sm-edit-prod').forEach(el => el.classList.toggle('hidden', !canEdit('sealprod')));
  renderSealProdTable();
}
function renderSealProdTable() {
  const q = document.getElementById('sm-prod-q').value.trim().toLowerCase();
  const rows = sealProducts.filter(p => !q || `${p.product} ${p.type} ${p.material}`.toLowerCase().includes(q));
  const ed = canEdit('sealprod');
  const btn = 'px-2.5 py-1.5 text-[11px] font-bold rounded-lg border transition';
  document.getElementById('sm-prod-body').innerHTML = rows.map((p, i) => `
    <tr class="hover:bg-slate-50">
      <td class="py-3 px-4 text-center font-mono text-slate-500">${i + 1}</td>
      <td class="py-3 px-4 font-semibold text-slate-900">${esc(p.product)}</td>
      <td class="py-3 px-4 font-mono font-semibold">${esc(p.type)}</td>
      <td class="py-3 px-4">${esc(p.material)}</td>
      <td class="py-3 px-4"><div class="flex items-center justify-center gap-1.5">
        ${ed ? `<button type="button" onclick="editSealProd(${p.id})" class="${btn} bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white border-blue-200">Edit</button>` : ''}
        <button type="button" onclick="deleteSealProd(${p.id})" class="${btn} bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border-rose-200">Hapus</button>
      </div></td>
    </tr>`).join('') || '<tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada Master Produk.</td></tr>';
}
function resetSealProdForm() {
  ['sm-prod-id', 'sm-prod-product', 'sm-prod-type', 'sm-prod-material'].forEach(id => { document.getElementById(id).value = ''; });
  document.getElementById('sm-prod-title').textContent = 'MASTER PRODUK (PRODUCT / TYPE / MATERIAL)';
  document.getElementById('sm-prod-save-text').textContent = 'Simpan Master Produk';
  document.getElementById('sm-prod-cancel').classList.add('hidden');
}
function editSealProd(id) {
  const p = sealProducts.find(x => x.id === id);
  if (!p) return;
  document.getElementById('sm-prod-id').value = p.id;
  document.getElementById('sm-prod-product').value = p.product;
  document.getElementById('sm-prod-type').value = p.type;
  document.getElementById('sm-prod-material').value = p.material;
  document.getElementById('sm-prod-title').textContent = `EDIT MASTER PRODUK — ${p.product}`;
  document.getElementById('sm-prod-save-text').textContent = 'Update Master Produk';
  document.getElementById('sm-prod-cancel').classList.remove('hidden');
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
async function saveSealProd() {
  const id = document.getElementById('sm-prod-id').value;
  const body = { product: document.getElementById('sm-prod-product').value.trim(), type: document.getElementById('sm-prod-type').value.trim(), material: document.getElementById('sm-prod-material').value.trim() };
  if (!body.product || !body.type || !body.material) return showToast('Product, Type dan Material wajib diisi.', 'error');
  try {
    await api('api/sealkits.php?resource=products', id ? 'PUT' : 'POST', id ? { id: Number(id), ...body } : body);
    showToast(`Master Produk ${body.product} tersimpan.`);
    resetSealProdForm();
    await loadSealProducts(true);
    renderSealProdTable();
  } catch (e) { showToast(e.message, 'error'); }
}
async function deleteSealProd(id) {
  const p = sealProducts.find(x => x.id === id);
  if (!p || !(await showConfirm(`Hapus Master Produk ${p.product} / ${p.type} / ${p.material}?`))) return;
  try {
    await api(`api/sealkits.php?resource=products&id=${id}`, 'DELETE');
    showToast('Master Produk dihapus.');
    await loadSealProducts(true);
    renderSealProdTable();
  } catch (e) { showToast(e.message, 'error'); }
}

// ===================== PRINT A4 =====================
function smPrintDoc(title, metaRows, items, total, signs) {
  const w = window.open('', '_blank');
  if (!w) { showToast('Pop-up diblokir browser. Izinkan pop-up untuk mencetak.', 'error'); return; }
  const price = smCanPrice();
  const rows = items.map((it, i) => `<tr><td class="c">${i + 1}</td><td>${esc(it.product)}</td><td>${esc(it.type)}</td><td>${esc(it.material)}</td><td>${esc(it.dimensi)}</td>
    <td class="r">${Number(it.qty) || 0}</td><td class="c">${esc(it.satuan)}</td>${price ? `<td class="r">${smRp(it.harga)}</td><td class="r">${smRp((Number(it.qty) || 0) * (Number(it.harga) || 0))}</td>` : ''}
    <td>${esc(it.keterangan)}</td><td>${esc(it.remark)}</td></tr>`).join('');
  w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${esc(title)}</title><style>
    @page { size: A4; margin: 12mm; } * { box-sizing: border-box; } body { font-family: Arial, sans-serif; font-size: 11px; color: #111; margin: 0; }
    .kop { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #111; padding-bottom: 8px; }
    .kop h1 { margin: 0; font-size: 17px; } .kop p { margin: 2px 0 0; color: #444; } .doc { background: #111; color: #fff; padding: 4px 10px; font-weight: bold; letter-spacing: .5px; }
    .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 24px; border: 1px solid #999; padding: 8px 10px; margin: 12px 0; background: #f7f7f7; }
    .meta div { display: flex; justify-content: space-between; border-bottom: 1px solid #ddd; padding: 2px 0; } .meta b { color: #444; font-weight: 600; } .meta span { font-weight: bold; font-family: monospace; font-size: 11.5px; }
    table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #555; padding: 4px 5px; vertical-align: top; } th { background: #e5e7eb; text-transform: uppercase; font-size: 9.5px; }
    .c { text-align: center; } .r { text-align: right; white-space: nowrap; } tfoot td { font-weight: bold; background: #f1f1f1; }
    .sign { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 36px; text-align: center; } .sign .sp { height: 60px; } .sign .nm { border-top: 1px solid #555; margin: 0 14px; padding-top: 3px; font-weight: bold; min-height: 18px; }
  </style></head><body>
    <div class="kop"><div><h1>PT PANCA PUTRA MADANI</h1><p>Hydraulic &amp; Pneumatic Seal Kit · Divisi Produksi</p></div><div style="text-align:right"><div class="doc">${esc(title)}</div></div></div>
    <div class="meta">${metaRows.map(([k, v]) => `<div><b>${esc(k)}</b><span>${esc(v || '-')}</span></div>`).join('')}</div>
    <table><thead><tr><th>No</th><th>Product</th><th>Type</th><th>Material</th><th>Dimensi</th><th>Qty</th><th>Satuan</th>${price ? '<th>Harga</th><th>Total Harga</th>' : ''}<th>Keterangan</th><th>Remark</th></tr></thead>
      <tbody>${rows}</tbody>
      ${price ? `<tfoot><tr><td colspan="8" class="r">** TOTAL HARGA</td><td class="r">${smRp(total)}</td><td colspan="2"></td></tr></tfoot>` : ''}</table>
    <div class="sign">${signs.map(([lbl, nm]) => `<div><div>${esc(lbl)}</div><div class="sp"></div><div class="nm">${esc(nm || '')}</div><div style="font-size:9.5px;color:#666">Tanggal: ....................</div></div>`).join('')}</div>
    <script>window.onload = () => window.print();<\/script></body></html>`);
  w.document.close();
}
function printSealKit(id) {
  const s = sealkits.find(x => x.id === id);
  if (!s) return;
  smPrintDoc('MASTER SEAL KIT', [['No Seal Kit', s.sealkit_no], ['Tanggal', smDate(s.tanggal)], ['Customer', `${s.customer_kode || ''} - ${s.customer_nama || ''}`],
    ['Type', `${SM_TYPES[s.cyl_type] || ''} (${s.cyl_type})`], ['Nama Cylinder', s.cylinder_name], ['Revisi', s.revisi]],
    s.items, s.total, [['Dibuat Oleh,', s.created_by_nama], ['Diperiksa Oleh,', ''], ['Disetujui Oleh,', '']]);
}
/** id = null -> cetak isi form Add PR Seal saat ini (pratinjau sebelum disimpan). */
function printSealPR(id) {
  let p = id ? sealPRs.find(x => x.id === id) : null;
  if (!id) {
    const d = smPRFormData();
    if (!d.items.length) return showToast('Isi item PR Seal dulu sebelum print.', 'error');
    const c = smCust(d.customer_id), w = smWo(d.wo_id), s = sealkits.find(x => String(x.id) === String(d.sealkit_id));
    p = { ...d, pr_no: document.getElementById('sm-pr-no').value, customer_kode: c?.kode, customer_nama: c?.nama, wo_number: w?.wo_number,
      sealkit_no: s?.sealkit_no, created_by_nama: currentUser?.full_name, items: d.items,
      total: d.items.reduce((t, it) => t + (Number(it.qty) || 0) * (Number(it.harga) || 0), 0) };
  }
  if (!p) return;
  smPrintDoc('PURCHASE REQUEST (PR) SEAL KIT', [['No PR Seal Kit', p.pr_no], ['Tanggal', smDate(p.tanggal)], ['Customer', `${p.customer_kode || ''} - ${p.customer_nama || ''}`],
    ['No WO', p.wo_number], ['No Seal Kit', p.sealkit_no], ['Refer From / No Refer', p.refer_from ? `${p.refer_from} / ${p.no_refer}` : '-'],
    ['Nama Cylinder', p.cylinder_name], ['Status', p.status]],
    p.items, p.total, [['Dibuat Oleh,', p.created_by_nama], ['Diperiksa Oleh (Purchasing),', ''], ['Disetujui Oleh,', '']]);
}

// ===================== FORM WO: pilih No. Seal Kit =====================
async function fillWOSealkitSelect(selected = '') {
  const sel = document.getElementById('wo-form-sealkit-select');
  if (!sel) return;
  await loadSealkits();
  const custId = document.getElementById('wo-form-customer-select')?.value || '';
  const list = sealkits.filter(s => !custId || String(s.customer_id) === String(custId) || String(s.id) === String(selected));
  sel.innerHTML = `<option value="">-- Tanpa Sealkit${custId ? ` (${list.length} sealkit customer ini)` : ''} --</option>` +
    list.map(s => opt(s.id, `${s.sealkit_no} - ${s.cylinder_name} (${s.items.length} item)`)).join('');
  sel.value = list.some(s => String(s.id) === String(selected)) ? String(selected) : '';
  updateWOSealkitInfo();
}
function updateWOSealkitInfo() {
  const info = document.getElementById('wo-form-sealkit-info');
  if (!info) return;
  const s = sealkits.find(x => String(x.id) === document.getElementById('wo-form-sealkit-select').value);
  info.textContent = s
    ? `${s.items.length} item Seal Kit (${SM_TYPES[s.cyl_type] || s.cyl_type}) otomatis masuk ke PR saat No. WO ini dipilih — Qty x Qty WO.`
    : 'Item sealkit otomatis masuk ke PR saat No. WO ini dipilih (Qty x Qty WO).';
}

// ===================== FORM PR PURCHASING: item otomatis dari Seal Kit WO =====================
function prBlockHasManualData(b) {
  if (b.dataset.sealkit) return false;
  return ['.pri-type', '.pri-dimensi', '.pri-brand', '.pri-uom', '.pri-keterangan'].some(c => (b.querySelector(c)?.value || '').trim() !== '');
}
async function applySealkitToPR(w) {
  if (document.getElementById('form-id').value) return; // mode edit PR = 1 item, tidak diganti
  const container = document.getElementById('pr-items-container');
  const blocks = [...container.querySelectorAll('.pri-block')];
  if (!w || !w.sealkit_id) {
    if (blocks.some(b => b.dataset.sealkit)) {
      blocks.filter(b => b.dataset.sealkit).forEach(b => b.remove());
      if (!container.querySelector('.pri-block')) addPRItemBlock();
      updatePRItemLabelsAndButtons();
    }
    return;
  }
  await loadSealkits();
  const s = sealkits.find(x => String(x.id) === String(w.sealkit_id));
  if (!s || !s.items.length) return;
  const mult = Number(w.qty) > 0 ? Number(w.qty) : 1;
  if (blocks.some(prBlockHasManualData)) {
    const ok = await showConfirm(`WO ${w.wo_number} memakai Seal Kit ${s.sealkit_no} (${s.items.length} item). Ganti item yang sudah diisi dengan item seal kit?`,
      { title: 'Isi item dari Master Seal Kit', yesText: 'GANTI DENGAN SEALKIT', noText: 'TIDAK', danger: false });
    if (!ok) return;
  }
  container.innerHTML = '';
  s.items.forEach(it => {
    const b = addPRItemBlock();
    b.dataset.sealkit = s.sealkit_no;
    setPRProductValue(b.querySelector('.pri-product'), it.product);
    b.querySelector('.pri-type').value = it.type || '';
    b.querySelector('.pri-dimensi').value = it.dimensi || '';
    b.querySelector('.pri-brand').value = it.material || '';
    b.querySelector('.pri-qty').value = Math.round(Number(it.qty) * mult * 100) / 100;
    b.querySelector('.pri-uom').value = it.satuan || 'PCS';
    b.querySelector('.pri-keterangan').value = `Sealkit ${s.sealkit_no}${it.keterangan ? ' - ' + it.keterangan : ''}`;
    calcPRItemBlockTotal(b.querySelector('.pri-qty'));
  });
  updatePRItemLabelsAndButtons();
  showToast(`${s.items.length} item dari Seal Kit ${s.sealkit_no} otomatis ditambahkan (Qty x ${mult}).`);
}
