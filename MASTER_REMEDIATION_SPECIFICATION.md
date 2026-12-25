# MASTER REMEDIATION SPECIFICATION — PAYCLOUD HRIS

**Tahap 2: Rencana remediasi menyeluruh**
**Status:** Dokumen perencanaan; belum disetujui untuk implementasi.
**Project:** `C:\xampp\htdocs\HRIS` · Branch `main` · Database lokal `paycloud_hris` · PHP/PDO · MariaDB/MySQL · XAMPP

> Dokumen ini mempertahankan hasil audit terhadap kode dan schema lokal. Semua perubahan schema di bawah bersifat usulan. Tidak ada SQL atau migration yang dijalankan untuk menulis dokumen ini. Temuan perlu diverifikasi ulang sebelum implementasi karena working tree memiliki perubahan lokal yang harus dipertahankan.

## A. Executive Summary

Aplikasi telah memiliki fondasi payroll, kontrak, resign, komponen payroll, referensi TER, dan log aktivitas. Risiko terbesar berada pada batas proses payroll: generator menyimpan payroll langsung sebagai `Finalized`, belum ada langkah finalisasi terpisah; lookup TER tidak memilih tahun efektif dan dapat diam-diam memakai tarif nol; serta belum ada rekonsiliasi PPh 21 pada masa pajak terakhir. Perhitungan komponen dan BPJS juga belum cukup rinci untuk diaudit.

Target remediasi adalah alur Draft → Finalized → Paid dengan otorisasi server-side; pajak dan BPJS yang dapat ditelusuri ke input, referensi dan versi aturan; snapshot payroll yang stabil setelah dibuat; serta perubahan status karyawan/kontrak yang menghormati tanggal efektif. Pertahankan data lama, kompatibilitas halaman dan ekspor, dan seluruh kewenangan Super Admin. Tidak ada klaim kesiapan deployment sebelum pengujian end-to-end selesai.

**Fakta schema yang diperiksa:** `payroll_details` sudah memiliki FK `payroll_record_id → payroll_records.id` (cascade) dan `component_id → payroll_components.id` (set null); jangan membuat ulang relasi ini. Tabel payroll memiliki unique `(employee_id,period_year,period_month)`. `ter_references` memiliki `effective_year`, tetapi lookup aplikasi belum memfilternya; data lokal yang diperiksa hanya berisi tahun 2024. `activity_logs` belum memiliki kolom old/new data terstruktur. `company_settings` belum menyimpan NPWP perusahaan. Tidak ditemukan tabel histori remunerasi. Tarif batas JP tahun berjalan perlu konfirmasi resmi sebelum digunakan.

## B. Role & Permission Matrix

| Aksi | Super Admin HRD | Staff HRD | Finance |
|---|---:|---:|---:|
| Akun, role, pengaturan sensitif, konfigurasi pajak | Kelola | Tolak | Tolak |
| Employees, kontrak, recruitment, onboarding/offboarding, aset, review | Kelola semua | Kelola sesuai kewenangan HRD existing | Tolak kecuali akses baca existing yang memang telah diberikan |
| Payroll: lihat, generate Draft, review, slip/laporan, ekspor | Ya | Tolak | Ya sesuai kebijakan payroll existing |
| Finalisasi payroll | Ya | Tolak | Tolak |
| Tandai Paid setelah pembayaran nyata | Ya | Tolak | Ya, dari status yang sah saja |
| Activity Logs administratif | Lihat | Tolak | Tolak |
| Endpoint sensitif langsung/POST | Ya | Backend menolak | Backend menolak kecuali fungsi Finance di atas |

Staff HRD tidak memperoleh hak payroll. Finance tetap dapat memproses payroll sesuai kewenangan di atas. Terapkan pemeriksaan role dan kepemilikan/ID record pada setiap endpoint, termasuk export, payslip, AJAX dan POST; menyembunyikan tombol tidak cukup. Super Admin tidak boleh kehilangan fungsi administratif.

## C. Payroll Workflow Specification

Status dan transisi yang diusulkan:

