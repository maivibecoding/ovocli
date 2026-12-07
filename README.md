# ovocli — OVO CLI untuk PHP

**Cek saldo OVO dan riwayat transaksi dari terminal.** `ovocli` adalah client PHP tidak resmi (*unofficial*) dengan menu berbahasa Indonesia. Kamu juga bisa memeriksa nama penerima sebelum transfer atau membaca detail merchant dari teks QRIS.

Proyek ini merupakan pengembangan dari [lintangtimur/ovoid](https://github.com/lintangtimur/ovoid), bukan aplikasi atau SDK resmi OVO. Lisensi dan atribusi proyek asal dipertahankan.

[Panduan instalasi](#instalasi) · [Daftar menu](#menu-cli) · [Komunitas Ruvantixa](#komunitas-dan-kontak) · [Donasi](#donasi)

### Mulai dalam satu menit

Sudah punya PHP CLI dan Composer? Jalankan:

```bash
git clone https://github.com/maivibecoding/ovocli.git
cd ovocli
composer install --no-dev --prefer-dist
php cli.php
```

Saat menu terbuka, pilih `1` untuk meminta OTP, `2` untuk login, lalu `3` untuk melihat saldo. Jika ini instalasi PHP pertamamu, ikuti [panduan instalasi lengkap](#instalasi).

<details>
<summary><strong>Jelajahi panduan lengkap</strong></summary>

- [Persyaratan](#persyaratan)
- [Instalasi](#instalasi)
- [Login pertama](#login-pertama)
- [Menu CLI](#menu-cli)
- [Transfer](#transfer)
- [QRIS](#qris)
- [Penyimpanan sesi](#penyimpanan-sesi)
- [Troubleshooting](#troubleshooting)
- [Pengembangan dan pengujian](#pengembangan-dan-pengujian)
- [Struktur proyek](#struktur-proyek)
- [Komunitas dan kontak](#komunitas-dan-kontak)
- [Donasi](#donasi)
- [Lisensi](#lisensi)

</details>

## Persyaratan

- PHP CLI **8.1 atau lebih baru** untuk menjalankan aplikasi.
- Ekstensi PHP `curl`, `json`, dan `openssl`.
- Composer 2 dan Git.
- Koneksi internet serta akun OVO dengan akses ke nomor penerima OTP.
- Fitur transfer mengikuti persyaratan akun dan pembatasan OVO, termasuk status Premier.

Untuk pengembangan, PHPUnit 10 memerlukan PHP **8.1+**, beserta ekstensi seperti `dom`, `xml`, `xmlwriter`, dan `mbstring`. Gunakan PHP 8.2+ bila tersedia; instalasi dependensi tetap mengikuti pemeriksaan platform Composer dan `composer.lock`.

## Instalasi

### 1. Siapkan PHP, Composer, dan Git

Contoh pada Ubuntu/Debian:

```bash
sudo apt update
sudo apt install git composer php-cli php-curl php-mbstring php-xml unzip
```

Pastikan PHP yang terpasang memenuhi versi minimum:

```bash
php -v
php -m
composer --version
git --version
```

Pastikan `curl`, `json`, dan `openssl` muncul pada daftar modul. Versi paket sistem bergantung pada distribusi yang digunakan.

### 2. Clone repository

```bash
git clone https://github.com/maivibecoding/ovocli.git
cd ovocli
```

Jika repository privat, gunakan akun GitHub yang memiliki akses.

### 3. Instal dependensi

Untuk penggunaan CLI:

```bash
composer install --no-dev --prefer-dist
composer check-platform-reqs
```

Untuk pengembangan dan menjalankan pengujian:

```bash
composer install --prefer-dist
composer check-platform-reqs
```

### 4. Jalankan

```bash
php cli.php
```

Tidak perlu web server, database, atau file `.env`. Jalankan di terminal interaktif. File sesi dibuat otomatis di direktori proyek; pengguna sistem yang menjalankan CLI harus dapat menulis ke direktori tersebut.

## Login pertama

1. Pilih menu **1 — Request OTP**.
2. Masukkan nomor HP akun OVO. Format `08…`, `628…`, dan `+628…` dinormalisasi oleh CLI.
3. Pilih WhatsApp atau SMS. Pilihan kosong menggunakan WhatsApp.
4. Tunggu OTP dan ikuti cooldown yang ditampilkan.
5. Pilih menu **2 — Validasi OTP & Login dengan PIN**.
6. Gunakan nomor dari permintaan OTP sebelumnya, masukkan kode OTP, lalu PIN OVO.
7. Setelah server mengembalikan token, sesi disimpan otomatis.
8. Pilih menu **3** untuk memeriksa saldo.

CLI memakai input terminal biasa, sehingga PIN yang diketik dapat terlihat di layar. Jangan membagikan rekaman terminal yang memuat PIN, OTP, atau respons autentikasi.

Tulisan “LOGIN AKTIF” berasal dari cache sesi lokal; itu bukan jaminan bahwa server masih menerima sesi tersebut.

## Menu CLI

| Menu | Fungsi |
| --- | --- |
| `1` | Meminta OTP melalui WhatsApp atau SMS |
| `2` | Memvalidasi OTP dan login dengan PIN |
| `3` | Menampilkan saldo OVO Cash dan Points |
| `4` | Membaca riwayat transaksi |
| `5` | Memeriksa status KYC dan akun |
| `6` | Mengambil daftar bank |
| `7` | Memeriksa penerima sesama OVO, kemudian menawarkan transfer |
| `8` | Inquiry rekening bank, rincian biaya, dan konfirmasi transfer |
| `9` | Memeriksa payload QRIS dan menampilkan detail merchant |
| `10` | Menampilkan ringkasan token/sesi |
| `11` | Menghapus cache token lokal |
| `0` | Keluar |

## Transfer

**Menu transfer mengarah ke layanan produksi, bukan sandbox.** Menjawab `y` pada konfirmasi akan memanggil endpoint pengiriman uang. Untuk sekadar mengecek nama, batalkan sebelum pengiriman.

### Sesama OVO — menu 7

1. Masukkan nomor HP tujuan.
2. CLI langsung meminta verifikasi penerima dan menampilkan nama yang tersedia.
3. Masukkan nominal, lalu catatan opsional.
4. Periksa ringkasan penerima dan nominal.
5. Ketik `y` hanya jika ingin mengirim; jawaban lain membatalkan.

### Rekening bank — menu 8

1. Masukkan kode bank tiga digit.
2. Masukkan nomor rekening tujuan.
3. CLI langsung melakukan inquiry dan menampilkan nama pemilik serta biaya admin.
4. Masukkan nominal dan catatan opsional.
5. Bila nominal atau catatan berubah, CLI memperbarui inquiry.
6. Periksa ringkasan dan total debit sebelum konfirmasi.

Contoh kode bank:

| Bank | Kode |
| --- | --- |
| BCA | `014` |
| BRI | `002` |
| Mandiri | `008` |
| BNI | `009` |
| CIMB Niaga | `022` |
| Permata | `013` |

CLI saat ini menetapkan nominal minimum Rp10.000. Pemeriksaan nama awal menggunakan nominal inquiry Rp10.000 karena API memerlukan nominal; inquiry tersebut bukan eksekusi transfer. Pada prompt nominal, Enter memilih Rp10.000.

Biaya mengikuti respons server. Implementasi saat ini memiliki fallback biaya Rp2.500 bila field biaya tidak tersedia, sehingga angka fallback bukan jaminan tarif aktual.

### Nama tersensor

Nama ditampilkan sesuai data server. Jika server hanya mengirim nama tersensor, CLI tidak dapat memulihkan karakter yang tidak dikirim.

### GoPay dan DANA

Belum ada menu khusus atau alur top-up GoPay/DANA yang terverifikasi di proyek ini. Nomor virtual account dari aplikasi tujuan tidak otomatis dapat dipakai melalui endpoint transfer OVO. Gunakan petunjuk resmi aplikasi tujuan; jangan menganggap kombinasi kode bank/prefix tertentu pasti didukung.

### Status implementasi

Inquiry bank pernah berhasil diuji langsung. Keberhasilan inquiry **tidak membuktikan transfer end-to-end berhasil**. Alur pengiriman masih perlu validasi terhadap persyaratan server, termasuk otorisasi/PIN transaksi dan transaction ID. Saat ini menu tidak menjalankan langkah PIN transaksi tersendiri, dan P2P mengirim transaction ID kosong.

Pesan sukses CLI setelah pemanggilan API bukan pengganti verifikasi status transaksi akhir. Jika hasil ambigu atau koneksi terputus, periksa riwayat dan saldo sebelum mengulang agar tidak mengirim dua kali.

## QRIS

Menu **9** menerima **teks payload QR**, bukan file gambar:

1. Decode gambar QR menjadi teks menggunakan pemindai QR.
2. Pilih menu `9`.
3. Tempel payload QRIS/teks QR.
4. CLI meminta detail scan dari server dan menampilkan merchant, scan ID, serta nominal/biaya bila tersedia.

Menu ini belum menyediakan upload gambar, decoder gambar, input nominal QR statis, checkout, atau eksekusi pembayaran. Nama dan detail merchant bergantung pada respons server.

## Penyimpanan sesi

| File lokal | Isi |
| --- | --- |
| `.ovo-device.txt` | Device ID stabil untuk instalasi ini |
| `.ovo-token.json` | Token autentikasi akun |
| `.ovo-otp-pending.json` | Data permintaan OTP yang belum selesai |

Ketiganya dikecualikan oleh `.gitignore`. Jangan commit, mengunggah, atau membagikan file tersebut. Token disimpan di disk, bukan dalam penyimpanan terenkripsi.

Menu `11` menghapus cache token lokal; tidak menjamin pencabutan sesi di server. Device ID tetap disimpan. Setelah login berhasil, file pending OTP dihapus oleh CLI.

Jika memindahkan instalasi, pindahkan file lokal tersebut secara privat agar device ID dan sesi tetap konsisten. Jangan memasukkannya ke repository.

## Troubleshooting

| Masalah | Langkah pemeriksaan |
| --- | --- |
| `vendor/autoload.php` tidak ditemukan | Jalankan `composer install` di direktori proyek |
| Versi PHP/ekstensi tidak memenuhi syarat | Periksa `php -v`, `php -m`, dan `composer check-platform-reqs` |
| Tidak dapat menulis file sesi | Periksa izin direktori dan jalankan dengan pengguna pemilik proyek |
| OTP WhatsApp gagal (`OV00618` / `OV00047`) | Coba SMS setelah cooldown |
| OTP kedaluwarsa/tidak valid | Minta OTP baru lalu gunakan data permintaan terbaru |
| `Account already login from other device` / `1089` | Sesi dapat tidak berlaku setelah login di perangkat lain; login ulang melalui menu `1` dan `2` |
| `Not secure token detected` / `1025` | Periksa sesi dan gunakan kode client terbaru; host legacy memakai format Authorization berbeda |
| HTTP 401 | Token ditolak atau sesi tidak berlaku; login ulang bila diperlukan |
| Rekening tidak ditemukan | Periksa kode bank dan nomor rekening; dukungan VA dapat berbeda dari rekening biasa |
| HTTP 404/500 atau gangguan sementara | Endpoint dapat berubah atau layanan sedang terganggu; simpan pesan error tanpa token/PIN |
| Transfer gagal setelah inquiry berhasil | Inquiry dan pengiriman mempunyai persyaratan berbeda; periksa respons dan riwayat transaksi |

Jangan menonaktifkan verifikasi TLS untuk mengatasi masalah koneksi.

## Pengembangan dan pengujian

```bash
composer install
php -l cli.php
composer test
```

Pengujian unit menggunakan transport HTTP tiruan. Hasil pengujian unit tidak menjamin endpoint produksi atau transaksi uang berhasil.

Untuk memperbarui instalasi dari GitHub:

```bash
git pull --ff-only
composer install --no-dev --prefer-dist
```

Simpan perubahan lokal terlebih dahulu jika Git menolak pembaruan. File sesi yang diabaikan Git tetap berada di instalasi lokal.

Saat melaporkan masalah, sertakan versi PHP, langkah reproduksi, menu yang digunakan, serta kode/pesan error. Hapus token, OTP, PIN, nomor rekening, dan data akun dari log.

## Struktur proyek

```text
ovocli/
├── cli.php              # Terminal interaktif
├── example.php          # Contoh inisialisasi client
├── autoload.php         # Loader kompatibilitas
├── composer.json        # Persyaratan dan autoload
├── composer.lock        # Versi dependensi terkunci
├── phpunit.xml          # Konfigurasi pengujian
├── src/
│   ├── Client.php       # HTTP dan autentikasi request
│   ├── OVOID.php        # Entry point kompatibilitas CLI
│   ├── Ovoid.php        # Facade layanan
│   ├── TokenCache.php   # Penyimpanan sesi
│   ├── Http/
│   ├── Exception/
│   └── Service/         # Auth, transfer, QRIS, saldo, dan lainnya
├── tests/
└── LICENSE
```

Direktori `vendor/`, file sesi, dan artefak APK tidak disertakan dalam repository. Kunci di `tests/Fixtures/` adalah fixture pengujian, bukan kredensial akun.

## Komunitas dan kontak

Bergabung dengan komunitas Ruvantixa untuk berdiskusi, berbagi pengalaman, dan mengikuti kabar proyek.

- **Grup Telegram:** [Ruvantixa Community](https://t.me/RuvantixaCommunity)
- **Telegram owner:** [@ruvantixa](https://t.me/ruvantixa)
- **WhatsApp:** [085861729278](https://wa.me/6285861729278)

## Donasi

Jika proyek ini bermanfaat, kamu dapat mendukung pengembangannya melalui donasi sukarela via QRIS berikut. Terima kasih atas dukungannya!

<p align="center">
  <img src="assets/qris-ruvantixa.jpg" alt="QRIS donasi RUVANTIXA, Organisasi" width="360">
</p>

[Buka atau unduh gambar QRIS ukuran penuh](assets/qris-ruvantixa.jpg).

Pindai QRIS menggunakan aplikasi pembayaran yang mendukung QRIS, atau pilih gambar dari galeri bila aplikasi menyediakan fitur tersebut. Masukkan nominal donasi dan periksa nama penerima **RUVANTIXA, Organisasi** sebelum mengonfirmasi pembayaran.

## Lisensi

[MIT](LICENSE). Kredit proyek asal: [lintangtimur/ovoid](https://github.com/lintangtimur/ovoid). Nama dan merek OVO dimiliki pemiliknya masing-masing.
