# Purchasing Cloud (PHP + MariaDB)

Replika Dashboard Purchasing Request, WO Tracking & Perpajakan PPN.
Dibangun dengan **PHP native (PDO) + MariaDB** — tanpa Composer, tanpa
build step — supaya bisa langsung di-upload ke hosting cPanel biasa
manapun.

---

## 1. Yang berubah dari versi sebelumnya (HTML/localStorage)

| | Versi lama | Versi ini |
|---|---|---|
| Penyimpanan data | `localStorage` browser (tidak sinkron antar user/device) | MariaDB (server, sinkron real-time untuk semua user) |
| Login | Form login tapi password tidak divalidasi | Autentikasi sungguhan (`password_hash`/`password_verify`), session PHP |
| Kalkulasi PPN/Total/P&L | Dihitung di browser (bisa dimanipulasi user) | Dihitung ulang di server, tidak bisa dimanipulasi dari console browser |
| Akses data | Semua orang otomatis "admin" | Role `admin` / `user`, aksi sensitif (hapus master, hapus user) dibatasi admin |
| Keamanan | Rawan XSS (`innerHTML` tanpa escape) | Semua output di-escape, semua query pakai prepared statement |

---

## 2. Kebutuhan Hosting

- PHP **7.4 atau lebih baru** (idealnya PHP 8.1+) dengan ekstensi `pdo_mysql` (hampir selalu aktif secara default)
- MariaDB atau MySQL 5.7+
- Web server Apache (disarankan, karena `.htaccess` disertakan) — Nginx juga bisa tapi perlu konfigurasi manual setara
- **Tidak butuh** Composer, SSH, atau akses terminal. Cukup File Manager / FTP + phpMyAdmin, seperti hosting cPanel pada umumnya.

---

## 3. Langkah Instalasi

### A. Buat Database
1. Di cPanel, buka **MySQL Databases**, buat database baru (mis. `purchasing_cloud`) dan user baru dengan password kuat, lalu berikan **All Privileges** pada database tersebut ke user itu.
2. Buka **phpMyAdmin**, pilih database yang baru dibuat, buka tab **Import**, lalu import file berikut **berurutan** (klik **Go** tiap file):
   1. `database/schema.sql`
   2. `database/migration_gudang_produksi.sql`
   3. `database/migration_sync_live.sql`
   4. `database/migration_security_roles.sql`
3. File `migration_roles_and_approval.sql` dan `migration_finance_module.sql` hanya untuk upgrade database versi lama, tidak perlu untuk instalasi baru.

> **Database yang sudah live:** jalankan `database/migration_sync_live.sql` lalu `database/migration_security_roles.sql` (masing-masing sekali, **sebelum** upload file PHP versi baru). File ini aman: hanya membuat tabel/kolom yang belum ada (`IF NOT EXISTS`), tidak mengubah atau menghapus data. Butuh MariaDB (XAMPP & hosting cPanel umumnya sudah MariaDB).

### B. Upload File
1. Upload **seluruh isi folder ini** (bukan foldernya sendiri, tapi isinya) ke `public_html` (atau subfolder/subdomain pilihan Anda) via File Manager cPanel atau FTP.
2. Pastikan struktur di hosting persis seperti ini:
   ```
   public_html/
     api/
     assets/
     config/
     database/
     includes/
     index.php
     login.php
     logout.php
     .htaccess
   ```

### C. Konfigurasi Database
Buka `config/database.php`, edit 4 baris berikut sesuai data dari langkah A:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'namadb_purchasing_cloud');   // nama database Anda (biasanya diawali nama akun cPanel)
define('DB_USER', 'namadb_useranda');           // username database Anda
define('DB_PASS', 'password_database_anda');
```
Juga ganti `APP_SECRET_KEY` dengan string acak (boleh generate di https://randomkeygen.com/, ambil salah satu "CodeIgniter Encryption Keys").

### D. Selesai — Login
Buka `https://domainanda.com/login.php`.

**Akun default:**
- Username: `admin`
- Password: `admin123`

**⚠️ WAJIB langsung ganti password ini** setelah login pertama — selama masih memakai password default, aplikasi menampilkan peringatan merah di atas halaman (menu Administrator → Master User & Divisi → Edit akun `admin` → isi password baru). Juga bisa hapus 2 akun contoh lain (`abdus.somad`, `budi`) atau edit sesuai nama tim Anda.

---

### E. Cek Instalasi (setelah install / update)
Buka `http://localhost/<folder-aplikasi>/cek_instalasi.php` dari komputer server. Halaman ini memeriksa:
- versi PHP & ekstensi,
- file yang masih versi lama, tidak ada, atau tercampur (termasuk zip yang terekstrak ke subfolder),
- koneksi database,
- tabel & kolom yang belum dimigrasi.

Setiap masalah disertai cara memperbaikinya. Halaman ini hanya bisa dibuka dari localhost dan tidak mengubah data apapun.

---

## 4. Menambahkan User Tim

Setiap orang yang perlu login sebaiknya punya akunnya sendiri (bukan share 1 akun admin), supaya:
- Riwayat siapa mengisi/mengubah apa tercatat di `activity_log`
- Bisa dinonaktifkan individual kalau ada yang resign, tanpa mengganggu yang lain

Cara tambah: Menu **Master Directory** → **Master User & Divisi** → **+ Tambah**. Isi username (untuk login), nama lengkap, divisi, role, dan password awal.

**Role bawaan (bisa ditambah/diubah sendiri lewat menu Administrator → Role Management, tanpa perlu edit kode):**
| Role | Modul default | Keterangan |
|---|---|---|
| `admin` | Semua + menu Administrator | Akses penuh (role sistem, tidak bisa dihapus) — kelola user, role, import data |
| `manager_purchasing` | Semua modul | Approval final PR (tahap ke-3 alur approval) |
| `staff_purchasing` | Purchasing, Gudang | Staff purchasing |
| `staff_gudang` | Gudang (ubah), WO/Seal/PR (lihat) | Staff gudang |
| `leader` | Purchasing, Gudang | Pengecekan PR (tahap ke-2 alur approval) |
| `buyer` | Purchasing, Gudang | Membuat PR (tahap ke-1 alur approval) |
| `user` | Purchase Request | Staff biasa / pemohon PR (role sistem, default untuk akun baru) |

### Hak Akses per Menu (mirip AWS IAM)

Buka **Administrator → Role Management → + Tambah / Edit role**. Di bagian **Hak Akses Menu**, tiap modul punya daftar menu. Centang per menu:

- **Lihat**: menu tampil dan datanya bisa dibaca. Tombol tambah, edit, dan hapus disembunyikan.
- **Ubah**: boleh tambah, edit, hapus, dan proses. Otomatis ikut mencentang Lihat.
- Pintasan: **Lihat semua / Ubah semua** per modul, serta **Semua Lihat / Semua Ubah / Kosongkan** untuk seluruh menu.

| Modul | Menu |
|---|---|
| Purchasing | Purchase Request (PR), Transportasi |
| Produksi | WO & Budget, Seal CNC |
| Master Data | Customer, Supplier, Master Directory |
| Gudang & Produksi | Stok Material, Incoming Goods, Receiving Goods, Produksi & BOM, Riwayat Pergerakan |
| Finance | Finance Dashboard, Cash Flow, AR, AP, Dana Talangan |
| MTC Produksi | Dashboard MTC, Modul Divisi Produksi, Master Data MTC |

Contoh role **Staff Gudang** (sudah dibuat otomatis oleh migrasi): Gudang & Produksi = Ubah semua; WO & Budget, Seal CNC, Purchase Request = Lihat.

Aturannya:
- Menu yang tidak dicentang **disembunyikan**, dan **diblokir juga di server** (API membalas 403), jadi tidak bisa dibobol lewat console browser.
- Role yang dicentang **Akses Admin Penuh** otomatis boleh semua menu + menu Administrator.
- Data referensi (daftar Customer, Supplier, Product, Buyer, Karyawan, WO) tetap bisa **dibaca** semua user untuk mengisi dropdown form. Menambah atau mengubahnya butuh izin **Ubah** di menu terkait.
- Perubahan role/status user langsung berlaku di request berikutnya. User yang dinonaktifkan langsung ter-logout.
- Role baru yang belum dicentang apapun hanya bisa melihat Dashboard & Akun Saya (aman secara default).

### Akses Data Sensitif (Nilai PO, Profit/Loss, Margin)

Di **Administrator → Role Management → Edit Role** ada bagian **Akses Data Sensitif** dengan
centang **"Lihat Nilai PO, Profit/Loss & Margin"**. Role TANPA centang ini:

