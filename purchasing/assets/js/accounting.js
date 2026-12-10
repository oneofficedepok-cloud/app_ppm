// ============================================================================
// MODUL ACCOUNTING (Sistem Akuntansi Double-Entry)
//   Jurnal Umum + Tabel Isian Auto-Fill 6 kolom (Customer/Supplier/Invoice/PO/PR/WO dari Finance),
//   Buku Besar & Neraca Saldo, Monitoring Invoice & Aging, Laporan Keuangan, Analisis Rasio,
//   Master COA & Audit Log, Referensi Pajak. Setiap menu punya Export Excel.
// API: api/accounting.php. Tampilan: includes/view_accounting.php.
// ============================================================================
const ACC = {
  loaded: false, coa: [], lines: [], audit: null, report: 'labarugi', months: null, charts: {}, filtersReady: false,
  refs: { customers: [], suppliers: [], ar: [], ap: [], pr: [], wo: [], divisi: [], me: {}, categories: [] },
  lastReport: { title: '', rows: [] },
};
const ACC_CATS = ['Aset Lancar', 'Aset Tidak Lancar', 'Kewajiban Jangka Pendek', 'Kewajiban Jangka Panjang', 'Ekuitas',
  'Pendapatan Usaha', 'Harga Pokok Penjualan', 'Beban Operasional', 'Pendapatan/Beban Lain-lain'];
const ACC_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const ACC_MONTHS_FULL = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const ACC_COMPANY = 'PT Panca Putra Madani';
const accEl = id => document.getElementById(id);
const accVal = id => (accEl(id) ? accEl(id).value : '');
const accN = n => Math.round(Number(n) || 0).toLocaleString('id-ID');
/** Rupiah dengan tanda kurung untuk nilai negatif (gaya laporan keuangan). */
const accRp = n => (Number(n) < -0.5 ? `(${formatRupiah(-n)})` : formatRupiah(n));
const accToday = () => new Date().toISOString().slice(0, 10);
const accIsCash = kode => /^1-110[1-9]/.test(kode);
function accCoaMap() {
  const m = {};
  ACC.coa.forEach(a => { m[a.kode] = a; });
  return m;
}
/** Saldo sesuai saldo normal akun. */
function accBal(acc, d, k) { return acc && acc.normal === 'Kredit' ? k - d : d - k; }

// ===================== LOAD =====================
async function accLoad(force = false) {
  if (ACC.loaded && !force) return;
  const [coa, lines, refs] = await Promise.all([api('api/accounting.php?resource=coa'), api('api/accounting.php'), api('api/accounting.php?action=refs')]);
  ACC.coa = coa || [];
  ACC.lines = lines || [];
  ACC.refs = Object.assign(ACC.refs, refs || {});
  ACC.loaded = true;
  accFillFilters();
}
async function accInit(tab) {
  try { await accLoad(); } catch (e) { return showToast(e.message, 'error'); }
  const render = {
    jurnal: () => { if (!accEl('acc-f-lines').children.length) accResetForm(); accRenderJurnal(); },
    buku: accRenderBuku, invoice: accRenderInvoice, laporan: () => { accSetReport(ACC.report); },
    analisis: accRenderAnalisis, master: () => { accRenderMaster(); accLoadAudit(); }, ref: () => {},
  }[tab];
  if (render) render();
}

// ===================== FILTER (dropdown & tanggal) =====================
function accUniq(arr) { return [...new Set(arr.filter(Boolean))].sort((a, b) => String(a).localeCompare(String(b))); }
function accYears() {
  const ys = new Set([String(new Date().getFullYear())]);
  ACC.lines.forEach(l => ys.add(String(l.tanggal).slice(0, 4)));
  [...ACC.refs.ar, ...ACC.refs.ap].forEach(i => i.tgl_invoice && ys.add(String(i.tgl_invoice).slice(0, 4)));
  return [...ys].sort().reverse();
}
function accSetOptions(id, values, allLabel, keep = true) {
  const el = accEl(id);
  if (!el) return;
  const cur = el.value;
  el.innerHTML = (allLabel !== null ? opt('ALL', allLabel) : '') + values.map(v => (Array.isArray(v) ? opt(v[0], v[1]) : opt(v, v))).join('');
  if (keep && [...el.options].some(o => o.value === cur)) el.value = cur;
}
function accFillFilters() {
  const r = ACC.refs;
  const custs = accUniq([...r.customers.map(c => c.nama), ...ACC.lines.map(l => l.customer)]);
  const supps = accUniq([...r.suppliers.map(s => s.nama), ...ACC.lines.map(l => l.supplier)]);
  const akun = ACC.coa.map(a => [a.kode, `${a.kode} · ${a.nama}`]);
  const years = accYears();
  ['acc-jv-cust', 'acc-bb-cust', 'acc-rep-cust'].forEach(id => accSetOptions(id, custs, 'Semua Customer'));
  ['acc-jv-supp', 'acc-bb-supp', 'acc-rep-supp'].forEach(id => accSetOptions(id, supps, 'Semua Supplier'));
  accSetOptions('acc-jv-akun', akun, 'Semua Akun');
  accSetOptions('acc-bb-akun', akun, 'Semua Akun');
  accSetOptions('acc-jv-div', accUniq(ACC.lines.map(l => l.divisi)), 'Semua Divisi');
  accSetOptions('acc-inv-partner', accUniq([...r.ar.map(i => i.partner), ...r.ap.map(i => i.partner)]), 'Semua Customer / Supplier');
  ['acc-jv-year', 'acc-bb-year', 'acc-inv-year'].forEach(id => accSetOptions(id, years, 'Semua Tahun'));
  ['acc-rep-year', 'acc-ana-year'].forEach(id => {
    const el = accEl(id);
    const cur = el.value;
    el.innerHTML = years.map(y => opt(y, `Tahun ${y}`)).join('');
    el.value = years.includes(cur) ? cur : years[0];
  });
  accSetOptions('acc-coa-kat', ACC_CATS, 'Semua Kategori');
  accEl('acc-coa-kategori').innerHTML = ACC_CATS.map(c => opt(c, c)).join('');
  // Tabel isian
  accSetOptions('acc-q-customer', r.customers.map(c => c.nama), null);
  accEl('acc-q-customer').insertAdjacentHTML('afterbegin', '<option value="">— Pilih Customer —</option>');
  accSetOptions('acc-q-supplier', r.suppliers.map(s => s.nama), null);
  accEl('acc-q-supplier').insertAdjacentHTML('afterbegin', '<option value="">— Pilih Supplier —</option>');
  if (!ACC.filtersReady) { accEl('acc-q-customer').value = ''; accEl('acc-q-supplier').value = ''; }
  accFillInvoiceSelect();
  accEl('acc-dl-akun').innerHTML = ACC.coa.map(a => `<option value="${esc(a.kode)}">${esc(a.nama)}</option>`).join('');
  accEl('acc-dl-po').innerHTML = accUniq([...r.ar.map(i => i.po_no), ...r.ap.map(i => i.po_no), ...r.wo.map(w => w.po_no), ...r.pr.map(p => p.po_number)]).map(v => `<option value="${esc(v)}">`).join('');
  accEl('acc-dl-pr').innerHTML = r.pr.map(p => `<option value="${esc(p.pr_number)}">${esc(p.wo_number ? 'WO ' + p.wo_number : '')}</option>`).join('');
  accEl('acc-dl-wo').innerHTML = r.wo.map(w => `<option value="${esc(w.wo_number)}">${esc([w.customer, w.po_no && 'PO ' + w.po_no].filter(Boolean).join(' · '))}</option>`).join('');
  accEl('acc-dl-divisi').innerHTML = accUniq([...(r.divisi || []), ...ACC.lines.map(l => l.divisi)]).map(v => `<option value="${esc(v)}">`).join('');
  ACC.filtersReady = true;
}
/** Filter Dari/Sampai/Bulan/Tahun dengan prefix id (acc-jv, acc-bb, acc-inv). */
function accDateOk(p, tgl) {
  const d = String(tgl || '').slice(0, 10);
  const from = accVal(`${p}-from`), to = accVal(`${p}-to`), m = accVal(`${p}-month`), y = accVal(`${p}-year`);
  if (from && d < from) return false;
  if (to && d > to) return false;
  if (m && m !== 'ALL' && Number(d.slice(5, 7)) !== Number(m)) return false;
  if (y && y !== 'ALL' && d.slice(0, 4) !== y) return false;
  return true;
}
/** Tanggal awal periode filter (untuk saldo awal Buku Besar). */
function accPeriodStart(p) {
  const from = accVal(`${p}-from`), m = accVal(`${p}-month`), y = accVal(`${p}-year`);
  const cands = [];
  if (from) cands.push(from);
  if (y && y !== 'ALL') cands.push(`${y}-${m && m !== 'ALL' ? String(m).padStart(2, '0') : '01'}-01`);
  return cands.sort().pop() || '';
}
function accResetFilter(p) {
  const map = {
    jv: ['acc-jv-q', 'acc-jv-akun', 'acc-jv-cust', 'acc-jv-supp', 'acc-jv-div', 'acc-jv-from', 'acc-jv-to', 'acc-jv-month', 'acc-jv-year'],
    bb: ['acc-bb-q', 'acc-bb-akun', 'acc-bb-cust', 'acc-bb-supp', 'acc-bb-from', 'acc-bb-to', 'acc-bb-month', 'acc-bb-year'],
    inv: ['acc-inv-q', 'acc-inv-type', 'acc-inv-status', 'acc-inv-jr', 'acc-inv-partner', 'acc-inv-from', 'acc-inv-to', 'acc-inv-month', 'acc-inv-year'],
  }[p] || [];
  map.forEach(id => {
    const el = accEl(id);
    if (!el) return;
    el.value = el.tagName === 'SELECT' ? (el.options[0] ? el.options[0].value : '') : '';
  });
  ({ jv: accRenderJurnal, bb: accRenderBuku, inv: accRenderInvoice }[p] || (() => {}))();
}
function accEmptyRow(cols, msg) { return `<tr><td colspan="${cols}" class="py-8 text-center text-slate-400">${msg}</td></tr>`; }

