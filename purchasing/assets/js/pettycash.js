/**
 * PETTY CASH - 2 buku:
 *   fin : Finance -> Petty Cash (Control & Ledger 17 kolom)        tab 'pettycash'
 *   pur : Purchasing -> Petty Cash Purchasing (Deposit / Pembelian) tab 'pcpur'
 * Data dari api/petty_cash.php. Saldo berjalan dihitung urut tanggal lalu urutan input.
 * Helper dari app.js: api, esc, opt, showToast, showConfirm, canEdit, formatRupiah, formatDateID,
 * dateFilterMatch, fillYearFilter, workOrders, suppliers, karyawanList, currentUser.
 */
const PC_MENU = { fin: 'pettycash', pur: 'pcpur' };
const pcData = { fin: [], pur: [] };
const pcAcc = { fin: [], pur: [] };
// Master yang bisa dikelola (Akun Biaya & User / Pemohon): [{ id, nama, dipakai }]
const pcMaster = { fin: { accounts: [], users: [] }, pur: { accounts: [], users: [] } };
const PC_MASTER_LABEL = { accounts: 'Akun Biaya', users: 'User / Pemohon' };
const pcState = { fin: { status: 'ALL', view: 'ledger', charts: [] }, pur: { status: 'ALL', view: 'ledger', charts: [] } };
const PC_STATUSES = { fin: ['SELESAI', 'BELUM SELESAI'], pur: ['DONE', 'ON PROCESS'] };
const pcRp = v => formatRupiah(Number(v) || 0);
const pcNum = v => Number(v) || 0;
function pcParse(str) {
  if (typeof str === 'number') return str;
  const s = String(str || '').trim();
  const d = s.replace(/[^0-9]/g, '');
  return d ? (s.startsWith('-') ? -1 : 1) * parseInt(d, 10) : 0;
}
function pcMoneyInput(el, signed = false) {
  const s = el.value.trim();
  const neg = signed && s.startsWith('-');
  const d = s.replace(/[^0-9]/g, '');
  el.value = d ? `${neg ? '-' : ''}Rp ${Number(d).toLocaleString('id-ID')}` : (neg ? '-' : '');
  pcPreview();
}
const pcMoneyVal = v => (Number(v) ? `${Number(v) < 0 ? '-' : ''}Rp ${Math.abs(Number(v)).toLocaleString('id-ID')}` : '');

// ===================== HITUNG LEDGER =====================
/** Urut tanggal lalu id (urutan input), hitung kolom turunan & saldo berjalan. */
function pcCompute(book, rows) {
  const list = [...rows].sort((a, b) => String(a.tanggal).localeCompare(String(b.tanggal)) || (Number(a.id) || 1e12) - (Number(b.id) || 1e12));
  let saldo = 0;
  return list.map((r, i) => {
    const o = { ...r, no: i + 1, period: String(r.tanggal || '').slice(0, 7) };
    if (book === 'fin') {
      o.dana_reload = pcNum(r.dana_reload); o.pengajuan_bop = pcNum(r.pengajuan_bop); o.nilai_bop = pcNum(r.nilai_bop); o.rembes_refund = pcNum(r.rembes_refund);
      saldo += o.dana_reload - (o.nilai_bop > 0 ? o.nilai_bop : o.pengajuan_bop);
      o.nilai_rembes = o.pengajuan_bop - o.nilai_bop;
      o.sisa = Math.round((o.nilai_rembes - o.rembes_refund) * 100) / 100;
      o.status = o.sisa === 0 ? 'SELESAI' : 'BELUM SELESAI';
    } else {
      o.reload = pcNum(r.reload); o.pembelian = pcNum(r.pembelian);
      saldo += o.reload - o.pembelian;
      o.wo = [r.wo_numbers || r.wo_number, r.wo_text].filter(Boolean).join(', ') || '-';
    }
    o.saldo = Math.round(saldo * 100) / 100;
    return o;
  });
}

