# Kiosk MRK

Menampilkan video dan gambar di TV Android lewat WiFi. Isinya diunggah dan diatur dari HP atau komputer, dan TV membuka layarnya sendiri saat dinyalakan.

- Video MP4 H.264 dan gambar JPG, PNG, atau WebP, dengan urutan, durasi, jumlah putar, dan tanggal tayang
- Tiap isi bisa tayang di semua TV atau TV tertentu
- Posisi horizontal atau vertikal, diatur per TV
- Tetap menayangkan isi yang sudah tersimpan di browser TV saat server mati

## Pasang di Ubuntu atau Debian

**Yang dibutuhkan:** STB atau komputer dengan Debian 12, Ubuntu 22.04, Armbian yang setara, atau yang lebih baru, di jaringan yang sama dengan TV. Internet dibutuhkan saat memasang dan memperbarui. Pemasangan dari nol sudah diuji otomatis di Debian 12 dan 13 serta Ubuntu 22.04 dan 24.04.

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

| Keperluan | Caranya |
|---|---|
| Memperbarui program | Jalankan lagi perintah di langkah 2. Akun, isi, dan daftar TV tidak dihapus |
| Lupa password atau tambah akun | `sudo runuser -u www-data -- php /var/www/kiosk-mrk/scripts/admin.php` |
| Mencadangkan data | Salin folder `/var/www/kiosk-mrk/data` |
| Melihat catatan pembuka TV | `sudo journalctl -u kiosk-mrk-tv -f` |

Bisa dipasang di server yang sama dengan [Jam Masjid](https://github.com/NanangMrk/jam-masjid-mrk). Satu TV hanya boleh didaftarkan di salah satunya. Port yang dipakai 8001, atau nomor kosong berikutnya.

## Coba di komputer

Butuh PHP 8.1 ke atas dan `ffmpeg`. Untuk membuka layar di TV, juga `adb`.

```bash
git clone https://github.com/NanangMrk/kiosk-mrk.git
cd kiosk-mrk
PHP_CLI_SERVER_WORKERS=6 php -d upload_max_filesize=200M -d post_max_size=210M -S 0.0.0.0:8001 -t public public/index.php
```

Buka `http://localhost:8001/dashboard`, lalu buat username dan password. Pembuka layar TV dijalankan di terminal lain dengan `php scripts/tv.php`.

## Keamanan

Password disimpan sebagai hash, login dibatasi 5 kali gagal per 5 menit, dan file unggahan diperiksa serta diberi nama acak. Siapa pun di WiFi yang sama bisa melihat layar TV dan file yang tayang, jadi jangan mengunggah materi rahasia. Debugging jaringan di TV harus menyala, jadi pakai hanya di jaringan tepercaya, terpisah dari WiFi tamu.