| Status asal | Aksi | Aktor | Status tujuan | Syarat |
|---|---|---|---|---|
| Belum ada | Generate periode/satu karyawan | Super Admin atau Finance | Draft | Periode valid, karyawan layak pada periode, snapshot komponen, unique key mencegah duplikat |
| Draft | Review | Super Admin/Finance | Draft | Baca dan validasi; tidak mengubah status |
| Draft | Finalize | Super Admin | Finalized | Kalkulasi/komponen lengkap, tidak ada error referensi, transaksi dan log berhasil |
| Finalized | Tandai telah dibayar | Finance/Super Admin | Paid | Bukti/tanggal pembayaran sesuai skema yang disetujui; status asal harus Finalized |
| Finalized/Paid | Koreksi | Super Admin melalui proses koreksi/audit yang disetujui | NEED CONFIRMATION | Jangan edit/hapus diam-diam; tentukan reversal/adjustment |

Generator harus membuat Draft, bukan Finalized. Slip gaji berlabel final dan distribusi final hanya untuk Finalized/Paid. Endpoint `mark_paid` memvalidasi status asal serta jumlah baris yang berubah. Gunakan transaksi untuk record, detail dan audit; unique key tetap menjadi pertahanan terakhir terhadap duplikasi. Payroll yang telah Finalized/Paid tidak dihitung ulang dengan menimpa snapshot.

Kelayakan karyawan menggunakan interval periode dan tanggal efektif bergabung, kontrak, resign, serta arsip. Karyawan yang resign/kontraknya berakhir di tengah periode tetap masuk payroll periode terakhir sampai tanggal efektif, dengan metode prorata yang disetujui. Tidak masuk periode sesudahnya. Future resignation tidak boleh langsung menghilangkan status aktif sebelum tanggal efektif. Kebijakan jumlah HK 20, new joiner `ROUND(((30 - tanggal_join + 1) / 30) * Total_HK, 0)`, cutoff tanggal 20, dan probation cutoff harus dipertahankan; perlu definisi tegas untuk joiner/resign/kontrak berakhir dan karyawan yang melewati cutoff.

## D. Remediation Matrix

Nama file di bawah adalah sasaran berdasarkan audit; konfirmasi ulang sebelum mengedit. Migration “belum diputuskan” berarti cari solusi kode/config terlebih dahulu.