- Tabel **WO & Budget**: kolom *Total Nilai Jual (WO)* dan *Profit & Loss (P/L)* tidak tampil.
- Form **Edit WO**: bagian harga jual / DPP / PPN / Total Nilai Jual diganti keterangan "disembunyikan".
  User tetap bisa menyimpan WO (budget, item, status) — nilai jual yang sudah tersimpan tidak berubah.
- **Print WO**: tabel Perhitungan Nilai Jual & baris PROFIT / LOSS tidak dicetak.
- **Dashboard MTC**: kolom *Total PO*, kartu *Total Nilai PO Customer* & *Estimasi Margin* tidak tampil;
  Export Excel MTC tanpa kolom Nilai PO / Margin / Margin %.

Nilai tersebut **tidak dikirim server** ke browser (bukan sekadar disembunyikan di layar), jadi
tidak bisa diintip lewat Inspect Element. Admin selalu bisa melihat. Saat update, jalankan ulang
`database/migration_security_roles.sql` — Manager Purchasing otomatis diberi izin ini; role lain
(Staff, Leader, dll.) defaultnya **tidak** bisa melihat sampai Admin mencentangnya.
Catatan: menu Finance (AR, Cash Flow, Finance Dashboard) tetap menampilkan nilai invoice/penjualan
bagi role yang punya akses menu Finance.

### AR (Invoice): Centang WO yang masuk invoice

1 PO customer bisa berisi beberapa WO, jadi di form **Tambah/Edit Record AR** ada kotak
**"WO yang masuk Invoice ini"**: semua WO milik customer tampil, tinggal **centang** WO-nya.

- Pilih **No PO** untuk menandai (warna oranye) WO di PO tsb, lalu klik **"Centang semua WO di PO ini"**.
- Ada pencarian, "Centang semua yang tampil" & "Kosongkan". WO yang sudah punya invoice diberi tanda No Invoice-nya.
- Record baru: Penjualan (DPP), PPN, PPh23 & Deskripsi terisi otomatis dari WO yang dicentang
  (tombol **Isi nilai dari WO** untuk mengisi ulang saat edit).
- Tabel WO & Budget kolom **Status Invoice** menampilkan status + No Invoice-nya.

Saat update, import `database/migration_ar_multi_wo.sql` (aman dijalankan ulang; data AR lama ikut dipindahkan).

### Surat Jalan (SJ) - menu Finance

Menu **Finance → Surat Jalan**: buat SJ untuk satu atau beberapa WO sekaligus (centang WO-nya).

- No SJ otomatis `SJ-2026/001` (tombol **Auto**, bisa diubah). Status: Delivery, Done, Hold, Warranty, Cancel.
- No PO, Project & Total Nilai WO terisi otomatis dari WO yang dicentang; Nomor Invoice otomatis dari AR
  kalau WO sudah di-invoice (bisa diubah).
- Cetak SJ (tombol printer), Export Excel, filter status / customer / tanggal.
- Status SJ terbaru tampil di tabel **WO & Budget** (kolom *Status Surat Jalan*) dan kolom
  **Surat Jalan** di Dashboard MTC.
- Hak akses: centang menu **Surat Jalan (SJ)** di Role Management (role lama dengan akses modul Finance otomatis dapat).

Saat update, import `database/migration_surat_jalan.sql` (aman dijalankan ulang).

### Tabel WO: Nilai DPP, Discount, PPN & rumus Profit/Loss

Tabel **WO & Budget** menampilkan **Nilai DPP** (Qty × Harga Satuan), **Discount**, **PPN** dan
**Total Nilai Jual (WO)** (khusus role dengan izin Lihat Nilai PO).

**Profit & Loss = (Nilai DPP − Discount) − Total Produksi** (semua aktual: produksi/MTC, pembelian PR,
Seal CNC, transportasi, lain-lain). PPN tidak ikut dihitung. Dashboard MTC (Total Nilai PO & Estimasi
Margin) juga memakai DPP setelah diskon, tanpa PPN.

### Import Excel AR, AP & Surat Jalan

Tombol **Import Excel** di menu **Finance → AR**, **AP** dan **Surat Jalan** (juga tersedia di
Administrator → Import Data Excel): 1) Download Template, 2) isi di Excel, 3) Upload & Import.

- Template: `Template_Import_AR_Piutang.xlsx`, `Template_Import_AP_Hutang.xlsx`, `Template_Import_Surat_Jalan.xlsx`
  (sheet "Petunjuk" berisi aturan tiap kolom; kolom hijau tua wajib).
- AR: No WO boleh beberapa (pisahkan koma) dan langsung terhubung ke WO (Status Invoice di tabel WO).
  PPN, PPN 030, sisa piutang & jatuh tempo dihitung otomatis dengan rumus yang sama seperti form.
- AP: PPN & PPh23 (2%) dihitung otomatis. Surat Jalan: No WO wajib, status DELIVERY/DONE/HOLD/WARRANTY/CANCEL.
- Aman: hanya role dengan izin **Ubah** di menu terkait (atau Admin) yang bisa import; No Invoice / No SJ yang
  sudah ada dilewati (tidak dobel / ditimpa); Customer, Supplier & No WO harus sudah terdaftar; baris yang salah
  dilaporkan per baris tanpa membatalkan baris lain; file maks 10 MB, hanya .xlsx; dilindungi token CSRF.

### Approval PR: Supervisor → Manager Produksi (+ approval massal)

Alur PR: **Buyer/User buat PR → Supervisor (tahap 1) → Manager Produksi (tahap 2 / final)**.

- Yang boleh approve diatur di **Role Management → Edit Role → Akses Data Sensitif**:
  centang **Approval PR Tahap 1 (Supervisor)** dan/atau **Approval PR Tahap 2 / Final (Manager Produksi)**.
  Approver cukup punya akses **Lihat** menu PR. Admin selalu bisa approve.
- `migration_security_roles.sql` membuat role **Supervisor** & **Manager Produksi** (kalau belum ada) beserta
  izin approval-nya. Leader & Manager Purchasing tidak lagi approve (bisa diberi lagi lewat centang di atas).
- **Approval massal**: di tabel PR ada bar *Approval Massal* + centang per baris untuk PR yang menunggu Anda.
  Tombol **Pilih Semua**, **Setujui Terpilih**, **Tolak Terpilih**. Filter *Status Approval → Menunggu Approval Saya*.
  1 klik = 1 tahap (PR yang disetujui Supervisor tetap harus disetujui Manager Produksi).

### Atur Kolom Tabel

Setiap tabel punya tombol **Atur Kolom** (kanan atas tabel): centang kolom yang mau ditampilkan supaya
tabel tidak terlalu panjang ke kanan. Default semua kolom tampil; tombol **Tampilkan Semua** untuk kembali.
Pilihan tersimpan di browser masing-masing user. Tabel PR kini juga punya kolom **Deskripsi**.

### Format Rupiah

Semua nilai uang tampil dalam format Rupiah (`Rp 12.500.000`, dibulatkan ke rupiah penuh di tampilan;
nilai asli di database tetap utuh). Kolom isian uang di form (harga, diskon, budget, penjualan, pembelian,
terbayar, nominal, dll.) otomatis diberi pemisah ribuan saat diketik: `12.500.000`, desimal pakai koma (`12.500,5`).

### Tampilan Lebar & Print Seal CNC per WO

- Seluruh halaman memakai **lebar penuh layar** (tabel lebar lebih banyak kolom terlihat tanpa digeser).
- **Seal CNC → Print per WO**: klik ikon printer di baris item (mencetak SEMUA item Seal milik WO tsb),
  atau pilih *No WO* di filter lalu klik tombol **Print per WO**. Dokumen A4 berisi info WO, rincian item,
  total qty & nilai, dan kolom tanda tangan.

### Riwayat / Log Aplikasi & Aturan Hapus Data

- **Tabel PR**: di bawah badge Approval cukup tampil approval terakhir, mis. *Approve by Manager* + tanggal-jam.
- **Administrator → Riwayat / Log Aplikasi**: semua aktivitas tercatat otomatis (buat, ubah, approve/tolak,
  hapus, import, terima barang, login, dll.) lengkap dengan waktu, user, modul, dan **nomor dokumen**
  (No PR, No WO, No Invoice, No SJ, nama customer/supplier, ...). Bisa dicari per nomor, difilter per modul /
  aksi / user / tanggal, dan diexport ke Excel. Log hanya bisa dilihat Admin dan tidak bisa diubah / dihapus.
  Data yang dihapus tetap tercatat nomornya di log.
