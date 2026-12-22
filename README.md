# DF Barbershop

Aplikasi barbershop berbasis PHP native, PDO MySQL, dan MySQL/MariaDB. Struktur halaman dipisah berdasarkan area publik, pelanggan, admin, helper aplikasi, dan SQL database.

## Menjalankan di XAMPP

1. Salin folder proyek ke `C:\xampp\htdocs\DF-Barber`.
2. Jalankan modul **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin`, buat database bernama `df_barber` dengan collation `utf8mb4_unicode_ci`.
4. Pilih database `df_barber`, lalu impor `database/schema.sql` dan `database/seed.sql` melalui tab **Import**.
5. Pastikan ekstensi PHP `pdo_mysql` aktif. Kredensial default di `app/bootstrap.php` adalah host `127.0.0.1`, port `3306`, user `root`, dan password kosong.
6. Buka `http://localhost/DF-Barber/`. Saat koneksi pertama, aplikasi menjalankan migrasi tambahan Promo & Member secara idempoten.

Untuk database lama, **jangan hapus atau buat ulang database**. Pastikan backup tersedia, perbarui kode, lalu buka aplikasi dengan kredensial database yang benar. `app/promo_member.php` menambahkan kolom secara kondisional dan membuat tabel fitur memakai `CREATE TABLE IF NOT EXISTS`; promo, riwayat, dan data katalog lama tidak dihapus. Backfill harga booking lama dicatat satu kali di `app_migrations`. Booking lama tidak otomatis dianggap sudah dibayar atau diberi stamp; admin perlu mengonfirmasi pembayarannya. Program stamp enam stamp serta paket awal Silver, Gold, dan Platinum dibuat hanya jika belum ada. Pembayaran membership yang berstatus menunggu harus diverifikasi admin sebelum masa aktif dan kredit dimulai.

```bash
php -S 0.0.0.0:8000 router.php
```

Perintah di atas menjalankan server pengembangan PHP, bukan XAMPP. Saat memakainya, siapkan database MySQL yang sama terlebih dahulu.

Konfigurasi koneksi dapat diatur dengan variabel lingkungan `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, atau `DB_DSN`. Nilai default sesuai instalasi XAMPP lokal. Akun admin awal dibuat otomatis saat aplikasi pertama kali terhubung:

- Email: `admin@dfbarber.local`
- Kata sandi: `Admin123!`

Ganti kata sandi admin setelah login pertama. Pelanggan dapat membuat akun dari halaman Daftar.

Database SQLite lokal dari versi sebelumnya tidak dikonversi otomatis. Data awal layanan dan produk dimasukkan lewat `database/seed.sql`; pengguna lama harus dibuat kembali atau dimigrasikan terpisah.

## Fitur

- Halaman publik: beranda, daftar layanan, katalog produk, dan tentang kami.
- Pelanggan: dashboard, booking dan pembatalan booking pending, keranjang, checkout, riwayat pesanan, profil, dan ganti kata sandi. Booking layanan mendukung transfer bank dengan bukti wajib (menunggu konfirmasi pembayaran admin) atau COD setelah layanan selesai (belum dibayar dan menunggu konfirmasi booking admin).
- Promo & Member: promo berkode atau otomatis, paket bundling produk/layanan, stamp loyalty enam haircut reguler berbayar untuk satu reward haircut gratis, serta pembelian membership melalui halaman pembayaran transfer dengan bukti wajib dan verifikasi admin. Harga membership dikenai PPN 11%; status menunggu ditampilkan sampai disetujui admin. Gold dapat mengklaim voucher ulang tahun pada bulan kelahiran setelah mengisi tanggal lahir; Platinum dapat memakai satu layanan add-on pilihan admin per bulan.
- Admin: statistik, pengelolaan banner beranda, promo, paket bundling, program dan riwayat stamp, paket membership, verifikasi pembayaran membership, CRUD layanan dan produk, pengelolaan booking dan pesanan, pelanggan, dan ganti kata sandi.
- Seed awal: 6 layanan dan 10 produk.
- Checkout memakai transaksi database dan validasi stok; tersedia transfer bank atau COD serta pengiriman reguler (Rp7.500), ekspres (Rp15.000), atau Sameday (Rp30.000).

Produk/layanan diarsipkan dengan status nonaktif agar riwayat transaksi tetap utuh. Promo dan bundling dihitung ulang di server saat checkout; stok produk paket dan produk biasa dikunci serta dikurangi satu kali dalam transaksi yang sama. Diskon dan rincian item disimpan bersama pesanan. Pembatalan pesanan sebelum pembayaran mengembalikan stok dan kuota promo. Transfer harus dikonfirmasi admin sebelum pesanan diproses; COD dapat diproses lebih dahulu dan ditandai lunas setelah diterima. Stamp hanya diberikan satu kali saat booking haircut reguler selesai dan pembayarannya terkonfirmasi; pembatalan booking mengembalikan reward, kredit, atau jatah add-on. Voucher ulang tahun tersimpan sebagai promo khusus akun, kuota satu kali per tahun, dan hanya dapat digunakan oleh pemiliknya selama periode bulan ulang tahun. Laporan keuangan memperhitungkan diskon, penjualan bundling, layanan yang dibayar, dan pembayaran membership.

Migrasi fitur menambahkan kolom tanggal lahir pelanggan dan konfigurasi benefit membership, serta tabel pemakaian add-on Platinum dan voucher ulang tahun. Admin dapat mengatur nominal voucher pada bagian konfigurasi benefit membership dan memilih layanan add-on aktif khusus paket Platinum. Nilai awal voucher Gold adalah Rp20.000; admin dapat mengubahnya atau menonaktifkannya dengan nilai 0.

## Struktur

```text
admin/       Halaman operasional admin
app/         Bootstrap PDO, autentikasi, helper, dan layout
assets/      CSS
auth/        Login, daftar, dan logout
customer/    Halaman pelanggan
database/    Skema dan data seed SQL
storage/     Penyimpanan lokal; akses web diblokir
```
