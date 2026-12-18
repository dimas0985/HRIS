# Paycloud HRIS — Cute Professional Edition

Aplikasi Human Resource Information System (HRIS) berbasis web menggunakan **PHP 8+**, **MySQL/MariaDB (PDO)**, **Tailwind CSS**, **PhpSpreadsheet**, **Dompdf**, dan **PHPMailer**.

---

## 1. Link Akses Web (XAMPP Lokal)

Pastikan **Apache** dan **MySQL** di XAMPP Control Panel sudah aktif, lalu buka URL berikut di browser:

### Portal Internal (Super Admin HRD, Staff HRD, Finance)
- **Login Internal:** `http://localhost/HRIS/login.php`
- **Dashboard Utama HRIS:** `http://localhost/HRIS/index.php`
- **Recruitment & Pipeline Kandidat:** `http://localhost/HRIS/modules/recruitment/index.php`
- **Kelola Lowongan Kerja:** `http://localhost/HRIS/modules/recruitment/vacancies.php`
- **Data Karyawan:** `http://localhost/HRIS/modules/employees/index.php`
- **Kontrak Kerja:** `http://localhost/HRIS/modules/contracts/index.php`
- **Performance Review:** `http://localhost/HRIS/modules/performance/index.php`
- **Payroll & PPh 21 TER:** `http://localhost/HRIS/modules/payroll/index.php`
- **BPJS Karyawan:** `http://localhost/HRIS/modules/bpjs/index.php`
- **Onboarding Kanban:** `http://localhost/HRIS/modules/onboarding/index.php`
- **Offboarding & Exit Clearance:** `http://localhost/HRIS/modules/offboarding/index.php`
- **Aset Perusahaan:** `http://localhost/HRIS/modules/assets/index.php`
- **Account Management (Super Admin):** `http://localhost/HRIS/modules/accounts/index.php`
- **Company Settings (Super Admin):** `http://localhost/HRIS/modules/settings/index.php`
- **Activity Logs (Super Admin):** `http://localhost/HRIS/modules/activity_logs/index.php`

### Portal Kandidat (Pelamar Kerja)
- **Registrasi Kandidat:** `http://localhost/HRIS/candidate/register.php`
- **Login Kandidat:** `http://localhost/HRIS/candidate/login.php`
- **Dashboard Kandidat:** `http://localhost/HRIS/candidate/dashboard.php`
- **Formulir Lamaran Kerja:** `http://localhost/HRIS/candidate/apply.php`
- **Riwayat & Status Lamaran:** `http://localhost/HRIS/candidate/applications.php`
- **Profil Kandidat:** `http://localhost/HRIS/candidate/profile.php`

### Instalasi & Pengujian Database
- **Installer Sistem:** `http://localhost/HRIS/install.php` *(otomatis terkunci oleh `config/installed.lock` setelah Super Admin pertama dibuat)*
- **Cek Koneksi & Skema Database:** `http://localhost/HRIS/database/connection_test.php`

---

## 2. Jenis Akun & Hak Akses

| Role | Tabel | Akses Utama |
| :--- | :--- | :--- |
| **Super Admin HRD** | `users` | Akses penuh ke seluruh modul HRIS, Account Management, Company Settings, dan Activity Logs |
| **Staff HRD** | `users` | Mengelola Lowongan, Recruitment, Karyawan, Kontrak, Performance, BPJS, Onboarding, Offboarding, dan Aset |
| **Finance** | `users` | Mengakses modul Payroll, perhitungan PPh 21 TER & BPJS, Slip Gaji, serta Export Excel/PDF Payroll |
| **Kandidat** | `candidate_accounts` | Registrasi, login, melamar lowongan terbuka, upload CV, memantau status & jadwal interview miliknya sendiri |

> Catatan: Akun internal (`Staff HRD` dan `Finance`) hanya dapat dibuat oleh **Super Admin HRD** melalui menu **Account Management**.

---

## 3. Informasi Database

- **Nama Database:** `paycloud_hris`
- **Jumlah Tabel:** 24 tabel (`database/database.sql`)
- **Konfigurasi Koneksi:** `config/database.php` (membaca `.env`, environment variable server, atau `config/database.local.php`)
- **Skrip Setup Aman:** `database/setup.php` (tidak menghapus database/tabel yang sudah ada)

---

## 4. Konfigurasi `.env` & SMTP Email

Sistem mendukung konfigurasi melalui file `.env` di root proyek (salin dari `.env.example`):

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

- Saat `SMTP_ENABLED=false` (default di XAMPP lokal), seluruh fitur aplikasi tetap berjalan normal tanpa error, dan status `email_verified_at` kandidat tetap `NULL`.
- Saat `SMTP_ENABLED=true` di hosting cPanel, fitur verifikasi email registrasi, reset password kandidat, serta notifikasi email perubahan status & jadwal interview akan aktif otomatis.

---

## 5. Panduan Singkat Deployment (cPanel / InfinityFree)

1. **Database:**
   - Ekspor database `paycloud_hris` dari `http://localhost/phpmyadmin`.
   - Jika deploy ke **InfinityFree**, hapus baris `CREATE DATABASE ...;` dan `USE paycloud_hris;` di bagian atas file `.sql` sebelum diimpor ke phpMyAdmin hosting.
2. **Upload File:**
   - Upload seluruh isi folder proyek (termasuk `vendor/`, `config/`, `uploads/`, `.htaccess`) ke `public_html/` (cPanel) atau `htdocs/` (InfinityFree).
   - Pastikan folder `uploads/` memiliki izin tulis (`755`).
3. **Konfigurasi Hosting:**
   - Buat file `.env` di root folder hosting dengan `APP_URL`, `DB_*`, dan `SMTP_*` (atau gunakan `config/database.local.php`).
   - Pastikan versi PHP di hosting adalah **PHP 8.1 / 8.2+** dengan ekstensi `pdo_mysql`, `fileinfo`, `mbstring`, `dom`, `gd`, dan `zip` aktif.
4. **Keamanan:**
   - File `.env`, `config/database.php`, dan folder `uploads/` telah dilindungi oleh `.htaccess` agar tidak dapat diakses langsung dari browser.