| ID / prioritas | Modul/file terkait | Kondisi dan risiko | Rekomendasi, DB/migration, kompatibilitas | Pengujian |
|---|---|---|---|---|
| C01 Critical | `includes/payroll_calculator.php`, payroll | TER bulanan saja; masa pajak terakhir dapat salah | Tambahkan layanan rekonsiliasi Pasal 17 untuk masa pajak terakhir sesuai jenis pegawai dan masa kerja; snapshot hasil/input. Skema tambahan mungkin; migration belum diputuskan | Pegawai tetap/berhenti, kredit potongan masa sebelumnya, tahun dan masa pajak |
| C02 Critical | kalkulator, `ter_references` | Lookup tidak memfilter `effective_year` | Wajib pilih tahun efektif eksplisit; index `(effective_year,category,...)` hanya jika query plan perlu. Mungkin tanpa migration | Ada beberapa tahun, batas bracket, data kosong |
| C03 Critical | kalkulator | Bracket tidak ditemukan menghasilkan tarif 0 secara diam-diam | Return error terkontrol; jangan finalize tanpa tarif valid; tampilkan diagnosa aman | Batas bawah/atas, gap, tahun tidak tersedia |
| C04 Critical | `modules/payroll/index.php` | Generate langsung `Finalized` | Ubah generator ke Draft dan tambahkan endpoint finalisasi Super Admin; status existing tetap terbaca, mapping legacy perlu keputusan | Finance generate Draft; Staff ditolak; Super Admin finalize |
| C05 Critical | payroll endpoint | `mark_paid` tidak memvalidasi status asal | Hanya Finalized → Paid, validasi CSRF, transaksi, row count dan log | Draft ditolak, Finalized berhasil, repeat/idempotensi |
| C06 Critical | payroll workflow | Tidak ada finalisasi terpisah | Buat transisi eksplisit dan kontrol tombol/endpoint server-side | Larangan lompati status dan akses tiap role |
| H07 High | kalkulator/components | `is_taxable` diabaikan | Tentukan aturan taxable untuk PPh dan gross-up; gunakan flag tanpa mengubah nilai komponen tersimpan | Kena pajak/tidak, pembulatan, regression total |
| H08 High | kalkulator, `payroll_details` | Detail komponen tidak disimpan konsisten | Simpan snapshot nama/tipe/nominal/taxable per record; FK existing dipertahankan. Migration mungkin hanya jika snapshot butuh kolom | Komponen berubah setelah generate; payslip tetap sama |
| H09 High | employee salary | Tidak ada histori perubahan gaji; payroll lama rentan salah tafsir | Usulkan histori kompensasi bertanggal efektif atau gunakan sumber existing jika ditemukan. Migration mungkin | Perubahan gaji antarperiode dan backdated |
| H10 High | resignation/detail employee | Resign future langsung set status Resigned | Pisahkan status operasional dari event efektif; query payroll/list berbasis tanggal | Future/today/past effective date |
| H11 High | resign | Pembatalan resign tidak memadai | Rancang pembatalan tercatat dan hanya Super Admin; jangan hapus histori | Cancel sebelum/sesudah efektif, audit dan payroll |
| H12 High | contracts | Edit mengubah histori row; overlap tak diperiksa | Putuskan koreksi row vs versi baru; cek overlap dan transaksi; jaga relasi payroll | Kontrak tumpang tindih, edit, perpanjangan, payroll lama |
| H13 High | employee forms/API | Validasi employee, status, PTKP, salary tidak konsisten | Validasi allowlist, tipe, rentang, referensi, tanggal dan CSRF di backend | Input invalid, role dan boundary |
| H14 High | employee detail | Akses Staff HRD perlu diselaraskan matriks | Audit semua route/POST dan terapkan least privilege sambil mempertahankan HRD existing | Direct GET/POST untuk tiga role |
| H15 High | BPJS calculator/settings | JKK tarif tetap 0.24% mengabaikan risiko | Simpan/ambil klasifikasi risiko yang terverifikasi dan tarif efektif; keputusan sumber data wajib | Seluruh kelas risiko dan tanggal efektif |
| H16 High | BPJS | Aturan 180 hari tercampur hukum/kebijakan internal | Pisahkan policy perusahaan dari parameter legal; konfirmasi tanggal mulai dan perlakuan | Hari 179/180/181 dan perubahan aturan |
| H17 High | payroll schema/payslip | BPJS TK agregat, sulit diaudit | Rinci JHT/JP/JKK/JKM sisi perusahaan/karyawan dalam snapshot; migration mungkin | Cocokkan komponen dan jumlah agregat |
| H18 High | payslip | Label JP 1% tidak ada; angka agregat dapat menyesatkan | Tampilkan `BPJS TK - JP (1% Karyawan)` hanya bila nilai JP terpisah valid; jangan menampilkan agregat sebagai JP | Nilai dan label slip/PDF |
| M19 Medium | `company_settings` | NPWP/identitas penandatangan tidak tersedia | Konfirmasi kebutuhan dokumen pajak; tambah kolom hanya bila diperlukan | Export/dokumen dengan dan tanpa data |
| M20 Medium | activity logs | Tidak ada old/new terstruktur | Tambah payload JSON atau tabel audit terpisah setelah cek batas privasi/ukuran; migration mungkin | JSON sensitif, serialisasi, pencarian |
| M21 Medium | transaksi + activity | Log kadang sesudah commit; aksi bisa tanpa audit | Tulis log dalam transaksi yang sama jika tabel sama DB; jika tidak, transactional outbox | Simulasi kegagalan log/transaksi |
| M22 Medium | `generate_single` | Transaksi tidak konsisten | Samakan dengan batch; insert record/detail/log atomik dan tangani duplicate key | rollback parsial dan race |
| M23 Medium | migration | Tidak ada ledger versi memadai | Pertimbangkan tabel migration ledger setelah inventaris install/setup | Fresh install, upgrade, rerun |
| M24 Medium | migration SQL/setup | SQL mentah tak sepenuhnya idempotent | Migration terurut, precondition/postcondition, tidak rerun ALTER secara buta; wrapper setup kompatibel | DB lama/baru, rerun aman, backup restore |

## E. Tax & BPJS Specification

Pisahkan **ketentuan hukum**, **kebijakan perusahaan**, dan **keputusan implementasi**. Referensi hukum harus diverifikasi versi/tanggal efektif pada waktu coding, dan hasil kalkulasi menyimpan referensi periode/versi yang dipakai.

