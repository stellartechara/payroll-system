# Sistem Penggajian (Payroll System)

[![Tests](https://github.com/stellartechara/payroll-system/actions/workflows/tests.yml/badge.svg)](https://github.com/stellartechara/payroll-system/actions/workflows/tests.yml)

Aplikasi web penggajian bulanan untuk perusahaan menengah di Indonesia: perhitungan lembur, iuran BPJS, dan PPh 21 metode TER, dengan alur persetujuan berlapis, penguncian periode, jejak audit, dan slip gaji PDF.

Proyek ini dibuat sebagai **portofolio**. Fokusnya bukan sekadar menghitung gaji, tetapi menunjukkan bagaimana sistem yang memegang data sensitif dan uang dirancang supaya benar, dapat ditelusuri, dan sulit disalahgunakan.

> **Status:** Fase 1 (MVP) selesai, ditambah PPh 21 masa pajak terakhir dan pro-rata dari Fase 2, dan teruji (331 test otomatis). Belum pernah dipakai di produksi. Lihat [Keterbatasan](#keterbatasan-dan-rencana) sebelum menganggap angka-angkanya benar secara hukum.

## Yang perlu diketahui lebih dulu

- **Bukan nasihat pajak atau hukum.** Tabel TER PPh 21 ditranskripsi dari Lampiran A, B, dan C PP No. 58 Tahun 2023. Seluruh **tarif dan batas upah BPJS** serta **pengali lembur** pada data awal adalah nilai ilustrasi dan **belum divalidasi oleh praktisi pajak atau HR**. Semuanya disimpan sebagai parameter berversi, bukan ditanam di kode, supaya mudah dikoreksi.
- **Satu perusahaan per instalasi** (single-tenant). Multi-tenant/SaaS bukan bagian dari versi ini.
- **PPh 21 masa pajak terakhir** (Desember atau bulan karyawan berhenti, tarif progresif Pasal 17) dan **pro-rata** bagi karyawan yang masuk atau berhenti di tengah bulan sudah ada untuk kasus standar. Berkas impor XML untuk Coretax dan penyetahunan bagi pegawai yang kewajiban pajaknya mulai atau berakhir di tengah tahun (mis. WNA) belum ada (Fase 2).
- Penguncian di level database memakai **trigger MariaDB/MySQL**, jadi tidak portabel ke PostgreSQL tanpa penulisan ulang.

## Tangkapan layar

Seluruh data pada gambar berikut fiktif (seeder demo).

![Dasbor dengan menu sesuai peran](docs/screenshots/01-dasbor.png)
*Dasbor dengan menu sesuai peran*

![Halaman periode payroll dengan aksi sesuai peran dan status](docs/screenshots/02-payroll-periode.png)
*Halaman periode payroll dengan aksi sesuai peran dan status*

![Slip gaji PDF (NPWP dan rekening tersamarkan)](docs/screenshots/03-slip-gaji.png)
*Slip gaji PDF (NPWP dan rekening tersamarkan)*

![Audit log hanya-baca dengan nilai lama dan baru](docs/screenshots/04-audit-log.png)
*Audit log hanya-baca dengan nilai lama dan baru*

![Parameter regulasi berversi dengan tanggal berlaku](docs/screenshots/05-parameter-regulasi.png)
*Parameter regulasi berversi dengan tanggal berlaku*

## Fitur

**Data induk**
- Jabatan (gaji pokok dan tunjangan tetap) dan karyawan, dengan soft delete.
- NIK, NPWP, dan nomor rekening **terenkripsi**, tampil **tersamarkan**, dan NIK dapat dicari lewat *blind index* tanpa mendekripsi data.

**Masukan bulanan**
- Bonus/insentif, denda, dan kasbon per karyawan.
- Lembur dicatat **per hari** (tanggal, jenis hari, durasi dalam menit).

**Mesin hitung** (`app/Payroll`, kelas PHP murni yang dapat diuji tanpa database)
- Lembur: 1/173 upah bulanan, pengali berjenjang dan batas 4 jam per hari (hari kerja) berlaku **per hari**, pembulatan rupiah sekali per bulan, peringatan bila melewati 18 jam per minggu.
- BPJS porsi karyawan: JHT, JP (berplafon), Kesehatan (berplafon). JKK dan JKM porsi perusahaan masuk ke bruto pajak.
- PPh 21 TER bulanan: kategori A/B/C dipetakan dari status PTKP, tarif dibaca dari tabel resmi, dengan **penalti tanpa NPWP** (pengali dapat dikonfigurasi).
- PPh 21 masa pajak terakhir (Desember atau bulan karyawan berhenti): pajak setahun dengan tarif progresif Pasal 17 (biaya jabatan, iuran JHT dan JP, PTKP, PKP dibulatkan ke bawah ke ribuan) dikurangi pajak yang sudah dipotong. Hasil negatif dikembalikan kepada karyawan. Bulan-bulan sebelumnya wajib sudah Approved atau Paid, dan data yang hilang diberi peringatan, dan perusahaan yang baru memakai aplikasi di tengah tahun memasukkan saldo awal (total akumulasi per karyawan, boleh lewat CSV). Tiga contoh resmi PMK 168/2023 menjadi test acuan.
- Pro-rata gaji pokok dan tunjangan tetap bagi karyawan yang masuk atau berhenti di tengah bulan, dengan dua metode yang dipilih lewat konfigurasi: `calendar` (hari bekerja dibagi hari kalender) atau `working_days` (hari kerja dibagi pembagi PP 36/2021 Pasal 17, yaitu 21 atau 25). Lembur tetap memakai upah penuh sebulan, dan setiap perhitungan proporsional diberi peringatan serta tampil di slip.
- THR keagamaan: usulan otomatis menurut Permenaker 6/2016 (masa kerja 12 bulan atau lebih mendapat 1 bulan upah, 1 sampai kurang dari 12 bulan mendapat masa kerja dibagi 12, dengan upah gaji pokok ditambah tunjangan tetap), dapat diubah HR sebelum disimpan. THR dan bonus tahunan masuk ke bruto pajak bulan itu (tarif TER mengikuti total bruto) dan tidak memengaruhi dasar iuran BPJS.
- Impor lembur per hari dari CSV: templat berisi karyawan periode, pemisah koma atau titik koma, tanggal 2026-03-10 atau 10/03/2026, jenis hari hari_kerja atau libur, dan durasi dalam menit. Semua baris divalidasi dengan aturan lembur yang sama seperti layar Lembur per hari, dan satu baris yang salah membatalkan seluruh impor.
- Koreksi setelah periode terkunci: periode yang sudah disetujui atau dibayar tidak pernah diubah. HR mencatat koreksi kurang bayar (masuk bruto pajak bulan pembayaran seperti bonus, BPJS tidak berubah) atau lebih bayar (dipotong dari take home pay) pada periode Draft berikutnya, dengan alasan wajib, baris tersendiri di slip, catatan untuk pemeriksa, dan audit log. Perlakuan pajak koreksi lebih bayar adalah asumsi yang perlu diverifikasi.
- Rekap BPA1: lembar kerja per karyawan (PDF) dan CSV seluruh karyawan berisi angka bagian B formulir bukti pemotongan PPh 21 pegawai tetap (angka 8 sampai 23, rincian penghasilan, dan identitas pemotong dari pengaturan), dihitung dari periode yang sudah terkunci. Ini bukan bukti potong resmi: dokumen yang sah hanya diterbitkan lewat Coretax (e-Bupot). NIK dan NPWP disamarkan, dan setiap catatan yang perlu diperiksa (saldo awal, tanpa NPWP, lebih potong, kurang dari setahun) ditandai.
- Semua uang berupa **bilangan bulat** (rupiah), persen dalam basis poin. Tidak ada float.

**Alur persetujuan**
- Draft → Terverifikasi → Disetujui (terkunci) → Dibayar, serta pengembalian ke Draft dengan alasan wajib.
- **Pemisahan tugas**: yang membuat atau menghitung tidak boleh memverifikasi atau menyetujui, dan verifikator tidak boleh menyetujui periode yang sama (dapat dimatikan lewat konfigurasi untuk perusahaan kecil).
- **Pemeriksaan data basi**: sidik jari (hash) seluruh masukan disimpan saat dihitung. Bila data berubah sebelum Verifikasi atau Persetujuan, aksi ditolak sampai payroll dihitung ulang.

**Keluaran dan portal**
- Slip gaji PDF, hanya untuk periode berstatus **Dibayar**, hanya milik karyawan yang sedang login.
- Setiap unduhan tercatat di audit log.

**Administrasi**
- Parameter regulasi **berversi** dengan tanggal berlaku. Nilai lama tidak pernah diubah, perubahan hanya dengan menambah versi baru, dan tidak boleh berlaku surut ke periode yang sudah terkunci.
- Pembaruan tabel TER lewat unggah CSV dengan pemeriksaan integritas, pratinjau, dan perbandingan dengan versi sebelumnya.
- Manajemen pengguna: kata sandi sementara acak yang tampil sekali, ganti sandi wajib saat login pertama, nonaktifkan akun (sesi langsung diakhiri), dan reset sandi.
- Layar Audit Log hanya-baca dengan filter.

## Peran dan hak akses

| Peran | Wewenang | Tidak boleh |
|---|---|---|
| Super Admin | Kelola pengguna, parameter regulasi, baca audit log | Menjalankan atau menyetujui payroll |
| HR Admin | Data karyawan dan jabatan, variabel dan lembur, menghitung payroll | Memverifikasi, menyetujui, membaca audit log |
| HR/Finance Manager | Memeriksa draf, Verifikasi atau Kembalikan, baca audit log | Mengubah data payroll |
| Direksi | Setujui dan kunci, tandai dibayar, kembalikan | Mengubah data payroll |
| Karyawan | Melihat dan mengunduh slip miliknya sendiri | Melihat data orang lain |

Hak akses ditegakkan di sisi server (middleware per route dan pemeriksaan ulang di service), bukan hanya dengan menyembunyikan menu.

## Alur payroll

```mermaid
stateDiagram-v2
    [*] --> Draft: HR membuat periode
    Draft --> Draft: HR input variabel dan lembur, lalu Hitung
    Draft --> Verified: Manager verifikasi
    Draft --> Draft: Manager kembalikan dengan catatan
    Verified --> Approved: Direksi setujui (periode terkunci)
    Verified --> Draft: Manager atau Direksi kembalikan dengan alasan
    Approved --> Paid: Direksi tandai dibayar
    Paid --> [*]
```

Verifikasi dan Persetujuan ditolak bila masukan berubah sejak perhitungan terakhir. Setelah Approved, data periode tidak dapat diubah, bahkan lewat SQL langsung (lihat trigger di bawah).

## Contoh perhitungan

Karyawan K/0, gaji pokok Rp20.000.000, tunjangan tetap Rp10.000.000, JKK 0,5% dan JKM 0,3% dari gaji pokok:

| Langkah | Hasil |
|---|---|
| Penghasilan tunai | Rp30.000.000 |
| JKK + JKM (dibayar perusahaan) | Rp160.000 |
| Bruto pajak | Rp30.160.000 |
| TER kategori A, rentang tarif 13% | PPh 21 Rp3.920.800 |
| JHT 2% + JP 1% (plafon) + Kesehatan 1% (plafon) | Rp825.474 |
| **Take home pay** | **Rp25.253.726** |

Kasus ini (diambil dari contoh DDTCNews) menjadi test acuan `TCPAY-11`, dijalankan lewat mesin hitung murni, lewat database, dan lewat layar.

Untuk masa pajak terakhir, contoh resmi PMK 168/2023 (K/0, bruto setahun Rp450.960.000, iuran pensiun Rp1.200.000, zakat Rp2.400.000, PPh Januari sampai November Rp50.120.000) menghasilkan PKP Rp382.860.000, pajak setahun Rp64.715.000, dan **PPh Desember Rp14.595.000**. Dua contoh resmi lain, yang sama-sama berakhir dengan kelebihan potong (masuk atau berhenti di tengah tahun), juga menjadi test.

## Keputusan keamanan dan alasannya

| Keputusan | Alasan |
|---|---|
| Kolom NIK, NPWP, dan rekening dienkripsi di level aplikasi, NIK dicari lewat HMAC (*blind index*) | MySQL/MariaDB tidak punya enkripsi per kolom bawaan. Ciphertext berbeda tiap kali, jadi tidak dapat dicari atau diberi `UNIQUE` langsung. HMAC memakai kunci aplikasi karena NIK berpola dan hash polos mudah ditebak. |
| Penguncian periode dengan **trigger database** selain di aplikasi | Bug di aplikasi atau SQL langsung tidak boleh bisa mengubah payroll yang sudah disetujui. Berlaku untuk hasil payroll, variabel, lembur, dan status periode. |
| Audit log *append-only* (trigger) dan **tidak memuat data sensitif** | Jejak audit tidak boleh diubah, dan juga tidak boleh menjadi sumber kebocoran data pribadi. Kolom sensitif hanya dicatat sebagai `***`. |
| Pemisahan tugas di service, bukan hanya di UI | Orang yang menghitung tidak boleh menyetujui hasilnya sendiri, meskipun memanggil endpoint langsung. |
| Rate limiting login (5 per menit per IP dan per email), pesan galat seragam | Menyulitkan tebakan kata sandi dan penebakan email mana yang terdaftar. |
| Kata sandi sementara acak (16 karakter), tampil sekali, wajib diganti | Admin tidak perlu mengetahui kata sandi pengguna, dan tidak ada kata sandi bawaan di kode. |
| Slip diambil dari identitas akun yang login, bukan dari URL | Mengubah ID di URL tidak dapat membuka slip orang lain. |
| Parameter regulasi berversi dan dijaga trigger | Slip lama dapat dihitung ulang dengan aturan yang berlaku saat itu, dan aturan baru tidak bisa merusak periode terkunci. |
| Uang sebagai bilangan bulat | Menghindari galat pembulatan floating point. |

**Cakupan audit:** perubahan lewat model Eloquent tercatat otomatis. Perubahan yang dilakukan langsung lewat SQL (misalnya oleh administrator database) tidak tercatat oleh aplikasi dan hanya dapat dicegah dengan pembatasan hak akses database.

## Menjalankan secara lokal (Ubuntu)

Kebutuhan: PHP 8.3 dengan ekstensi `mbstring xml curl zip gd intl bcmath` dan driver `mysql`, Composer, Node.js, serta MariaDB atau MySQL.

```bash
# Ubuntu 24.04 (PHP 8.3 sudah bawaan). Ubuntu 22.04 perlu ppa:ondrej/php terlebih dahulu.
sudo apt install -y git curl unzip php8.3-cli php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath php8.3-mysql mariadb-server

sudo mysql -e "CREATE DATABASE payroll CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'payroll'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_KATA_SANDI_SENDIRI';
GRANT ALL PRIVILEGES ON payroll.* TO 'payroll'@'localhost'; FLUSH PRIVILEGES;"

git clone <url-repositori> payroll-system && cd payroll-system
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`: atur `DB_CONNECTION=mariadb` (atau `mysql`), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, dan sebaiknya `APP_TIMEZONE=Asia/Jakarta`. Opsional: `PAYROLL_WORK_PATTERN` (`5` atau `6` hari kerja per minggu) dan `PAYROLL_PRORATE_METHOD` (`calendar` atau `working_days`). Lalu:

```bash
php artisan migrate
php artisan db:seed            # peran, parameter regulasi (nilai ilustrasi), dan tabel TER
npm install && npm run build
php artisan payroll:create-user admin@contoh.test super_admin --name="Admin"
php artisan serve              # http://127.0.0.1:8000
```

Perintah `payroll:create-user` meminta kata sandi secara interaktif (minimal 12 karakter). Akun lain dibuat dari layar **Manajemen Pengguna**. Kata sandi sebuah akun dapat diganti lewat `php artisan payroll:reset-password <email>`, yang juga mengakhiri semua sesi akun itu.

> Jika `migrate` gagal dengan pesan tentang *binary logging* saat membuat trigger, jalankan `sudo mysql -e "SET GLOBAL log_bin_trust_function_creators = 1;"` lalu ulangi.

**Simpan `APP_KEY` dengan aman.** Data NIK, NPWP, dan rekening terenkripsi dengan kunci itu. Bila kunci hilang atau diganti, data yang sudah tersimpan tidak dapat dibaca lagi.

## Mencoba dengan data demo

Data demo seluruhnya **fiktif** dan dibuat saat dijalankan. Kata sandi akun demo **dibuat acak** dan ditampilkan **sekali** di terminal, tidak ada kata sandi bawaan di repositori. Seeder menolak berjalan di `APP_ENV=production` dan menolak database yang sudah berisi data, jadi pakai database terpisah (perintah `migrate:fresh` mengosongkan database yang dituju):

```bash
sudo mysql -e "CREATE DATABASE payroll_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON payroll_demo.* TO 'payroll'@'localhost'; FLUSH PRIVILEGES;"

# Berkas lingkungan khusus demo (diabaikan git lewat pola .env.*)
cp .env .env.demo
sed -i 's/^DB_DATABASE=.*/DB_DATABASE=payroll_demo/' .env.demo

APP_ENV=demo php artisan migrate:fresh
APP_ENV=demo php artisan db:seed --class=DemoSeeder
APP_ENV=demo php artisan serve
```

Isinya: 4 jabatan, 8 karyawan (dua tanpa NPWP untuk memperlihatkan penalti tarif), 3 periode (dua sudah **Dibayar** lewat alur workflow yang sama dengan aplikasi, satu **Draft** yang sudah dihitung), dan 6 akun. Coba:

1. Masuk sebagai **Manager**, buka periode Draft, klik **Verifikasi**.
2. Masuk sebagai **Direksi** (jendela *incognito* agar sesi terpisah), lalu **Setujui & kunci** dan **Tandai dibayar**.
3. Masuk sebagai **Karyawan** dan unduh slip PDF. Akun demo kedua tanpa NPWP, sehingga slipnya memperlihatkan penalti tarif.

## Pengujian

```bash
sudo mysql -e "CREATE DATABASE payroll_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON payroll_test.* TO 'payroll'@'localhost'; FLUSH PRIVILEGES;"
php artisan test
```

> **Peringatan:** test memakai `RefreshDatabase`, yang **menghapus seluruh isi database yang dipakai**. Pastikan `phpunit.xml` menunjuk ke `payroll_test`, bukan database kerja.

331 test, mencakup antara lain:

- **Mesin hitung**: kasus acuan TCPAY-11, plafon BPJS, pemetaan kategori TER, penalti NPWP, lembur per hari dan batas harian, serta contoh resmi dari Penjelasan PP 58/2023.
- **Integritas tabel TER**: rentang menyambung, tarif tidak pernah turun, titik awal dan akhir.
- **Keamanan**: pembatasan peran (403), pemisahan tugas, penguncian periode termasuk lewat SQL langsung, audit log tidak dapat diubah, data sensitif tidak bocor ke audit log atau tampilan, pencegahan IDOR pada slip, pembatasan percobaan login, dan pencegahan injeksi HTML.
- **Alur**: workflow lengkap lewat layar, pemeriksaan data basi, parameter berversi, seeder demo, PPh 21 masa pajak terakhir (termasuk kelebihan potong dan data bulan yang hilang), dan pro-rata (kedua metode, lembur dengan upah penuh).

Satu keterbatasan test integritas TER: rentang yang menyambung dan tarif yang naik tidak dapat menangkap angka batas yang keliru namun masih "masuk akal". Cocokkan sampel baris `database/data/ter_rates.csv` dengan lampiran resmi setiap kali berkas itu berubah.

## Struktur proyek

```
app/
  Payroll/        Mesin hitung, workflow, parameter regulasi, sidik jari masukan, penyusun slip
  Audit/          Pencatat audit dan trait Auditable
  Http/           Controller, middleware peran/akun aktif/ganti sandi, form request
  Models/         Model Eloquent (kolom sensitif terenkripsi)
  Support/        Penyamaran data (Mask) dan konversi nilai parameter
  Console/Commands/  payroll:create-user, payroll:reset-password
config/           modules.php (menu dan peran), regulation.php (katalog parameter), payroll.php
database/
  migrations/     Skema, trigger penguncian, dan pengaman parameter regulasi
  seeders/        Peran, parameter regulasi, tabel TER, dan data demo
  data/           ter_rates.csv (tabel TER resmi), README.md
scripts/          audit-repo.sh (pemeriksaan sebelum publikasi)
tests/            Unit dan Feature
```

## Struktur data

```mermaid
erDiagram
    positions ||--o{ employees : "memiliki"
    employees |o--o| users : "akun login"
    payroll_periods ||--o{ payroll_items : "berisi"
    employees ||--o{ payroll_items : "digaji"
    payroll_items ||--o{ payroll_item_lines : "rincian"
    payroll_periods ||--o{ monthly_variables : "masukan"
    employees ||--o{ monthly_variables : "memiliki"
    payroll_periods ||--o{ overtime_entries : "masukan"
    employees ||--o{ overtime_entries : "memiliki"
    payroll_periods ||--o{ payroll_adjustments : "koreksi"
    users ||--o{ audit_logs : "pelaku"

    employees {
        bigint id PK
        bigint position_id FK
        string employee_number
        string ptkp_status
        text nik_ktp "terenkripsi"
        char nik_ktp_hash "blind index"
        text npwp "terenkripsi"
        text bank_account "terenkripsi"
    }
    users {
        bigint id PK
        bigint employee_id FK
        bool is_active
        bool must_change_password
    }
    payroll_periods {
        bigint id PK
        int year
        int month
        string status "draft verified approved paid"
        char inputs_fingerprint
    }
    payroll_items {
        bigint id PK
        bigint period_id FK
        bigint employee_id FK
        bigint gross_cash
        bigint gross_tax
        bigint pension_employee
        bigint pph21
        bigint take_home_pay
        json params_snapshot
    }
    overtime_entries {
        bigint id PK
        date work_date
        string day_type
        int minutes
    }
    regulation_parameters {
        string key
        string value
        date effective_from
    }
    ter_rates {
        char category
        bigint min_gross
        bigint max_gross
        int rate_bps
        date effective_from
    }
    tax_brackets {
        int layer_order
        bigint upper_limit
        int rate_bps
        date effective_from
    }
```

Tabel pendukung: `roles` dan tabel izin (paket Spatie Permission), `overtime_multipliers` (pengali lembur berversi), `salary_components` dan `employee_components` (disiapkan untuk komponen gaji tambahan, belum dipakai oleh mesin hitung).

## Keterbatasan dan rencana

Belum ada, dan sengaja ditulis terus terang:

- Berkas impor XML untuk Coretax (bukti potong resmi hanya dapat diterbitkan lewat Coretax) dan penyetahunan bagi pegawai yang kewajiban pajaknya mulai atau berakhir di tengah tahun (mis. WNA). PPh 21 masa pajak terakhir memakai status PTKP saat ini (belum ada riwayat perubahan status) dan saldo awal untuk bulan sebelum sistem dipakai dimasukkan lewat menu Saldo Awal Pajak (total akumulasi per karyawan, boleh lewat CSV). Saldo dari bukti potong 1721-A1 pemberi kerja sebelumnya belum didukung.
- THR hanya untuk pekerja bulanan (pekerja harian dengan upah rata-rata belum didukung), masa kerja dihitung dalam bulan penuh, dan ketentuan bagi karyawan yang berhenti dalam 30 hari sebelum hari raya perlu diverifikasi ke teks peraturan.
- Pro-rata belum memakai kalender libur nasional (metode hari kerja menganggap setiap Senin sampai Jumat atau Sabtu sebagai hari kerja), belum ada potongan karena mangkir atau cuti tanpa upah, dan basis iuran BPJS dari upah proporsional adalah asumsi yang perlu diverifikasi.
- Porsi BPJS perusahaan selain JKK dan JKM belum dihitung. Basis JKK/JKM memakai gaji pokok, dan perlakuan premi Kesehatan perusahaan terhadap bruto pajak belum ditetapkan.
- Berkas pembayaran massal bank, impor berkas Excel (.xlsx) dan data kehadiran, notifikasi email, "lupa kata sandi" mandiri, 2FA, serta reversal periode terkunci dengan otorisasi Direksi (koreksi lewat penyesuaian pada periode berikutnya sudah tersedia).
- Pengali lembur belum dapat diubah lewat layar (hanya lewat seeder), meskipun sudah dijaga trigger.
- Belum divalidasi oleh praktisi pajak atau HR, dan belum diuji beban.
- Satu perusahaan per instalasi.

**Rencana v2.0** (urutan prioritas):

1. Berkas impor XML untuk Coretax (lembar kerja dan CSV rekap BPA1 sudah tersedia) dan pelaporan SPT Masa.
2. Reversal periode terkunci dengan otorisasi Direksi (koreksi lewat penyesuaian pada periode berikutnya sudah tersedia).
3. Impor berkas Excel (.xlsx) dan data kehadiran (hadir, mangkir, cuti); impor lembur dari CSV sudah tersedia.
4. Berkas pembayaran massal bank.
5. Porsi BPJS perusahaan selain JKK dan JKM (butuh verifikasi tarif).
6. Notifikasi email dan "lupa kata sandi" mandiri.
7. Autentikasi dua faktor (2FA).
8. Penghasilan dari pemberi kerja sebelumnya (butuh verifikasi ketentuan).

**Catatan penerapan produksi** (belum dilakukan): jalankan di balik HTTPS dengan `APP_DEBUG=false`, gunakan Nginx dengan PHP-FPM, beri pengguna database hak minimum, cadangkan database dan `APP_KEY` secara terpisah, dan pertimbangkan membatasi hak `UPDATE`/`DELETE` pada tabel `audit_logs` di level database sebagai lapisan tambahan.

## Dokumentasi

- Spesifikasi kebutuhan perangkat lunak (SRS): [docs/SRS-sistem-penggajian.pdf](docs/SRS-sistem-penggajian.pdf) (versi 2.7, 30 Desember 2026)
- Aturan data regulasi dan cara memperbarui tabel TER: `database/data/README.md`.

## Lisensi

Hak cipta © 2026 stellarTechara. Semua hak dilindungi. Kode ini dibagikan untuk keperluan portofolio dan peninjauan; penyalinan, penggunaan ulang, dan distribusi memerlukan izin tertulis dari penulis. Penulis dapat menetapkan lisensi lain di kemudian hari.