- **Hapus data hanya untuk Admin**: tombol hapus (PR, WO, Seal, Transport, AR, AP, SJ, master data, stok, dll.)
  disembunyikan untuk user non-admin dan server menolak permintaan hapus dari non-admin. User yang perlu
  menghapus data wajib menghubungi Admin dengan persetujuan atasannya.

### Freeze Kolom Tabel

Saat tabel digeser ke kanan, kolom kiri tetap diam: PR (sampai No PR), Transportasi / WO & Budget / Seal CNC
(sampai No. WO), Cash Flow (sampai Kode), AR (sampai Customer), Dashboard MTC (sampai Customer & No PO).
Lebar & posisi dihitung otomatis (ikut menyesuaikan kalau ada kolom yang disembunyikan lewat Atur Kolom).

### Alur Isi PR seperti ERP (Pembuat vs Staff Purchasing)

- **User / Peminta** otomatis = akun yang login & membuat PR (tidak bisa dipilih), Divisi ikut akun tsb.
- **Pembuat PR** hanya mengisi data barang: No Item, Nama Produk, Type, Dimensi, Brand, Qty, Satuan (+ Kategori,
  Tanggal, WO, Atasan/Manager). Bagian Harga s/d Deskripsi terkunci.
- **Staff Purchasing** (izin *Proses PR* di Role Management → Akses Data Sensitif) mengisi Harga, PPN, No PO,
  No Invoice, Supplier, Tanggal Beli/Datang, Penerima, Status, Buyer, Lampiran & Deskripsi — tetapi tidak bisa
  mengubah data barang isian pembuat.
- Selain pembuat PR, Staff Purchasing, dan Admin tidak bisa membuka Edit PR. Aturan ditegakkan juga di server.
- Purchasing mengisi harga/PO/status **tidak** mereset approval; pembuat yang mengubah data barang setelah
  disetujui Supervisor → PR dikirim ulang untuk approval.
- Jalankan ulang `database/migration_security_roles.sql`: izin *Proses PR* otomatis diberikan ke Staff Purchasing,
  Buyer & Manager Purchasing.

### Akun Saya

Semua user (role apapun) punya tombol **Akun Saya** di kanan atas untuk:
- melihat profil & daftar hak akses menunya sendiri
- **mengganti password sendiri** (wajib isi password lama)

Detail hak akses tiap role di alur approval PR ada di bagian **8b** di bawah. Untuk menambah role baru di luar daftar ini (misal "Supervisor Gudang"), buka menu Role Management — tidak perlu bantuan saya lagi untuk itu.

Perlu diingat: role `buyer` di sini (akun login) **berbeda** dari **Master Buyer** (daftar nama di tab Master Directory yang dipakai untuk dropdown "Buyer" di form PR). Keduanya belum saling terhubung otomatis.

---

### Pencarian, Filter & Urutkan di Semua Tabel

Setiap tabel punya panel filter di atasnya:
- **Pencarian**: ketik beberapa kata sekaligus, semua kata harus cocok.
- **Dropdown filter** sesuai tabelnya, misalnya Status, Customer, Supplier, No WO, Progress, Kategori, dan **rentang Tanggal Dari–Sampai**.
- **Urutkan**: misalnya Tanggal Terbaru/Terlama, Nilai/Total Terbesar, Jatuh Tempo Terdekat, atau **Status (dikelompokkan)** supaya baris dengan status sama berkumpul.
- **Reset** mengembalikan semua filter & urutan ke awal. Teks "Menampilkan X dari Y data" menunjukkan hasil filter.
- Alternatif cepat: klik judul kolom untuk sortir naik ▲ / turun ▼.
- Daftar Product, Buyer, Karyawan, Mesin, Tarif, User, dan Role punya kotak cari + tombol A-Z.

**Pagination:** setiap tabel hanya menampilkan 10 baris per halaman (bisa diganti ke 25 / 50 / 100 / Semua lewat pilihan "Tampilkan" di bawah tabel; pilihan diingat browser). Halaman 1 berisi data terbaru. Pencarian, filter, urutan, total, grafik dan Export Excel tetap memakai **semua** data. Ini membuat tabel dengan ribuan baris tetap cepat dibuka (uji 5.000 PR: dari ±9 detik menjadi <0,1 detik).

Menambah pilihan urutan: edit `TABLE_SORTS` di `assets/js/app.js`. Menambah dropdown filter: edit `TABLE_FILTERS` di file yang sama.

---

### Item Pekerjaan WO diisi dari MTC

Item Pekerjaan (mis. ROD, MAN POWER COST) diisi di **MTC Produksi → Modul Divisi Produksi → Catat Biaya Divisi**: pilih item yang sudah ada atau ketik item baru. Item baru otomatis dibuat di WO dan muncul di form **Edit WO**, dengan **Aktual** = total rinciannya (terkunci, bertanda 🔗 MTC). Di Edit WO cukup isi **Budget**-nya. Nama item dari MTC tidak bisa diganti atau dihapus dari form WO; kalau baris itu terhapus, akan otomatis dibuat ulang.

- **Aktual Produksi** WO = jumlah Aktual semua Item Pekerjaan. Angka ini ikut dipakai di Total Produksi, P/L, dan Status Budget.
- Angka diperbarui setiap kali record MTC ditambah, diedit, atau dihapus, dan setiap kali WO disimpan.
- Item yang belum punya rincian MTC tetap bisa diisi manual.
- Penghubung antara item WO dan MTC adalah **nama item** (huruf besar/kecil tidak berpengaruh). Pakai nama yang sama untuk item yang sama.

---

## 5. Struktur Kode (untuk referensi / pengembangan lanjutan)

```
config/database.php     - Satu-satunya file yang perlu diedit saat instalasi
database/schema.sql     - Skema tabel + data contoh
includes/db.php         - Koneksi PDO (singleton, prepared statements)
includes/auth.php       - Login/logout/session, role-based access
includes/helpers.php    - Fungsi bantu (response JSON, sanitasi, log aktivitas)
api/auth.php            - Endpoint login/logout/cek sesi
api/customers.php       - CRUD Customer
api/suppliers.php       - CRUD Supplier
api/master.php          - CRUD Master Product/Buyer/User (?type=products|buyers|users)
api/roles.php           - CRUD Role Management (dinamis, dikelola admin lewat UI)
api/work_orders.php     - CRUD Work Order (biaya + nilai jual) + kalkulasi otomatis (aktual pembelian, P&L, status)
api/pr_items.php        - CRUD Purchasing Request + kalkulasi PPN/DPP/Total di server + alur approval (?action=leader_check|manager_approve|resubmit)
api/account_receivable.php - CRUD AR (Piutang) + auto-fill dari WO + kalkulasi sisa piutang
api/account_payable.php    - CRUD AP (Hutang) + kalkulasi sisa hutang
api/cashflow.php           - GET gabungan AR+AP+manual (Cash Flow) + CRUD transaksi manual
api/dana_talangan.php      - CRUD Dana Talangan + rekonsiliasi pelunasan otomatis
includes/cashflow.php      - Helper get_combined_cashflow() dipakai bersama api/cashflow.php & api/dana_talangan.php
api/seal_items.php      - CRUD data Seal CNC
api/transport_items.php - CRUD data Transportasi
login.php / logout.php  - Halaman & proses autentikasi
index.php               - Shell UI utama (7 tab/menu)
assets/js/app.js        - Seluruh logic frontend (fetch ke api/*.php)
```

Semua endpoint di `api/` mengembalikan format JSON konsisten:
```json
{ "success": true, "message": "...", "data": { ... } }
{ "success": false, "message": "..." }
```

---

## 6. Yang Disederhanakan dari Versi Asli (perlu Anda tahu)

- **Export/Template Excel**: tetap jalan di sisi browser (SheetJS), sama seperti sebelumnya.
- **Bulk delete / checkbox pilih banyak baris**: belum diimplementasikan di versi ini (versi asli punya tombol ini tapi belum berfungsi penuh). Bisa ditambahkan kalau dibutuhkan.

> **Update:** fitur "Tambah Item Barang" (multi-item dalam satu form PR) sudah dikembalikan — lihat bagian **8c** di bawah.

---

## 7. Keamanan yang Sudah Diterapkan

