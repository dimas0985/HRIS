# Paycloud HRIS â€” Cute Professional Edition

Aplikasi **Human Resource Information System (HRIS)** berbasis web untuk membantu pengelolaan data karyawan, recruitment, kontrak kerja, payroll, performance review, BPJS, onboarding, dan offboarding.

**Teknologi:**
- PHP 8.0+
- MySQL / MariaDB
- PDO (Prepared Statements)
- Tailwind CSS
- JavaScript
- PhpSpreadsheet
- Dompdf
- PHPMailer

---

## 1. Akses Aplikasi (XAMPP Lokal)

Pastikan Apache dan MySQL pada XAMPP Control Panel sudah aktif.

Buka aplikasi melalui:

`http://localhost/HRIS/`

### Portal Internal

Digunakan oleh Super Admin HRD, Staff HRD, dan Finance.

| Modul | URL |
|---|---|
| Login Internal | `http://localhost/HRIS/login.php` |
| Dashboard | `http://localhost/HRIS/index.php` |
| Recruitment | `http://localhost/HRIS/modules/recruitment/index.php` |
| Kelola Lowongan | `http://localhost/HRIS/modules/recruitment/vacancies.php` |
| Data Karyawan | `http://localhost/HRIS/modules/employees/index.php` |
| Kontrak Kerja | `http://localhost/HRIS/modules/contracts/index.php` |
| Performance Review | `http://localhost/HRIS/modules/performance/index.php` |
| Payroll & PPh 21 TER | `http://localhost/HRIS/modules/payroll/index.php` |
| BPJS Karyawan | `http://localhost/HRIS/modules/bpjs/index.php` |
| Onboarding | `http://localhost/HRIS/modules/onboarding/index.php` |
| Offboarding | `http://localhost/HRIS/modules/offboarding/index.php` |
| Aset Perusahaan | `http://localhost/HRIS/modules/assets/index.php` |
| Account Management | `http://localhost/HRIS/modules/accounts/index.php` |
| Company Settings | `http://localhost/HRIS/modules/settings/index.php` |
| Activity Logs | `http://localhost/HRIS/modules/activity_logs/index.php` |

### Portal Kandidat

Digunakan oleh pelamar kerja untuk mengakses proses recruitment.

| Modul | URL |
|---|---|
| Registrasi Kandidat | `http://localhost/HRIS/candidate/register.php` |
| Login Kandidat | `http://localhost/HRIS/candidate/login.php` |
| Dashboard Kandidat | `http://localhost/HRIS/candidate/dashboard.php` |
| Formulir Lamaran | `http://localhost/HRIS/candidate/apply.php` |
| Riwayat Lamaran | `http://localhost/HRIS/candidate/applications.php` |
| Profil Kandidat | `http://localhost/HRIS/candidate/profile.php` |

---

## 2. Jenis Akun dan Hak Akses

| Role | Tabel | Hak Akses Utama |
|---|---|---|
| **Super Admin HRD** | `users` | Akses seluruh modul HRIS, Account Management, Company Settings, dan Activity Logs. |
| **Staff HRD** | `users` | Mengelola recruitment, lowongan kerja, karyawan, kontrak, performance, BPJS, onboarding, offboarding, dan aset. |
| **Finance** | `users` | Mengakses payroll, PPh 21 TER, BPJS, slip gaji, serta ekspor laporan payroll. |
| **Kandidat** | `candidate_accounts` | Registrasi, login, melamar lowongan, mengunggah CV, dan memantau status lamaran miliknya sendiri. |

**Catatan:**
- Akun Super Admin HRD pertama dibuat melalui installer.
- Akun Staff HRD dan Finance dibuat oleh Super Admin melalui Account Management.
- Kandidat memiliki akun terpisah dari akun internal perusahaan.
- Hak akses setiap modul mengikuti pemeriksaan role dan otorisasi aplikasi.

---

## 3. Informasi Database

| Konfigurasi | Keterangan |
|---|---|
| Nama Database | `paycloud_hris` |
| DBMS | MySQL / MariaDB |
| Koneksi | PDO |
| File Konfigurasi | `config/database.php` |
| Struktur Database Awal | `database/database.sql` |
| Script Setup | `database/setup.php` |
| Folder Migrasi | `database/migrations/` |

Sistem menggunakan script setup dan migrasi database untuk menyiapkan struktur tabel yang diperlukan.

Migrasi yang tersedia:
- `003_employee_lifecycle`
- `004_payroll_work_days`

**Catatan penting:**
- Script setup dirancang untuk menyiapkan struktur database tanpa menghapus database atau tabel yang sudah ada.
- Jangan menghapus tabel atau menjalankan perubahan struktur database secara manual tanpa backup.
- Simpan backup database sebelum melakukan pembaruan aplikasi atau migrasi.