// ===================== TABEL ISIAN AUTO-FILL 6 KOLOM =====================
function accInvoicesFor() {
  const cust = accVal('acc-q-customer'), supp = accVal('acc-q-supplier');
  if (cust) return { list: ACC.refs.ar.filter(i => i.partner === cust), hint: `(Invoice AR ${cust})` };
  if (supp) return { list: ACC.refs.ap.filter(i => i.partner === supp), hint: `(Invoice AP ${supp})` };
  return { list: null, hint: '(pilih Customer / Supplier)' };
}
function accInvLabel(i) {
  const st = i.sisa <= 0.5 ? 'Lunas' : (i.terbayar > 0 ? 'Sebagian' : 'Open');
  return `${i.invoice_no} · ${formatRupiah(i.total)} · ${st}`;
}
function accFillInvoiceSelect() {
  const sel = accEl('acc-q-invoice');
  const cur = sel.value;
  const { list, hint } = accInvoicesFor();
  accEl('acc-q-invhint').textContent = hint;
  if (list) {
    sel.innerHTML = '<option value="">— Pilih No Invoice —</option>' + list.map(i => opt(`${i.tipe}:${i.id}`, accInvLabel(i))).join('');
  } else {
    // Belum pilih partner: tampilkan semua invoice (AR & AP) dikelompokkan.
    const grp = (label, arr) => (arr.length ? `<optgroup label="${esc(label)}">${arr.map(i => opt(`${i.tipe}:${i.id}`, `${i.partner || '-'} · ${accInvLabel(i)}`)).join('')}</optgroup>` : '');
    sel.innerHTML = '<option value="">— Pilih No Invoice —</option>' + grp('Invoice AR (Customer)', ACC.refs.ar) + grp('Invoice AP (Supplier)', ACC.refs.ap);
  }
  if ([...sel.options].some(o => o.value === cur)) sel.value = cur;
}
function accFindInvoice(key) {
  const [t, id] = String(key || '').split(':');
  return (t === 'AR' ? ACC.refs.ar : t === 'AP' ? ACC.refs.ap : []).find(i => String(i.id) === id) || null;
}
function accQuickPartner(kind) {
  // Customer & Supplier saling eksklusif: pilih salah satu.
  if (kind === 'customer' && accVal('acc-q-customer')) accEl('acc-q-supplier').value = '';
  if (kind === 'supplier' && accVal('acc-q-supplier')) accEl('acc-q-customer').value = '';
  accEl('acc-q-invoice').value = '';
  accFillInvoiceSelect();
  ['acc-q-po', 'acc-q-pr', 'acc-q-wo'].forEach(id => { accEl(id).value = ''; });
  accEl('acc-q-invinfo').classList.add('hidden');
  accQuickSync();
}
function accQuickInvoice() {
  const inv = accFindInvoice(accVal('acc-q-invoice'));
  const info = accEl('acc-q-invinfo');
  if (!inv) { info.classList.add('hidden'); accQuickSync(); return; }
  // Partner otomatis (kalau invoice dipilih dari daftar semua invoice).
  if (inv.tipe === 'AR') { accEl('acc-q-customer').value = inv.partner || ''; accEl('acc-q-supplier').value = ''; }
  else { accEl('acc-q-supplier').value = inv.partner || ''; accEl('acc-q-customer').value = ''; }
  accFillInvoiceSelect();
  accEl('acc-q-invoice').value = `${inv.tipe}:${inv.id}`;
  accEl('acc-q-po').value = inv.po_no || '';
  accEl('acc-q-pr').value = inv.pr || '';
  accEl('acc-q-wo').value = inv.wo || '';
  if (!Number(accVal('acc-q-nominal'))) accEl('acc-q-nominal').value = Math.round(inv.dpp);
  if (!accVal('acc-q-ket') && inv.deskripsi) accEl('acc-q-ket').value = inv.deskripsi;
  info.innerHTML = `<b class="text-amber-300">${inv.tipe === 'AR' ? 'Invoice AR' : 'Invoice AP'} ${esc(inv.invoice_no)}</b> · ${esc(inv.partner || '-')}
    · Tgl ${formatDateID(inv.tgl_invoice)} · Jatuh tempo ${formatDateID(inv.due_date)} · DPP <b>${formatRupiah(inv.dpp)}</b> · PPN ${formatRupiah(inv.ppn)}
    · PPh23 ${formatRupiah(inv.pph23)} · Total <b>${formatRupiah(inv.total)}</b> · Terbayar ${formatRupiah(inv.terbayar)} · Sisa <b class="text-emerald-300">${formatRupiah(inv.sisa)}</b>`;
  info.classList.remove('hidden');
  accQuickSync();
}
function accQuickValues() {
  const inv = accFindInvoice(accVal('acc-q-invoice'));
  return {
    customer: accVal('acc-q-customer'), supplier: accVal('acc-q-supplier'), no_invoice: inv ? inv.invoice_no : '',
    no_po: accVal('acc-q-po').trim(), no_pr: accVal('acc-q-pr').trim(), no_wo: accVal('acc-q-wo').trim(),
  };
}
function accQuickSync() { if (accEl('acc-q-sync').checked) accQuickApply(false); }
function accQuickApply(notify) {
  const q = accQuickValues();
  accEl('acc-f-lines').querySelectorAll('tr').forEach(tr => {
    Object.entries(q).forEach(([k, v]) => { const el = tr.querySelector(`[data-f="${k}"]`); if (el) el.value = v; });
  });
  if (notify) showToast('6 kolom referensi diterapkan ke semua baris jurnal.');
}
function accQuickClear() {
  ['acc-q-customer', 'acc-q-supplier', 'acc-q-invoice', 'acc-q-po', 'acc-q-pr', 'acc-q-wo', 'acc-q-nominal', 'acc-q-ket'].forEach(id => { accEl(id).value = ''; });
  accFillInvoiceSelect();
  accEl('acc-q-invinfo').classList.add('hidden');
  accQuickSync();
}
function accPreset(key) {
  const dpp = Number(accVal('acc-q-nominal')) || 0;
  if (dpp <= 0) { showToast('Isi Nominal DPP (Rp) dulu (otomatis terisi saat memilih No Invoice).', 'error'); accEl('acc-q-nominal').focus(); return; }
  const q = accQuickValues();
  const ket = accVal('acc-q-ket').trim();
  const partner = q.customer || q.supplier || 'Partner';
  const tag = q.no_invoice ? ` (${q.no_invoice})` : '';
  const ppn = Math.round(dpp * 0.11), pph23 = Math.round(dpp * 0.02);
  // Pelunasan / pembayaran: nominal default = sisa invoice terpilih (bila nominal belum diubah dari DPP).
  const inv = accFindInvoice(accVal('acc-q-invoice'));
  const bayar = inv && ['pelunasan_piutang', 'pembayaran_utang'].includes(key) && dpp === Math.round(inv.dpp) && inv.sisa > 0.5 ? Math.round(inv.sisa) : dpp;
  const L = (no_akun, deskripsi, harga, posisi, satuan = 'Lot') => ({ ...q, no_akun, deskripsi, qty: 1, satuan, harga, posisi });
  let rows = [];
  if (key === 'penjualan_kredit') {
    const d = ket || `Penjualan kepada ${partner}${tag}`;
    rows = [L('1-1201', `Piutang Usaha - ${d}`, dpp + ppn, 'D'), L('4-1101', d, dpp, 'K'), L('2-1201', `PPN Keluaran 11% - ${d}`, ppn, 'K')];
  } else if (key === 'penjualan_jasa_pph23') {
    const d = ket || `Jasa instalasi / maintenance kepada ${partner}${tag}`;
    rows = [L('1-1201', `Piutang Usaha Neto - ${d}`, dpp + ppn - pph23, 'D', 'Paket'), L('1-1402', `PPh 23 (2%) dipotong - ${d}`, pph23, 'D', 'Paket'),
      L('4-1102', d, dpp, 'K', 'Paket'), L('2-1201', `PPN Keluaran 11% - ${d}`, ppn, 'K', 'Paket')];
  } else if (key === 'pembelian_kredit') {
    const d = ket || `Pembelian material / komponen dari ${partner}${tag}`;
    rows = [L('5-1101', d, dpp, 'D'), L('1-1501', `PPN Masukan 11% - ${d}`, ppn, 'D'), L('2-1101', `Utang Usaha Supplier - ${d}`, dpp + ppn, 'K')];
  } else if (key === 'pembelian_tunai') {
    const d = ket || `Pembelian tunai / transfer dari ${partner}${tag}`;
    rows = [L('5-1101', d, dpp, 'D'), L('1-1102', `Pembayaran Bank - ${d}`, dpp, 'K')];
  } else if (key === 'pelunasan_piutang') {
    const d = ket || `Penerimaan pelunasan piutang ${partner}${tag}`;
    rows = [L('1-1102', `Bank masuk - ${d}`, bayar, 'D'), L('1-1201', d, bayar, 'K')];
  } else if (key === 'pembayaran_utang') {
    const d = ket || `Pembayaran utang supplier ${partner}${tag}`;
    rows = [L('2-1101', d, bayar, 'D'), L('1-1102', `Transfer Bank - ${d}`, bayar, 'K')];
  }
  accEl('acc-f-lines').innerHTML = '';
  rows.forEach(r => accAddLine(r));
  if (!accVal('acc-f-ket')) accEl('acc-f-ket').value = ket || rows[0].deskripsi;
  showToast('Baris jurnal otomatis dibuat lengkap dengan 6 kolom referensi.');
}