- Semua query database pakai **prepared statement** (PDO) — aman dari SQL Injection
- Semua output ke HTML di-**escape** (`htmlspecialchars`) — aman dari XSS
- Password disimpan dengan **`password_hash()`** (bcrypt), tidak pernah plain text
- Session cookie: `HttpOnly`, `SameSite=Lax`, otomatis `Secure` kalau diakses via HTTPS
- Kalkulasi uang (PPN, DPP, Total, Profit/Loss) dihitung **di server**, bukan percaya angka dari browser
- Role-based access: hapus data master & user hanya bisa oleh role `admin`
- **Hak akses per menu (Lihat/Ubah)** per role, dicek di server di setiap endpoint API (lihat bagian 4)
- **Token CSRF** wajib untuk semua request yang mengubah data (situs lain tidak bisa menumpang sesi login)
- **Anti brute-force login**: 5x salah password (per username + IP) atau 20x dari 1 IP → dikunci 15 menit (tabel `login_attempts`)
- **Auto logout** setelah 2 jam tidak aktif; data user & hak akses dibaca ulang dari database setiap request
- **Kebijakan password**: minimal 8 karakter, harus ada huruf & angka, tidak boleh password umum / sama dengan username
- Error server tidak menampilkan detail teknis (SQL, path file) ke browser — dicatat ke error log server
- Header keamanan (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, HSTS di HTTPS) dari PHP & `.htaccess`
- File konfigurasi (`config/`), skema SQL (`database/`), source internal (`includes/`), file tersembunyi, serta file `.sql/.md/.zip/.bak` diblokir akses langsung lewat `.htaccess`

Pengaturan di atas bisa diubah tanpa edit kode inti dengan menambah `define(...)` di `config/database.php`, contoh:
```php
define('SESSION_IDLE_TIMEOUT', 4 * 60 * 60); // auto logout 4 jam
define('LOGIN_MAX_FAILS_PER_USER', 5);
define('LOGIN_LOCK_MINUTES', 15);
define('PASSWORD_MIN_LENGTH', 8);
```

> **Setelah SSL (HTTPS) terpasang di hosting**, buka `.htaccess` dan aktifkan 2 baris "Paksa HTTPS".

## 8b. Update Log — Role Management (UI) + Alur Approval PR

Dua fitur besar ditambahkan setelah rilis awal:

**1. Role Management lewat UI** — admin sekarang bisa buat/edit/hapus role sendiri di menu **Master Directory → Role Management**, tanpa perlu edit kode. Tinggal ketik "Nama Role", kode teknisnya dibuat otomatis. Ada centang "Akses Admin Penuh" kalau role itu perlu setara admin (boleh hapus data master/user/role lain).

**2. Alur Approval PR** — setiap PR baru sekarang melalui 3 tahap:

| Tahap | Siapa | Aksi |
|---|---|---|
| 1. Dibuat | Siapapun yang login (biasanya role **Buyer**) | Isi form PR seperti biasa → otomatis berstatus **"Menunggu Leader"** |
| 2. Dicek | Role **Leader** (atau Admin) | Klik tombol **Cek** di baris PR pada tabel Dashboard → pilih **Setujui** (lanjut ke Manager) atau **Tolak** (isi catatan alasan) |
| 3. Approve Final | Role **Manager Purchasing** (atau Admin) | Klik tombol **Approve** → pilih **Setujui (Final)** atau **Tolak** |

Status approval ditampilkan sebagai badge di kolom **Approval** pada tabel PR, dan bisa difilter lewat dropdown **Status Approval** di bagian filter dashboard.

**Aturan tambahan yang otomatis berlaku:**
- PR yang **ditolak** bisa dikirim ulang (tombol **Kirim Ulang**) oleh siapapun — akan kembali ke antrian "Menunggu Leader".
- Kalau PR yang **sudah lewat tahap Leader** (sedang di tahap Manager, sudah Disetujui, atau sudah Ditolak) diedit ulang oleh user biasa, sistem **otomatis mengirim ulang PR itu ke antrian approval dari awal** — supaya tidak ada celah mengubah harga/qty diam-diam setelah disetujui. Admin dikecualikan dari aturan ini (edit oleh admin tidak memicu reset).
- Role apapun boleh **membuat** PR (tidak dibatasi khusus Buyer) — kalau Anda mau pembuatan PR dibatasi khusus akun ber-role Buyer saja, beri tahu saya, ini bisa ditambahkan.
- Siapapun dengan **Akses Admin Penuh** bisa melakukan aksi Cek maupun Approve di tahap manapun (admin punya wewenang override).

### Cara migrasi (database yang sudah online & sudah ada datanya)

**JANGAN import ulang `database/schema.sql`** — itu akan menghapus data yang sudah ada. Lakukan ini saja:

**A. Jalankan 1 file migrasi** — buka phpMyAdmin → pilih database Anda → tab **SQL** → buka file `database/migration_roles_and_approval.sql` dari paket ini, copy seluruh isinya, paste, lalu **Go**. File ini aman dijalankan di database yang sudah berisi data (tidak menghapus apapun), dan sudah mencakup migrasi role dari update sebelumnya sekaligus kolom approval yang baru.

> Kalau Anda sudah pernah menjalankan migrasi role di update sebelumnya, bagian `ALTER TABLE ... ADD CONSTRAINT fk_users_role` di file ini akan menampilkan error "duplicate key name" saat dijalankan ulang — itu **normal**, artinya bagian itu memang sudah terpasang. Lanjutkan saja menjalankan sisa query di bawahnya (jalankan per-blok kalau phpMyAdmin berhenti di error itu).

**B. Upload ulang file-file berikut** (timpa yang lama), lewat File Manager/FTP:
- `api/master.php`
- `api/pr_items.php`
- `api/roles.php` ← **file baru**, belum ada di instalasi lama Anda
- `includes/auth.php`
- `index.php`
- `assets/js/app.js`

**JANGAN upload ulang `config/database.php`** (akan menghapus kredensial database Anda yang sudah diisi).

**C. Wajib: minta semua orang logout lalu login lagi** — terutama akun admin. Ini penting karena sistem permission sekarang membaca status "akses admin" langsung dari sesi login; sesi yang sudah aktif dari sebelum update ini tidak akan otomatis ter-update sampai login ulang.

**D. Assign role Leader / Manager Purchasing / Buyer ke orang yang tepat** — lewat menu Master Directory → Master User & Divisi → Edit user → pilih Role yang sesuai. Kalau rolenya belum ada di daftar, buat dulu lewat Role Management (lihat poin 1 di atas) — tapi role `leader`, `manager_purchasing`, dan `buyer` seharusnya sudah otomatis tersedia dari migrasi di atas.

Setelah semua langkah selesai, hard refresh browser (Ctrl+F5).

## 8c. Update Log — Form PR Multi-Item Dikembalikan

Form "+ PR Baru" sekarang punya tombol **"+ Tambah Item Barang"** lagi (seperti versi HTML asli) — bisa input banyak barang sekaligus dalam satu No. PR, masing-masing dengan Product/Qty/Harga/PPN/Supplier/Status sendiri-sendiri. Klik **Hapus Item** untuk membuang salah satu baris item (minimal harus tersisa 1). Mode **Edit** tetap seperti biasa (1 item per edit).

Saat disimpan, tiap item dikirim sebagai record terpisah ke server satu per satu. Kalau salah satu item gagal tersimpan (misalnya No. Item bentrok), item lain yang valid tetap tersimpan dan aplikasi memberi tahu item mana yang gagal beserta alasannya, supaya Anda tinggal perbaiki item itu saja.

**Ini murni perubahan tampilan/JavaScript** — tidak ada perubahan skema database maupun API baru, jadi **tidak perlu migrasi SQL apapun** untuk update ini.

**File yang perlu diupload ulang (timpa):**
- `index.php`
- `assets/js/app.js`

Setelah upload, hard refresh browser (Ctrl+F5).

## 8d. Update Log — Modul Finance Terintegrasi (Cash Flow, AR, AP, Dana Talangan)

Aplikasi sekarang bernama **PANCA PUTRA MADANI** dan menggabungkan Purchasing + Finance jadi satu sistem. WO (Work Order) sekarang punya **dua sisi dalam satu data**: sisi biaya (dari Purchasing, sudah ada sebelumnya) dan sisi nilai jual/tagihan ke customer (baru, dari Finance) — supaya Profit/Loss per WO dihitung dari angka riil, bukan estimasi manual.

**5 menu baru** (di ujung kanan nav bar, dipisah garis vertikal):
| Menu | Fungsi |
|---|---|
| Finance Dashboard | KPI saldo kas, sisa piutang/hutang, chart tren cashflow, aging piutang, WO pipeline |
| Cash Flow | Mutasi kas — gabungan otomatis dari AR/AP yang sudah dibayar + transaksi manual (beban, pendapatan, dst) |
| AR (Piutang) | Invoice ke customer, bisa auto-isi dari WO, hitung Due Date otomatis dari TOP |
| AP (Hutang) | Invoice dari supplier, sama seperti AR tapi sisi hutang |
| Dana Talangan | Pinjaman operasional, pelunasan dicocokkan otomatis dari Cash Flow |