---

## 4. Instalasi Lokal (XAMPP)

### Persyaratan

- PHP 8.0 atau lebih baru.
- MySQL atau MariaDB.
- Apache.
- Ekstensi PHP `pdo_mysql`, `fileinfo`, `mbstring`, dan `openssl`.
- Folder `uploads/` dan `config/` dapat ditulis oleh aplikasi.
- Dependensi aplikasi yang diperlukan tersedia.

### Langkah Instalasi

**1. Siapkan folder proyek**

Letakkan folder proyek di:

`C:\xampp\htdocs\HRIS`

**2. Aktifkan XAMPP**

Jalankan Apache dan MySQL melalui XAMPP Control Panel.

**3. Konfigurasi database**

Buat file `.env` di direktori utama proyek berdasarkan `.env.example`.

Contoh konfigurasi lokal:

```dotenv
APP_URL=http://localhost/HRIS

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=paycloud_hris
DB_USER=root
DB_PASS=

SMTP_ENABLED=false
SMTP_HOST=mail.domainanda.com
SMTP_PORT=465
SMTP_ENCRYPTION=ssl
SMTP_USERNAME=noreply@domainanda.com
SMTP_PASSWORD=
SMTP_FROM_EMAIL=noreply@domainanda.com
SMTP_FROM_NAME="Paycloud HRIS"
```

Sesuaikan konfigurasi database dengan pengaturan MySQL lokal.

**4. Jalankan installer**

Buka:

`http://localhost/HRIS/install.php`

Installer akan melakukan pemeriksaan kebutuhan sistem dan koneksi database, menyiapkan struktur database, kemudian menyediakan formulir pembuatan akun Super Admin HRD pertama.

Gunakan password pribadi yang kuat.

Setelah instalasi berhasil, installer akan dikunci menggunakan `config/installed.lock` dan tidak dapat digunakan untuk membuat Super Admin kedua.

**5. Login ke aplikasi**

Buka:

`http://localhost/HRIS/login.php`

Masuk menggunakan akun Super Admin yang dibuat saat instalasi.

---

## 5. Pengujian Database melalui CLI

Script dalam folder `database/` dibatasi untuk penggunaan melalui Command Line Interface (CLI), bukan untuk diakses langsung melalui browser.

Jika diperlukan, jalankan melalui PowerShell:

**Setup database:**

```powershell
cd C:\xampp\htdocs\HRIS
& "C:\xampp\php\php.exe" database\setup.php
```

**Pemeriksaan koneksi dan skema database:**

```powershell
cd C:\xampp\htdocs\HRIS
& "C:\xampp\php\php.exe" database\connection_test.php
```

Jangan membuka `database/connection_test.php` melalui browser karena akses HTTP memang dibatasi.

---

## 6. Konfigurasi SMTP Email

Sistem mendukung konfigurasi email menggunakan PHPMailer.

Pada instalasi lokal, SMTP dapat dinonaktifkan:

```dotenv
SMTP_ENABLED=false
```

Dengan SMTP nonaktif, aplikasi tetap dapat digunakan untuk fitur utama yang tidak memerlukan pengiriman email. Status `email_verified_at` kandidat tetap `NULL` sampai proses verifikasi email berhasil dilakukan.

Untuk mengaktifkan email pada hosting:

```dotenv
SMTP_ENABLED=true
SMTP_HOST=mail.domainanda.com
SMTP_PORT=465
SMTP_ENCRYPTION=ssl
SMTP_USERNAME=noreply@domainanda.com
SMTP_FROM_EMAIL=noreply@domainanda.com
SMTP_FROM_NAME="Paycloud HRIS"
```

Sesuaikan seluruh konfigurasi dengan informasi SMTP dari penyedia hosting.

Jangan pernah memasukkan password SMTP yang sebenarnya ke README atau repository GitHub.

---

## 7. Deployment Hosting (cPanel / InfinityFree)

Langkah berikut merupakan panduan umum. Ketersediaan fitur dan batasan konfigurasi bergantung pada penyedia hosting.

### 1. Persiapan Database

- Buat database MySQL melalui panel hosting.
- Catat nama database, username, password, dan hostname database.
- Sesuaikan konfigurasi koneksi database pada file `.env`.
- Pastikan akun database memiliki hak akses yang dibutuhkan oleh proses instalasi.

Jika menggunakan database hasil ekspor dari instalasi sebelumnya, buat backup terlebih dahulu dan sesuaikan proses impor dengan struktur database serta migrasi aplikasi.

### 2. Upload File Aplikasi

Upload file aplikasi ke direktori web hosting yang sesuai, misalnya:

- cPanel: `public_html/`
- InfinityFree: `htdocs/`