// ===================== LOAD & INIT =====================
async function pcLoad(book) {
  const [rows, acc, users] = await Promise.all([api(`api/petty_cash.php?book=${book}`), api(`api/petty_cash.php?book=${book}&resource=accounts`),
    api(`api/petty_cash.php?book=${book}&resource=users`)]);
  pcData[book] = rows || [];
  pcMaster[book].accounts = acc || [];
  pcMaster[book].users = users || [];
  pcAcc[book] = pcMaster[book].accounts.map(a => a.nama);
}
async function pcInit(book) {
  try { await pcLoad(book); } catch (e) { showToast(e.message, 'error'); }
  document.querySelectorAll(`#tab-content-${PC_MENU[book]} .pc-edit`).forEach(b => b.classList.toggle('hidden', !canEdit(PC_MENU[book])));
  pcView(book, pcState[book].view);
}
function pcView(book, v) {
  pcState[book].view = v;
  ['ledger', 'report'].forEach(x => {
    document.getElementById(`pc-${book}-view-${x}`).classList.toggle('hidden', x !== v);
    document.getElementById(`pc-${book}-vbtn-${x}`).className = 'px-3 py-1.5 rounded-md transition ' + (x === v ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800');
  });
  pcRender(book);
}

// ===================== FILTER =====================
function pcFilterOptions(book, all) {
  const fill = (id, vals, allLbl) => {
    const sel = document.getElementById(id);
    if (!sel) return;
    const cur = sel.value || 'ALL';
    const list = [...new Set(vals.filter(Boolean))].sort((a, b) => a.localeCompare(b));
    if (cur !== 'ALL' && !list.includes(cur)) list.unshift(cur);
    const html = `<option value="ALL">${allLbl}</option>` + list.map(v => `<option value="${esc(v)}">${esc(v)}</option>`).join('');
    if (sel.dataset.opts !== html) { sel.innerHTML = html; sel.dataset.opts = html; }
    sel.value = cur;
  };
  fill(`pc-${book}-akun`, [...pcAcc[book], ...all.map(r => r.akun_biaya)], 'Semua Akun');
  fill(`pc-${book}-user`, all.map(r => r.user_nama), 'Semua User');
  if (book === 'pur') fill(`pc-${book}-supplier`, all.map(r => r.supplier), 'Semua Supplier');
  fillYearFilter(`pc-${book}-year`, all.map(r => r.tanggal));
}
function pcFiltered(book) {
  const all = pcCompute(book, pcData[book]);
  pcFilterOptions(book, all);
  const v = k => document.getElementById(`pc-${book}-${k}`)?.value || '';
  const q = v('q').trim().toLowerCase();
  const st = pcState[book].status;
  const rows = all.filter(r => {
    if (st !== 'ALL' && r.status !== st) return false;
    if (v('akun') && v('akun') !== 'ALL' && r.akun_biaya !== v('akun')) return false;
    if (v('user') && v('user') !== 'ALL' && r.user_nama !== v('user')) return false;
    if (book === 'pur' && v('supplier') && v('supplier') !== 'ALL' && r.supplier !== v('supplier')) return false;
    if (!dateFilterMatch(r.tanggal, v('from'), v('to'), v('month') || 'ALL', v('year') || 'ALL')) return false;
    if (q) {
      const hay = [r.no_surat, r.aktivitas, r.supplier, r.akun_biaya, r.user_nama, r.kendaraan, r.no_kendaraan, r.wo, r.status].join(' ').toLowerCase();
      if (!q.split(/\s+/).every(w => hay.includes(w))) return false;
    }
    return true;
  });
  return { all, rows };
}
function pcResetFilters(book) {
  ['q', 'from', 'to'].forEach(k => { const el = document.getElementById(`pc-${book}-${k}`); if (el) el.value = ''; });
  ['akun', 'user', 'supplier', 'month', 'year'].forEach(k => { const el = document.getElementById(`pc-${book}-${k}`); if (el) el.value = 'ALL'; });
  pcState[book].status = 'ALL';
  getPageState(book === 'fin' ? 'pcfin' : 'pcpur').page = 1;
  pcRender(book);
}
function pcSetStatus(book, st) {
  pcState[book].status = pcState[book].status === st ? 'ALL' : st;
  getPageState(book === 'fin' ? 'pcfin' : 'pcpur').page = 1;
  pcRender(book);
}

// ===================== RENDER =====================
function pcRender(book) {
  const { all, rows } = pcFiltered(book);
  // Chip status (klik = filter)
  const stCls = { SELESAI: 'bg-emerald-50 text-emerald-800 border-emerald-200', 'BELUM SELESAI': 'bg-rose-50 text-rose-800 border-rose-200', DONE: 'bg-emerald-50 text-emerald-800 border-emerald-200', 'ON PROCESS': 'bg-amber-50 text-amber-800 border-amber-200' };
  document.getElementById(`pc-${book}-status`).innerHTML = PC_STATUSES[book].map(s => {
    const n = all.filter(r => r.status === s).length;
    return `<button type="button" onclick="pcSetStatus('${book}', '${s}')" class="inline-flex items-center gap-1.5 pl-2.5 pr-1 py-0.5 rounded-full border text-[11px] font-bold ${stCls[s]} ${pcState[book].status === s ? 'ring-2 ring-blue-500 ring-offset-1' : ''}">${s}<span class="min-w-[20px] text-center px-1.5 rounded-full bg-white/80 text-slate-800">${n}</span></button>`;
  }).join('');
  document.getElementById(`pc-${book}-count`).textContent = `Menampilkan ${rows.length.toLocaleString('id-ID')} dari ${all.length.toLocaleString('id-ID')} transaksi`;
  pcRenderKPI(book, rows);
  if (pcState[book].view === 'report') pcRenderReport(book, rows); else (book === 'fin' ? pcRenderFin(rows) : pcRenderPur(rows));
}
function pcKpi(label, val, cls, sub = '') {
  return `<div class="bg-white px-3 py-2 rounded-xl border border-slate-200 shadow-sm"><div class="text-[10px] font-bold uppercase text-slate-500">${label}</div>
    <div class="text-sm font-extrabold ${cls} whitespace-nowrap">${val}</div>${sub ? `<div class="text-[10px] text-slate-400">${sub}</div>` : ''}</div>`;
}
function pcRenderKPI(book, rows) {
  const sum = k => rows.reduce((t, r) => t + (r[k] || 0), 0);
  const saldo = rows.length ? rows[rows.length - 1].saldo : 0;
  const el = document.getElementById(`pc-${book}-kpi`);
  if (book === 'fin') {
    const sisa = sum('sisa');
    el.innerHTML = pcKpi('Saldo Akhir', pcRp(saldo), saldo < 0 ? 'text-rose-700' : 'text-slate-900', 'per baris terakhir sesuai filter')
      + pcKpi('Dana Reload (Debit)', pcRp(sum('dana_reload')), 'text-emerald-700')
      + pcKpi('Pengajuan BOP', pcRp(sum('pengajuan_bop')), 'text-indigo-700')
      + pcKpi('Nilai BOP (Realisasi)', pcRp(sum('nilai_bop')), 'text-slate-800')
      + pcKpi('Total Sisa', pcRp(sisa), sisa < 0 ? 'text-rose-700' : (sisa > 0 ? 'text-amber-700' : 'text-slate-800'))
      + pcKpi('Status', `${rows.filter(r => r.status === 'SELESAI').length} Selesai · ${rows.filter(r => r.status !== 'SELESAI').length} Belum`, 'text-slate-800');
  } else {
    el.innerHTML = pcKpi('Total Dana Reload (Debit)', pcRp(sum('reload')), 'text-emerald-700', `${rows.filter(r => r.reload > 0).length} kali pengisian`)
      + pcKpi('Total Pembelian (Kredit)', pcRp(sum('pembelian')), 'text-rose-700', `${rows.filter(r => r.pembelian > 0).length} transaksi pembelian`)
      + pcKpi('Saldo Akhir', pcRp(saldo), saldo < 0 ? 'text-rose-700' : 'text-blue-700', 'per baris terakhir sesuai filter')
      + pcKpi('Status', `${rows.filter(r => r.status === 'DONE').length} DONE · ${rows.filter(r => r.status !== 'DONE').length} ON PROCESS`, 'text-slate-800');
  }
}
function pcActions(book, r) {
  const ed = canEdit(PC_MENU[book]);
  return `<td class="py-2 px-3 text-center sticky left-0 z-10 bg-white group-hover:bg-blue-50 whitespace-nowrap shadow-[2px_0_5px_-2px_rgba(0,0,0,0.1)]">
    <button onclick="pcOpenForm('${book}', ${r.id})" class="text-blue-600 hover:text-blue-800 p-1" title="${ed ? 'Edit' : 'Detail'}"><i class="fa-solid ${ed ? 'fa-pen-to-square' : 'fa-eye'}"></i></button>
    <button onclick="deletePettyCash('${book}', ${r.id})" class="text-rose-600 hover:text-rose-800 p-1" title="Hapus (Admin)"><i class="fa-solid fa-trash-can"></i></button></td>`;
}
const pcSisaCls = s => (s < 0 ? 'bg-red-100 text-red-800 font-bold' : (s > 0 ? 'bg-amber-100 text-amber-900 font-bold' : 'text-slate-500'));
function pcRenderFin(rows) {
  const body = document.getElementById('pc-fin-body');
  const foot = document.getElementById('pc-fin-foot');
  if (!rows.length) { body.innerHTML = '<tr><td colspan="18" class="py-10 text-center text-slate-400 font-semibold">Belum ada transaksi yang cocok.</td></tr>'; foot.innerHTML = ''; return; }
  const z = v => (v ? '' : 'text-slate-300');
  body.innerHTML = pageRows('pcfin', rows).map(r => `
    <tr class="hover:bg-blue-50/40 group align-top">
      ${pcActions('fin', r)}
      <td class="py-2 px-3 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold border ${r.status === 'SELESAI' ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-rose-100 text-rose-800 border-rose-200'}">${r.status}</span></td>
      <td class="py-2 px-3 font-medium">${formatDateID(r.tanggal)}</td>
      <td class="py-2 px-3 font-mono font-bold text-blue-800">${esc(r.no_surat)}</td>
      <td class="py-2 px-3"><span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200">${esc(r.akun_biaya)}</span></td>
      <td class="py-2 px-3 min-w-[260px] max-w-[380px] whitespace-normal leading-snug text-slate-800">${esc(r.aktivitas)}</td>
      <td class="py-2 px-3">${esc(r.supplier || '-')}</td>
      <td class="py-2 px-3 text-right font-mono font-bold ${r.saldo < 0 ? 'text-red-700 bg-red-50/60' : 'bg-slate-50'}">${pcRp(r.saldo)}</td>
      <td class="py-2 px-3 text-right font-mono ${z(r.dana_reload)} text-emerald-700">${pcRp(r.dana_reload)}</td>
      <td class="py-2 px-3 text-right font-mono ${z(r.pengajuan_bop)} text-indigo-700">${pcRp(r.pengajuan_bop)}</td>
      <td class="py-2 px-3 text-right font-mono ${z(r.nilai_bop)}">${pcRp(r.nilai_bop)}</td>
      <td class="py-2 px-3 text-right font-mono ${z(r.nilai_rembes)}">${pcRp(r.nilai_rembes)}</td>
      <td class="py-2 px-3 text-right font-mono ${z(r.rembes_refund)} text-blue-700">${pcRp(r.rembes_refund)}</td>
      <td class="py-2 px-3 text-right font-mono ${pcSisaCls(r.sisa)}">${pcRp(r.sisa)}</td>
      <td class="py-2 px-3 font-medium">${esc(r.user_nama)}</td>
      <td class="py-2 px-3">${esc(r.kendaraan || '-')}</td>
      <td class="py-2 px-3 font-mono">${esc(r.no_kendaraan || '-')}</td>
      <td class="py-2 px-3">${r.tgl_rembes ? formatDateID(r.tgl_rembes) : '-'}</td>
    </tr>`).join('');
  const s = k => rows.reduce((t, r) => t + r[k], 0);
  const sisa = s('sisa');
  foot.innerHTML = `<tr><td colspan="7" class="py-2.5 px-3 text-right uppercase text-[10px] tracking-wider text-slate-600">Total (sesuai filter)</td>
    <td class="py-2.5 px-3 text-right font-mono bg-blue-50 text-blue-900">${pcRp(rows[rows.length - 1].saldo)}</td>
    <td class="py-2.5 px-3 text-right font-mono text-emerald-800">${pcRp(s('dana_reload'))}</td><td class="py-2.5 px-3 text-right font-mono text-indigo-800">${pcRp(s('pengajuan_bop'))}</td>
    <td class="py-2.5 px-3 text-right font-mono">${pcRp(s('nilai_bop'))}</td><td class="py-2.5 px-3 text-right font-mono">${pcRp(s('nilai_rembes'))}</td>
    <td class="py-2.5 px-3 text-right font-mono text-blue-800">${pcRp(s('rembes_refund'))}</td><td class="py-2.5 px-3 text-right font-mono ${pcSisaCls(sisa)}">${pcRp(sisa)}</td><td colspan="4"></td></tr>`;
}
function pcRenderPur(rows) {
  const body = document.getElementById('pc-pur-body');
  const foot = document.getElementById('pc-pur-foot');
  if (!rows.length) { body.innerHTML = '<tr><td colspan="13" class="py-10 text-center text-slate-400 font-semibold">Belum ada transaksi yang cocok.</td></tr>'; foot.innerHTML = ''; return; }
  const ed = canEdit('pcpur');
  const view = pageRows('pcpur', rows);
  const offset = view.length ? rows.indexOf(view[0]) : 0;
  body.innerHTML = view.map((r, i) => `
    <tr class="hover:bg-blue-50/40 group align-top">
      ${pcActions('pur', r)}
      <td class="py-2 px-2 text-center text-slate-500">${offset + i + 1}</td>
      <td class="py-2 px-3"><button type="button" ${ed ? `onclick="pcToggleStatus(${r.id})" title="Klik untuk ubah status"` : 'disabled'} class="px-2 py-0.5 rounded-full text-[10px] font-bold border ${r.status === 'DONE' ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-amber-100 text-amber-800 border-amber-200'} ${ed ? 'hover:brightness-95' : ''}">${r.status}</button></td>
      <td class="py-2 px-3 font-medium">${formatDateID(r.tanggal)}</td>
      <td class="py-2 px-3 font-mono font-bold text-slate-800">${esc(r.no_surat)}</td>
      <td class="py-2 px-3"><span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-semibold">${esc(r.akun_biaya)}</span></td>
      <td class="py-2 px-3 min-w-[260px] max-w-[400px] whitespace-normal leading-snug text-slate-800">${esc(r.aktivitas)}</td>
      <td class="py-2 px-3 font-semibold ${r.wo_id ? 'text-indigo-700' : 'text-slate-500'}">${esc(r.wo)}</td>
      <td class="py-2 px-3">${esc(r.supplier || '-')}</td>
      <td class="py-2 px-3 text-right font-semibold ${r.reload ? 'text-emerald-600' : 'text-slate-300'}">${r.reload ? pcRp(r.reload) : '-'}</td>
      <td class="py-2 px-3 text-right font-semibold ${r.pembelian ? 'text-rose-600' : 'text-slate-300'}">${r.pembelian ? pcRp(r.pembelian) : '-'}</td>
      <td class="py-2 px-3 text-right font-bold bg-slate-50 ${r.saldo < 0 ? 'text-rose-700' : 'text-blue-700'}">${pcRp(r.saldo)}</td>
      <td class="py-2 px-3 font-medium">${esc(r.user_nama)}</td>
    </tr>`).join('');
  const s = k => rows.reduce((t, r) => t + r[k], 0);
  foot.innerHTML = `<tr><td colspan="9" class="py-2.5 px-3 text-right uppercase text-[10px] tracking-wider text-slate-600">Total (sesuai filter)</td>
    <td class="py-2.5 px-3 text-right text-emerald-700">${pcRp(s('reload'))}</td><td class="py-2.5 px-3 text-right text-rose-700">${pcRp(s('pembelian'))}</td>
    <td class="py-2.5 px-3 text-right text-blue-800 bg-blue-50">${pcRp(rows[rows.length - 1].saldo)}</td><td></td></tr>`;
}

// ===================== LAPORAN & PIVOT =====================
function pcGroupKey(r, f) {
  if (f === 'period') return r.period || '(Kosong)';
  return (r[f] || '').toString().trim() || '(Kosong)';
}
function pcChart(book, idx, cfg) {
  const st = pcState[book];
  if (st.charts[idx]) st.charts[idx].destroy();
  const cv = document.getElementById(`pc-${book}-chart${idx + 1}`);
  if (!cv || typeof Chart === 'undefined') return;
  st.charts[idx] = new Chart(cv, cfg);
}
const PC_COLORS = ['#2563eb', '#059669', '#d97706', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#475569', '#ea580c'];
function pcRenderReport(book, rows = null) {
  if (!rows) rows = pcFiltered(book).rows;
  const money = { font: { size: 10 }, callback: v => (Math.abs(v) >= 1e6 ? (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt' : Number(v).toLocaleString('id-ID')) };
  const small = { legend: { labels: { boxWidth: 10, font: { size: 10 } } } };
  const xs = { ticks: { font: { size: 10 } } };
  if (book === 'fin') {
    const rf = document.getElementById('pc-fin-prow').value, sf = document.getElementById('pc-fin-psub').value;
    const K = ['dana_reload', 'pengajuan_bop', 'nilai_bop', 'nilai_rembes', 'rembes_refund', 'sisa'];
    const blank = key => ({ key, qty: 0, subs: {}, ...Object.fromEntries(K.map(k => [k, 0])) });
    const groups = {}; const grand = blank('GRAND TOTAL');
    rows.forEach(r => {
      const g = groups[pcGroupKey(r, rf)] ||= blank(pcGroupKey(r, rf));
      const targets = [g, grand];
      if (sf !== 'NONE') targets.push(g.subs[pcGroupKey(r, sf)] ||= blank(pcGroupKey(r, sf)));
      targets.forEach(t => { t.qty++; K.forEach(k => { t[k] += r[k]; }); });
    });
    const list = Object.values(groups).sort((a, b) => b.nilai_bop - a.nilai_bop);
    const pct = v => (grand.nilai_bop ? (v / grand.nilai_bop * 100).toFixed(1) : '0.0') + '%';
    const cells = (g, cls = '') => `<td class="py-1.5 px-3 text-center">${g.qty}</td>${K.map(k => `<td class="py-1.5 px-3 text-right font-mono ${k === 'sisa' ? pcSisaCls(g[k]) : cls}">${pcRp(g[k])}</td>`).join('')}<td class="py-1.5 px-3 text-right font-mono">${pct(g.nilai_bop)}</td>`;
    const lbl = document.querySelector(`#pc-fin-prow option[value="${rf}"]`).textContent;
    document.getElementById('pc-fin-pivot').innerHTML = `<thead class="bg-slate-800 text-white uppercase text-[10px] sticky top-0 z-10"><tr><th class="py-2 px-3">${esc(lbl)}${sf !== 'NONE' ? ' / ' + esc(document.querySelector(`#pc-fin-psub option[value="${sf}"]`).textContent) : ''}</th><th class="py-2 px-3 text-center">Qty</th>
      <th class="py-2 px-3 text-right text-emerald-300">Dana Reload</th><th class="py-2 px-3 text-right text-indigo-300">Pengajuan BOP</th><th class="py-2 px-3 text-right text-amber-300">Nilai BOP</th><th class="py-2 px-3 text-right">Nilai Rembes</th><th class="py-2 px-3 text-right">Rembes/Refund</th><th class="py-2 px-3 text-right">Sisa</th><th class="py-2 px-3 text-right">Porsi BOP</th></tr></thead>
      <tbody class="divide-y divide-slate-100">${list.map(g => `<tr class="font-semibold text-slate-900 hover:bg-slate-50"><td class="py-1.5 px-3">${esc(g.key)}</td>${cells(g)}</tr>`
        + Object.values(g.subs).map(s => `<tr class="bg-slate-50/70 text-slate-600 text-[11px]"><td class="py-1.5 pl-8 pr-3">↳ ${esc(s.key)}</td>${cells(s)}</tr>`).join('')).join('')
        || '<tr><td colspan="9" class="py-8 text-center text-slate-400">Tidak ada data.</td></tr>'}</tbody>
      <tfoot class="bg-slate-100 font-bold border-t-2 border-slate-300"><tr><td class="py-1.5 px-3 uppercase text-[10px]">Grand Total</td>${cells(grand)}</tr></tfoot>`;
    const byAkun = {};
    rows.forEach(r => { byAkun[r.akun_biaya || '(Kosong)'] = (byAkun[r.akun_biaya || '(Kosong)'] || 0) + r.nilai_bop; });
    pcChart('fin', 0, { type: 'doughnut', data: { labels: Object.keys(byAkun), datasets: [{ data: Object.values(byAkun), backgroundColor: PC_COLORS }] }, options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'right', labels: { boxWidth: 10, font: { size: 10 } } } } } });
    pcChart('fin', 1, { type: 'bar', data: { labels: list.map(g => g.key), datasets: [
      { label: 'Dana Reload', data: list.map(g => g.dana_reload), backgroundColor: '#059669' },
      { label: 'Pengajuan BOP', data: list.map(g => g.pengajuan_bop), backgroundColor: '#4f46e5' },
      { label: 'Nilai BOP', data: list.map(g => g.nilai_bop), backgroundColor: '#d97706' }] }, options: { maintainAspectRatio: false, scales: { x: xs, y: { ticks: money } }, plugins: small } });
    const out = rows.filter(r => r.status !== 'SELESAI');
    document.getElementById('pc-fin-out-count').textContent = `${out.length} Transaksi`;
    document.getElementById('pc-fin-out').innerHTML = out.map(r => `<tr class="hover:bg-rose-50/40 align-top">
      <td class="py-1.5 px-3">${formatDateID(r.tanggal)}</td><td class="py-1.5 px-3 font-mono font-bold text-blue-800">${esc(r.no_surat)}</td><td class="py-1.5 px-3">${esc(r.user_nama)}</td>
      <td class="py-1.5 px-3">${esc(r.akun_biaya)}</td><td class="py-1.5 px-3 min-w-[220px] max-w-[320px] whitespace-normal">${esc(r.aktivitas)}</td>
      <td class="py-1.5 px-3 text-right font-mono">${pcRp(r.pengajuan_bop)}</td><td class="py-1.5 px-3 text-right font-mono">${pcRp(r.nilai_bop)}</td><td class="py-1.5 px-3 text-right font-mono">${pcRp(r.nilai_rembes)}</td>
      <td class="py-1.5 px-3 text-right font-mono">${pcRp(r.rembes_refund)}</td><td class="py-1.5 px-3 text-right font-mono ${pcSisaCls(r.sisa)}">${pcRp(r.sisa)}</td>
      <td class="py-1.5 px-3 text-slate-600">${r.nilai_bop === 0 && r.pengajuan_bop > 0 ? 'Menunggu realisasi nota BOP' : (r.sisa > 0 ? 'Kelebihan kasbon: perlu refund ke kas' : 'Kurang bayar ke user: perlu rembes')}</td></tr>`).join('')
      || '<tr><td colspan="11" class="py-6 text-center text-emerald-700 bg-emerald-50/40 font-medium">Semua transaksi pada filter ini sudah SELESAI (Sisa = Rp 0).</td></tr>';
    return;
  }
  // ---- PURCHASING ----
  const byMonth = {};
  rows.forEach(r => { const m = byMonth[r.period] ||= { reload: 0, pembelian: 0 }; m.reload += r.reload; m.pembelian += r.pembelian; });
  const months = Object.keys(byMonth).sort();
  pcChart('pur', 0, { type: 'bar', data: { labels: months, datasets: [
    { label: 'Dana Reload (Debit)', data: months.map(m => byMonth[m].reload), backgroundColor: '#059669' },
    { label: 'Pembelian (Kredit)', data: months.map(m => byMonth[m].pembelian), backgroundColor: '#e11d48' }] }, options: { maintainAspectRatio: false, scales: { x: xs, y: { ticks: money } }, plugins: small } });
  const akun = {};
  rows.forEach(r => { const a = akun[r.akun_biaya || '(Kosong)'] ||= { n: 0, reload: 0, pembelian: 0 }; a.n++; a.reload += r.reload; a.pembelian += r.pembelian; });
  const akunList = Object.entries(akun).sort((a, b) => b[1].pembelian - a[1].pembelian);
  const totBeli = rows.reduce((t, r) => t + r.pembelian, 0);
  pcChart('pur', 1, { type: 'doughnut', data: { labels: akunList.map(a => a[0]), datasets: [{ data: akunList.map(a => a[1].pembelian), backgroundColor: PC_COLORS }] }, options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'right', labels: { boxWidth: 10, font: { size: 10 } } } } } });
  document.getElementById('pc-pur-rekap-akun').innerHTML = akunList.map(([k, a]) => `<tr><td class="px-3 py-1.5 font-semibold">${esc(k)}</td><td class="px-3 py-1.5 text-center">${a.n}</td>
    <td class="px-3 py-1.5 text-right text-emerald-700">${pcRp(a.reload)}</td><td class="px-3 py-1.5 text-right text-rose-700">${pcRp(a.pembelian)}</td><td class="px-3 py-1.5 text-right">${totBeli ? (a.pembelian / totBeli * 100).toFixed(1) : '0.0'}%</td></tr>`).join('')
    || '<tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada data.</td></tr>';
  const users = {};
  rows.forEach(r => { const u = users[r.user_nama || '(Kosong)'] ||= { done: 0, proc: 0, reload: 0, pembelian: 0 }; r.status === 'DONE' ? u.done++ : u.proc++; u.reload += r.reload; u.pembelian += r.pembelian; });
  document.getElementById('pc-pur-rekap-user').innerHTML = Object.entries(users).sort((a, b) => b[1].pembelian - a[1].pembelian).map(([k, u]) => `<tr><td class="px-3 py-1.5 font-semibold">${esc(k)}</td>
    <td class="px-3 py-1.5 text-center text-emerald-700 font-bold">${u.done}</td><td class="px-3 py-1.5 text-center text-amber-700 font-bold">${u.proc}</td>
    <td class="px-3 py-1.5 text-right text-emerald-700">${pcRp(u.reload)}</td><td class="px-3 py-1.5 text-right text-rose-700">${pcRp(u.pembelian)}</td></tr>`).join('')
    || '<tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada data.</td></tr>';
  // Pivot baris x kolom
  const rd = document.getElementById('pc-pur-prow').value, cd = document.getElementById('pc-pur-pcol').value, mv = document.getElementById('pc-pur-pval').value;
  const val = r => (mv === 'count' ? 1 : mv === 'net' ? r.reload - r.pembelian : r[mv]);
  const rKeys = [...new Set(rows.map(r => pcGroupKey(r, rd)))].sort();
  const cKeys = cd === 'NONE' ? ['Total'] : [...new Set(rows.map(r => pcGroupKey(r, cd)))].sort();
  const m = {}; const ct = {}; let gt = 0;
  rows.forEach(r => { const rk = pcGroupKey(r, rd), ck = cd === 'NONE' ? 'Total' : pcGroupKey(r, cd); (m[rk] ||= {})[ck] = (m[rk][ck] || 0) + val(r); ct[ck] = (ct[ck] || 0) + val(r); gt += val(r); });
  const fmt = v => (mv === 'count' ? `${v} trx` : pcRp(v));
  const lbl = id => document.querySelector(`#${id} option:checked`).textContent;
  document.getElementById('pc-pur-pivot').innerHTML = `<thead class="bg-slate-800 text-white uppercase text-[10px] sticky top-0 z-10"><tr><th class="py-2 px-3">${esc(lbl('pc-pur-prow'))}</th>${cKeys.map(c => `<th class="py-2 px-3 text-right">${esc(c)}</th>`).join('')}${cd !== 'NONE' ? '<th class="py-2 px-3 text-right bg-slate-900">Grand Total</th>' : ''}<th class="py-2 px-3 text-right">% Kontribusi</th></tr></thead>
    <tbody class="divide-y divide-slate-100">${rKeys.map(rk => { const rs = cKeys.reduce((t, c) => t + (m[rk][c] || 0), 0); return `<tr class="hover:bg-blue-50/40"><td class="py-1.5 px-3 font-semibold">${esc(rk)}</td>${cKeys.map(c => `<td class="py-1.5 px-3 text-right">${fmt(m[rk][c] || 0)}</td>`).join('')}${cd !== 'NONE' ? `<td class="py-1.5 px-3 text-right font-bold text-blue-700 bg-slate-50">${fmt(rs)}</td>` : ''}<td class="py-1.5 px-3 text-right text-slate-500">${gt ? (rs / gt * 100).toFixed(1) : '0.0'}%</td></tr>`; }).join('')
      || `<tr><td colspan="${cKeys.length + 3}" class="py-8 text-center text-slate-400">Tidak ada data.</td></tr>`}</tbody>
    <tfoot class="bg-slate-100 font-bold border-t-2 border-slate-300"><tr><td class="py-1.5 px-3 uppercase text-[10px]">Grand Total</td>${cKeys.map(c => `<td class="py-1.5 px-3 text-right">${fmt(ct[c] || 0)}</td>`).join('')}${cd !== 'NONE' ? `<td class="py-1.5 px-3 text-right text-blue-700 bg-blue-50">${fmt(gt)}</td>` : ''}<td class="py-1.5 px-3 text-right">100.0%</td></tr></tfoot>`;
}

// ===================== FORM =====================
let pcFormBook = 'fin';
function pcOpenForm(book, id = null) {
  pcFormBook = book;
  const r = id ? pcData[book].find(x => Number(x.id) === Number(id)) : null;
  if (id && !r) return;
  const f = k => document.getElementById(`pc-f-${k}`);
  document.getElementById('pc-form').reset();
  f('id').value = r ? r.id : '';
  f('book').value = book;
  document.querySelectorAll('#pc-form .pc-only-fin').forEach(el => el.classList.toggle('hidden', book !== 'fin'));
  document.querySelectorAll('#pc-form .pc-only-pur').forEach(el => el.classList.toggle('hidden', book !== 'pur'));
  const ed = canEdit(PC_MENU[book]);
  document.getElementById('pc-modal-title').textContent = `${r ? (ed ? 'Edit' : 'Detail') : 'Tambah'} Transaksi ${book === 'fin' ? 'Petty Cash' : 'Petty Cash Purchasing'}${r ? ' — ' + r.no_surat : ''}`;
  document.getElementById('pc-modal-sub').textContent = book === 'fin' ? 'No Surat otomatis YYYYMM-XX (bisa diedit). Saldo, Nilai Rembes, Sisa & Status dihitung otomatis.' : 'No Surat otomatis PURYYMM-XXX (bisa diedit). Saldo = saldo terakhir + reload − pembelian.';
  // Pilihan: Akun Biaya & User dari master (bisa dikelola), nilai lama tetap tampil.
  pcFillMasterSelect('accounts', r?.akun_biaya || '');
  pcFillMasterSelect('users', r ? r.user_nama : '');
  const dl = (id, vals) => { document.getElementById(id).innerHTML = [...new Set(vals.filter(Boolean))].sort().map(v => `<option value="${esc(v)}"></option>`).join(''); };
  dl('pc-dl-supplier', [...(suppliers || []).map(s => s.nama), ...pcData[book].map(x => x.supplier)]);
  dl('pc-dl-kendaraan', pcData.fin.map(x => x.kendaraan));
  pcWoSel = r ? (r.wo_ids || []).map(Number) : [];
  pcWoText = r ? (r.wo_text || '') : '';
  document.getElementById('pc-f-wo-q').value = '';
  document.getElementById('pc-f-wo-list').classList.add('hidden');
  pcWoRenderChips();
  // Nilai
  f('tanggal').value = r ? String(r.tanggal).slice(0, 10) : new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  f('nosurat').value = r ? r.no_surat : '';
  f('nosurat').dataset.manual = r ? '1' : '';
  f('supplier').value = r ? (r.supplier || '') : '';
  f('aktivitas').value = r ? r.aktivitas : '';
  if (book === 'fin') {
    f('reload').value = pcMoneyVal(r?.dana_reload); f('pengajuan').value = pcMoneyVal(r?.pengajuan_bop);
    f('nilaibop').value = pcMoneyVal(r?.nilai_bop); f('rembes').value = pcMoneyVal(r?.rembes_refund);
    f('kendaraan').value = r ? (r.kendaraan || '') : ''; f('nokendaraan').value = r ? (r.no_kendaraan || '') : '';
    f('tglrembes').value = r && r.tgl_rembes ? String(r.tgl_rembes).slice(0, 10) : '';
  } else {
    f('status').value = r ? r.status : 'ON PROCESS';
    f('preload').value = pcMoneyVal(r?.reload); f('pembelian').value = pcMoneyVal(r?.pembelian);
  }
  document.querySelectorAll('#pc-form input, #pc-form select, #pc-form textarea').forEach(el => { el.disabled = !ed; });
  document.getElementById('pc-f-save').classList.toggle('hidden', !ed);
  document.querySelectorAll('#pc-form .pc-edit').forEach(b => b.classList.toggle('hidden', !ed));
  pcWoEditable = ed;
  document.getElementById('pc-modal').classList.remove('hidden');
  if (!r) pcAutoNo(true); else pcPreview();
}
function pcCloseForm() { document.getElementById('pc-modal').classList.add('hidden'); }
let pcNoReq = 0;
async function pcAutoNo(force = false) {
  const no = document.getElementById('pc-f-nosurat');
  if (document.getElementById('pc-f-id').value && !force) { pcPreview(); return; }
  if (no.dataset.manual && !force) { pcPreview(); return; }
  const req = ++pcNoReq;
  try {
    const r = await api(`api/petty_cash.php?book=${pcFormBook}&action=next_no&tanggal=${document.getElementById('pc-f-tanggal').value}`);
    if (req === pcNoReq) { no.value = r.no_surat; no.dataset.manual = ''; }
  } catch (e) { /* biarkan kosong: dibuat server saat simpan */ }
  pcPreview();
}
function pcFormData() {
  const f = k => document.getElementById(`pc-f-${k}`).value;
  const d = { tanggal: f('tanggal'), no_surat: f('nosurat').trim(), akun_biaya: f('akun'), user_nama: f('user').trim(), supplier: f('supplier').trim(), aktivitas: f('aktivitas').trim() };
  if (pcFormBook === 'fin') {
    Object.assign(d, { dana_reload: pcParse(f('reload')), pengajuan_bop: pcParse(f('pengajuan')), nilai_bop: pcParse(f('nilaibop')), rembes_refund: pcParse(f('rembes')),
      kendaraan: f('kendaraan').trim(), no_kendaraan: f('nokendaraan').trim(), tgl_rembes: f('tglrembes') || null });
  } else {
    Object.assign(d, { status: f('status'), reload: pcParse(f('preload')), pembelian: pcParse(f('pembelian')),
      wo_ids: [...pcWoSel], wo_text: pcWoText });
  }
  return d;
}
/** Pratinjau: hitung ulang ledger seolah transaksi ini disimpan, lalu ambil saldo barisnya. */
function pcPreview() {
  const box = document.getElementById('pc-f-preview');
  if (!box || document.getElementById('pc-modal').classList.contains('hidden')) return;
  const book = pcFormBook;
  const d = pcFormData();
  const id = document.getElementById('pc-f-id').value;
  const tmp = { ...d, id: id ? Number(id) : 9e15 };
  const rows = pcCompute(book, [...pcData[book].filter(x => String(x.id) !== String(id)), tmp]);
  const me = rows.find(x => x.id === tmp.id);
  const card = (l, v, cls = 'bg-slate-50 border-slate-200 text-slate-800') => `<div class="px-3 py-2 rounded-lg border ${cls}"><div class="text-[10px] font-bold uppercase opacity-70">${l}</div><div class="text-sm font-mono font-bold">${v}</div></div>`;
  if (book === 'fin') {
    const sc = me.sisa < 0 ? 'bg-red-100 border-red-300 text-red-800' : (me.sisa > 0 ? 'bg-amber-100 border-amber-300 text-amber-900' : undefined);
    box.innerHTML = card('Nilai Rembes', pcRp(me.nilai_rembes)) + card('Sisa (Selisih)', pcRp(me.sisa), sc)
      + card('Estimasi Saldo Baris', pcRp(me.saldo), 'bg-blue-50 border-blue-200 text-blue-900')
      + card('Status Otomatis', me.status, me.status === 'SELESAI' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800');
  } else {
    box.innerHTML = card('Estimasi Saldo Baris', pcRp(me.saldo), me.saldo < 0 ? 'bg-rose-50 border-rose-300 text-rose-700' : 'bg-blue-50 border-blue-200 text-blue-800');
  }
}
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('pc-form');
  if (form) form.addEventListener('input', () => pcPreview());
});
async function pcSave(e) {
  e.preventDefault();
  const book = pcFormBook;
  const d = pcFormData();
  if (!d.akun_biaya) return showToast('Pilih Akun Biaya.', 'error');
  if (!d.user_nama) return showToast('Pilih User / Pemohon.', 'error');
  const nominal = book === 'fin' ? (d.dana_reload || d.pengajuan_bop || d.nilai_bop || d.rembes_refund) : (d.reload || d.pembelian);
  if (!nominal) return showToast(book === 'fin' ? 'Isi minimal salah satu nominal.' : 'Isi Dana Reload atau Pembelian.', 'error');
  const id = document.getElementById('pc-f-id').value;
  const btn = document.getElementById('pc-f-save');
  btn.disabled = true;
  try {
    const r = await api(`api/petty_cash.php?book=${book}`, id ? 'PUT' : 'POST', id ? { id: Number(id), ...d } : d);
    showToast(`Transaksi ${r.no_surat} tersimpan.`);
    pcCloseForm();
    await pcLoad(book);
    pcRender(book);
  } catch (err) { showToast(err.message, 'error'); } finally { btn.disabled = false; }
}
// ===================== MASTER AKUN BIAYA & USER (Kelola) =====================
function pcFillMasterSelect(kind, keep = '') {
  const sel = document.getElementById(kind === 'accounts' ? 'pc-f-akun' : 'pc-f-user');
  const cur = keep || sel.value;
  const names = pcMaster[pcFormBook][kind].map(m => m.nama);
  if (cur && !names.includes(cur)) names.push(cur); // nilai lama (sudah dihapus dari master) tetap tampil
  names.sort((x, y) => x.localeCompare(y));
  sel.innerHTML = `<option value="">-- Pilih ${PC_MASTER_LABEL[kind]} --</option>` + names.map(n => opt(n, n)).join('');
  sel.value = cur;
}
let pcMasterKind = 'accounts';
function pcOpenMaster(kind) {
  pcMasterKind = kind;
  document.getElementById('pc-master-title').textContent = `Kelola ${PC_MASTER_LABEL[kind]} — ${pcFormBook === 'fin' ? 'Petty Cash' : 'Petty Cash Purchasing'}`;
  document.getElementById('pc-master-new').value = '';
  pcRenderMaster();
  document.getElementById('pc-master-modal').classList.remove('hidden');
  document.getElementById('pc-master-new').focus();
}
function pcCloseMaster() { document.getElementById('pc-master-modal').classList.add('hidden'); }
function pcRenderMaster() {
  const list = pcMaster[pcFormBook][pcMasterKind];
  document.getElementById('pc-master-list').innerHTML = list.map(m => `
    <div class="flex items-center gap-2 px-3 py-2 hover:bg-slate-50">
      <span class="flex-1 font-medium text-slate-800">${esc(m.nama)}</span>
      <span class="text-[10px] text-slate-400">${Number(m.dipakai) || 0} transaksi</span>
      <button type="button" onclick="pcMasterRename(${m.id})" class="p-1 text-blue-600 hover:text-blue-800" title="Ubah nama"><i class="fa-solid fa-pen-to-square"></i></button>
      <button type="button" onclick="deletePcMaster(${m.id})" class="p-1 text-rose-600 hover:text-rose-800" title="Hapus (Admin)"><i class="fa-solid fa-trash-can"></i></button>
    </div>`).join('') || '<div class="px-3 py-6 text-center text-slate-400 text-xs">Belum ada data. Tambahkan di atas.</div>';
}
async function pcMasterReload() {
  const rows = await api(`api/petty_cash.php?book=${pcFormBook}&resource=${pcMasterKind}`);
  pcMaster[pcFormBook][pcMasterKind] = rows || [];
  if (pcMasterKind === 'accounts') pcAcc[pcFormBook] = pcMaster[pcFormBook].accounts.map(a => a.nama);
  pcRenderMaster();
}
async function pcMasterAdd() {
  const inp = document.getElementById('pc-master-new');
  const nama = inp.value.trim();
  if (!nama) return;
  try {
    await api(`api/petty_cash.php?book=${pcFormBook}&resource=${pcMasterKind}`, 'POST', { nama });
    inp.value = '';
    await pcMasterReload();
    pcFillMasterSelect(pcMasterKind, nama); // langsung terpilih di form
    showToast(`${PC_MASTER_LABEL[pcMasterKind]} "${nama}" ditambahkan.`);
  } catch (e) { showToast(e.message, 'error'); }
}
async function pcMasterRename(id) {
  const m = pcMaster[pcFormBook][pcMasterKind].find(x => Number(x.id) === Number(id));
  if (!m) return;
  const nama = (window.prompt(`Ubah nama ${PC_MASTER_LABEL[pcMasterKind]}:`, m.nama) || '').trim();
  if (!nama || nama === m.nama) return;
  try {
    const sel = document.getElementById(pcMasterKind === 'accounts' ? 'pc-f-akun' : 'pc-f-user');
    const wasSel = sel.value === m.nama;
    const res = await api(`api/petty_cash.php?book=${pcFormBook}&resource=${pcMasterKind}`, 'PUT', { id: Number(id), nama });
    await pcMasterReload();
    pcFillMasterSelect(pcMasterKind, wasSel ? nama : sel.value);
    await pcLoad(pcFormBook); // transaksi lama ikut berganti nama
    pcRender(pcFormBook);
    showToast(res && res.nama ? `Nama diubah menjadi "${nama}".` : 'Tersimpan.');
  } catch (e) { showToast(e.message, 'error'); }
}
async function deletePcMaster(id) {
  const m = pcMaster[pcFormBook][pcMasterKind].find(x => Number(x.id) === Number(id));
  if (!m || !(await showConfirm(`Hapus ${PC_MASTER_LABEL[pcMasterKind]} "${m.nama}" dari pilihan?${Number(m.dipakai) ? ` (${m.dipakai} transaksi lama tetap memakai nama ini)` : ''}`))) return;
  try {
    await api(`api/petty_cash.php?book=${pcFormBook}&resource=${pcMasterKind}&id=${id}`, 'DELETE');
    await pcMasterReload();
    pcFillMasterSelect(pcMasterKind);
    showToast(`"${m.nama}" dihapus.`);
  } catch (e) { showToast(e.message, 'error'); }
}

// ===================== WO MULTI PILIH (No WO saja) =====================
let pcWoSel = [];
let pcWoText = '';     // No WO manual dari data lama
let pcWoEditable = true;
function pcWoRenderChips() {
  const chip = (label, onclick) => `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 border border-indigo-200 text-indigo-800 text-xs font-bold">${esc(label)}${pcWoEditable ? `<button type="button" onclick="event.stopPropagation(); ${onclick}" class="text-indigo-400 hover:text-rose-600"><i class="fa-solid fa-xmark text-[10px]"></i></button>` : ''}</span>`;
  const wo = id => (workOrders || []).find(w => Number(w.id) === Number(id));
  document.getElementById('pc-f-wo-chips').innerHTML = pcWoSel.map(id => chip(wo(id)?.wo_number || `WO #${id}`, `pcWoToggle(${id})`)).join('')
    + (pcWoText ? chip(pcWoText, "pcWoText = ''; pcWoRenderChips()") : '');
  document.getElementById('pc-f-wo-q').placeholder = pcWoSel.length || pcWoText ? 'Tambah WO...' : 'Cari / pilih No WO...';
}
function pcWoOpen(e) {
  if (!pcWoEditable) return;
  e && e.stopPropagation();
  document.getElementById('pc-f-wo-list').classList.remove('hidden');
  document.getElementById('pc-f-wo-q').focus();
  pcWoRenderList();
}
function pcWoRenderList() {
  const q = document.getElementById('pc-f-wo-q').value.trim().toLowerCase();
  const wos = [...(workOrders || [])].filter(w => !q || String(w.wo_number).toLowerCase().includes(q))
    .sort((a, b) => String(b.wo_number).localeCompare(String(a.wo_number), 'id', { numeric: true })).slice(0, 200);
  const list = document.getElementById('pc-f-wo-list');
  list.classList.remove('hidden');
  list.innerHTML = wos.map(w => {
    const on = pcWoSel.includes(Number(w.id));
    return `<label class="flex items-center gap-2 px-3 py-1.5 cursor-pointer hover:bg-indigo-50 ${on ? 'bg-indigo-50/70 font-bold text-indigo-800' : ''}">
      <input type="checkbox" ${on ? 'checked' : ''} onchange="pcWoToggle(${w.id})" class="w-4 h-4 accent-indigo-600">${esc(w.wo_number)}</label>`;
  }).join('') || '<div class="px-3 py-3 text-xs text-slate-400">No WO tidak ditemukan.</div>';
  list.innerHTML += `<div class="sticky bottom-0 bg-white border-t border-slate-200 px-2 py-1.5 flex items-center justify-between">
    <span class="text-[11px] text-slate-500">${pcWoSel.length} WO dipilih</span>
    <button type="button" onclick="pcWoClose()" class="px-3 py-1 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">Selesai</button></div>`;
}
function pcWoClose() {
  document.getElementById('pc-f-wo-list').classList.add('hidden');
  document.getElementById('pc-f-wo-q').value = '';
}
function pcWoToggle(id) {
  id = Number(id);
  pcWoSel = pcWoSel.includes(id) ? pcWoSel.filter(x => x !== id) : [...pcWoSel, id];
  pcWoRenderChips();
  if (!document.getElementById('pc-f-wo-list').classList.contains('hidden')) pcWoRenderList();
}
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && !document.getElementById('pc-f-wo-list')?.classList.contains('hidden')) { e.preventDefault(); pcWoClose(); }
});
document.addEventListener('click', e => {
  const list = document.getElementById('pc-f-wo-list');
  if (list && !list.classList.contains('hidden') && !e.target.closest('#pc-f-wo-list') && !e.target.closest('#pc-f-wo-box')) list.classList.add('hidden');
});

async function pcToggleStatus(id) {
  const r = pcData.pur.find(x => Number(x.id) === Number(id));
  if (!r) return;
  const st = r.status === 'DONE' ? 'ON PROCESS' : 'DONE';
  try {
    await api('api/petty_cash.php?book=pur&action=status', 'PUT', { id: Number(id), status: st });
    r.status = st;
    showToast(`Status ${r.no_surat} -> ${st}.`);
    pcRender('pur');
  } catch (e) { showToast(e.message, 'error'); }
}
async function deletePettyCash(book, id) {
  const r = pcData[book].find(x => Number(x.id) === Number(id));
  if (!r || !(await showConfirm(`Hapus transaksi ${r.no_surat} (${r.akun_biaya})? Saldo baris sesudahnya akan dihitung ulang.`))) return;
  try {
    await api(`api/petty_cash.php?book=${book}&id=${id}`, 'DELETE');
    showToast(`Transaksi ${r.no_surat} dihapus.`);
    await pcLoad(book);
    pcRender(book);
  } catch (e) { showToast(e.message, 'error'); }
}

// ===================== EXPORT =====================
function pcExport(book) {
  if (typeof XLSX === 'undefined') return showToast('Modul Excel belum siap, coba lagi sebentar.', 'error');
  const { rows } = pcFiltered(book);
  if (!rows.length) return showToast('Tidak ada data untuk diekspor.', 'error');
  const data = rows.map((r, i) => (book === 'fin' ? {
    No: i + 1, Status: r.status, Tanggal: r.tanggal, 'No Surat': r.no_surat, 'Akun Biaya': r.akun_biaya, Aktivitas: r.aktivitas, 'Supplier / Customer': r.supplier,
    Saldo: r.saldo, 'Dana Reload (Debit)': r.dana_reload, 'Pengajuan BOP (Kredit)': r.pengajuan_bop, 'Nilai BOP (Kredit)': r.nilai_bop, 'Nilai Rembes': r.nilai_rembes,
    'Rembes / Refund': r.rembes_refund, Sisa: r.sisa, User: r.user_nama, Kendaraan: r.kendaraan, 'No Kendaraan': r.no_kendaraan, 'Tgl Rembes / Refund': r.tgl_rembes || '',
  } : {
    No: i + 1, Status: r.status, Tanggal: r.tanggal, 'No Surat': r.no_surat, 'Akun Biaya': r.akun_biaya, Aktivitas: r.aktivitas, WO: r.wo, Supplier: r.supplier,
    'Dana Reload (Debit)': r.reload, 'Pembelian (Kredit)': r.pembelian, Saldo: r.saldo, User: r.user_nama,
  }));
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, XLSX.utils.json_to_sheet(data), book === 'fin' ? 'Petty Cash' : 'Petty Cash Purchasing');
  XLSX.writeFile(wb, `${book === 'fin' ? 'Petty_Cash' : 'Petty_Cash_Purchasing'}_${new Date().toISOString().slice(0, 10)}.xlsx`);
}
function pcExportPivot(book) {
  if (typeof XLSX === 'undefined') return showToast('Modul Excel belum siap, coba lagi sebentar.', 'error');
  const wb = XLSX.utils.table_to_book(document.getElementById(`pc-${book}-pivot`), { sheet: 'Pivot' });
  XLSX.writeFile(wb, `Pivot_${book === 'fin' ? 'Petty_Cash' : 'Petty_Cash_Purchasing'}_${new Date().toISOString().slice(0, 10)}.xlsx`);
}