// ===================== FORM VOUCHER MULTI-BARIS =====================
const ACC_LINE_FIELDS = ['customer', 'supplier', 'no_invoice', 'no_po', 'no_pr', 'no_wo'];
function accAddLine(d = {}) {
  const tbody = accEl('acc-f-lines');
  const q = Object.keys(d).length ? {} : accQuickValues();
  const v = Object.assign({ no_akun: '', deskripsi: '', qty: 1, satuan: '', harga: '', posisi: 'D' }, q, d);
  const inp = 'w-full text-[11px] border border-slate-200 rounded px-1.5 py-1 bg-white focus:ring-1 focus:ring-blue-400 outline-none';
  const tr = document.createElement('tr');
  tr.className = 'hover:bg-slate-50';
  tr.innerHTML = `
    <td class="py-1 px-2 text-slate-400 font-bold" data-no></td>
    <td class="py-1 px-1"><input data-f="no_akun" list="acc-dl-akun" value="${esc(v.no_akun)}" class="${inp} font-mono" placeholder="1-1101"></td>
    <td class="py-1 px-2 text-slate-600 truncate max-w-[200px]" data-akun-nama></td>
    <td class="py-1 px-1"><input data-f="deskripsi" value="${esc(v.deskripsi)}" class="${inp}"></td>
    <td class="py-1 px-1"><input data-f="qty" type="number" step="any" value="${esc(v.qty)}" class="${inp}"></td>
    <td class="py-1 px-1"><input data-f="satuan" value="${esc(v.satuan)}" class="${inp}"></td>
    <td class="py-1 px-1"><input data-f="harga" type="number" step="any" value="${esc(v.harga)}" class="${inp}"></td>
    <td class="py-1 px-1"><select data-f="posisi" class="${inp}"><option value="D">D</option><option value="K">K</option></select></td>
    <td class="py-1 px-2 text-right font-mono text-emerald-700" data-debit></td>
    <td class="py-1 px-2 text-right font-mono text-rose-700" data-kredit></td>
    ${ACC_LINE_FIELDS.map(f => `<td class="py-1 px-1"><input data-f="${f}" value="${esc(v[f] || '')}" ${f === 'customer' || f === 'supplier' ? '' : `list="acc-dl-${f.replace('no_', '')}"`} class="${inp}"></td>`).join('')}
    <td class="py-1 px-1"><button type="button" onclick="accRemoveLine(this)" title="Hapus baris" class="text-rose-500 hover:text-rose-700 px-1"><i class="fa-solid fa-xmark"></i></button></td>`;
  tr.querySelector('[data-f="posisi"]').value = v.posisi === 'K' ? 'K' : 'D';
  tr.addEventListener('input', () => accUpdatePreview());
  tr.addEventListener('change', () => accUpdatePreview());
  tbody.appendChild(tr);
  accUpdatePreview();
  return tr;
}
function accRemoveLine(btn) {
  btn.closest('tr').remove();
  accUpdatePreview();
}
function accReadLines() {
  return [...accEl('acc-f-lines').querySelectorAll('tr')].map(tr => {
    const o = {};
    tr.querySelectorAll('[data-f]').forEach(el => { o[el.dataset.f] = el.value.trim(); });
    const nilai = (Number(o.qty) || 1) * (Number(o.harga) || 0);
    o.debit = o.posisi === 'D' ? nilai : 0;
    o.kredit = o.posisi === 'K' ? nilai : 0;
    return o;
  });
}
function accUpdatePreview() {
  const map = accCoaMap();
  let td = 0, tk = 0;
  [...accEl('acc-f-lines').querySelectorAll('tr')].forEach((tr, i) => {
    const g = f => tr.querySelector(`[data-f="${f}"]`).value;
    const acc = map[g('no_akun').trim()];
    tr.querySelector('[data-no]').textContent = i + 1;
    const nm = tr.querySelector('[data-akun-nama]');
    nm.textContent = acc ? acc.nama : (g('no_akun') ? '⚠ akun tidak ada' : '');
    nm.className = 'py-1 px-2 truncate max-w-[200px] ' + (acc ? 'text-slate-600' : 'text-rose-600 font-bold');
    nm.title = acc ? `${acc.kategori} · normal ${acc.normal}` : '';
    const nilai = (Number(g('qty')) || 1) * (Number(g('harga')) || 0);
    const isD = g('posisi') === 'D';
    tr.querySelector('[data-debit]').textContent = isD && nilai ? accN(nilai) : '';
    tr.querySelector('[data-kredit]').textContent = !isD && nilai ? accN(nilai) : '';
    if (isD) td += nilai; else tk += nilai;
  });
  accEl('acc-f-td').textContent = formatRupiah(td);
  accEl('acc-f-tk').textContent = formatRupiah(tk);
  const diff = td - tk;
  const el = accEl('acc-f-diff');
  const ok = Math.abs(diff) < 0.005 && td > 0;
  el.textContent = ok ? '✓ Seimbang (Balance)' : `Selisih: ${formatRupiah(Math.abs(diff))}${diff > 0 ? ' (Debit lebih)' : diff < 0 ? ' (Kredit lebih)' : ''}`;
  el.className = 'px-2.5 py-1 rounded-lg border ' + (ok ? 'bg-emerald-600 text-white border-emerald-700' : 'bg-amber-50 text-amber-800 border-amber-200');
}
function accBalanceLine() {
  const lines = accReadLines();
  const diff = lines.reduce((s, l) => s + l.debit - l.kredit, 0);
  if (Math.abs(diff) < 0.005) return showToast('Jurnal sudah seimbang.');
  accAddLine({ ...accQuickValues(), no_akun: '', deskripsi: 'Baris penyeimbang', qty: 1, harga: Math.abs(Math.round(diff * 100) / 100), posisi: diff > 0 ? 'K' : 'D' });
  showToast('Baris penyeimbang ditambahkan — lengkapi No Akun-nya.');
}
async function accRegenNo() {
  try {
    const r = await api(`api/accounting.php?action=next_no&tanggal=${encodeURIComponent(accVal('acc-f-tanggal') || accToday())}`);
    accEl('acc-f-no').value = r.no_transaksi;
  } catch (e) { showToast(e.message, 'error'); }
}
function accOnDateChange() { if (!accVal('acc-f-id')) accRegenNo(); }
function accResetForm() {
  accEl('acc-f-id').value = '';
  accEl('acc-f-tanggal').value = accToday();
  accEl('acc-f-divisi').value = (ACC.refs.me && ACC.refs.me.divisi) || '';
  accEl('acc-f-user').value = (ACC.refs.me && ACC.refs.me.nama) || '';
  accEl('acc-f-ket').value = '';
  accEl('acc-f-title').textContent = 'Input Voucher Jurnal Baru';
  accEl('acc-f-cancel').classList.add('hidden');
  accEl('acc-f-lines').innerHTML = '';
  accAddLine();
  accAddLine({ ...accQuickValues(), posisi: 'K' });
  if (canEdit('accjurnal')) accRegenNo();
}
async function accSaveVoucher() {
  const lines = accReadLines().filter(l => l.no_akun || Number(l.harga));
  const map = accCoaMap();
  const bad = lines.findIndex(l => !map[l.no_akun]);
  if (bad >= 0) return showToast(`Baris ${bad + 1}: No Akun belum dipilih / tidak ada di Master COA.`, 'error');
  if (lines.length < 2) return showToast('Jurnal minimal 2 baris (Debit & Kredit).', 'error');
  const td = lines.reduce((s, l) => s + l.debit, 0), tk = lines.reduce((s, l) => s + l.kredit, 0);
  if (Math.abs(td - tk) > 0.005) return showToast(`Jurnal belum seimbang: Debit ${formatRupiah(td)} vs Kredit ${formatRupiah(tk)}.`, 'error');
  const id = accVal('acc-f-id');
  const body = { tanggal: accVal('acc-f-tanggal'), no_transaksi: accVal('acc-f-no').trim(), divisi: accVal('acc-f-divisi').trim(), user_nama: accVal('acc-f-user').trim(), keterangan: accVal('acc-f-ket').trim(), lines };
  try {
    const r = await api(`api/accounting.php${id ? `?id=${id}` : ''}`, id ? 'PUT' : 'POST', body);
    showToast(`Jurnal ${r.no_transaksi} berhasil ${id ? 'diperbarui' : 'disimpan'}.`);
    await accLoad(true);
    ACC.audit = null;
    accResetForm();
    accRenderJurnal();
  } catch (e) { showToast(e.message, 'error'); }
}
function accEditVoucher(jid) {
  const ls = ACC.lines.filter(l => l.journal_id === jid);
  if (!ls.length) return;
  const h = ls[0];
  accEl('acc-f-id').value = jid;
  accEl('acc-f-tanggal').value = h.tanggal;
  accEl('acc-f-no').value = h.no_transaksi;
  accEl('acc-f-divisi').value = h.divisi;
  accEl('acc-f-user').value = h.user_nama;
  accEl('acc-f-ket').value = h.keterangan;
  accEl('acc-f-title').textContent = `Edit Voucher ${h.no_transaksi}`;
  accEl('acc-f-cancel').classList.remove('hidden');
  accEl('acc-f-lines').innerHTML = '';
  ls.forEach(l => accAddLine({ ...l, harga: l.harga }));
  accEl('acc-f-lines').closest('.rounded-2xl').scrollIntoView({ behavior: 'smooth', block: 'start' });
}
async function deleteAccVoucher(jid) {
  const h = ACC.lines.find(l => l.journal_id === jid);
  if (!h) return;
  if (!(await showConfirm(`Hapus voucher jurnal ${h.no_transaksi} beserta semua barisnya?`))) return;
  try {
    await api(`api/accounting.php?id=${jid}`, 'DELETE');
    showToast(`Voucher ${h.no_transaksi} dihapus.`);
    await accLoad(true);
    ACC.audit = null;
    accRenderJurnal();
  } catch (e) { showToast(e.message, 'error'); }
}

// ===================== TABEL JURNAL =====================
function accJurnalFiltered() {
  const q = accVal('acc-jv-q').toLowerCase().trim();
  const akun = accVal('acc-jv-akun'), cust = accVal('acc-jv-cust'), supp = accVal('acc-jv-supp'), div = accVal('acc-jv-div');
  return ACC.lines.filter(l => {
    if (!accDateOk('acc-jv', l.tanggal)) return false;
    if (akun && akun !== 'ALL' && l.no_akun !== akun) return false;
    if (cust && cust !== 'ALL' && l.customer !== cust) return false;
    if (supp && supp !== 'ALL' && l.supplier !== supp) return false;
    if (div && div !== 'ALL' && l.divisi !== div) return false;
    if (q && !`${l.no_transaksi} ${l.deskripsi} ${l.no_invoice} ${l.no_po} ${l.no_pr} ${l.no_wo} ${l.customer} ${l.supplier} ${l.keterangan} ${l.no_akun}`.toLowerCase().includes(q)) return false;
    return true;
  });
}
function accRenderJurnal() {
  if (!ACC.loaded) return;
  const map = accCoaMap();
  const rows = accJurnalFiltered().slice().sort((a, b) => (b.tanggal + b.no_transaksi).localeCompare(a.tanggal + a.no_transaksi) || a.line_no - b.line_no);
  const td = rows.reduce((s, l) => s + l.debit, 0), tk = rows.reduce((s, l) => s + l.kredit, 0);
  accEl('acc-k-debit').textContent = formatRupiah(td);
  accEl('acc-k-kredit').textContent = formatRupiah(tk);
  const bal = Math.abs(td - tk) < 0.5;
  accEl('acc-k-balance').textContent = bal ? 'BALANCE ✓' : 'TIDAK BALANCE';
  accEl('acc-k-balance').className = `text-base font-extrabold mt-1 font-mono ${bal ? 'text-indigo-700' : 'text-rose-700'}`;
  accEl('acc-k-balance-sub').textContent = bal ? 'Debit = Kredit' : `Selisih ${formatRupiah(Math.abs(td - tk))}`;
  const vouchers = new Set(rows.map(l => l.journal_id));
  accEl('acc-k-voucher').textContent = `${vouchers.size} Voucher`;
  accEl('acc-k-voucher-sub').textContent = `${rows.length} baris jurnal`;
  const body = accEl('acc-jv-body');
  if (!rows.length) {
    body.innerHTML = accEmptyRow(16, ACC.lines.length ? 'Tidak ada jurnal sesuai filter.' : 'Belum ada jurnal. Gunakan Tabel Isian & Preset di atas untuk membuat voucher pertama.');
    accEl('acc-jv-foot').innerHTML = '';
    return;
  }
  const canE = canEdit('accjurnal');
  body.innerHTML = pageRows('accjv', rows).map(l => {
    const acc = map[l.no_akun];
    const first = l.line_no === 1;
    return `<tr class="hover:bg-blue-50/40 ${first ? 'border-t-2 border-slate-200' : ''}">
      <td class="py-1.5 px-3 text-center sticky left-0 bg-white">${first ? `<div class="flex justify-center gap-1">
        ${canE ? `<button type="button" onclick="accEditVoucher(${l.journal_id})" title="Edit voucher" class="perm-edit-only w-6 h-6 rounded bg-blue-50 text-blue-600 hover:bg-blue-100"><i class="fa-solid fa-pen text-[10px]"></i></button>` : ''}
        <button type="button" onclick="deleteAccVoucher(${l.journal_id})" title="Hapus voucher (Admin)" class="w-6 h-6 rounded bg-rose-50 text-rose-600 hover:bg-rose-100"><i class="fa-solid fa-trash text-[10px]"></i></button></div>` : ''}</td>
      <td class="py-1.5 px-3">${formatDateID(l.tanggal)}</td>
      <td class="py-1.5 px-3 font-mono font-bold text-slate-800">${esc(l.no_transaksi)}</td>
      <td class="py-1.5 px-3 font-mono text-blue-700 font-bold">${esc(l.no_akun)}</td>
      <td class="py-1.5 px-3">${esc(acc ? acc.nama : '-')}</td>
      <td class="py-1.5 px-3 whitespace-normal min-w-[240px]">${esc(l.deskripsi)}</td>
      <td class="py-1.5 px-3">${esc(l.customer || '-')}</td><td class="py-1.5 px-3">${esc(l.supplier || '-')}</td>
      <td class="py-1.5 px-3 font-mono text-rose-700">${esc(l.no_invoice || '-')}</td><td class="py-1.5 px-3">${esc(l.no_po || '-')}</td>
      <td class="py-1.5 px-3">${esc(l.no_pr || '-')}</td><td class="py-1.5 px-3">${esc(l.no_wo || '-')}</td>
      <td class="py-1.5 px-3 text-right font-mono text-emerald-700">${l.debit ? accN(l.debit) : ''}</td>
      <td class="py-1.5 px-3 text-right font-mono text-rose-700">${l.kredit ? accN(l.kredit) : ''}</td>
      <td class="py-1.5 px-3">${esc(l.divisi || '-')}</td><td class="py-1.5 px-3">${esc(l.user_nama || '-')}</td></tr>`;
  }).join('');
  accEl('acc-jv-foot').innerHTML = `<tr><td colspan="12" class="py-2 px-3 text-right">TOTAL SESUAI FILTER (${rows.length} baris)</td>
    <td class="py-2 px-3 text-right font-mono text-emerald-700">${accN(td)}</td><td class="py-2 px-3 text-right font-mono text-rose-700">${accN(tk)}</td><td colspan="2"></td></tr>`;
}