Pastikan file dan folder yang dibutuhkan aplikasi tersedia.

Folder `vendor/` tidak disimpan dalam repository GitHub karena termasuk dependensi hasil instalasi. Jika aplikasi membutuhkannya, siapkan dependensi tersebut secara terpisah sebelum aplikasi dijalankan di hosting.

Jangan mengunggah file backup, file konfigurasi lokal, atau kredensial pribadi.

### 3. Konfigurasi Hosting

- Sesuaikan `APP_URL` dengan domain aplikasi.
- Sesuaikan seluruh konfigurasi database.
- Aktifkan ekstensi PHP yang diperlukan.
- Pastikan folder `uploads/` dapat ditulis oleh aplikasi.
- Pastikan folder `config/` dapat ditulis selama proses instalasi.
- Periksa kompatibilitas `.htaccess` dengan konfigurasi server hosting.

### 4. Jalankan Instalasi

Setelah konfigurasi selesai, buka:

`https://domainanda.com/install.php`

Lanjutkan proses instalasi dan pembuatan akun Super Admin pertama.

Pastikan installer terkunci setelah instalasi berhasil.

### 5. Pemeriksaan Keamanan

Sebelum aplikasi digunakan:

- Pastikan file `.env` tidak dapat diakses melalui browser.
- Jangan menyimpan password, API key, atau kredensial database di repository publik.
- Pastikan direktori database, backup, dan file internal tidak dapat diakses langsung.
- Pastikan folder upload tidak dapat digunakan untuk mengeksekusi file PHP.
- Gunakan HTTPS jika tersedia.
- Simpan backup database dan file aplikasi secara berkala.
- Jangan menghapus `config/installed.lock` pada sistem yang sudah terpasang tanpa memahami dampaknya.

**Penting:** Periksa kembali aturan akses `.htaccess` pada server tujuan. Jangan menganggap seluruh direktori `config/` atau `uploads/` sudah terlindungi tanpa melakukan pengujian akses langsung.

---

## 8. Keamanan Aplikasi

Paycloud HRIS menerapkan beberapa mekanisme keamanan, antara lain:

- PDO Prepared Statements untuk interaksi database.
- Password hashing menggunakan `password_hash()`.
- Validasi token CSRF pada proses yang memerlukan perlindungan CSRF.
- Session dan pemeriksaan role untuk membatasi akses.
- Validasi input dan file upload.
- Activity Logs untuk pencatatan aktivitas sistem.
- Installer lock setelah akun Super Admin pertama berhasil dibuat.
- Pembatasan akses HTTP pada script dan direktori internal tertentu.

Keamanan tetap bergantung pada konfigurasi server, pengelolaan kredensial, serta pemeliharaan aplikasi.

---

## 9. Struktur Proyek

```text
HRIS/
â”œâ”€â”€ candidate/
â”œâ”€â”€ config/
â”œâ”€â”€ database/
â”‚   â””â”€â”€ migrations/
â”œâ”€â”€ includes/
â”‚   â””â”€â”€ middleware/
â”œâ”€â”€ modules/
â”‚   â”œâ”€â”€ accounts/
â”‚   â”œâ”€â”€ activity_logs/
â”‚   â”œâ”€â”€ assets/
â”‚   â”œâ”€â”€ bpjs/
â”‚   â”œâ”€â”€ contracts/
â”‚   â”œâ”€â”€ employees/
â”‚   â”œâ”€â”€ offboarding/
â”‚   â”œâ”€â”€ onboarding/
â”‚   â”œâ”€â”€ payroll/
â”‚   â”œâ”€â”€ performance/
â”‚   â”œâ”€â”€ recruitment/
â”‚   â””â”€â”€ settings/
â”œâ”€â”€ uploads/
â”œâ”€â”€ .env.example
â”œâ”€â”€ .gitignore
â”œâ”€â”€ .htaccess
â”œâ”€â”€ install.php
â”œâ”€â”€ login.php
â””â”€â”€ index.php
```

Struktur di atas merupakan gambaran direktori utama. File pendukung dan modul lainnya tetap mengikuti struktur repository.

---

## 10. Pengembangan dan Pemeliharaan

Sebelum melakukan perubahan pada aplikasi:

1. Backup database.
2. Backup file yang akan dimodifikasi.
3. Periksa perubahan kode.
4. Jalankan pemeriksaan sintaks PHP.
5. Jalankan regression test pada modul yang terdampak.
6. Periksa kembali hak akses dan keamanan.
7. Pastikan aplikasi berjalan normal sebelum deployment.

Jangan menjalankan migrasi atau perubahan database pada lingkungan produksi tanpa backup dan pemeriksaan terlebih dahulu.

---

**Paycloud HRIS â€” Cute Professional Edition**
*Human Resource Information System*