- PPh 21: PP 58 Tahun 2023 dan PMK 168 Tahun 2023 adalah rujukan dasar. TER bulanan digunakan sesuai cakupan aturan; masa pajak terakhir memerlukan penghitungan tahunan/masa kerja dengan tarif Pasal 17 dan pengurangan pemotongan masa sebelumnya sesuai situasi pegawai. Jangan menerapkan TER 2024 ke tahun lain tanpa referensi efektif. Kelompok TER ditentukan dari PTKP yang sah, bukan probation/jenis kontrak. Status pegawai, masa kerja, penghasilan tidak teratur, dan kondisi berhenti perlu aturan eksplisit.
- TER lokal yang diaudit hanya memiliki `effective_year=2024` (125 baris: A 44, B 40, C 41). Tidak boleh fallback ke nol atau tahun yang keliru. Siapkan proses pemeliharaan referensi resmi sebelum payroll tahun baru.
- BPJS: pisahkan BPJS Kesehatan, JHT, JP, JKK, JKM; kontribusi pekerja/perusahaan, dasar upah, plafon, kelas risiko dan efektif date harus terlihat terpisah. Batas BPJS Kesehatan Rp12.000.000, tarif yang dikonfigurasi, aturan JP Rp11.086.300 dan masa 180 hari perlu verifikasi konteks tahun serta dasar hukum sebelum dirilis. Nilai batas JP dalam audit belum terkonfirmasi dari sumber resmi terkini. Jangan hardcode atau mengklaim valid.
- Tarif JKK mengikuti kelas risiko, bukan selalu 0.24%. Kontribusi dan batas yang berlaku harus dikonfirmasi terhadap BPJS resmi. Aturan 180 hari bisa merupakan kebijakan internal; labeli demikian jika bukan kewajiban hukum.
- Label slip `BPJS TK - JP (1% Karyawan)` hanya bila potongan JP pekerja dihitung terpisah. Jangan mengirim informasi BPJS ke WhatsApp bila perilaku existing tidak menampilkannya.