Form **Tambah/Edit WO** sekarang juga punya bagian "Nilai Jual ke Customer" (Qty, Harga, Diskon, PPN, PPh23, PPh Lain) di atas bagian Budget & Biaya Produksi yang sudah ada.

### Cara migrasi (database yang sudah online & sudah ada datanya)

**JANGAN import ulang `database/schema.sql`.** Cukup:

**A. Jalankan file migrasi** `database/migration_finance_module.sql` di phpMyAdmin (tab SQL, paste seluruh isi, Go). File ini:
- Menambah kolom nilai jual ke tabel `work_orders` yang sudah ada (data WO lama Anda **tidak hilang** — sudah diuji langsung, data lama 100% tetap utuh setelah migrasi)
- Membuat 4 tabel baru: `account_receivable`, `account_payable`, `dana_talangan`, `manual_cashflow`
- **Tidak** menyertakan data contoh apapun — supaya tidak tercampur dengan data Anda yang sungguhan

**B. Upload ulang seluruh isi folder** dari paket ini ke hosting (banyak file berubah/baru untuk fitur ini) — **KECUALI** `config/database.php` (jangan ditimpa, itu sudah berisi kredensial database Anda).

**C. Hard refresh browser** (Ctrl+F5) setelah upload.

Tidak perlu logout/login ulang untuk update ini (berbeda dari update Role Management sebelumnya) — tidak ada perubahan pada sistem sesi/permission.

## 8e. Update Log — Modul Gudang & Produksi (Stok Material, Produksi & BOM, Riwayat Pergerakan)

**3 menu baru** di section level-1 **GUDANG & PRODUKSI** (nav gelap, di antara PURCHASING dan FINANCE):

| Menu | Fungsi |
|---|---|
| Stok Material | Master material gudang: SKU, kategori, satuan, harga, stok minimum (alert), lokasi rak, barcode. Saldo stok (`stok_qty`) **hanya berubah lewat Riwayat Pergerakan**, tidak bisa diedit manual dari form ini — supaya semua perubahan saldo selalu bisa ditelusuri asalnya. |
| Produksi & BOM | Progress panel produksi per WO, dengan Bill of Materials (BOM) — daftar material & kebutuhan qty per unit produk. Tombol **konsumsi** (ikon panah) mencatat sisa kebutuhan BOM sebagai pengurangan stok Gudang sekaligus. |
| Riwayat Pergerakan | Log semua mutasi stok (IN/OUT/ADJUSTMENT), dari sumber PEMBELIAN/PRODUKSI/MANUAL/RETUR/OPNAME. Bisa dibatalkan (saldo stok otomatis dikembalikan). |

**Tabel baru**: `inventory_items`, `inventory_movements`, `production_orders`, `production_bom_items`.
**Endpoint baru**: `api/inventory_items.php`, `api/inventory_movements.php`, `api/production_orders.php` (punya `?action=consume` untuk konsumsi BOM).

### Cara migrasi (database yang sudah online & sudah ada datanya)

**JANGAN import ulang `database/schema.sql`.** Cukup:

**A. Jalankan file migrasi** `database/migration_gudang_produksi.sql` di phpMyAdmin (tab SQL, paste seluruh isi, Go). File ini:
- Hanya membuat 4 tabel baru — **tidak** mengubah/menghapus tabel yang sudah ada, data lama Anda 100% aman
- Tidak menyertakan data contoh apapun

**B. Upload file-file berikut** (baru semua, tidak ada yang ditimpa kecuali 2 file di bawah):
- `api/inventory_items.php`, `api/inventory_movements.php`, `api/production_orders.php` ← **file baru**
- `index.php` ← **ditimpa** (nav & tab baru ditambahkan)
- `assets/js/app.js` ← **ditimpa** (logic frontend baru ditambahkan)

**JANGAN upload ulang `config/database.php`** (kredensial database Anda).

**C. Hard refresh browser** (Ctrl+F5) setelah upload. Tidak perlu logout/login ulang (tidak ada perubahan sesi/permission untuk update ini).

### Catatan pemakaian
- **Stok awal (opening balance)**: saat pertama kali menambah material baru, ada field "Stok Awal" untuk mengisi saldo pembuka. Setelahnya, semua perubahan wajib lewat Riwayat Pergerakan.
- **Hapus material**: dibatasi — material dengan saldo stok ≠ 0 tidak bisa dihapus (harus dinolkan dulu lewat pergerakan `ADJUSTMENT`), supaya nilai inventaris tidak hilang diam-diam.
- **Auto SKU**: form Tambah Material otomatis menyarankan SKU `MAT-000X`, boleh diedit manual.
- **Auto No. Produksi**: kalau field "No. Produksi" dikosongkan saat submit, server otomatis generate `PROD-000X`.
- **Link ke PR (pembelian masuk gudang)**: saat ini pencatatan stok masuk dari PR yang diterima **belum otomatis** — kolom `ref_pr_id` di `inventory_movements` sudah disiapkan untuk itu, tapi pemicunya (link tombol "Terima Barang" di PR ke pencatatan movement IN) belum dibuat. Beri tahu saya kalau Anda mau ini diotomatiskan di update berikutnya.

---

## 8f. Update Log — Approver PR Ditetapkan Admin

- Menu **Administrator → Approver PR**: Admin memilih **Approver 1 (Supervisor)** dan **Approver 2 (Manager)**.
  Baris **Default** berlaku untuk semua divisi; tambah baris per divisi bila approvernya berbeda.
- Divisi yang dipakai = divisi akun pembuat PR. Nama approver langsung tampil di form PR (bagian *Approval PR*).
- Jika approver ditetapkan, hanya user itu (dan Admin) yang bisa Cek/Approve tahap tsb.
- **PR baru wajib punya jenjang approver**: bila divisi pembuat belum punya Approver 1 & 2 (langsung atau lewat
  Default), user tidak bisa membuat PR dan diminta menghubungi tim IT / Admin (dicek juga di server).
  Admin tetap bisa membuat PR (dengan peringatan). PR lama tanpa approver tetap bisa di-approve oleh
  pemegang izin Approval PR di Role Management.
- Approver dihitung saat data dibaca, jadi PR yang masih menunggu ikut berubah bila Admin mengganti approver.
- Pilihan **Buyer** dihapus dari form PR (data buyer lama tetap tersimpan).
- Tabel `pr_approval_rules` dibuat otomatis oleh aplikasi — tidak perlu import SQL.

## 8g. Update Log — Pembayaran AR Bertahap (Partial)

- Form AR → **Status Pembayaran Customer**: tombol **+ Tambah Pembayaran** untuk tiap pembayaran
  (ke-1, ke-2, ke-3, ...), masing-masing dengan tanggal, jumlah & keterangan. Jumlah otomatis terisi sisa piutang.
- **Total Terbayar** & **Sisa Piutang** dihitung otomatis; status PENDING → PARTIAL → **TERBAYAR LUNAS** saat sisa Rp 0.
  Total pembayaran tidak boleh melebihi tagihan (dicek juga di server).
- **Cash Flow**: tiap pembayaran = 1 baris kas masuk di tanggal bayarnya. Sebelum lunas berstatus PARTIAL dan sisa
  piutang tetap tampil PENDING di due date; setelah lunas semua baris pembayaran berstatus TERBAYAR LUNAS.
  Hapus 1 baris pembayaran di Cash Flow (Admin) hanya menghapus pembayaran itu, bukan invoice-nya.
- Data AR lama / hasil import (kolom Terbayar) otomatis dibaca sebagai pembayaran ke-1.
- Tabel `ar_payments` dibuat otomatis oleh aplikasi — tidak perlu import SQL.

## 8h. Update Log — Buyer PR = User Staff Purchasing

- Form PR, blok yang diisi Purchasing: pilihan **Buyer (Staff Purchasing)** berisi user aktif dengan role
  Staff Purchasing (atau Buyer). Diisi Staff Purchasing yang memproses PR — boleh dirinya sendiri atau rekan lain.
- Staff Purchasing bisa memproses PR (harga, PO, supplier, buyer) **sambil approval berjalan**; proses ini tidak
  mereset approval. Setelah Final Approval, buyer tinggal melakukan pembayaran.
- Pembuat PR tidak bisa mengisi Buyer; server menolak buyer yang bukan Staff Purchasing aktif.
- Kolom `pr_items.buyer_user_id` ditambahkan otomatis oleh aplikasi — tidak perlu import SQL.
  Nama buyer lama (Master Buyer) tetap tampil bila Buyer belum diisi.