// ===================== BUKU BESAR & NERACA SALDO =====================
function accBukuData() {
  const akun = accVal('acc-bb-akun');
  const q = accVal('acc-bb-q').toLowerCase().trim();
  const cust = accVal('acc-bb-cust'), supp = accVal('acc-bb-supp');
  const map = accCoaMap();
  const acc = akun && akun !== 'ALL' ? map[akun] : null;
  const start = accPeriodStart('acc-bb');
  const ofAkun = ACC.lines.filter(l => !acc || l.no_akun === acc.kode);
  const before = start ? ofAkun.filter(l => l.tanggal < start) : [];
  const sAwal = acc ? accBal(acc, before.reduce((s, l) => s + l.debit, 0), before.reduce((s, l) => s + l.kredit, 0))
    : before.reduce((s, l) => s + l.debit - l.kredit, 0);
  const rows = ofAkun.filter(l => accDateOk('acc-bb', l.tanggal)
    && (!cust || cust === 'ALL' || l.customer === cust) && (!supp || supp === 'ALL' || l.supplier === supp)
    && (!q || `${l.no_transaksi} ${l.deskripsi} ${l.no_invoice} ${l.no_po} ${l.no_pr} ${l.no_wo} ${l.customer} ${l.supplier}`.toLowerCase().includes(q)))
    .slice().sort((a, b) => (a.tanggal + a.no_transaksi).localeCompare(b.tanggal + b.no_transaksi) || a.line_no - b.line_no);
  let run = sAwal;
  rows.forEach(l => { run += acc ? accBal(acc, l.debit, l.kredit) : l.debit - l.kredit; l._saldo = run; });
  return { acc, sAwal, rows, akhir: run };
}
function accTrialBalance() {
  // Mutasi = dalam periode filter; Saldo = kumulatif s.d. akhir periode.
  const inPeriod = ACC.lines.filter(l => accDateOk('acc-bb', l.tanggal));
  const y = accVal('acc-bb-year'), m = accVal('acc-bb-month');
  const ends = [accVal('acc-bb-to')];
  if (y && y !== 'ALL') ends.push(`${y}-${m && m !== 'ALL' ? String(m).padStart(2, '0') : '12'}-31`);
  const cut = ends.filter(Boolean).sort()[0] || '9999-12-31';
  return ACC.coa.map(a => {
    const per = inPeriod.filter(l => l.no_akun === a.kode);
    const cum = ACC.lines.filter(l => l.no_akun === a.kode && l.tanggal <= cut);
    const md = per.reduce((s, l) => s + l.debit, 0), mk = per.reduce((s, l) => s + l.kredit, 0);
    const net = cum.reduce((s, l) => s + l.debit - l.kredit, 0);
    return { ...a, md, mk, sd: net > 0 ? net : 0, sk: net < 0 ? -net : 0 };
  });
}
function accRenderBuku() {
  if (!ACC.loaded) return;
  const { acc, sAwal, rows, akhir } = accBukuData();
  const md = rows.reduce((s, l) => s + l.debit, 0), mk = rows.reduce((s, l) => s + l.kredit, 0);
  accEl('acc-bb-card-name').textContent = acc ? `${acc.kode} · ${acc.nama}` : 'Semua Akun (Debit − Kredit)';
  accEl('acc-bb-card-cat').textContent = acc ? `${acc.kategori} · Saldo normal ${acc.normal}` : 'Pilih satu akun untuk saldo berjalan sesuai saldo normal';
  accEl('acc-bb-card-awal').textContent = accRp(sAwal);
  accEl('acc-bb-card-mut').textContent = `${formatRupiah(md)} / ${formatRupiah(mk)}`;
  accEl('acc-bb-card-akhir').textContent = accRp(akhir);
  const body = accEl('acc-bb-body');
  if (!rows.length) {
    body.innerHTML = accEmptyRow(13, 'Tidak ada mutasi sesuai filter.');
    accEl('acc-bb-foot').innerHTML = '';
  } else {
    const map = accCoaMap();
    body.innerHTML = pageRows('accbb', rows).map(l => `<tr class="hover:bg-slate-50">
      <td class="py-1.5 px-3 sticky left-0 bg-white">${formatDateID(l.tanggal)}</td><td class="py-1.5 px-3 font-mono font-bold">${esc(l.no_transaksi)}</td>
      <td class="py-1.5 px-3 font-mono text-blue-700" title="${esc((map[l.no_akun] || {}).nama || '')}">${esc(l.no_akun)}</td>
      <td class="py-1.5 px-3 whitespace-normal min-w-[240px]">${esc(l.deskripsi)}</td><td class="py-1.5 px-3 font-mono text-rose-700">${esc(l.no_invoice || '-')}</td>
      <td class="py-1.5 px-3">${esc(l.customer || '-')}</td><td class="py-1.5 px-3">${esc(l.supplier || '-')}</td>
      <td class="py-1.5 px-3">${esc(l.no_po || '-')}</td><td class="py-1.5 px-3">${esc(l.no_pr || '-')}</td><td class="py-1.5 px-3">${esc(l.no_wo || '-')}</td>
      <td class="py-1.5 px-3 text-right font-mono text-emerald-700">${l.debit ? accN(l.debit) : ''}</td><td class="py-1.5 px-3 text-right font-mono text-rose-700">${l.kredit ? accN(l.kredit) : ''}</td>
      <td class="py-1.5 px-3 text-right font-mono font-bold ${l._saldo < 0 ? 'text-rose-700' : 'text-slate-900'}">${accRp(l._saldo)}</td></tr>`).join('');
    accEl('acc-bb-foot').innerHTML = `<tr><td colspan="10" class="py-2 px-3 text-right">Saldo awal ${accRp(sAwal)} · TOTAL MUTASI</td>
      <td class="py-2 px-3 text-right font-mono text-emerald-700">${accN(md)}</td><td class="py-2 px-3 text-right font-mono text-rose-700">${accN(mk)}</td>
      <td class="py-2 px-3 text-right font-mono">${accRp(akhir)}</td></tr>`;
  }
  // Neraca saldo
  const showZero = accEl('acc-tb-zero').checked;
  const tb = accTrialBalance().filter(a => showZero || a.md || a.mk || a.sd || a.sk);
  const t = tb.reduce((s, a) => ({ md: s.md + a.md, mk: s.mk + a.mk, sd: s.sd + a.sd, sk: s.sk + a.sk }), { md: 0, mk: 0, sd: 0, sk: 0 });
  accEl('acc-tb-body').innerHTML = tb.length ? tb.map(a => `<tr class="hover:bg-slate-50 cursor-pointer" onclick="accEl('acc-bb-akun').value='${esc(a.kode)}'; accRenderBuku(); accEl('acc-bb-body').closest('.rounded-2xl').scrollIntoView({behavior:'smooth'})">
      <td class="py-1.5 px-3 font-mono font-bold text-blue-700">${esc(a.kode)}</td><td class="py-1.5 px-3">${esc(a.nama)}</td><td class="py-1.5 px-3 text-slate-500">${esc(a.kategori)}</td>
      <td class="py-1.5 px-3 text-right font-mono">${a.md ? accN(a.md) : '-'}</td><td class="py-1.5 px-3 text-right font-mono">${a.mk ? accN(a.mk) : '-'}</td>
      <td class="py-1.5 px-3 text-right font-mono text-emerald-700 font-bold">${a.sd ? accN(a.sd) : '-'}</td><td class="py-1.5 px-3 text-right font-mono text-rose-700 font-bold">${a.sk ? accN(a.sk) : '-'}</td></tr>`).join('')
    : accEmptyRow(7, 'Belum ada saldo akun.');
  const ok = Math.abs(t.sd - t.sk) < 0.5;
  accEl('acc-tb-foot').innerHTML = `<tr><td colspan="3" class="py-2 px-3 text-right">TOTAL ${ok ? '<span class="text-emerald-700">✓ BALANCE</span>' : '<span class="text-rose-700">✗ TIDAK BALANCE</span>'}</td>
    <td class="py-2 px-3 text-right font-mono">${accN(t.md)}</td><td class="py-2 px-3 text-right font-mono">${accN(t.mk)}</td>
    <td class="py-2 px-3 text-right font-mono text-emerald-700">${accN(t.sd)}</td><td class="py-2 px-3 text-right font-mono text-rose-700">${accN(t.sk)}</td></tr>`;
}