Sumber resmi untuk verifikasi: [PMK 168/2023 — JDIH Kemenkeu](https://www.jdih.kemenkeu.go.id/dok/pmk-168-tahun-2023/summary), [PP 58/2023 — JDIH Setneg](https://jdih.setneg.go.id/detailperaturan?jns=PP&no=58&thn=2023), [penjelasan DJP tentang penghitungan PPh 21](https://pajak.go.id/id/siaran-pers/perhitungan-pph-21-lebih-mudah-berikut-ketentuannya), [Perpres 59/2024 — BPK](https://peraturan.bpk.go.id/Details/285181/perpres-no-59-tahun-2024), [BPJS Ketenagakerjaan: Penerima Upah](https://www.bpjsketenagakerjaan.go.id/penerima-upah.html). Verifikasi ulang versi, pasal dan effective date sebelum implementasi.

## F. Database Remediation Plan

**Sebelum:** `payroll_records` menyimpan agregat payroll dan unique employee-period; `payroll_details` sudah punya FK ke record dan component; `payroll_components` memiliki `is_taxable`, default amount, active; TER punya `effective_year`; employees menyimpan nilai gaji saat ini dan status; resign dan kontrak berada pada tabel lifecycle; tidak ada salary history yang ditemukan; activity log tidak punya old/new terstruktur; company settings belum memiliki NPWP.

**Sesudah (rancangan, bukan SQL):**

1. Pertahankan PK/FK/unique payroll yang ada. Tambahkan detail snapshot hanya untuk data yang tidak aman dibaca ulang dari master berubah-ubah.
2. Simpan sumber dan versi komponen, taxable, amount serta employer/employee BPJS terpisah pada detail payroll.
3. Simpan tax calculation snapshot: kategori, tahun/referensi TER, bruto relevan, masa terakhir, tarif Pasal 17 dan kredit potongan; data pribadi minimum yang diperlukan.
4. Histori kompensasi efektif tanggal bila business owner menyetujui sumber kebenaran baru.
5. Parameter BPJS efektif tanggal dan klasifikasi risiko jika tidak ada tabel existing yang cocok.
6. NPWP perusahaan dan identitas penandatangan hanya bila dokumen benar-benar memerlukannya.
7. Audit payload JSON terstruktur atau outbox bila aman dan dibutuhkan.
8. Migration ledger hanya jika deployment/setup perlu tracking versi; hindari tabel duplikat.

**Migration yang diusulkan, provisional:**

- `005_employee_compensation_history` — histori gaji bertanggal efektif (jika disetujui dan tidak ada sumber existing).
- `006_payroll_component_snapshot` — field snapshot komponen/taxability bila detail yang ada tidak cukup.
- `007_payroll_tax_audit_snapshot` — snapshot perhitungan PPh 21 dan referensi efektif.
- `008_bpjs_contribution_details` — rincian kontribusi dan parameter yang dipakai.
- `009_company_tax_identity` — NPWP/identitas pajak hanya jika dibutuhkan.
- `010_activity_audit_payload_or_outbox` — payload old/new atau outbox, pilih satu setelah desain transaksi.
- `011_schema_migrations` — ledger versi jika diputuskan perlu.

Nomor/nama belum final. Audit ulang kolom, index dan FK sebelum menyusun SQL. Migration harus additive, backup dulu, transaksi bila didukung, precondition, validasi data lama, dan prosedur rollback yang tidak menghapus data. Jangan menambah ulang FK `payroll_details` yang sudah ada. Buat migration hanya untuk kebutuhan terbukti; dapat jadi sebagian usulan tidak diperlukan.

## G. Security & Authorization Plan

- Gunakan session authentication, CSRF token, PDO prepared statements, validasi tipe/rentang/allowlist, dan pemeriksaan role pada setiap handler sebelum query/mutasi.
- Buat matriks route→role dan audit menu, GET, POST, AJAX, export, PDF, file download serta direct object reference. Pastikan Staff HRD ditolak di payroll/settings/log administratif dan Finance ditolak di finalize/config/account.
- Validasi transisi state di database transaction dengan row lock bila relevan; verifikasi row count, status asal dan unique constraint. Jangan percaya status/role dari request.
- Lindungi data gaji, NPWP, alasan resign dan payload audit dari kebocoran log/ekspor. Batasi akses, retensi, dan field yang diekspor.
- Log sukses/gagal tindakan administratif tanpa menyimpan password/token atau data sensitif penuh. Jangan memperkenalkan bypass setup atau membuka direktori sensitif.

## H. Audit Trail Specification

Untuk setiap edit karyawan/kontrak, perubahan status, resign/cancel, generate, finalize, pembayaran, koreksi, kalkulasi ulang dan export administratif: simpan actor user ID, role saat aksi, timestamp server, action/module, entity type/ID, correlation/transaction reference, hasil, alasan, old/new JSON teredaksi, dan IP/UA sesuai schema serta kebijakan privasi. Data payroll final harus dapat dihubungkan dengan snapshot dan referensi pajaknya.

Gunakan transaksi sama untuk domain mutation dan log jika keduanya berada dalam DB yang sama. Bila pemisahan sistem membuatnya tidak atomik, gunakan outbox. Jangan mengizinkan Staff/Finance menghapus atau mengubah log. Logging setelah commit tanpa mekanisme pemulihan berisiko kehilangan audit.

## I. Testing Plan

Gunakan database lokal/test terisolasi dan fixture prefix `E2E-`; backup serta catat baseline sebelum pengujian. Jangan gunakan payroll produksi atau menghapus data existing. Buat pengguna tiap role melalui mekanisme autentikasi existing; jangan mencatat password dalam laporan.

1. **Unit:** HK=20, prorata sebelum/sesudah cutoff, probation lulus hari 1/20/21, rounding, komponen taxable, kategori TER, bracket/tahun kosong, pajak final period, tiap komponen BPJS dan plafon.
2. **Integration:** generate Draft batch/single, detail snapshot, rollback, duplicate race, lifecycle eligibility, resign/kontrak tengah periode, future effective date, archive, finalize, Paid dan audit atomik.
3. **Role/security:** Super Admin semua tahapan; Staff HRD payroll ditolak; Finance generate/review/export/paid diperbolehkan namun finalize ditolak; direct URL, GET/POST, CSRF, unauthenticated dan object ID tampering.
4. **Regression:** karyawan aktif, new joiner, probation, resign, kontrak habis, arsip; lebih dari satu periode; payroll lama tetap identik; role dan modul existing tetap berfungsi.
5. **PDF/Excel:** Draft tidak menjadi slip final; Finalized/Paid output cocok snapshot; export otorisasi; file valid dan tidak bocor ke public temp path.
6. **DB:** FK, unique key, nullability, query plan, migration fresh/upgrade/rerun, backup/restore pada salinan, baseline data tetap.
7. **UI/browser:** validasi form, navigasi, console PHP/JS, desktop/mobile, error state, tampilkan kegagalan referensi pajak secara jelas.

Laporkan per kasus: fixture/period, expected/actual, role, query verifikasi, status lulus/gagal/tidak dapat diuji. Jangan menyatakan pajak/BPJS lolos tanpa referensi valid dan pengujian aktual.

## J. Deployment Readiness Checklist

- [ ] Semua keputusan bisnis/tax/BPJS terkonfirmasi dan sumber efektif disimpan.
- [ ] Review perubahan lokal dan diff; tidak menimpa konfigurasi hosting.
- [ ] Backup file dan database production diuji pulih.
- [ ] Migration telah direview, additive, urut, tervalidasi pada clone, dan rollback jelas.
- [ ] Fixture/test data tidak ada di build/production.
- [ ] Role/CSRF/direct endpoint, payroll transitions, unique dan audit lulus.
- [ ] PPh 21 dan BPJS disetujui ahli/owner dan cocok sampel independen.
- [ ] PDF/Excel dan path penyimpanan aman; ekstensi/dependency tersedia.
- [ ] Error log bersih, konfigurasi rahasia tidak masuk Git, backup aman.
- [ ] Deploy hanya file perlu; smoke test setelah deploy; tidak mengimpor DB lokal.

Belum layak menyatakan siap deploy sebelum seluruh item kritis dan uji role/perhitungan diselesaikan.

## K. Implementation Roadmap

1. **Keputusan dan baseline:** konfirmasi aturan pajak/BPJS, cutoff, status legacy, koreksi payroll, batas data, kebutuhan identitas perusahaan; backup dan snapshot schema.
2. **Desain payroll/state:** spesifikasi status, data snapshot, employee eligibility dan effective dates; review migration minimal.
3. **Pajak:** lookup tahun/bracket gagal-tertutup, kalkulator PPh terpusat, final period reconciliation dan test vectors resmi.
4. **Snapshot dan kompensasi:** sumber gaji bertanggal efektif bila disetujui; simpan detail payroll atomik dan backward compatibility.
5. **Workflow/authorization:** Draft, finalize, Paid; guard server-side, CSRF, audit konsisten, payslip/export sesuai status.
6. **Lifecycle HR:** kontrak tidak tumpang tindih, resign future/cancel, status efektif, archive dan payroll eligibility.
7. **BPJS dan dokumen:** komponen terpisah, tarif/risiko/ceiling terverifikasi, label dan output PDF/Excel.
8. **Migration/upgrade:** jalankan hanya setelah persetujuan; backup lokal, validasi pre/post, jangan sentuh hosting.
9. **E2E/regression:** fixture isolated, tiga role, beberapa periode, bersihkan fixture saja, laporkan temuan.
10. **Readiness review:** pemilik bisnis menyetujui hasil dan keputusan deployment secara terpisah.

## L. Approval Gate

Sebelum implementasi, minta keputusan eksplisit tentang:

1. Definisi HK/prorata untuk resign/kontrak berakhir tengah bulan serta perilaku cutoff tanggal 20.
2. Status payroll legacy yang saat ini `Finalized`: perlakukan sebagai final legacy atau migrasikan dengan persetujuan; jangan otomatis downgrade.
3. Rumus/kondisi pajak masa terakhir, jenis pegawai, pembulatan, penghasilan tidak teratur dan kredit pajak.
4. Sumber resmi TER tiap tahun dan pemilik pemeliharaan referensi.
5. Kebijakan BPJS 180 hari, kelas risiko JKK, batas/tarif efektif, data dasar upah dan sumber operasional.
6. Snapshot mana yang wajib disimpan, masa retensi, perlindungan data dan siapa boleh melihatnya.
7. Histori gaji serta tanggal efektif; mekanisme koreksi/reversal payroll Finalized/Paid.
8. Data wajib untuk slip/bukti potong dan identitas perusahaan/penandatangan.
9. Kebijakan pembatalan resign dan perbaikan kontrak historis.
10. Setiap usulan migration; daftar 005–011 hanya calon, bukan persetujuan membuat seluruhnya.
11. Matriks role final bila ada perbedaan terhadap hak existing; Finance tetap bisa memproses payroll, Staff HRD tidak mendapat payroll, Super Admin memiliki kewenangan penuh.
12. Persetujuan implementasi lokal setelah spesifikasi dan test vectors disepakati. Deployment tetap memerlukan persetujuan terpisah.

---

**Status akhir:** Dokumen ini adalah rencana. Tidak ada implementasi, migration atau deployment yang diotorisasi oleh dokumen ini.