## 8i. Update Log — Report & Pivot Table

- Menu baru **REPORT** di navigasi atas: pivot table + grafik dari data **PR, MTC (biaya per divisi & ringkasan per WO),
  AR, AP dan Cash Flow**.
- Atur sendiri: Sumber Data, Periode (Bulan ini / Bulan lalu / Tahun ini / Semua / tanggal bebas), Filter (centang nilai),
  Baris, Sub-Baris, Kolom, Nilai (Jumlah / Rata-rata / Terkecil / Terbesar), jenis grafik & urutan.
- **16 report bawaan** (PR per Kategori × Status, Nilai PR per Bulan, Pembelian per Supplier, Kinerja Buyer, Biaya per Divisi,
  Margin per Customer, Penjualan AR per Bulan, Aging Piutang, Hutang per Supplier, Cash Flow Masuk vs Keluar, dll.).
- Klik angka mana pun di tabel / batang grafik → rincian datanya (bisa di-export).
  Tombol **Atur Kolom** di rincian: pilih kolom yang tampil (PR: No WO, Customer, Tgl Approve SPV/MGR, Tgl Beli, Tgl Datang,
  **Lead Time**, No PO, Harga, Type, Dimensi, Material, Divisi, dll.). Pilihan tersimpan per sumber data di browser.
- **Lead Time PR** = Tanggal Datang − Tanggal Approve Manager (hari). Tersedia sebagai kolom rincian, ukuran pivot
  (rata-rata / terkecil / terbesar) dan pengelompokan (0-3, 4-7, 8-14, 15-30, > 30 hari). PR yang belum datang / belum
  di-approve Manager tidak ikut dihitung.
- **Export Excel** (sheet Pivot + Data) dan **Print** (A4 landscape, lengkap dengan grafik).
- **Report Favorit**: simpan pengaturan sendiri; role dengan akses *Ubah* menu Report bisa membagikannya ke pengguna lain.
- **Hak akses per jenis report** (Role Management → modul **Report**): Report Purchasing (PR), Report MTC Produksi,
  Report AR, Report AP, Report Cash Flow — masing-masing *Lihat* (lihat & export) / *Ubah* (juga bagikan favorit).
  Role hanya melihat report yang dicentang Admin; menu REPORT tidak muncul bila tidak ada satu pun. Izin report memberi
  akses baca data report tsb walau role tidak punya menu modulnya. Admin otomatis semua; Manager Purchasing otomatis
  hanya Report Purchasing (izin lama "Report & Pivot Table" dialihkan ke Report Purchasing). Favorit yang dibagikan hanya
  terlihat oleh role yang punya akses jenis report tsb. Nilai sensitif (Nilai PO / Margin) tetap hanya untuk role berizin.
- Tabel `report_presets` dibuat otomatis oleh aplikasi — tidak perlu import SQL.

## 8j. Update Log — Seal CNC & Transportasi

- **Seal CNC**: form & tabel ditambah **Tanggal Permintaan**, **Tanggal Proses** dan **Status** (ON PROSES / DONE / CANCEL),
  berlaku untuk semua item di satu form. Filter Status di tabel. Tanggal Proses tidak boleh sebelum Tanggal Permintaan.
  Seal berstatus **CANCEL tidak dihitung** sebagai biaya WO (WO & Budget, Dashboard MTC).
- **Transportasi**: form & tabel ditambah **Tanggal** dan **No. Invoice** (bisa dicari di kotak pencarian).
- Kolom baru ditambahkan otomatis oleh aplikasi — tidak perlu import SQL. Data lama: status = ON PROSES, tanggal kosong.

## 8k. Update Log — Filter Buyer & Kategori WO, perbaikan pencarian daftar Master

- Tabel **PR**: filter **Buyer** (termasuk pilihan "(Belum ada buyer)"); nama buyer juga ikut pencarian multi-kolom.
- Tabel **PR**: filter **Customer** (tampil "KODE - Nama", termasuk pilihan "(Tanpa customer)").
- Tabel **WO & Budget**: filter **Kategori WO** (PROJECT / MAINTENANCE / INVENTARIS).
- **Perbaikan bug**: pencarian di daftar Master Product (dan daftar lain: Buyer, Karyawan, Mesin, Tarif, User, Role)
  tidak menyembunyikan item yang tidak cocok saat memakai Tailwind CDN. Sekarang hasil pencarian tampil benar.

## 8l. Update Log — Optimasi Kecepatan

- **Library lokal**: Tailwind (sudah dikompilasi jadi CSS ~50 KB), Font Awesome, Chart.js & SheetJS kini di `assets/vendor/`
  — tidak lagi diunduh dari internet, dan browser tidak lagi mengompilasi CSS setiap kali tabel berubah (penyebab utama lambat).
  Bila menambah class Tailwind baru, build ulang CSS: lihat `build/tailwind.config.js`.
