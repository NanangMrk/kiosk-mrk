![Kiosk MRK: promo di TV horizontal dan vertikal, dashboard di HP](docs/gambar/banner.webp)

# Kiosk MRK

Ubah TV Android menjadi papan promo digital. Unggah video dan gambar dari HP, dan TV menayangkannya lewat WiFi. TV juga membuka layarnya sendiri setiap kali dinyalakan.

[![Uji pemasang](https://github.com/NanangMrk/kiosk-mrk/actions/workflows/pasang.yml/badge.svg?branch=main)](https://github.com/NanangMrk/kiosk-mrk/actions/workflows/pasang.yml)
[![Docker](https://github.com/NanangMrk/kiosk-mrk/actions/workflows/docker.yml/badge.svg?branch=main)](https://github.com/NanangMrk/kiosk-mrk/actions/workflows/docker.yml)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-3-003B57?logo=sqlite&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-tanpa_framework-F7DF1E?logo=javascript&logoColor=black)
![Android 8+](https://img.shields.io/badge/Android-8%2B-34A853?logo=android&logoColor=white)

**[⬇️ Unduh aplikasi Android (APK)](https://github.com/NanangMrk/kiosk-mrk/releases/latest/download/kiosk-mrk.apk)**

**Isi:** [Fitur](#fitur) · [Tampilan](#tampilan) · [Cara kerja](#cara-kerja) · [Teknologi](#teknologi) · [Pasang di Ubuntu/Debian](#pasang-di-ubuntu-atau-debian) · [Pasang di CasaOS](#pasang-di-casaos) · [Sambungkan TV](#sambungkan-tv) · [Akses internet](#buka-dari-internet-dengan-cloudflare-tunnel) · [Aplikasi Android](#aplikasi-android) · [Struktur](#struktur-proyek) · [Batasan](#batasan)

## Fitur

| | |
|---|---|
| **Video dan gambar** | MP4 H.264 sampai 200 MB, serta JPG, PNG, dan WebP sampai 10 MB. Gambar besar dikecilkan otomatis |
| **Link YouTube dan TikTok** | Tempel link-nya, TV memutarnya sampai selesai lewat pemutar resmi. TV harus tersambung internet |
| **Pilih TV per isi** | Promo A hanya di kasir, promo B di semua TV |
| **Atur tayangan** | Urutan, durasi gambar, jumlah putar video, serta tanggal mulai dan selesai |
| **Horizontal atau vertikal** | Diatur per TV dari dashboard, tanpa mengubah setelan TV |
| **TV terbuka sendiri** | Server mengenali TV yang baru menyala, lalu membuka layarnya |
| **Cari TV otomatis** | TV Android di WiFi yang sama muncul sendiri, tinggal ketuk **Tambah** |
| **Tahan gangguan** | Saat server mati, isi yang sudah tersimpan di TV tetap diputar. File rusak dilewati |
| **Perubahan cepat** | Isi baru muncul di TV dalam sekitar 5 detik |

## Tampilan

### Dashboard di HP

![Beranda, daftar isi, unggah, dan posisi TV di HP](docs/gambar/dashboard-hp.webp)

### Dashboard di komputer

![Beranda dengan ringkasan, daftar TV, dan urutan tayang](docs/gambar/komputer-beranda.webp)

| Mengatur isi | Mengatur TV |
|---|---|
| ![Daftar isi dengan tombol aktif, naik, turun, dan ubah](docs/gambar/komputer-isi.webp) | ![Daftar TV dengan status sambungan](docs/gambar/komputer-layar.webp) |

<sub>Semua gambar memakai data contoh.</sub>

## Cara kerja

```mermaid
flowchart LR
  HP["HP atau komputer<br/>dashboard / aplikasi"] -->|"unggah dan atur"| S["Server Kiosk MRK<br/>Nginx + PHP + SQLite"]
  S -->|"video dan gambar"| A["TV 1"]
  S -->|"video dan gambar"| B["TV 2"]
  S -.->|"buka layar lewat adb"| A
  S -.->|"buka layar lewat adb"| B
  I["HP di luar lokasi"] -.->|"Cloudflare Tunnel, opsional"| S
```

1. Video atau gambar yang diunggah diperiksa, lalu disimpan di server.
2. Tiap TV membuka halamannya sendiri, misalnya `/tv/kasir`, dan bertanya ke server setiap 5 detik apakah ada perubahan.
3. File diunduh sekali dan disimpan di browser TV.
4. Pembuka TV memantau TV lewat `adb`. Begitu TV menyala, halamannya dibuka di browser TV Bro.

## Teknologi

| Bagian | Yang dipakai |
|---|---|
| Server | PHP 8.1 ke atas, tanpa framework dan tanpa Composer |
| Database | SQLite, satu file. Pembaruan strukturnya otomatis dan dicadangkan dulu |
| Web server | Nginx dan PHP-FPM |
| Tampilan | HTML, CSS, dan JavaScript biasa, tanpa npm dan tanpa proses build |
| Pengolah video | `ffmpeg` dan `ffprobe` untuk memeriksa file dan membuat gambar kecil |
| Pembuka TV | `adb` dan browser [TV Bro](https://github.com/truefedex/tv-bro) |
| Aplikasi HP | Java dan WebView, tanpa pustaka tambahan, kurang dari 1 MB |
| Pemasangan | Skrip Bash atau Docker Compose |
| Pengujian | GitHub Actions: empat versi Linux, dua jenis prosesor, dan emulator Android |

## Pilih cara pasang

| | Skrip otomatis | CasaOS atau Docker |
|---|---|---|
| Cocok untuk | STB, mini PC, atau server Ubuntu/Debian | Server yang sudah memakai CasaOS atau Docker |
| Prosesor | Semua yang didukung Debian/Ubuntu | `amd64` dan `arm64` |
| Akun dibuat | Di terminal, di akhir pemasangan | Di dashboard, saat pertama dibuka |

Pakai salah satu saja di satu server.

## Pasang di Ubuntu atau Debian

**Yang dibutuhkan:** STB atau komputer dengan Debian 12, Ubuntu 22.04, Armbian yang setara, atau yang lebih baru, di jaringan yang sama dengan TV. Internet dibutuhkan saat memasang dan memperbarui.

> Pemasangan dari nol diuji otomatis di Debian 12 dan 13 serta Ubuntu 22.04 dan 24.04 setiap kali program berubah.

**1. Siapkan `curl` dan `sudo`.** Lewati kalau sudah ada. Di Debian yang masih baru, masuk sebagai `root` lalu jalankan:

```bash
apt update && apt install -y curl sudo
```

**2. Jalankan pemasang.**

```bash
sudo bash -c "$(curl -fsSL https://raw.githubusercontent.com/NanangMrk/kiosk-mrk/main/scripts/pasang.sh)"
```

**3. Buat username dan password** saat diminta. Password minimal 8 karakter dan tidak terlihat saat diketik.

**4. Buka dashboard dari HP.** Alamatnya ditampilkan di akhir pemasangan, misalnya `http://192.168.1.14:8001/dashboard`. Kunci IP server itu di router supaya tidak berubah.

**5. Tambahkan TV** di menu **Layar**. Langkah menyalakan debugging di TV ada di halaman itu.

### Apa yang dikerjakan skripnya

Satu perintah itu menjalankan [`scripts/pasang.sh`](scripts/pasang.sh). Urutannya:

| | Langkah | Keterangan |
|---|---|---|
| 1 | Memeriksa sistem | Harus Debian, Ubuntu, atau Armbian dengan `systemd` dan PHP 8.1 ke atas |
| 2 | Memasang paket | Nginx, PHP-FPM, SQLite, `ffmpeg`, `adb`, `git`. Kalau `apt` sedang dipakai sistem, skrip menunggu |
| 3 | Mengambil program | Diunduh dari GitHub ke `/var/www/kiosk-mrk` |
| 4 | Mengatur PHP dan Nginx | Batas unggah 200 MB, port 8001 atau nomor kosong berikutnya. Situs lain di server tidak diubah |
| 5 | Memasang pembuka TV | Layanan `kiosk-mrk-tv` dan unduhan browser TV Bro, yang diperiksa dengan SHA-256 |
| 6 | Memeriksa hasil | Server dan dashboard dicoba. Kalau gagal, penyebabnya ditampilkan |
| 7 | Membuat akun | Username dan password ditanyakan, lalu alamat dashboard ditampilkan |

Semua layanan menyala sendiri setelah listrik padam. Skrip aman dijalankan berkali-kali.

### Perawatan

| Keperluan | Caranya |
|---|---|
| Memperbarui program | Jalankan lagi perintah di langkah 2. Akun, isi, dan daftar TV tidak dihapus |
| Lupa password atau tambah akun | `sudo runuser -u www-data -- php /var/www/kiosk-mrk/scripts/admin.php` |
| Mencadangkan data | Salin folder `/var/www/kiosk-mrk/data` |
| Melihat catatan pembuka TV | `sudo journalctl -u kiosk-mrk-tv -f` |

Bisa dipasang di server yang sama dengan [Jam Masjid](https://github.com/NanangMrk/jam-masjid-mrk). Satu TV hanya boleh didaftarkan di salah satunya. Port yang dipakai 8001, atau nomor kosong berikutnya.

## Pasang di CasaOS

Untuk CasaOS di mesin Linux dengan prosesor `amd64` atau `arm64`. Kalau program ini sudah dipasang lewat skrip di atas, pakai salah satu saja.

**1.** Buka **App Store**, tekan **Custom Install**, lalu **Import**.

**2.** Salin seluruh isi [docker-compose.yml](https://raw.githubusercontent.com/NanangMrk/kiosk-mrk/main/docker-compose.yml) ke tab **Docker Compose**, tekan **Submit**, lalu **Install**.

**3.** Buka **Kiosk MRK** dari halaman utama CasaOS dan **langsung buat username dan password**. Selama belum ada akun, siapa pun di WiFi yang sama bisa membuatnya lebih dulu.

**4.** Kunci IP server di router, lalu tambahkan TV di menu **Layar**. Saat TV bertanya soal debugging, centang **Selalu izinkan** dan tekan **Izinkan**.

Jangan mengubah jaringan dari `host`, karena pencarian TV dan pembuka layar tidak berjalan di jaringan `bridge`. Kalau port 8001 sudah dipakai, ganti `PORT` dan `port_map` di compose.

### Docker tanpa CasaOS

```bash
curl -fsSLO https://raw.githubusercontent.com/NanangMrk/kiosk-mrk/main/docker-compose.yml
sudo docker compose up -d
```

Dashboard ada di `http://<IP server>:8001/dashboard`. Hanya untuk Docker di Linux; Docker Desktop di Mac dan Windows tidak terhubung langsung ke WiFi.

| Keperluan | Caranya |
|---|---|
| Memperbarui program | `sudo docker compose pull && sudo docker compose up -d` di folder berisi `docker-compose.yml` |
| Lupa password atau tambah akun | `sudo docker exec -it -u www-data kiosk-mrk php scripts/admin.php` |
| Mencadangkan data | Salin folder `/DATA/AppData/kiosk-mrk/data` |
| Melihat catatan | `sudo docker logs -f kiosk-mrk` |

## Sambungkan TV

Cukup sekali untuk tiap TV.

**1. Kunci IP** server dan TV di pengaturan router, supaya tidak berubah.

**2. Nyalakan debugging di TV.** Biasanya: **Setelan > Sistem > Tentang**, tekan OK 7 kali di **nomor build**, lalu buka **Opsi developer** dan nyalakan **debugging USB** atau **debugging jaringan**. Namanya bisa berbeda di tiap merek.

**3. Tambahkan TV.** Di dashboard buka **Layar > Tambah TV**, lalu ketuk TV yang ditemukan. TV harus sedang menyala.

**4. Tekan Izinkan di layar TV**, dan centang **Selalu izinkan**. TV Bro dipasang otomatis kalau belum ada.

**5. Atur posisi** di menu **Posisi TV** kalau TV dipasang vertikal.

Status yang muncul di dashboard:

| Status | Artinya |
|---|---|
| Menyala | TV siap dan layarnya sudah dibuka |
| Tekan Izinkan di layar TV | Izin debugging belum diberikan |
| Siaga | TV sedang tidur |
| Mati, atau IP dan debugging-nya belum benar | Periksa listrik, IP, dan debugging TV |

TV tanpa `adb` tetap bisa dipakai: buka alamat yang tertulis di menu **Layar** lewat browser TV.

## Buka dari internet dengan Cloudflare Tunnel

Butuh akun Cloudflare dan domain yang sudah memakai Cloudflare. Router tidak perlu diubah.

**1.** Buat akun Kiosk MRK dulu dari WiFi yang sama dengan server. Dari internet, formulir akun pertama ditolak.

**2.** Di dashboard Cloudflare **Zero Trust**, buka **Networks > Tunnels**, buat tunnel **Cloudflared**, lalu jalankan perintah pemasangan yang ditampilkan di server Kiosk MRK. Di CasaOS bisa memakai aplikasi Cloudflared.

**3.** Tambahkan **Public Hostname**, misalnya `kiosk.domainanda.com`, dengan layanan **HTTP** dan alamat `localhost:8001`. Kalau cloudflared berjalan di kontainer dengan jaringan `bridge`, pakai IP server, misalnya `192.168.1.14:8001`.

Dashboard terbuka di `https://kiosk.domainanda.com/dashboard`. TV tetap mengambil isinya lewat WiFi, jadi internet yang putus tidak menghentikan tayangan. Video di atas 50 MB dikirim bertahap, karena Cloudflare menolak kiriman di atas 100 MB.

Yang perlu diingat: siapa pun yang tahu link-nya bisa melihat isi yang tayang dan nama TV. Mengubah apa pun tetap butuh login. Pakai password yang panjang.

## Aplikasi Android

![Halaman login, beranda, dan halaman server tidak terhubung](docs/gambar/aplikasi.webp)

Mengatur Kiosk MRK dari HP, untuk Android 8 ke atas.

**[⬇️ Unduh kiosk-mrk.apk](https://github.com/NanangMrk/kiosk-mrk/releases/latest/download/kiosk-mrk.apk)** (kurang dari 1 MB) · [Semua versi](https://github.com/NanangMrk/kiosk-mrk/releases)

Aplikasi ini hanya pengatur. Servernya harus sudah dipasang dulu, lewat [skrip](#pasang-di-ubuntu-atau-debian) atau [CasaOS](#pasang-di-casaos).

1. Buka link unduhan di atas dari HP, lalu buka file yang terunduh.
2. Kalau Android bertanya, izinkan browser **memasang aplikasi dari sumber ini**. Pertanyaan itu muncul karena aplikasinya tidak lewat Play Store.
3. Buka aplikasi, lalu isi **link server**: domain tunnel seperti `kiosk.domainanda.com`, atau IP seperti `192.168.1.14:8001` saat di WiFi yang sama.
4. Isi username dan password yang sama dengan dashboard, lalu tekan **Masuk**.

Aplikasi tetap masuk sampai Anda menekan **Keluar** di halaman **Akun**. Yang disimpan di HP hanya token, bukan password. Mengganti password mengeluarkan HP lain.

Untuk memperbarui, unduh dan pasang versi baru di atas yang lama. Login tidak hilang.

<details>
<summary><b>Membangun APK sendiri</b></summary>

Butuh JDK 17, Gradle 9, dan Android SDK.

```bash
cd android
gradle assembleRelease
```

Hasilnya di `android/app/build/outputs/apk/release/app-release.apk`. Tanpa kunci rilis di `android/kunci/`, APK ditandatangani dengan kunci uji. Folder itu tidak ikut Git. Cadangkan, karena tanpa kunci yang sama aplikasi yang sudah terpasang tidak bisa diperbarui.

</details>

## Coba di komputer

Butuh PHP 8.1 ke atas dan `ffmpeg`. Untuk membuka layar di TV, juga `adb`.

```bash
git clone https://github.com/NanangMrk/kiosk-mrk.git
cd kiosk-mrk
PHP_CLI_SERVER_WORKERS=6 php -d upload_max_filesize=200M -d post_max_size=210M -S 0.0.0.0:8001 -t public public/index.php
```

Buka `http://localhost:8001/dashboard`, lalu buat username dan password. Pembuka layar TV dijalankan di terminal lain dengan `php scripts/tv.php`.

## Struktur proyek

```text
app/            Program server: dashboard, layar TV, database, pembuka TV
public/         Pintu masuk web, CSS, JavaScript, font, dan ikon
migrations/     Perubahan struktur database, dijalankan otomatis
scripts/        Pemasang, layanan TV, pembuat akun, dan konfigurasi server
android/        Aplikasi Android
tests/          Tes server, pemutar, dan pembuka TV
data/           Database dan unggahan. Dibuat otomatis, tidak ikut Git
```

Menjalankan tes:

```bash
php tests/server.test.php && php tests/tv.test.php && node tests/putar.test.js
```

## Batasan

- Video diputar **tanpa suara**.
- Video harus MP4 H.264, paling besar 1920×1080 atau 1080×1920. Format lain ditolak dengan penjelasan, tidak diubah otomatis.
- Video dari link YouTube dan TikTok tidak disimpan di server, jadi dilewati saat internet putus. YouTube bisa menampilkan iklan.
- TikTok menolak diputar di sebagian TV. Di TV uji kami (AQUA dengan TV Bro), link YouTube jalan tetapi link TikTok ditolak. Untuk video TikTok, lebih aman unggah file videonya.
- Jadwal tayang per tanggal, belum per jam.
- Satu server untuk satu lokasi, dan satu TV hanya boleh didaftarkan di satu server.
- Docker belum mendukung ARM 32-bit.
- Pengujian terakhir memakai TV Android 11 dan 14. Pembukaan otomatis setelah listrik padam baru diuji dengan TV tiruan.

## Keamanan

Password disimpan sebagai hash, login dibatasi 5 kali gagal per 5 menit, dan file unggahan diperiksa serta diberi nama acak. Siapa pun di WiFi yang sama bisa melihat layar TV dan file yang tayang, jadi jangan mengunggah materi rahasia. Debugging jaringan di TV harus menyala, jadi pakai hanya di jaringan tepercaya, terpisah dari WiFi tamu.