// ===================== MONITORING INVOICE & AGING =====================
function accInvoiceRows() {
  const today = accToday();
  const jr = {};
  ACC.lines.forEach(l => {
    if (!l.no_invoice) return;
    const k = l.no_invoice.toLowerCase();
    jr[k] = jr[k] || { vouchers: new Set(), nilai: 0 };
    jr[k].vouchers.add(l.no_transaksi);
    jr[k].nilai += l.debit;
  });
  return [...ACC.refs.ar, ...ACC.refs.ap].map(i => {
    const status = i.sisa <= 0.5 ? 'Lunas' : (i.terbayar > 0 ? 'Sebagian' : 'Open');
    const days = i.due_date && status !== 'Lunas' ? Math.floor((new Date(today) - new Date(i.due_date)) / 86400000) : null;
    const j = jr[String(i.invoice_no).toLowerCase()];
    return { ...i, status, days, jurnal: j ? [...j.vouchers] : [] };
  });
}
function accInvoiceFiltered() {
  const q = accVal('acc-inv-q').toLowerCase().trim();
  const type = accVal('acc-inv-type'), st = accVal('acc-inv-status'), jr = accVal('acc-inv-jr'), partner = accVal('acc-inv-partner');
  return accInvoiceRows().filter(i => {
    if (!accDateOk('acc-inv', i.tgl_invoice)) return false;
    if (type && i.tipe !== type) return false;
    if (st && i.status !== st) return false;
    if (jr === 'Y' && !i.jurnal.length) return false;
    if (jr === 'N' && i.jurnal.length) return false;
    if (partner && partner !== 'ALL' && i.partner !== partner) return false;
    if (q && !`${i.invoice_no} ${i.po_no} ${i.pr} ${i.wo} ${i.partner} ${i.deskripsi}`.toLowerCase().includes(q)) return false;
    return true;
  });
}
function accAgingBucket(days) {
  if (days === null || days <= 0) return 0;
  if (days <= 30) return 1;
  if (days <= 60) return 2;
  if (days <= 90) return 3;
  return 4;
}
function accAgingRows(rows) {
  const m = {};
  rows.filter(i => i.sisa > 0.5).forEach(i => {
    const k = `${i.tipe}|${i.partner || '-'}`;
    m[k] = m[k] || { partner: i.partner || '-', tipe: i.tipe === 'AR' ? 'Piutang Customer' : 'Utang Supplier', b: [0, 0, 0, 0, 0], total: 0 };
    m[k].b[accAgingBucket(i.days)] += i.sisa;
    m[k].total += i.sisa;
  });
  return Object.values(m).sort((a, b) => b.total - a.total);
}
function accRenderInvoice() {
  if (!ACC.loaded) return;
  const all = accInvoiceRows();
  const arO = all.filter(i => i.tipe === 'AR' && i.sisa > 0.5), apO = all.filter(i => i.tipe === 'AP' && i.sisa > 0.5);
  const sum = (a, f) => a.reduce((s, x) => s + x[f], 0);
  accEl('acc-i-ar').textContent = formatRupiah(sum(arO, 'sisa'));
  accEl('acc-i-ar-sub').textContent = `${arO.length} invoice customer belum lunas`;
  accEl('acc-i-ap').textContent = formatRupiah(sum(apO, 'sisa'));
  accEl('acc-i-ap-sub').textContent = `${apO.length} invoice supplier belum lunas`;
  accEl('acc-i-total').textContent = formatRupiah(sum(all, 'total'));
  accEl('acc-i-total-sub').textContent = `${all.length} invoice (AR ${ACC.refs.ar.length} · AP ${ACC.refs.ap.length})`;
  const un = all.filter(i => !i.jurnal.length);
  accEl('acc-i-unjournal').textContent = `${un.length} Invoice`;
  accEl('acc-i-unjournal-sub').textContent = 'Belum ada baris jurnal dengan No Invoice ini';
  const rows = accInvoiceFiltered().sort((a, b) => String(b.tgl_invoice).localeCompare(String(a.tgl_invoice)));
  const body = accEl('acc-inv-body');
  const stCls = { Lunas: 'bg-emerald-100 text-emerald-800', Sebagian: 'bg-amber-100 text-amber-800', Open: 'bg-rose-100 text-rose-800' };
  if (!rows.length) {
    body.innerHTML = accEmptyRow(15, 'Tidak ada invoice sesuai filter.');
    accEl('acc-inv-foot').innerHTML = '';
  } else {
    body.innerHTML = pageRows('accinv', rows).map(i => {
      const chk = (v, l) => `<span class="px-1 rounded ${v ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-400'}">${l}${v ? '✓' : '✗'}</span>`;
      const age = i.days === null ? '-' : i.days > 0 ? `<span class="text-rose-700 font-bold">${i.days} hr lewat</span>` : `<span class="text-slate-500">${-i.days} hr lagi</span>`;
      return `<tr class="hover:bg-slate-50">
        <td class="py-1.5 px-3 font-mono font-bold text-slate-800 sticky left-0 bg-white">${esc(i.invoice_no)}</td>
        <td class="py-1.5 px-3">${formatDateID(i.tgl_invoice)}</td><td class="py-1.5 px-3">${formatDateID(i.due_date)}</td>
        <td class="py-1.5 px-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${i.tipe === 'AR' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">${i.tipe === 'AR' ? 'Customer' : 'Supplier'}</span></td>
        <td class="py-1.5 px-3">${esc(i.partner || '-')}</td><td class="py-1.5 px-3">${esc(i.po_no || '-')}</td>
        <td class="py-1.5 px-3 max-w-[160px] truncate" title="${esc(i.pr)}">${esc(i.pr || '-')}</td><td class="py-1.5 px-3 max-w-[160px] truncate" title="${esc(i.wo)}">${esc(i.wo || '-')}</td>
        <td class="py-1.5 px-3 text-center text-[10px] font-bold space-x-0.5">${chk(i.pr, 'PR')}${chk(i.po_no, 'PO')}${chk(true, 'INV')}</td>
        <td class="py-1.5 px-3 text-right font-mono">${accN(i.total)}</td><td class="py-1.5 px-3 text-right font-mono text-emerald-700">${accN(i.terbayar)}</td>
        <td class="py-1.5 px-3 text-right font-mono font-bold ${i.sisa > 0.5 ? 'text-amber-700' : 'text-slate-400'}">${accN(i.sisa)}</td>
        <td class="py-1.5 px-3 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${stCls[i.status]}">${i.status}</span></td>
        <td class="py-1.5 px-3 text-center text-[11px]">${age}</td>
        <td class="py-1.5 px-3 text-center">${i.jurnal.length ? `<span title="${esc(i.jurnal.join(', '))}" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">✓ ${i.jurnal.length} JV</span>`
          : `<button type="button" onclick="accJournalFromInvoice('${i.tipe}:${i.id}')" class="perm-edit-only px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 hover:bg-rose-200" title="Buat jurnal dari invoice ini">Belum · Jurnal</button>`}</td></tr>`;
    }).join('');
    accEl('acc-inv-foot').innerHTML = `<tr><td colspan="9" class="py-2 px-3 text-right">TOTAL SESUAI FILTER (${rows.length} invoice)</td>
      <td class="py-2 px-3 text-right font-mono">${accN(sum(rows, 'total'))}</td><td class="py-2 px-3 text-right font-mono text-emerald-700">${accN(sum(rows, 'terbayar'))}</td>
      <td class="py-2 px-3 text-right font-mono text-amber-700">${accN(sum(rows, 'sisa'))}</td><td colspan="3"></td></tr>`;
  }
  const ag = accAgingRows(rows);
  accEl('acc-aging-body').innerHTML = ag.length ? ag.map(a => `<tr class="hover:bg-slate-50"><td class="py-1.5 px-3 font-bold">${esc(a.partner)}</td><td class="py-1.5 px-3">${a.tipe}</td>
      ${a.b.map((v, ix) => `<td class="py-1.5 px-3 text-right font-mono ${ix >= 3 && v ? 'text-rose-700 font-bold' : ''}">${v ? accN(v) : '-'}</td>`).join('')}
      <td class="py-1.5 px-3 text-right font-mono font-extrabold bg-slate-50">${accN(a.total)}</td></tr>`).join('')
    : accEmptyRow(8, 'Tidak ada sisa tagihan terbuka.');
  const tot = [0, 1, 2, 3, 4].map(ix => ag.reduce((s, a) => s + a.b[ix], 0));
  accEl('acc-aging-foot').innerHTML = ag.length ? `<tr><td colspan="2" class="py-2 px-3 text-right">TOTAL</td>${tot.map(v => `<td class="py-2 px-3 text-right font-mono">${accN(v)}</td>`).join('')}
    <td class="py-2 px-3 text-right font-mono">${accN(tot.reduce((s, v) => s + v, 0))}</td></tr>` : '';
}
/** Tombol "Belum · Jurnal" di monitoring: buka Jurnal Umum dengan invoice terpilih di Tabel Isian. */
function accJournalFromInvoice(key) {
  switchTab('accjurnal');
  accQuickClear();
  accEl('acc-q-invoice').value = key;
  accQuickInvoice();
  showToast('Invoice dipilih di Tabel Isian — klik Preset Jurnal yang sesuai.');
  accEl('acc-q-invoice').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

// ===================== LAPORAN KEUANGAN =====================
function accMonthsInit() {
  if (!ACC.months) ACC.months = new Set(Array.from({ length: 12 }, (_, i) => i + 1));
  accEl('acc-rep-months').innerHTML = ACC_MONTHS.map((m, i) => `<label class="px-1.5 py-0.5 rounded-md border cursor-pointer font-bold ${ACC.months.has(i + 1) ? 'bg-red-700 border-red-700 text-white' : 'bg-white border-slate-300 text-slate-500'}">
    <input type="checkbox" class="hidden" ${ACC.months.has(i + 1) ? 'checked' : ''} onchange="accToggleMonth(${i + 1})">${m}</label>`).join('');
}
function accToggleMonth(m) {
  if (ACC.months.has(m)) ACC.months.delete(m); else ACC.months.add(m);
  accRenderLaporan();
}
function accMonthPreset(p) {
  const r = { all: [1, 12], q1: [1, 3], q2: [4, 6], q3: [7, 9], q4: [10, 12], s1: [1, 6], s2: [7, 12] }[p];
  ACC.months = new Set(Array.from({ length: r[1] - r[0] + 1 }, (_, i) => r[0] + i));
  accRenderLaporan();
}
function accSetReport(t) {
  ACC.report = t;
  document.querySelectorAll('#acc-rep-types button').forEach(b => {
    b.className = 'px-3 py-1.5 text-xs font-bold rounded-lg ' + (b.dataset.rep === t ? 'bg-red-700 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200');
  });
  accRenderLaporan();
}
/** Baris jurnal untuk laporan: filter divisi / invoice / customer / supplier. */
function accReportLines() {
  const div = accVal('acc-rep-divisi').toLowerCase().trim(), inv = accVal('acc-rep-invoice').toLowerCase().trim();
  const cust = accVal('acc-rep-cust'), supp = accVal('acc-rep-supp');
  return ACC.lines.filter(l => (!div || String(l.divisi).toLowerCase().includes(div)) && (!inv || String(l.no_invoice).toLowerCase().includes(inv))
    && (!cust || cust === 'ALL' || l.customer === cust) && (!supp || supp === 'ALL' || l.supplier === supp));
}
/** Saldo per akun dari kumpulan baris: {kode: {d,k}}. */
function accSums(lines) {
  const m = {};
  lines.forEach(l => { m[l.no_akun] = m[l.no_akun] || { d: 0, k: 0 }; m[l.no_akun].d += l.debit; m[l.no_akun].k += l.kredit; });
  return m;
}
/** Nilai kategori: akun-akun + total (pendapatan/kewajiban/ekuitas positif = Kredit−Debit, aset/beban = Debit−Kredit). */
function accCatTotal(sums, cat, creditSide) {
  const accs = ACC.coa.filter(a => a.kategori === cat).map(a => {
    const s = sums[a.kode] || { d: 0, k: 0 };
    return { ...a, v: creditSide ? s.k - s.d : s.d - s.k };
  });
  return { accs, total: accs.reduce((t, a) => t + a.v, 0) };
}
function accRenderLaporan() {
  if (!ACC.loaded) return;
  accMonthsInit();
  const y = accVal('acc-rep-year');
  const months = [...ACC.months].sort((a, b) => a - b);
  const lines = accReportLines();
  const inMonths = l => l.tanggal.slice(0, 4) === y && ACC.months.has(Number(l.tanggal.slice(5, 7)));
  const lastM = months.length ? months[months.length - 1] : 12;
  const endDate = `${y}-${String(lastM).padStart(2, '0')}-31`;
  const firstM = months.length ? months[0] : 1;
  const startDate = `${y}-${String(firstM).padStart(2, '0')}-01`;
  const periodLbl = months.length === 12 ? `Januari – Desember ${y}` : months.length ? months.map(m => ACC_MONTHS[m - 1]).join(', ') + ` ${y}` : '(tidak ada bulan dipilih)';
  const mode = accVal('acc-rep-mode'), showCode = accEl('acc-rep-code').checked, showZero = accEl('acc-rep-zero').checked;
  const rows = []; // [jenis, label, nilai] jenis: h (judul grup), a (akun), t (subtotal), g (grand total), s (spasi)
  const pushCat = (cat, sums, credit, label) => {
    const c = accCatTotal(sums, cat, credit);
    rows.push(['h', label || cat]);
    if (mode === 'lengkap') c.accs.filter(a => showZero || Math.abs(a.v) > 0.5).forEach(a => rows.push(['a', (showCode ? `${a.kode}  ` : '') + a.nama, a.v]));
    rows.push(['t', `Total ${label || cat}`, c.total]);
    return c.total;
  };
  let title = '';
  let check = '';
  if (ACC.report === 'labarugi') {
    title = 'LAPORAN LABA RUGI';
    const sums = accSums(lines.filter(inMonths));
    const rev = pushCat('Pendapatan Usaha', sums, true);
    const hpp = pushCat('Harga Pokok Penjualan', sums, false);
    rows.push(['g', 'LABA KOTOR', rev - hpp]); rows.push(['s']);
    const opex = pushCat('Beban Operasional', sums, false);
    rows.push(['g', 'LABA USAHA (OPERASIONAL)', rev - hpp - opex]); rows.push(['s']);
    const oth = pushCat('Pendapatan/Beban Lain-lain', sums, true, 'Pendapatan / (Beban) Lain-lain Bersih');
    rows.push(['g', 'LABA (RUGI) BERSIH', rev - hpp - opex + oth]);
  } else if (ACC.report === 'neraca') {
    title = 'NERACA (POSISI KEUANGAN)';
    const cum = lines.filter(l => l.tanggal <= endDate);
    const sums = accSums(cum);
    rows.push(['h', 'ASET']);
    const al = pushCat('Aset Lancar', sums, false);
    const atl = pushCat('Aset Tidak Lancar', sums, false);
    rows.push(['g', 'TOTAL ASET', al + atl]); rows.push(['s']);
    rows.push(['h', 'KEWAJIBAN & EKUITAS']);
    const kjp = pushCat('Kewajiban Jangka Pendek', sums, true);
    const kjpj = pushCat('Kewajiban Jangka Panjang', sums, true);
    rows.push(['t', 'TOTAL KEWAJIBAN', kjp + kjpj]);
    const eq = accCatTotal(sums, 'Ekuitas', true);
    rows.push(['h', 'Ekuitas']);
    if (mode === 'lengkap') eq.accs.filter(a => showZero || Math.abs(a.v) > 0.5).forEach(a => rows.push(['a', (showCode ? `${a.kode}  ` : '') + a.nama, a.v]));
    // Laba berjalan = semua akun laba rugi s.d. tanggal neraca.
    const pl = ['Pendapatan Usaha', 'Pendapatan/Beban Lain-lain'].reduce((s, c) => s + accCatTotal(sums, c, true).total, 0)
      - ['Harga Pokok Penjualan', 'Beban Operasional'].reduce((s, c) => s + accCatTotal(sums, c, false).total, 0);
    rows.push(['a', 'Laba (Rugi) Tahun Berjalan', pl]);
    rows.push(['t', 'Total Ekuitas', eq.total + pl]);
    const totKE = kjp + kjpj + eq.total + pl;
    rows.push(['g', 'TOTAL KEWAJIBAN & EKUITAS', totKE]);
    const diff = al + atl - totKE;
    check = Math.abs(diff) < 0.5 ? '<span class="text-emerald-700">✓ Neraca seimbang (Aset = Kewajiban + Ekuitas)</span>'
      : `<span class="text-rose-700">✗ Selisih ${formatRupiah(Math.abs(diff))} — periksa jurnal yang tidak seimbang</span>`;
  } else {
    title = 'LAPORAN ARUS KAS (METODE LANGSUNG)';
    const map = accCoaMap();
    const before = lines.filter(l => l.tanggal < startDate && accIsCash(l.no_akun));
    const awal = before.reduce((s, l) => s + l.debit - l.kredit, 0);
    const byJ = {};
    lines.filter(inMonths).forEach(l => { (byJ[l.journal_id] = byJ[l.journal_id] || []).push(l); });
    const act = { Operasi: {}, Investasi: {}, Pendanaan: {} };
    Object.values(byJ).forEach(js => {
      if (!js.some(l => accIsCash(l.no_akun))) return;
      js.filter(l => !accIsCash(l.no_akun)).forEach(l => {
        const a = map[l.no_akun] || { kategori: 'Aset Lancar', nama: l.no_akun };
        const grp = a.kategori === 'Aset Tidak Lancar' ? 'Investasi' : ['Kewajiban Jangka Panjang', 'Ekuitas'].includes(a.kategori) ? 'Pendanaan' : 'Operasi';
        const key = `${l.no_akun}  ${a.nama}`;
        act[grp][key] = (act[grp][key] || 0) + (l.kredit - l.debit);
      });
    });
    let net = 0;
    [['Operasi', 'ARUS KAS DARI AKTIVITAS OPERASI'], ['Investasi', 'ARUS KAS DARI AKTIVITAS INVESTASI'], ['Pendanaan', 'ARUS KAS DARI AKTIVITAS PENDANAAN']].forEach(([k, lbl]) => {
      rows.push(['h', lbl]);
      const ent = Object.entries(act[k]).filter(([, v]) => Math.abs(v) > 0.5);
      if (mode === 'lengkap') ent.forEach(([n, v]) => rows.push(['a', showCode ? n : n.replace(/^\S+\s+/, ''), v]));
      const t = ent.reduce((s, [, v]) => s + v, 0);
      rows.push(['t', `Kas Bersih dari Aktivitas ${k}`, t]);
      net += t;
    });
    rows.push(['s']);
    rows.push(['g', 'KENAIKAN (PENURUNAN) KAS BERSIH', net]);
    rows.push(['a', 'Saldo Kas & Bank Awal Periode', awal]);
    rows.push(['g', 'SALDO KAS & BANK AKHIR PERIODE', awal + net]);
  }
  ACC.lastReport = { title, period: periodLbl, rows };
  const fmt = v => `<span class="font-mono tabular-nums ${v < -0.5 ? 'text-rose-700' : ''}">${accRp(v)}</span>`;
  accEl('acc-rep-sheet').innerHTML = `
    <div class="px-5 py-4 border-b-2 border-slate-800 text-center">
      <div class="text-sm font-extrabold text-slate-900">${ACC_COMPANY}</div>
      <div class="text-base font-extrabold text-red-700 tracking-wide">${title}</div>
      <div class="text-[11px] text-slate-500">Periode: ${esc(periodLbl)}${ACC.report === 'neraca' ? ` · per ${formatDateID(endDate.replace(/-31$/, '-' + String(new Date(Number(y), lastM, 0).getDate())))}` : ''} · dalam Rupiah</div>
    </div>
    <table class="w-full text-xs"><tbody>${rows.map(([t, l, v]) => {
      if (t === 's') return '<tr><td colspan="2" class="py-1"></td></tr>';
      if (t === 'h') return `<tr class="bg-slate-50"><td colspan="2" class="py-1.5 px-5 font-extrabold text-slate-800 uppercase text-[11px] tracking-wide">${esc(l)}</td></tr>`;
      if (t === 'a') return `<tr class="hover:bg-slate-50"><td class="py-1 px-5 pl-9 text-slate-700">${esc(l)}</td><td class="py-1 px-5 text-right">${fmt(v)}</td></tr>`;
      if (t === 't') return `<tr><td class="py-1.5 px-5 pl-7 font-bold text-slate-800 border-t border-slate-200">${esc(l)}</td><td class="py-1.5 px-5 text-right font-bold border-t border-slate-300">${fmt(v)}</td></tr>`;
      return `<tr class="bg-slate-900 text-white"><td class="py-2 px-5 font-extrabold">${esc(l)}</td><td class="py-2 px-5 text-right font-extrabold"><span class="font-mono">${accRp(v)}</span></td></tr>`;
    }).join('')}</tbody></table>
    ${check ? `<div class="px-5 py-2 text-[11px] font-bold border-t border-slate-200">${check}</div>` : ''}
    ${!ACC.lines.length ? '<div class="px-5 py-6 text-center text-xs text-slate-400">Belum ada jurnal — laporan akan terisi otomatis dari Jurnal Umum.</div>' : ''}`;
}
function accPrintReport() {
  const r = ACC.lastReport;
  const body = `<div style="text-align:center;border-bottom:2px solid #1e293b;padding-bottom:6px;margin-bottom:10px"><h1>${ACC_COMPANY}</h1><h2 style="margin:0">${esc(r.title)}</h2>
    <div style="font-size:9pt;color:#64748b">Periode: ${esc(r.period)} · dalam Rupiah</div></div>
    <table style="width:100%;border-collapse:collapse;font-size:9.5pt">${r.rows.map(([t, l, v]) => {
      if (t === 's') return '<tr><td colspan="2" style="height:8px"></td></tr>';
      if (t === 'h') return `<tr><td colspan="2" style="padding:4px 6px;font-weight:bold;background:#f1f5f9;text-transform:uppercase">${esc(l)}</td></tr>`;
      if (t === 'a') return `<tr><td style="padding:2px 6px 2px 24px">${esc(l)}</td><td style="text-align:right;padding:2px 6px">${accRp(v)}</td></tr>`;
      if (t === 't') return `<tr><td style="padding:3px 6px 3px 14px;font-weight:bold;border-top:1px solid #cbd5e1">${esc(l)}</td><td style="text-align:right;padding:3px 6px;font-weight:bold;border-top:1px solid #94a3b8">${accRp(v)}</td></tr>`;
      return `<tr><td style="padding:5px 6px;font-weight:bold;border-top:2px solid #1e293b;border-bottom:2px double #1e293b">${esc(l)}</td><td style="text-align:right;padding:5px 6px;font-weight:bold;border-top:2px solid #1e293b;border-bottom:2px double #1e293b">${accRp(v)}</td></tr>`;
    }).join('')}</table>`;
  openPrintWindow(`${r.title} - ${r.period}`, body);
}

// ===================== ANALISIS & RASIO =====================
function accRenderAnalisis() {
  if (!ACC.loaded) return;
  const y = accVal('acc-ana-year'), per = accVal('acc-ana-periode');
  const pm = { ALL: [1, 12], Q1: [1, 3], Q2: [4, 6], Q3: [7, 9], Q4: [10, 12] }[per] || [Number(per), Number(per)];
  const inP = l => l.tanggal.slice(0, 4) === y && Number(l.tanggal.slice(5, 7)) >= pm[0] && Number(l.tanggal.slice(5, 7)) <= pm[1];
  const end = `${y}-${String(pm[1]).padStart(2, '0')}-31`;
  const sP = accSums(ACC.lines.filter(inP));
  const sC = accSums(ACC.lines.filter(l => l.tanggal <= end));
  const cat = (s, c, cr) => accCatTotal(s, c, cr).total;
  const revenue = cat(sP, 'Pendapatan Usaha', true), hpp = cat(sP, 'Harga Pokok Penjualan', false), opex = cat(sP, 'Beban Operasional', false);
  const other = cat(sP, 'Pendapatan/Beban Lain-lain', true);
  const gross = revenue - hpp, net = gross - opex + other;
  const ca = cat(sC, 'Aset Lancar', false), fa = cat(sC, 'Aset Tidak Lancar', false), ta = ca + fa;
  const cl = cat(sC, 'Kewajiban Jangka Pendek', true), ll = cat(sC, 'Kewajiban Jangka Panjang', true), tl = cl + ll;
  const plCum = cat(sC, 'Pendapatan Usaha', true) + cat(sC, 'Pendapatan/Beban Lain-lain', true) - cat(sC, 'Harga Pokok Penjualan', false) - cat(sC, 'Beban Operasional', false);
  const eq = cat(sC, 'Ekuitas', true) + plCum;
  const cash = ACC.coa.filter(a => accIsCash(a.kode)).reduce((s, a) => s + ((sC[a.kode] || {}).d || 0) - ((sC[a.kode] || {}).k || 0), 0);
  const inv = ACC.coa.filter(a => /^1-13/.test(a.kode)).reduce((s, a) => s + ((sC[a.kode] || {}).d || 0) - ((sC[a.kode] || {}).k || 0), 0);
  const div = (a, b) => (Math.abs(b) > 0.5 ? a / b : 0);
  const kpi = [['Pendapatan Usaha', revenue, 'fa-coins', 'blue'], ['Laba Kotor', gross, 'fa-chart-simple', 'indigo'], ['Laba Bersih', net, 'fa-sack-dollar', net >= 0 ? 'emerald' : 'rose'],
    ['Total Aset', ta, 'fa-building-columns', 'slate'], ['Posisi Kas & Bank', cash, 'fa-wallet', 'teal']];
  accEl('acc-ana-kpi').innerHTML = kpi.map(([l, v, i, c]) => `<div class="bg-white rounded-xl p-3 border border-slate-200 shadow-sm"><div class="flex items-center justify-between text-[11px] text-slate-500 font-semibold"><span>${l}</span><i class="fa-solid ${i} text-${c}-600"></i></div>
    <div class="text-base font-extrabold text-${c}-700 mt-1 font-mono tabular-nums">${accRp(v)}</div></div>`).join('');
  const cr = div(ca, cl), qr = div(ca - inv, cl), cashR = div(cash, cl), gpm = div(gross, revenue) * 100, npm = div(net, revenue) * 100;
  const roa = div(net, ta) * 100, roe = div(net, eq) * 100, der = div(tl, eq), dar = div(tl, ta) * 100, ato = div(revenue, ta);
  ACC.ratios = [
    ['Likuiditas', 'Current Ratio (Rasio Lancar)', 'Aset Lancar / Kewajiban Lancar', `${cr.toFixed(2)}x`, '≥ 1,50x', cr >= 1.5, 'Kemampuan melunasi kewajiban jangka pendek dengan aset lancar.'],
    ['Likuiditas', 'Quick Ratio (Acid-Test)', '(Aset Lancar − Persediaan) / Kewajiban Lancar', `${qr.toFixed(2)}x`, '≥ 1,00x', qr >= 1, 'Kemampuan bayar utang lancar tanpa mengandalkan penjualan stok.'],
    ['Likuiditas', 'Cash Ratio', 'Kas & Bank / Kewajiban Lancar', `${cashR.toFixed(2)}x`, '≥ 0,50x', cashR >= 0.5, 'Ketersediaan kas siap pakai terhadap utang lancar.'],
    ['Profitabilitas', 'Gross Profit Margin', 'Laba Kotor / Pendapatan × 100%', `${gpm.toFixed(1)}%`, '≥ 25%', gpm >= 25, 'Efisiensi produksi & pengadaan material terhadap penjualan.'],
    ['Profitabilitas', 'Net Profit Margin', 'Laba Bersih / Pendapatan × 100%', `${npm.toFixed(1)}%`, '≥ 10%', npm >= 10, 'Laba bersih dari setiap rupiah penjualan.'],
    ['Profitabilitas', 'Return on Assets (ROA)', 'Laba Bersih / Total Aset × 100%', `${roa.toFixed(1)}%`, '≥ 8%', roa >= 8, 'Produktivitas aset menghasilkan laba.'],
    ['Profitabilitas', 'Return on Equity (ROE)', 'Laba Bersih / Total Ekuitas × 100%', `${roe.toFixed(1)}%`, '≥ 12%', roe >= 12, 'Tingkat pengembalian bagi pemegang saham.'],
    ['Solvabilitas', 'Debt to Equity Ratio (DER)', 'Total Kewajiban / Total Ekuitas', `${der.toFixed(2)}x`, '≤ 1,50x', der <= 1.5 && eq > 0, 'Perbandingan pendanaan utang terhadap modal sendiri.'],
    ['Solvabilitas', 'Debt to Asset Ratio (DAR)', 'Total Kewajiban / Total Aset × 100%', `${dar.toFixed(1)}%`, '≤ 60%', dar <= 60, 'Proporsi aset yang dibiayai utang.'],
    ['Aktivitas', 'Total Asset Turnover', 'Pendapatan / Total Aset', `${ato.toFixed(2)}x`, '≥ 0,50x', ato >= 0.5, 'Kecepatan perputaran aset menghasilkan pendapatan.'],
  ];
  accEl('acc-ana-body').innerHTML = ACC.ratios.map(r => `<tr class="hover:bg-slate-50"><td class="py-1.5 px-3 font-bold text-slate-500">${r[0]}</td><td class="py-1.5 px-3 font-bold text-slate-800">${r[1]}</td>
    <td class="py-1.5 px-3 text-slate-500 text-[11px]">${r[2]}</td><td class="py-1.5 px-3 text-right font-mono font-extrabold">${r[3]}</td><td class="py-1.5 px-3 text-center">${r[4]}</td>
    <td class="py-1.5 px-3 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${r[5] ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">${r[5] ? 'Sehat' : 'Perlu Perhatian'}</span></td>
    <td class="py-1.5 px-3 text-[11px] text-slate-600">${r[6]}</td></tr>`).join('');
  const notes = [];
  notes.push(net >= 0 ? `✅ Perusahaan mencatat <b>laba bersih ${formatRupiah(net)}</b> (NPM ${npm.toFixed(1)}%).` : `⚠️ Perusahaan mencatat <b>rugi ${formatRupiah(-net)}</b> — tinjau HPP & beban operasional.`);
  notes.push(cr >= 1.5 ? `✅ Likuiditas baik: Current Ratio ${cr.toFixed(2)}x.` : `⚠️ Current Ratio ${cr.toFixed(2)}x di bawah 1,5x — percepat penagihan piutang & atur jadwal bayar utang.`);
  notes.push(gpm >= 25 ? `✅ Margin kotor ${gpm.toFixed(1)}% sehat.` : `⚠️ Margin kotor ${gpm.toFixed(1)}% — evaluasi harga material & subkontraktor (3-way matching PR/PO/Invoice).`);
  notes.push(der <= 1.5 ? `✅ Struktur modal aman (DER ${der.toFixed(2)}x).` : `⚠️ DER ${der.toFixed(2)}x tinggi — pertimbangkan pengurangan utang.`);
  const arOpen = ACC.refs.ar.filter(i => i.sisa > 0.5).reduce((s, i) => s + i.sisa, 0);
  if (arOpen > 0) notes.push(`📌 Piutang customer terbuka di Finance: <b>${formatRupiah(arOpen)}</b> — pantau di Monitoring Invoice & Aging.`);
  accEl('acc-ana-notes').innerHTML = (ACC.lines.length ? notes : ['Belum ada jurnal — analisis akan terisi otomatis setelah jurnal dicatat.']).map(n => `<p>${n}</p>`).join('');
  // Grafik
  if (typeof Chart === 'undefined') return;
  const monthly = Array.from({ length: 12 }, (_, i) => {
    const s = accSums(ACC.lines.filter(l => l.tanggal.slice(0, 4) === y && Number(l.tanggal.slice(5, 7)) === i + 1));
    const r = cat(s, 'Pendapatan Usaha', true), b = cat(s, 'Harga Pokok Penjualan', false) + cat(s, 'Beban Operasional', false);
    return [r, b, r - b + cat(s, 'Pendapatan/Beban Lain-lain', true)];
  });
  const mk = (key, cfg) => { if (ACC.charts[key]) ACC.charts[key].destroy(); ACC.charts[key] = new Chart(accEl(key), cfg); };
  const tick = { callback: v => (Math.abs(v) >= 1e6 ? `${(v / 1e6).toLocaleString('id-ID')} jt` : v.toLocaleString('id-ID')), font: { size: 10 } };
  mk('acc-chart-trend', { type: 'bar', data: { labels: ACC_MONTHS, datasets: [
    { label: 'Pendapatan', data: monthly.map(m => m[0]), backgroundColor: '#2563eb' },
    { label: 'Beban + HPP', data: monthly.map(m => m[1]), backgroundColor: '#f59e0b' },
    { label: 'Laba Bersih', data: monthly.map(m => m[2]), type: 'line', borderColor: '#059669', backgroundColor: '#059669', tension: 0.3 }] },
    options: { maintainAspectRatio: false, plugins: { legend: { labels: { font: { size: 10 }, boxWidth: 10 } } }, scales: { y: { ticks: tick }, x: { ticks: { font: { size: 10 } } } } } });
  const exp = ACC.coa.filter(a => ['Harga Pokok Penjualan', 'Beban Operasional'].includes(a.kategori))
    .map(a => [a.nama, ((sP[a.kode] || {}).d || 0) - ((sP[a.kode] || {}).k || 0)]).filter(e => e[1] > 0.5).sort((a, b) => b[1] - a[1]);
  const top = exp.slice(0, 7);
  if (exp.length > 7) top.push(['Lainnya', exp.slice(7).reduce((s, e) => s + e[1], 0)]);
  mk('acc-chart-expense', { type: 'doughnut', data: { labels: top.length ? top.map(e => e[0]) : ['Belum ada beban'], datasets: [{ data: top.length ? top.map(e => e[1]) : [1],
    backgroundColor: top.length ? ['#dc2626', '#f59e0b', '#2563eb', '#059669', '#7c3aed', '#0891b2', '#db2777', '#64748b'] : ['#e2e8f0'] }] },
    options: { maintainAspectRatio: false, plugins: { legend: { position: 'right', labels: { font: { size: 10 }, boxWidth: 10 } } } } });
  mk('acc-chart-balance', { type: 'bar', data: { labels: ['Aset', 'Kewajiban & Ekuitas'], datasets: [
    { label: 'Aset Lancar', data: [ca, 0], backgroundColor: '#2563eb' }, { label: 'Aset Tidak Lancar', data: [fa, 0], backgroundColor: '#93c5fd' },
    { label: 'Kewajiban', data: [0, tl], backgroundColor: '#f59e0b' }, { label: 'Ekuitas', data: [0, eq], backgroundColor: '#059669' }] },
    options: { maintainAspectRatio: false, indexAxis: 'y', plugins: { legend: { labels: { font: { size: 10 }, boxWidth: 10 } } }, scales: { x: { stacked: true, ticks: tick }, y: { stacked: true } } } });
}

// ===================== MASTER COA & AUDIT LOG =====================
function accRenderMaster() {
  if (!ACC.loaded) return;
  const q = accVal('acc-coa-q').toLowerCase().trim(), kat = accVal('acc-coa-kat');
  const sums = accSums(ACC.lines);
  const rows = ACC.coa.filter(a => (!kat || kat === 'ALL' || a.kategori === kat) && (!q || `${a.kode} ${a.nama}`.toLowerCase().includes(q)));
  const canE = canEdit('accmaster');
  accEl('acc-coa-body').innerHTML = rows.length ? pageRows('acccoa', rows).map(a => {
    const s = sums[a.kode] || { d: 0, k: 0 };
    return `<tr class="hover:bg-slate-50">
      <td class="py-1.5 px-3 text-center sticky left-0 bg-white"><div class="flex justify-center gap-1">
        ${canE ? `<button type="button" onclick="accOpenCoa(${a.id})" title="Edit akun" class="perm-edit-only w-6 h-6 rounded bg-blue-50 text-blue-600 hover:bg-blue-100"><i class="fa-solid fa-pen text-[10px]"></i></button>` : ''}
        <button type="button" onclick="deleteAccCoa(${a.id})" title="Hapus akun (Admin)" class="w-6 h-6 rounded bg-rose-50 text-rose-600 hover:bg-rose-100"><i class="fa-solid fa-trash text-[10px]"></i></button></div></td>
      <td class="py-1.5 px-3 font-mono font-bold text-blue-700">${esc(a.kode)}</td><td class="py-1.5 px-3 font-semibold">${esc(a.nama)}</td><td class="py-1.5 px-3 text-slate-500">${esc(a.kategori)}</td>
      <td class="py-1.5 px-3 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${a.normal === 'Debit' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}">${a.normal}</span></td>
      <td class="py-1.5 px-3 text-center">${Number(a.dipakai) || '-'}</td><td class="py-1.5 px-3 text-right font-mono">${accRp(accBal(a, s.d, s.k))}</td></tr>`;
  }).join('') : accEmptyRow(7, 'Akun tidak ditemukan.');
}
function accOpenCoa(id) {
  const a = id ? ACC.coa.find(x => x.id === id || Number(x.id) === id) : null;
  accEl('acc-coa-id').value = a ? a.id : '';
  accEl('acc-coa-title').textContent = a ? `Edit Akun ${a.kode}` : 'Tambah Akun';
  accEl('acc-coa-kode').value = a ? a.kode : '';
  accEl('acc-coa-nama').value = a ? a.nama : '';
  accEl('acc-coa-kategori').value = a ? a.kategori : ACC_CATS[0];
  accEl('acc-coa-normal').value = a ? a.normal : 'Debit';
  accEl('acc-coa-modal').classList.remove('hidden');
  accEl('acc-coa-kode').focus();
}
function accCloseCoa() { accEl('acc-coa-modal').classList.add('hidden'); }
async function accSaveCoa() {
  const id = accVal('acc-coa-id');
  const body = { kode: accVal('acc-coa-kode').trim(), nama: accVal('acc-coa-nama').trim(), kategori: accVal('acc-coa-kategori'), normal: accVal('acc-coa-normal') };
  if (!body.kode || !body.nama) return showToast('No Akun dan Nama Akun wajib diisi.', 'error');
  try {
    await api(`api/accounting.php?resource=coa${id ? `&id=${id}` : ''}`, id ? 'PUT' : 'POST', body);
    showToast(`Akun ${body.kode} ${id ? 'diperbarui' : 'ditambahkan'}.`);
    accCloseCoa();
    await accLoad(true);
    ACC.audit = null;
    accRenderMaster();
    accLoadAudit();
  } catch (e) { showToast(e.message, 'error'); }
}
async function deleteAccCoa(id) {
  const a = ACC.coa.find(x => Number(x.id) === id);
  if (!a) return;
  if (Number(a.dipakai) > 0) return showToast(`Akun ${a.kode} sudah dipakai ${a.dipakai} baris jurnal, tidak bisa dihapus.`, 'error');
  if (!(await showConfirm(`Hapus akun ${a.kode} · ${a.nama} dari Master COA?`))) return;
  try {
    await api(`api/accounting.php?resource=coa&id=${id}`, 'DELETE');
    showToast(`Akun ${a.kode} dihapus.`);
    await accLoad(true);
    ACC.audit = null;
    accRenderMaster();
    accLoadAudit();
  } catch (e) { showToast(e.message, 'error'); }
}
async function accLoadAudit(force = false) {
  if (ACC.audit && !force) return accRenderAudit();
  try { ACC.audit = await api('api/accounting.php?action=audit'); } catch (e) { ACC.audit = []; showToast(e.message, 'error'); }
  accRenderAudit();
}
function accRenderAudit() {
  const q = accVal('acc-audit-q').toLowerCase().trim();
  const rows = (ACC.audit || []).filter(r => !q || `${r.detail} ${r.operator} ${r.action}`.toLowerCase().includes(q));
  const act = { create: ['Tambah', 'bg-emerald-100 text-emerald-800'], update: ['Ubah', 'bg-blue-100 text-blue-800'], delete: ['Hapus', 'bg-rose-100 text-rose-800'] };
  accEl('acc-audit-body').innerHTML = rows.length ? pageRows('accaudit', rows).map(r => {
    const a = act[r.action] || [r.action, 'bg-slate-100 text-slate-700'];
    return `<tr class="hover:bg-slate-50"><td class="py-1.5 px-3 whitespace-nowrap font-mono text-[11px]">${esc(r.created_at)}</td>
      <td class="py-1.5 px-3 whitespace-nowrap">${r.module === 'acc_coa' ? 'Master COA' : 'Jurnal Umum'}</td>
      <td class="py-1.5 px-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${a[1]}">${esc(a[0])}</span></td>
      <td class="py-1.5 px-3">${esc(r.detail)}</td><td class="py-1.5 px-3 whitespace-nowrap">${esc(r.operator)}</td></tr>`;
  }).join('') : accEmptyRow(5, 'Belum ada aktivitas Accounting.');
}

// ===================== EXPORT EXCEL (setiap menu) =====================
function accExport(kind) {
  if (typeof XLSX === 'undefined') return showToast('Modul Excel belum siap, coba lagi sebentar.', 'error');
  if (!ACC.loaded && kind !== 'referensi') return showToast('Data belum dimuat.', 'error');
  const map = accCoaMap();
  const date = accToday();
  let sheet = 'Data', file = 'Accounting', aoa = null, json = null;
  if (kind === 'jurnal') {
    sheet = 'Jurnal Umum'; file = 'Jurnal_Umum';
    json = accJurnalFiltered().map((l, i) => ({ No: i + 1, Tanggal: l.tanggal, 'No Transaksi': l.no_transaksi, 'No Akun': l.no_akun, 'Jenis Biaya': (map[l.no_akun] || {}).nama || '',
      'Transaksi / Deskripsi': l.deskripsi, Qty: l.qty, Satuan: l.satuan, Harga: l.harga, Posisi: l.posisi, Debit: l.debit, Kredit: l.kredit,
      Customer: l.customer, Supplier: l.supplier, 'No Invoice': l.no_invoice, 'No PO': l.no_po, 'No PR': l.no_pr, 'No WO': l.no_wo, Divisi: l.divisi, User: l.user_nama, 'Keterangan Voucher': l.keterangan }));
  } else if (kind === 'bukubesar') {
    const { acc, sAwal, rows, akhir } = accBukuData();
    sheet = 'Buku Besar'; file = `Buku_Besar_${acc ? acc.kode : 'Semua_Akun'}`;
    aoa = [[`BUKU BESAR ${acc ? `${acc.kode} - ${acc.nama}` : 'SEMUA AKUN'}`], ['Saldo Awal', sAwal], [],
      ['Tanggal', 'No Transaksi', 'No Akun', 'Jenis Biaya', 'Deskripsi', 'No Invoice', 'Customer', 'Supplier', 'No PO', 'No PR', 'No WO', 'Debit', 'Kredit', 'Saldo Berjalan'],
      ...rows.map(l => [l.tanggal, l.no_transaksi, l.no_akun, (map[l.no_akun] || {}).nama || '', l.deskripsi, l.no_invoice, l.customer, l.supplier, l.no_po, l.no_pr, l.no_wo, l.debit, l.kredit, l._saldo]),
      [], ['Saldo Akhir', akhir]];
  } else if (kind === 'neracasaldo') {
    sheet = 'Neraca Saldo'; file = 'Neraca_Saldo';
    const tb = accTrialBalance().filter(a => accEl('acc-tb-zero').checked || a.md || a.mk || a.sd || a.sk);
    json = tb.map(a => ({ 'No Akun': a.kode, 'Nama Akun': a.nama, Kategori: a.kategori, 'Mutasi Debit': a.md, 'Mutasi Kredit': a.mk, 'Saldo Debit': a.sd, 'Saldo Kredit': a.sk }));
  } else if (kind === 'invoice') {
    sheet = 'Monitoring Invoice'; file = 'Monitoring_Invoice';
    json = accInvoiceFiltered().map((i, n) => ({ No: n + 1, 'No Invoice': i.invoice_no, 'Tgl Invoice': i.tgl_invoice, 'Jatuh Tempo': i.due_date || '', Kategori: i.tipe === 'AR' ? 'Customer (AR)' : 'Supplier (AP)',
      'Customer / Supplier': i.partner, 'No PO': i.po_no, 'No PR': i.pr, 'No WO': i.wo, DPP: i.dpp, PPN: i.ppn, PPh23: i.pph23, 'Total Tagihan': i.total, Terbayar: i.terbayar, Sisa: i.sisa,
      Status: i.status, 'Umur (hari lewat tempo)': i.days === null ? '' : i.days, 'Voucher Jurnal': i.jurnal.join(', ') || 'Belum dijurnal' }));
  } else if (kind === 'aging') {
    sheet = 'Aging AR AP'; file = 'Aging_AR_AP';
    json = accAgingRows(accInvoiceFiltered()).map(a => ({ 'Customer / Supplier': a.partner, Tipe: a.tipe, 'Belum Jatuh Tempo': a.b[0], '1-30 Hari': a.b[1], '31-60 Hari': a.b[2], '61-90 Hari': a.b[3], '> 90 Hari': a.b[4], 'Total Sisa': a.total }));
  } else if (kind === 'laporan') {
    const r = ACC.lastReport;
    sheet = r.title.slice(0, 30); file = r.title.replace(/[^A-Za-z]+/g, '_').replace(/_+$/, '');
    aoa = [[ACC_COMPANY], [r.title], [`Periode: ${r.period}`], [], ['Keterangan', 'Nilai (Rp)'],
      ...r.rows.map(([t, l, v]) => (t === 's' ? [] : t === 'h' ? [String(l).toUpperCase()] : [t === 'a' ? `    ${l}` : l, Math.round(v)]))];
  } else if (kind === 'analisis') {
    sheet = 'Rasio Keuangan'; file = 'Analisis_Rasio';
    json = (ACC.ratios || []).map(r => ({ Kategori: r[0], Rasio: r[1], Rumus: r[2], Hasil: r[3], 'Standar Ideal': r[4], Status: r[5] ? 'Sehat' : 'Perlu Perhatian', Interpretasi: r[6] }));
  } else if (kind === 'coa') {
    sheet = 'Master COA'; file = 'Master_COA';
    const sums = accSums(ACC.lines);
    json = ACC.coa.map(a => ({ 'No Akun': a.kode, 'Jenis Biaya / Nama Akun': a.nama, 'Kategori Laporan': a.kategori, 'Saldo Normal': a.normal, 'Dipakai (baris)': Number(a.dipakai) || 0,
      Saldo: accBal(a, (sums[a.kode] || {}).d || 0, (sums[a.kode] || {}).k || 0) }));
  } else if (kind === 'audit') {
    sheet = 'Audit Log'; file = 'Audit_Log_Accounting';
    json = (ACC.audit || []).map(r => ({ Waktu: r.created_at, Modul: r.module === 'acc_coa' ? 'Master COA' : 'Jurnal Umum', Aksi: r.action, Keterangan: r.detail, Operator: r.operator }));
  } else if (kind === 'referensi') {
    const wb = XLSX.utils.table_to_book(accEl('acc-ref-table'), { sheet: 'Referensi Pajak PSAK' });
    return XLSX.writeFile(wb, `Referensi_Pajak_PSAK_${date}.xlsx`);
  }
  if ((json && !json.length) || (aoa && aoa.length < 2)) return showToast('Tidak ada data untuk diekspor.', 'error');
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, json ? XLSX.utils.json_to_sheet(json) : XLSX.utils.aoa_to_sheet(aoa), sheet.replace(/[\\/?*[\]:]/g, ' '));
  XLSX.writeFile(wb, `${file}_${date}.xlsx`);
}
document.addEventListener('keydown', e => { if (e.key === 'Escape' && accEl('acc-coa-modal') && !accEl('acc-coa-modal').classList.contains('hidden')) accCloseCoa(); });