- **Data API dikompres (gzip)**: contoh 5.000 PR dari 5,7 MB menjadi ~160 KB.
- **Request paralel**: kunci sesi PHP dilepas untuk request baca (GET api/*), sehingga ±20 request data saat halaman dibuka
  diproses bersamaan, tidak antre satu per satu.
- **Cache browser**: CSS/JS/font memakai versi `?v=<tanggal file>` + aturan cache di `.htaccess` (mod_expires/mod_headers/mod_deflate
  bila aktif di Apache). Setelah update, file baru otomatis terambil.
- Saran server XAMPP: aktifkan OPcache di php.ini, set `innodb_buffer_pool_size` MySQL ±1 GB, PC server pakai kabel LAN.

## 8m. Update Log — Menu WO Maintenance

- Menu baru **Produksi → WO MAINTENANCE**: tabel & form sama dengan WO & Budget, berisi WO kategori MAINTENANCE saja.
  **WO & Budget** sekarang berisi WO selain Maintenance (PROJECT / INVENTARIS). Hak akses mengikuti menu WO & Budget.
- Tambah WO dari menu WO Maintenance → kategori otomatis **MAINTENANCE**.
- No. WO otomatis melanjutkan pola nomor kategori tsb (M0058 → M0059, 246950 → 246951).
- Form PR: pilihan **No. WO Reference** mengikuti **Kategori PR** (PROJECT / MAINTENANCE / INVENTARIS → WO kategori yang sama;
  GENERAL / CONSUMABLE → semua WO), diurutkan No. WO terbesar di atas.
- Urutan tabel WO: opsi **No. WO Terbesar** (dan No. WO Terkecil).

## 8n. Update Log — Kode Customer

- **Master Customer**: kolom baru **Kode Customer** (huruf besar, unik — kode yang sama ditolak). Tampil di kartu customer
  & bisa dicari. Import Excel customer: tambahkan kolom berjudul `Kode Customer` (opsional).
- **Form PR** bagian WO & Customer, urutan: **No. WO – Project – Kode Customer – Nama Customer**. Dropdown No. WO hanya
  menampilkan nomor WO. Pilih No. WO → Project, Kode & Nama Customer terisi otomatis (terkunci). PR tanpa WO: Nama Customer
  dipilih dari daftar Master Customer, Kode Customer ikut terisi otomatis (tidak bisa diedit).
- Kode customer tampil di tabel PR (di bawah WO / Project), ikut pencarian, dan ikut export Excel PR.
- Kolom `customers.kode` ditambahkan otomatis oleh aplikasi — tidak perlu import SQL.

## 8o. Update Log — Print Work Order

- Print WO menampilkan **Invoice** (No. Invoice AR yang memuat WO) dan **Surat Jalan** (No. SJ) di bagian info,
  serta blok **OTHER EXP** (di samping ringkasan budget). Nilai CNC Seal & Transportasi diambil dari **data MTC WO tsb**
  (sama dengan Dashboard MTC): input divisi CNC Seal / Transportasi di Modul Divisi Produksi + biaya otomatis menu
  Seal CNC / Transportasi. Lain-lain = Total Lain-lain di form WO.
- Print WO: tabel **OTHER EXP** (CNC Seal, Transportasi, Lain-lain, Store Room = divisi Gudang MTC) dan **MAN POWER**
  (Dis Assy, Observasi, Engineering, Machining, Brass Plating, Honing, Chrome, Welding, Painting, QC, Assembling, HPU Test)
  dengan kolom Cek List (✓ bila ada nilai), Nilai, Subtotal & TOTAL — nilai dari data MTC WO tsb. Tanda tangan di bawah.
- Form WO: **User Peminta, Atasan Direct & Manager Head dipilih dari Master Karyawan dan wajib diisi** (dicek juga di server);
  User Peminta tidak lagi otomatis = user login. Nama ketiganya tampil di print WO (info & tanda tangan).
  WO lama yang belum punya User Peminta tetap menampilkan nama pembuat WO (`work_orders.created_by`).

## 8p. Update Log — Header & Menu Tetap di Atas

- Header, menu modul (Dashboard, Purchasing, Produksi, ...) dan submenu (mis. WO & Budget, WO Maintenance, Seal CNC)
  sekarang **tetap terlihat di atas** saat halaman/tabel di-scroll ke bawah. Sebelumnya ikut hilang karena `<body>`
  diberi tinggi tetap 1 layar; kini ketiganya dibungkus 1 blok sticky (`#app-sticky-top`).

## 8q. Update Log — Master Sealkit (Produksi)

- Menu baru **Produksi -> MASTER SEALKIT** (hak akses di Role Management: Produksi -> Master Sealkit).
  Tambah Sealkit: pilih **Type Cylinder** (H - Hydraulic / P - Pneumatic), **Kode Customer** (nama otomatis),
  isi Cylinder Name, lalu **Tambah Item**: Part Name, Type, Part No., Material, Dimension, Qty, Unit, Keterangan.
- **No. Sealkit otomatis**: `NoUrut.Type.KodeCustomer.Tahun`, mis. `0001.H.AMNT.2026` (urut per Type+Customer+Tahun,
  dibuat di server saat simpan). Bisa dicetak (ikon print). Hapus hanya Admin, dan ditolak bila masih dipakai WO.
- **Form WO**: kolom baru **No. Sealkit** (pilihan sealkit milik customer WO).
- **Form PR**: saat **No. WO** dipilih dan WO punya sealkit, **semua item sealkit otomatis masuk** ke Detail Barang
  (Qty = qty sealkit x Qty WO / jumlah cylinder, Keterangan = No. Sealkit). Item tetap bisa diedit/dihapus sebelum disimpan.
- Tabel `sealkits`, `sealkit_items` & kolom `work_orders.sealkit_id` dibuat otomatis (tanpa import SQL).

## 8r. Update Log — Modul SEAL MASTER (menggantikan Master Sealkit di Produksi)

- Menu level-1 baru **SEAL MASTER** (di antara Produksi & Master Data), 5 sub-menu:
  1. **Seal Master** — Add/Edit Master Seal Kit: Tanggal, Customer (Kode), Type **H/P/O**, Revisi (2 digit), Cylinder Name,
     item (Product, Type, Material, Dimensi, Qty, Satuan PCS/SET/UNIT/BH, Harga, Total, Keterangan, Remark) + Total Harga.
     **No. Seal Kit otomatis** `0001-KODE-H-2026-00` (urut global-Kode Customer-Type-Tahun-Revisi).
     Ketik Product -> Type & Material terisi dari Master Produk.
  2. **List Master Seal** — cari, filter Type & Customer, 5–100 baris/halaman; aksi Detail/Edit, **+ Revisi**
     (nomor urut sama, revisi +1), Print, Hapus (Admin; ditolak bila masih dipakai WO / PR Seal).
  3. **Add PR Seal** — No. **SK0001** otomatis, Tanggal, Refer From WO/PR + No Refer (salin item dari histori), pilih WO
     (customer & seal kit WO ikut terisi), pilih No Seal Kit (item tersalin; Qty x Qty WO bila WO dipilih), Status
     DRAFT / SUBMITTED / APPROVED / ORDERED / COMPLETED / CANCEL, Print A4.
  4. **Report** — KPI, filter status & slicer customer, ubah status langsung di tabel, Print / Edit / Hapus (Admin).
  5. **Master Produk** — Product / Type / Material (terisi 9 data awal).
- **Total PR Seal (status selain DRAFT & CANCEL) masuk ke kolom "Total Seal CNC" WO**, ditambah data menu Seal CNC lama,
  sehingga ikut Total Produksi, P/L, print WO (Other Exp -> CNC Seal) dan Dashboard MTC (divisi CNC Seal).
- **Harga** hanya tampil untuk Admin & role berizin *Lihat Nilai PO*; user lain tetap bisa menyimpan tanpa mengubah harga.
- Hak akses di Role Management: Seal Master -> Seal Master & List, Add PR Seal, Report PR Seal, Master Produk Seal.
- Data Master Sealkit lama otomatis dipindah ke format nomor baru (log tercatat). Pilihan No. Seal Kit di form WO dan
  isi otomatis item PR Purchasing dari Seal Kit WO tetap berjalan.
- Tabel `sealkits`, `sealkit_items`, `seal_products`, `seal_prs`, `seal_pr_items` & kolom baru dibuat otomatis.
- Perbaikan: pengecekan kolom otomatis (`db_ensure_columns`) kini tidak terlewat bila 1 tabel dicek untuk kolom berbeda.

## 8s. Update Log — Filter Tanggal Finance & Seal Master tanpa Master Produk

- **AR & AP**: filter baru **Dari Tanggal – Sampai Tanggal**, **Bulan** dan **Tahun** (berdasarkan Tgl Invoice) + tombol Reset Filter.
  Kartu Total Penjualan/Pembelian, Piutang/Hutang, Terbayar & Sisa ikut hasil filter.
- **Cash Flow**: kartu **Total Debit (Masuk)**, **Total Kredit (Keluar)** dan **Selisih** sesuai filter yang dipilih
  (Dari–Sampai Tanggal, Bulan, Tahun, Kode, Tipe, Status, Cari).
- **Surat Jalan**: filter **Bulan** & **Tahun** (selain Tanggal Dari–Sampai) berdasarkan Tgl Kirim.
- **Seal Master**: menu **Master Produk dihapus**. Pilihan isian Product / Type / Material kini diambil dari item
  Master Seal Kit & PR Seal yang pernah diinput (tabel `seal_products` lama tidak dipakai lagi, data tidak dihapus).
- Revisi: kolom **Product, Type, Material & Dimensi** di Seal Master & Add PR Seal kini **isi manual murni** (tanpa daftar saran,
  tanpa isi otomatis, tanpa autocomplete browser).

## 8t. Update Log — Surat Jalan ringkas + total sesuai filter

- **Surat Jalan**: 5 kartu status besar diganti **chip status ringkas** (Delivery / Done / Hold / Warranty / Cancel + jumlah)
  yang bisa diklik untuk memfilter status (klik lagi = semua status), digabung dalam kotak filter.
- **Total sesuai filter** (seperti Cash Flow): Jumlah SJ, **Nilai WO**, **Sudah Invoice** dan **Belum Invoice**
  (nilai hanya tampil untuk Admin / izin Lihat Nilai PO).
- Kartu ringkasan **AR & AP** dibuat ramping (label & nilai dalam 1 baris), filter bar tabel lebih rapat.
- Tombol **Reset Filter** AR, AP & Surat Jalan dipindah ke header, di sebelah tombol Tambah Record AR/AP & Buat Surat Jalan.

## 8u. Update Log — Petty Cash (Finance) & Petty Cash Purchasing

- **Finance -> PETTY CASH** (Control & Ledger kas kecil): No Surat otomatis `YYYYMM-XX` (bisa diedit), Akun Biaya (+ tambah akun),
  Supplier/Customer, Aktivitas, **Dana Reload (debit)**, **Pengajuan BOP**, **Nilai BOP (realisasi)**, **Rembes/Refund** (bisa minus),
  User, Kendaraan, No Kendaraan, Tgl Rembes. Otomatis: **Saldo** (saldo sebelumnya + reload − Nilai BOP, atau − Pengajuan BOP bila
  Nilai BOP kosong), **Nilai Rembes** (Pengajuan − Nilai BOP), **Sisa** (Nilai Rembes − Rembes/Refund) & **Status** SELESAI / BELUM SELESAI.
  Buku Besar 17 kolom + total sesuai filter; **Laporan & Pivot** (pivot baris + sub-kelompok, 2 grafik, audit transaksi outstanding).
- **Purchasing -> PETTY CASH PURCHASING** (Deposit): No Surat `PURYYMM-XXX`, Status ON PROCESS / DONE (klik di tabel untuk ubah),
  Akun Biaya, Aktivitas, **WO (dipilih dari data WO aplikasi)**, Supplier, **Dana Reload (debit)**, **Pembelian (kredit)**, Saldo berjalan,
  User. **Laporan & Pivot**: grafik arus kas bulanan & distribusi per akun, rekap per akun & per user/status, pivot baris × kolom.
- Keduanya: KPI ringkas sesuai filter, filter Cari / Akun / (Supplier) / User / Dari–Sampai Tanggal / Bulan / Tahun / chip Status,
  Reset Filter & Tambah Transaksi di header, Export Excel (data & pivot). Saldo berjalan urut Tanggal lalu urutan input.
- Data disimpan di database (bukan browser), hapus hanya Admin, semua tambah/ubah/hapus tercatat di log aktivitas.
- Hak akses di Role Management: Purchasing -> **Petty Cash Purchasing**, Finance -> **Petty Cash (Kas Kecil)**.
- Tabel `petty_cash_fin`, `petty_cash_pur`, `petty_cash_accounts` dibuat otomatis (tanpa import SQL).
- **Menu REPORT**: sumber data baru **Petty Cash (Kas Kecil)** & **Petty Cash Purchasing** (pivot bebas baris/kolom/nilai, filter,
  grafik, drill-down, export, simpan favorit) + report bawaan: Nilai BOP per Akun × Status, Nilai BOP per Bulan × Akun,
  Sisa Outstanding per User, Pembelian per Akun × Status, per Bulan × Akun, per Supplier, per WO.
  Hak akses per role: Report -> **Report Petty Cash (Finance)** / **Report Petty Cash Purchasing** (boleh baca data walau tanpa menu Petty Cash).
- Tampilan **Laporan & Pivot** di kedua menu Petty Cash dibuat ringkas: pivot di atas (header tetap saat scroll), grafik lebih kecil, teks rapat.
- Revisi form Petty Cash (Finance & Purchasing):
  - **User / Pemohon** dipilih dari **Master User Petty Cash** (diisi manual, mis. Raihan, Tasya, Harry) lewat tombol **Kelola User**.
  - **Akun Biaya** bisa **tambah, ubah nama & hapus** lewat **Kelola Akun** (ubah nama ikut memperbarui transaksi lama; hapus hanya Admin,
    transaksi lama tetap memakai nama tsb).
  - **WO (Purchasing) bisa pilih beberapa** sekaligus (hanya No WO, bisa dicari; kolom `petty_cash_pur.wo_ids`).
  - Tabel `petty_cash_users` dibuat otomatis & diisi awal dari nama user yang sudah pernah dipakai.
- Tabel Petty Cash (Finance & Purchasing): **header membeku seperti Excel** (area tabel setinggi layar, scroll di dalam tabel,
  baris total tetap di bawah), pilihan **Tampilkan 10 / 25 / 50 / 100 / Semua** baris + nomor halaman, dan tombol **Atur Kolom**.

## 8v. Update Log — Modul ACCOUNTING (Sistem Akuntansi Double-Entry)

Menu level-1 baru **ACCOUNTING** (di antara Finance dan MTC Produksi). Tabelnya dibuat otomatis
(`acc_coa`, `acc_journals`, `acc_journal_lines`), jadi tidak perlu import SQL. COA default (55 akun PT Panca Putra Madani) langsung terisi.

| Sub-menu | Isi | Export Excel |
|---|---|---|
| Jurnal Umum | Tabel Isian **Auto-Fill 6 kolom**, Preset Jurnal & Pajak 1-klik, form voucher multi-baris (wajib seimbang), tabel jurnal + filter | Jurnal (sesuai filter) |
| Buku Besar & Neraca Saldo | Mutasi per akun, saldo awal & saldo berjalan, neraca saldo (cek balance) | Buku Besar, Neraca Saldo |
| Monitoring Invoice & Aging | Invoice dari **Finance AR & AP** (total, terbayar, sisa, status, umur), 3-way match PR/PO/INV, status sudah/belum dijurnal, aging per partner | Monitoring, Aging |
| Laporan Keuangan | Laba Rugi, Neraca, Arus Kas (metode langsung); pilih beberapa bulan, Q1–Q4, semester; mode lengkap/ringkas; cetak | Laporan aktif |
| Analisis & Rasio | KPI, 10 rasio (likuiditas, profitabilitas, solvabilitas, aktivitas), grafik tren/komposisi/struktur neraca, ringkasan otomatis | Rasio |
| Master COA & Audit Log | Tambah/edit akun (ganti No Akun ikut memperbarui jurnal), log aktivitas Accounting | COA, Audit Log |
| Referensi Pajak & PSAK | Tarif PPN/PPh, jurnal standar, PSAK, kontrol internal | Referensi |

**Integrasi Finance di Tabel Isian (Auto-Fill 6 kolom):**
- **Customer** (Master Customer) → **No Invoice** berisi pilihan invoice **AR** customer tsb (mis. PT AMNT → invoice AR AMNT) → **No PO otomatis** dari invoice AR; No WO & No PR juga otomatis (WO di invoice AR, PR dari item PR WO tsb).
- **Supplier** (Master Supplier) → **No Invoice** berisi invoice **AP** supplier tsb (mis. PT. Trimindo → invoice AP Trimindo) → **No PO otomatis** dari invoice AP (atau dari item PR yang No Invoice/No PO-nya sama), beserta No PR & No WO.
- Memilih invoice juga mengisi Nominal DPP. Preset **Pelunasan Piutang / Pembayaran Utang** otomatis memakai **sisa** tagihan.
- Auto-Sync: 6 kolom langsung diterapkan ke semua baris jurnal. Di Monitoring Invoice, tombol **"Belum · Jurnal"** membuka Jurnal Umum dengan invoice tsb sudah terpilih.

**Hak akses:** Administrator → Role Management, grup **Accounting** (7 menu, Lihat/Ubah per menu).
Ubah jurnal = menu Jurnal Umum level Ubah; ubah COA = menu Master COA level Ubah. **Hapus voucher/akun hanya Admin**
(akun yang sudah dipakai jurnal tidak bisa dihapus). Semua simpan/ubah/hapus tercatat di log aktivitas.

## 8. Yang Masih Perlu Anda Lakukan Sendiri

- **Aktifkan HTTPS** (SSL) di hosting Anda — biasanya gratis (Let's Encrypt) lewat menu cPanel "SSL/TLS Status". Tanpa HTTPS, password & data bisa disadap di jaringan publik.
- **Backup rutin** database (cPanel biasanya punya fitur backup otomatis, atau export manual via phpMyAdmin secara berkala).
- Ganti password akun `admin` default dan `APP_SECRET_KEY` (lihat langkah D di atas) — **jangan dilewati**.


---

## Import Data Excel

### Import Pekerjaan MTC
Menu **MTC Produksi → Modul Divisi Produksi → "Import Pekerjaan MTC dari Excel"** (role dengan izin Ubah di menu Modul Divisi Produksi), atau dari Administrator → Import Data Excel → "Pekerjaan MTC".
- Template: 1 baris = 1 pekerjaan. Kolom wajib: No WO, Item Pekerjaan, Divisi, Pekerjaan, Qty. Divisi, Status Workflow, dan Status tersedia sebagai pilihan dropdown di Excel. Petunjuk lengkap ada di sheet **Petunjuk**.
- Item Pekerjaan yang belum ada di WO otomatis dibuat. Baris dengan No WO + Item + Divisi + No Surat Jalan yang sama digabung menjadi 1 catatan divisi.
- Harga Satuan kosong: dipakai harga Kode Mesin, atau tarif Manpower divisi kalau tidak ada mesin.
- File yang sama aman di-upload ulang (pekerjaan identik dilewati). Setelah import, Aktual Item Pekerjaan WO langsung terupdate.
- Untuk kolom uang di semua import, `12.500` dibaca sebagai dua belas ribu lima ratus (format Indonesia).

Menu **Administrator → Import Data Excel** (khusus admin). Urutan import yang disarankan, karena data transaksi merujuk ke master:

1. Karyawan, Customer, Supplier, Buyer, Product
2. Work Order (butuh Customer)
3. Purchase Request (butuh WO / Customer / Supplier / Buyer / Karyawan)

Aturan:
- Selalu pakai template dari tombol **Download Template Excel**. Kolom dicocokkan berdasarkan nama header, jadi urutan kolom boleh berubah.
- Data yang sudah ada (nama master sama, No WO sama, atau No PR + No Item sama) **dilewati**, tidak ditimpa.
- No WO / No PR boleh dikosongkan untuk nomor otomatis. Item PR dengan No PR kosong dan No Item 2, 3, dst. otomatis digabung ke PR baris sebelumnya.
- Angka boleh format Indonesia (`8.500.000`) atau internasional (`8,500,000`). Tanggal boleh `YYYY-MM-DD`, `DD/MM/YYYY`, atau sel tanggal Excel.
- Baris yang error dilaporkan per nomor baris; baris lain tetap masuk.
- Tidak butuh Composer. Ekstensi PHP `zip` tidak wajib (ada pembaca cadangan), tapi `SimpleXML` harus aktif (default di XAMPP/cPanel).
