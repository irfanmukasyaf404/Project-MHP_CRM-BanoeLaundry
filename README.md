# CRM Banoe Laundry Express Jogja (Tahap 1 P11 + Tahap 2 P12)

Sistem Customer Relationship Management (CRM) untuk operasional dan manajemen Banoe Laundry Express Jogja berdasarkan Product Requirements Document (PRD) Worksheet P11/P12.

## Syarat Sistem
- PHP 8+ dengan ekstensi `pdo_sqlite` dan `sqlite3` aktif (cek: `php -m | grep -i sqlite`). Jika ekstensi belum aktif, aktifkan `pdo_sqlite` pada konfigurasi PHP sebelum menjalankan aplikasi.

## Cara Menjalankan
1. Jalankan server lokal di folder ini:
   ```bash
   php -S localhost:8000
   ```
2. Buka browser di [http://localhost:8000](http://localhost:8000).
3. Database `crm.sqlite` dibuat otomatis lengkap dengan data awal.
   *(Jika ingin reset database ke kondisi awal, cukup hapus file `crm.sqlite` lalu buka kembali browser).*

## Cakupan Fitur & Halaman Aplikasi
1. **Dashboard KPI Layanan (Strategi WO1 - Peran Pemilik):**
   - Menampilkan 4 KPI utama: Rata-rata waktu respons (26,2m / target &le; 15m), % respons cepat (50% / target &ge; 90%), % tiket keluhan sesuai SLA 8 jam (100% / target &ge; 90%), dan % ketepatan waktu pesanan (93,3% / target &ge; 90%).
   - Tabel evaluasi pemenuhan 7 Metrik Keberhasilan CRM (WO2, WO1, WT2, WT1, SO1).
   - Penjelasan transparansi rumus dan data numerator/denominator.
   - Tombol **"🔄 Reset Data Baseline"** untuk mengembalikan data ke persis seperti tangkapan layar Gambar 12.3, 12.4, dan 12.5.

2. **Data Pelanggan (Strategi WO2):**
   - Direktori pelanggan, segmentasi (Mahasiswa / Pekerja muda), preferensi izin data & promosi, dan penanda pelanggan pasif (> 30 hari).
   - Fitur input data pelanggan baru dengan normalisasi nomor WhatsApp otomatis (misal: `08...`, `+62...`, atau `8...` otomatis diformat ke `628...`).
   - Fitur otomatis hubungi pelanggan via WhatsApp saat data baru disimpan (disertai tombol **"📲 Masuk ke WhatsApp (wa.me)"**, opsi buka otomatis, dan tombol **"💬 Tinjau Pesan Sambutan"**).
   - Tabel direktori pelanggan dilengkapi tombol **"📲 Hubungi WA"** dan **"💬 Tinjau"** untuk seluruh pelanggan aktif maupun baru.
   - Fitur pencarian instan nama & Customer ID.

3. **Kampanye Reaktivasi Pelanggan Pasif (Strategi SO1):**
   - Penyaringan otomatis pelanggan pasif (> 30 hari) yang menyetujui promosi (kepatuhan UU PDP).
   - Tombol **"📲 Buka wa.me"** (menggunakan nomor yang tersimpan dan valid; tidak membuat nomor pengganti) dan tombol **"💬 Tinjau Chat WA"** dengan simulasi chat bubble WhatsApp personal voucher 20%. Tautan membuka WhatsApp di tab baru; pengiriman tetap dilakukan pengguna.
   - Form pencatatan riwayat kampanye dan pelacakan transaksi kembali (target &ge; 25%).

4. **Ticketing Keluhan & Pengingat SLA (Strategi WT2):**
   - Pembuatan dan eskalasi tiket keluhan (*OPEN &rarr; IN PROGRESS &rarr; RESOLVED &rarr; CLOSED*).
   - Penandaan tiket **LEWAT SLA** (&gt; 8 jam).
   - Pemeriksaan tiket yang melewati SLA 8 jam, pencatatan log pengingat simulasi ke PIC (*Irfan, Embun, Shalahuddin*) dengan kontrol frekuensi 24 jam.
   - Tombol **"✉️ Buka Email PIC"** menampilkan pratinjau pesan simulasi. Versi prototipe ini BELUM mengirim email sungguhan; integrasi SMTP perlu dikonfigurasi terpisah.
   - **Fitur Kompensasi Pemulihan Layanan (Service Recovery):** Opsi pemilihan kompensasi (Voucher Diskon 20%-30%, Gratis Cuci 2 Kg, Free Delivery, Refund/Downgrade, Ganti Rugi Kerusakan), penerbitan kode voucher unik (`KOMP-BLT...`), serta tombol **"📲 Kirim Kompensasi via WhatsApp"** dan **"💬 Tinjau"**.
   - Tabel **Log Rekapitulasi Kompensasi & Service Recovery** untuk audit kepatuhan pemulihan kepuasan pelanggan.

5. **Template Balasan & Log Respons (Strategi WO1):**
   - Template pesan respons cepat (`/halo`, `/status`, `/siap`, `/telat`, `/kompensasi`, `/keluhan`, `/selesai`).
   - Pencatatan waktu pesan masuk dan waktu dibalas. Kedua waktu dapat memakai waktu saat ini atau diisi manual untuk skenario uji (misalnya 10:00 dan 10:12).

6. **Status Pesanan & Estimasi Selesai (Strategi WT1):**
   - Input pesanan kiloan, perhitungan estimasi (Reguler 2 hari, Express 1 hari), dan penanda keterlambatan otomatis.
   - **Fitur Kompensasi Keterlambatan Pesanan:** Tombol **"🎁 Beri Kompensasi"** saat pesanan melewati estimasi selesai, modal pemilihan bentuk kompensasi, penerbitan kode voucher (`KOMP-ORD...`), dan integrasi pengiriman pesan WhatsApp permohonan maaf personal.


## Catatan batas prototipe dan pengujian
- Pengingat SLA pada versi ini adalah **pencatatan/pratinjau simulasi**, bukan pengiriman email aktual. Untuk email sungguhan, tambahkan konfigurasi SMTP dan uji penerimaan email.
- Tanggal/waktu log respons bisa diisi manual pada form untuk merekam skenario pengujian; kosongkan untuk memakai waktu saat ini.
- Pastikan nomor WhatsApp pelanggan tersimpan dengan kode negara (contoh Indonesia: 62812xxxxxxx). Tautan WhatsApp tidak akan ditampilkan jika nomor tidak valid.
