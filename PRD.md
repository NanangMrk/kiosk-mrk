# PRD: Kiosk MRK

**Versi:** 0.1 · **Tanggal:** 27 Desember 2026 · **Status:** fase 1 dan 2 selesai di komputer, menunggu uji unggah dari HP dan uji fase 0 di TV

Tanda di dokumen ini:
- **[Asumsi]** berarti usulan yang belum dikonfirmasi pemilik proyek. Lihat bagian 12.
- **[Uji]** berarti belum terbukti dan harus dites di TV sungguhan.

---

## 1. Ringkasan

Kiosk MRK menampilkan video dan gambar secara bergantian di TV. Pengunjung hanya melihat, tidak menyentuh layar. Pengelola mengunggah dan mengatur isi dari HP.

Sistemnya mengikuti proyek `jam-masjid` (`/Applications/MAMP/htdocs/jam-masjid`): satu server kecil di lokasi, semua TV membuka halaman lewat WiFi, dan semuanya berjalan tanpa internet setelah terpasang.

**Prinsip**
1. **Layar tidak pernah kosong atau berhenti di halaman error.** Isi yang bermasalah dilewati.
2. **Tidak bergantung pada internet.** Font, ikon, dan semua aset disimpan lokal.
3. **Mudah dari HP.** Mengunggah satu gambar sampai tayang cukup beberapa ketukan.
4. **Sederhana.** Tanpa framework, Composer, npm, atau proses build.

## 2. Ruang lingkup versi 1

| Termasuk | Tidak termasuk |
|---|---|
| Video MP4 dan gambar JPG, PNG, WebP | Layar sentuh, pemesanan, pembayaran, printer |
| Beberapa TV; tiap isi tayang di semua TV atau TV tertentu | Urutan berbeda per TV |
| Posisi horizontal atau vertikal, diatur per TV | Membagi layar menjadi beberapa bagian |
| Video tanpa suara **[Asumsi]** | Suara |
| Urutan, durasi gambar, dan tanggal tayang | Jadwal per jam atau per hari |
| Satu lokasi per server | Banyak lokasi |
| Login admin | Tingkatan hak akses |
| Membuka layar otomatis saat TV menyala | Konversi video otomatis, streaming |
| | Teks berjalan, jam, cuaca |

## 3. Pengguna

| Pengguna | Yang dilakukan |
|---|---|
| Pengelola | Masuk dari HP, mengunggah, mengatur urutan dan jadwal, mengatur TV |
| Pengunjung | Melihat TV |

## 4. Arsitektur

```mermaid
flowchart LR
  HP[HP pengelola] -->|/dashboard| S[Server lokal<br/>PHP + SQLite]
  S -->|/tv/lobi| A[TV lobi, horizontal]
  S -->|/tv/kasir| B[TV kasir, vertikal]
  A -.->|cek versi tiap 5 detik| S
  B -.->|cek versi tiap 5 detik| S
```

| Bagian | Pilihan |
|---|---|
| Server | PHP 8.1 ke atas tanpa framework, ekstensi `pdo_sqlite` dan `mbstring` |
| Database | SQLite, satu file di `data/kiosk.db` |
| Web server | Nginx + PHP-FPM di Debian, Ubuntu, atau Armbian |
| Layar dan dashboard | HTML, CSS, dan JavaScript biasa |
| Pemeriksa video | `ffmpeg` dan `ffprobe` di server, untuk memeriksa format, membaca durasi, dan membuat gambar kecil |
| TV | TV Android dengan browser TV Bro **[Asumsi]** |

`ffmpeg` adalah tambahan dibanding jam-masjid. Alasannya: banyak HP merekam video dalam format HEVC yang belum tentu bisa diputar TV, jadi server perlu mengenalinya saat diunggah.

### Struktur folder

```text
app/            logika PHP dan tampilan
data/           database dan unggahan, tidak ikut Git
docs/           gambar acuan
migrations/     001_init.sql, 002_..., dan seterusnya
public/         satu-satunya folder yang dibuka web server
scripts/        pemasang, akun admin, layanan pembuka TV
tests/
```

### Yang dipakai ulang dari jam-masjid

Salin lalu sesuaikan. **Jangan mengubah folder jam-masjid.**

| Kebutuhan | Sumber |
|---|---|
| Rute, header keamanan, `versi_app()` | `public/index.php` |
| Koneksi, migrasi, cadangan otomatis, `q()`, `data_version()` | `app/db.php` |
| Login, batas percobaan, CSRF, simpan dalam transaksi, hapus file lama | `app/dashboard.php` |
| Ambil data, simpan data terakhir, muat ulang, status koneksi | `public/assets/tv.js` (`sinkron`, `simpan`, `pulihkan`) |
| Cari TV dan buka halaman lewat `adb` | `app/tv_adb.php`, `scripts/tv.php` |
| Pemasang | `scripts/pasang.sh`, `scripts/pasang-tv.sh` |
| Membuat akun admin | `scripts/admin.php` |
| Font Plus Jakarta Sans beserta lisensinya | `public/assets/fonts/` |

Bagian jadwal sholat, ayat, infak, dan tema masjid tidak dibawa.

Supaya Kiosk MRK dan jam-masjid bisa dipasang di server yang sama, pakai nama layanan `kiosk-mrk-tv`, folder `/var/www/kiosk-mrk`, konfigurasi Nginx sendiri, dan port `adb` server `5039` (jam-masjid memakai 5038). Satu TV hanya boleh didaftarkan di salah satunya.

## 5. Layar TV (`/tv/{slug}`)

### 5.1 Pemutaran
- Isi yang aktif dan sedang dalam masa tayang diputar layar penuh sesuai urutan, lalu mengulang.
- Gambar tampil selama durasinya, bawaan 10 detik, bisa 3 sampai 600 detik.
- Video diputar sampai selesai dengan `muted`, `playsinline`, dan `autoplay`. Tiap video bisa diputar 1 sampai 99 kali berturut-turut, bawaan 1.
- Tiap isi tayang di semua TV (bawaan, termasuk TV yang ditambah nanti) atau hanya di TV yang dipilih. Kalau semua TV pilihannya dihapus, isi itu tidak tayang di mana pun sampai dipilih ulang.
- Video yang menunggu giliran disiapkan dengan `preload="metadata"`. Dengan `auto`, dekoder TV `192.168.1.11` (Android 11, RAM 1 GB) macet setelah menunggu 10 detik dan videonya terlewat (diuji 27 Desember 2026).
- Isi berikutnya dimuat lebih dulu, lalu berganti dengan transisi pudar singkat supaya tidak ada layar hitam di antaranya.
- Kalau hanya ada satu video, video itu diulang. Kalau hanya ada satu gambar, gambar itu tetap tampil.
- Isi ditampilkan utuh (`object-fit: contain`) dengan latar hitam, tidak dipotong.
- Setiap TV memutar sendiri. Pergantian antar TV tidak harus bersamaan.

### 5.2 Posisi TV
Diatur per TV di dashboard:

| Nilai | Arti |
|---|---|
| `0` | Horizontal |
| `90` | Vertikal, gambar diputar 90° searah jarum jam |
| `270` | Vertikal, gambar diputar 90° berlawanan arah jarum jam |

Halaman memutar isinya sendiri dengan CSS, dan tidak bergantung pada menu rotasi TV. Pada posisi vertikal, lebar wadah sama dengan tinggi layar dan sebaliknya.

**[Uji]** Video yang diputar dengan CSS bisa patah-patah di TV yang prosesornya lemah. Uji ini dikerjakan paling awal (fase 0). Jalan keluarnya kalau berat: server membuat salinan video yang sudah diputar dengan `ffmpeg`.

### 5.3 Ketahanan

| Kejadian | Perilaku |
|---|---|
| Isi berubah di dashboard | TV memperbarui dalam sekitar 5 detik. Isi yang sedang tampil diselesaikan dulu, kecuali sudah dihapus atau dimatikan |
| File gagal dimuat atau diputar | Dilewati, lalu dicoba lagi pada putaran berikutnya |
| Video macet lebih dari 10 detik | Dilewati |
| Semua isi gagal, atau belum ada isi | Tampil layar cadangan: nama Kiosk MRK dan pesan singkat, bukan layar kosong |
| Server mati saat halaman terbuka | Terus memutar isi yang masih tersedia di TV, lalu menyambung sendiri |
| TV dibuka saat server mati | Halaman dan daftar isi terakhir diambil dari simpanan browser, setelah pernah dibuka sekali |
| Menyala berhari-hari | Muat ulang sekali sehari pukul 02.00, hanya kalau server hidup |
| Alamat TV tidak dikenal | Pesan yang jelas, bukan layar kosong |

**[Uji]** Gambar kemungkinan besar tersimpan di browser TV. Video belum tentu, karena ukurannya besar. Service worker tidak bisa dipakai karena alamatnya `http://` dengan IP. Versi 1 cukup melewati video yang tidak tersedia.

Status "Menghubungkan…" ditampilkan kecil di pojok hanya setelah gagal lebih dari sekali.

## 6. Dashboard (`/dashboard`)

### 6.1 Gaya tampilan
Dirancang untuk HP lebih dulu. Contohnya ada di [docs/contoh-dashboard-hp.png](docs/contoh-dashboard-hp.png).

| Bagian | Ketentuan |
|---|---|
| Header | Gradasi hijau `#0B5F50` ke `#17A184`, sudut bawah membulat, logo, nama **Kiosk MRK**, dan avatar huruf awal |
| Latar | Abu kebiruan pucat `#EEF3F6` |
| Kartu ringkasan | Gradasi hijau, sudut besar, tulisan putih |
| Kolom cari | Membulat, latar `#E8EEF6` |
| Menu | Grid 4 kolom, ikon bergaya 3D hijau dan oranye, label di bawahnya |
| Bilah bawah | Putih, sudut atas membulat, 5 tab, tab aktif berlatar hijau pucat `#DFF2E9` |
| Font | Plus Jakarta Sans, disimpan lokal |

Emoji di gambar contoh hanya pengganti sementara. Ikon akhir dibuat sebagai file lokal di `public/assets/`.

Mulai lebar 1000 px dipakai tampilan desktop: menu samping hijau menggantikan header dan bilah bawah, Beranda punya panel TV dan urutan tayang, daftar isi berupa baris seperti tabel, dan kartu disusun beberapa kolom. Warna, ikon, dan font sama dengan tampilan HP. Area sentuh minimal 44 px, semua ikon punya label, dan kontras tulisan mengikuti WCAG AA.

### 6.2 Halaman

| Tab | Isi |
|---|---|
| **Beranda** | Sapaan, kartu "Sedang tayang" (jumlah isi aktif, gambar, video, TV tersambung), kolom cari isi, dan menu ikon |
| **Isi** | Daftar video dan gambar dengan gambar kecil, status, durasi, dan masa tayang. Saringan Semua, Video, Gambar. Tombol naik dan turun untuk urutan, saklar aktif, ubah, dan hapus |
| **Unggah** | Pilih satu file atau lebih dari HP, bilah kemajuan per file, dan pesan kalau gagal |
| **Layar** | Daftar TV, tambah atau ubah TV, posisi, status sambungan, pratinjau, dan tombol buka di TV |
| **Akun** | Ganti username, ganti password, zona waktu, keluar |

Menu ikon di Beranda adalah pintasan ke halaman yang sama:

| Ikon | Tujuan |
|---|---|
| Unggah | Unggah |
| Video, Gambar | Isi dengan saringan terkait |
| Urutan | Isi |
| Jadwal Tayang | Isi yang memiliki tanggal tayang |
| Layar TV | Layar |
| Posisi TV | Halaman posisi: ganti posisi tiap TV dengan satu ketukan |
| Akun | Akun |

### 6.3 Aturan isi
- **Judul:** bawaannya nama file, bisa diubah.
- **Tanggal mulai dan selesai:** boleh kosong. Kedua tanggal ikut tayang. Tanggal selesai tidak boleh sebelum tanggal mulai.
- **Durasi:** hanya untuk gambar. Video mengikuti panjang aslinya.
- **Isi baru:** langsung aktif dan masuk di urutan terakhir.
- **Hapus:** meminta konfirmasi, lalu menghapus data dan filenya.

### 6.4 Aturan TV
- Nama wajib diisi. `slug` dibuat dari nama, unik, dan hanya berisi huruf kecil, angka, dan tanda hubung.
- `slug` tidak berubah saat nama diganti, supaya alamat di TV tetap berlaku.
- IP boleh kosong. IP hanya dibutuhkan untuk membuka layar otomatis lewat `adb`.
- TV dianggap tersambung kalau mengecek versi dalam 15 detik terakhir.

## 7. Unggahan

| Jenis | Format | Batas |
|---|---|---|
| Gambar | JPG, PNG, WebP | 10 MB, sisi terpanjang dikecilkan ke 1920 px di browser HP sebelum dikirim |
| Video | MP4 dengan video H.264 | 200 MB per file **[Asumsi]** |

- Jenis file diperiksa dari isinya, bukan dari nama atau tipe yang dikirim browser.
- Video diperiksa dengan `ffprobe`. Video selain H.264 ditolak dengan pesan yang bisa ditindaklanjuti, misalnya: "Video ini berformat HEVC dan belum tentu bisa diputar di TV. Ubah ke MP4 H.264, atau di iPhone pilih Pengaturan > Kamera > Format > Paling Kompatibel lalu rekam ulang."
- Video di atas 1920×1080 (atau 1080×1920) ditolak.
- Unggahan ditolak kalau sisa ruang penyimpanan setelahnya kurang dari 500 MB.
- File disimpan dengan nama acak 32 karakter heksadesimal di `data/uploads/`. Nama asli hanya dipakai sebagai judul.
- Kalau penyimpanan ke database gagal, file yang baru diunggah dihapus.
- Perintah `ffmpeg` dan `ffprobe` dijalankan dengan argumen array (`proc_open`), tidak lewat shell, dan diberi batas waktu.

**Ukuran yang disarankan untuk pengguna:** 1920×1080 untuk TV horizontal, 1080×1920 untuk TV vertikal.

**Penting untuk Nginx dan PHP**
- `client_max_body_size`, `post_max_size`, dan `upload_max_filesize` harus melebihi 200 MB. Batas waktu unggah juga perlu dinaikkan.
- Di server, file unggahan dilayani langsung oleh Nginx, bukan `readfile()` PHP, supaya permintaan `Range` untuk video berjalan dan pekerja PHP tidak tertahan.
- Hanya nama file dengan pola acak di atas yang boleh dilayani. Isi folder `data/` lainnya tidak boleh bisa dibuka.
- Server bawaan PHP untuk pengembangan butuh penanganan `Range` sederhana di `public/index.php`.

## 8. Alamat dan API

| Alamat | Fungsi | Login |
|---|---|---|
| `GET /` | Daftar TV untuk dipilih. Langsung diarahkan kalau hanya ada satu TV | Tidak |
| `GET /tv/{slug}` | Layar TV | Tidak |
| `GET /dashboard` | Dashboard | Ya |
| `POST /dashboard` | Semua perubahan, dilindungi CSRF | Ya |
| `GET /health` | `{"ok": true}` | Tidak |
| `GET /api/version?tv={slug}` | Versi aplikasi, versi data, waktu server. Sekaligus mencatat TV terakhir terlihat | Tidak |
| `GET /api/display?tv={slug}` | Isi yang diputar TV | Tidak |
| `GET /uploads/{file}` | Video, gambar, dan gambar kecil | Tidak |

Contoh `/api/display?tv=lobi`:

```json
{
  "version": 42,
  "tz": 7,
  "tv": { "nama": "Lobi", "posisi": 90 },
  "isi": [
    { "id": 3, "jenis": "gambar", "file": "<32 hex>.jpg", "durasi": 10, "ulang": 1, "mulai": null, "selesai": "2026-12-31" },
    { "id": 5, "jenis": "video", "file": "<32 hex>.mp4", "durasi": 32, "ulang": 3, "mulai": null, "selesai": null }
  ]
}
```

- API mengirim semua isi untuk TV itu yang aktif dan belum lewat tanggal selesainya, termasuk yang belum mulai. TV menyaring sendiri tanggalnya, supaya jadwal tetap berjalan saat server mati.
- Tanggal dihitung dari waktu server (`now` dari `/api/version`) dan zona waktu pengaturan, bukan jam TV.
- Pencatatan terakhir terlihat tidak menaikkan versi data.
- IP TV tidak pernah dikirim lewat API.

## 9. Database

```sql
CREATE TABLE meta (key TEXT PRIMARY KEY, value INTEGER NOT NULL);
INSERT INTO meta VALUES ('data_version', 1);

CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL); -- JSON; saat ini hanya zona waktu

CREATE TABLE admins (
  id INTEGER PRIMARY KEY,
  username TEXT NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE login_fails (ip TEXT NOT NULL, at INTEGER NOT NULL);

CREATE TABLE isi (
  id INTEGER PRIMARY KEY,
  judul TEXT NOT NULL,
  jenis TEXT NOT NULL CHECK (jenis IN ('gambar', 'video')),
  file TEXT NOT NULL UNIQUE,
  thumb TEXT,
  durasi INTEGER NOT NULL DEFAULT 10, -- detik; untuk video diisi dari ffprobe
  mulai TEXT,   -- 'YYYY-MM-DD', NULL = tanpa batas
  selesai TEXT, -- 'YYYY-MM-DD', ikut tayang
  urutan INTEGER NOT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  ulang INTEGER NOT NULL DEFAULT 1,   -- video diputar berapa kali berturut-turut
  semua_tv INTEGER NOT NULL DEFAULT 1 -- 0 = hanya TV di isi_tv
);

CREATE TABLE isi_tv (
  isi_id INTEGER NOT NULL REFERENCES isi (id) ON DELETE CASCADE,
  tv_id INTEGER NOT NULL REFERENCES tv (id) ON DELETE CASCADE,
  PRIMARY KEY (isi_id, tv_id)
) WITHOUT ROWID;

CREATE TABLE tv (
  id INTEGER PRIMARY KEY,
  nama TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  posisi INTEGER NOT NULL DEFAULT 0 CHECK (posisi IN (0, 90, 270)),
  ip TEXT UNIQUE,  -- NULL = tidak dibuka otomatis
  alamat TEXT,     -- alamat layar yang dibuka lewat adb
  minta TEXT,      -- perintah dari dashboard: 'buka'
  terlihat INTEGER -- waktu unix terakhir mengecek versi
);
```

Setiap perubahan dari dashboard menaikkan `data_version` dalam transaksi yang sama.

## 10. Keamanan

- Password minimal 8 karakter dan disimpan sebagai hash. Tidak ada akun bawaan.
- Selama belum ada akun, dashboard menampilkan formulir **Buat akun** (username dan password). Setelah akun pertama ada, formulir itu tertutup, dan akun tambahan atau password yang lupa diatur lewat `php scripts/admin.php`. Buat akun segera setelah memasang, karena siapa pun di WiFi yang sama bisa mengisinya lebih dulu. `scripts/pasang.sh` (fase 4) menanyakan akun di terminal sebelum selesai, seperti jam-masjid.
- Login dibatasi 5 kali gagal per 5 menit per IP.
- Semua `POST` memakai token CSRF. Cookie sesi `HttpOnly` dan `SameSite=Strict`.
- Semua keluaran di-escape, dan semua query memakai parameter.
- Root web hanya `public/`.
- Siapa pun di WiFi yang sama bisa melihat layar TV dan file yang tayang. Jangan mengunggah materi rahasia.
- Debugging jaringan di TV harus tetap menyala untuk pembuka otomatis. Pakai hanya di jaringan tepercaya, terpisah dari WiFi tamu.

## 11. Tahap pengerjaan

Kerjakan berurutan. Pindah tahap setelah syarat selesainya terpenuhi.

### Fase 0: uji TV
Satu halaman uji sederhana dengan video H.264 1080p, dibuka di TV sungguhan.

- [x] Video tanpa suara berputar otomatis (TV `192.168.1.11`, 27 Desember 2026, 720 × 1280, 42 detik, posisi 270°, 0 gambar hilang)
- [ ] Video yang diputar 90° dan 270° lancar selama 10 menit
- [ ] Dicatat apakah gambar dan video tetap tampil setelah server dimatikan
- [ ] Hasilnya ditulis di dokumen ini

Kalau TV belum tersedia, lanjutkan ke fase 1 dan 2, tetapi jangan anggap rotasi video sudah aman.

**Cara menguji:** jalankan `tests/fase0/jalankan.sh`, buka alamat yang muncul di browser TV, lalu ikuti tulisan di layar (sekitar 25 menit). Hasilnya tercatat di `data/fase0/hasil.jsonl`. Tambahkan `?ulang` di alamat untuk mengulang dari awal.

**Hasil sementara, 27 Desember 2026:** di TV baru putar otomatis yang terbukti. Halaman uji fase 0 baru dicoba sebentar di Chrome 159 pada Mac.

| Uji | Chrome di Mac | TV |
|---|---|---|
| Putar otomatis tanpa suara | Ya | Ya, di TV `192.168.1.11` |
| Rotasi 90° dan 270° | Arah benar, 0 gambar hilang selama 6 detik per posisi | Belum (10 menit per posisi) |
| Gambar setelah server mati | Tetap tampil, juga setelah browser dibuka ulang | Belum |
| Video 45 MB setelah server mati | Gagal dimuat ulang, juga saat halaman masih terbuka | Belum |

### Fase 1: server dan unggahan
Database, migrasi, akun admin, login, unggah, daftar isi, urutan, durasi, dan tanggal tayang.

- [ ] Gambar dan video H.264 dari HP bisa diunggah dengan bilah kemajuan
- [x] Video HEVC, file palsu, dan file terlalu besar ditolak dengan pesan jelas tanpa meninggalkan file
- [x] Permintaan `Range` untuk video dijawab `206`
- [x] Ubah, urutkan, matikan, dan hapus berjalan

**Hasil, 27 Desember 2026:** diuji dengan `php tests/server.test.php` dan browser selebar 360 px di Mac. Syarat pertama belum dicentang karena belum dicoba dari HP sungguhan.

Tambahan dari rancangan awal:
- Semua video, termasuk `.MOV` berisi H.264 (rekaman iPhone "Paling Kompatibel"), dibungkus ulang ke MP4 tanpa mengubah gambarnya dan tanpa trek suara. Di TV `192.168.1.11`, dekoder suara yang tersandung ikut menghentikan video (diuji 27 Desember 2026).
- Video H.264 10-bit atau selain 4:2:0 ditolak, karena umumnya tidak bisa diputar TV.
- Alamat `/` sementara menuju dashboard sampai fase 2.

### Fase 2: layar TV
Pemutaran, posisi, pembaruan otomatis, dan ketahanan.

- [x] Campuran gambar dan video berputar terus tanpa layar hitam di antaranya
- [x] Ketiga posisi tampil benar, dan mengubahnya terlihat di TV dalam sekitar 5 detik
- [x] File rusak dilewati dan layar cadangan muncul kalau semua isi gagal
- [x] Mematikan server tidak memunculkan halaman error, dan TV menyambung lagi sendiri
- [x] Isi mulai dan berhenti tayang sesuai tanggal, termasuk saat server mati

**Hasil, 27 Desember 2026:** kelima syarat terpenuhi di Chrome 159 pada Mac, dengan perekam yang memeriksa layar tiap 50 ms. **Belum diuji di TV.** Tes otomatis: `php tests/server.test.php` dan `node tests/putar.test.js`.

- Saat server mati dan isi lain tidak bisa dimuat, isi yang sedang tampil diputar ulang dari memori browser.
- **[Uji]** Isi berikutnya dimuat selagi video masih diputar, jadi TV perlu sanggup membuka dua pemutar video sekaligus. Kalau tidak sanggup, video berikutnya terus dilewati dan pemuatan perlu dibuat bergantian.

### Fase 3: tampilan dashboard
Gaya sesuai bagian 6.1, Beranda, pencarian, ikon, dan pratinjau.

- [ ] Rapi di lebar 360 px, 412 px, dan layar komputer
- [ ] Semua fungsi bisa dipakai dari HP tanpa memperbesar layar

**Sebagian dikerjakan lebih dulu, 27 Desember 2026, atas permintaan pemilik proyek:** gaya bagian 6.1, Beranda, pencarian, ikon 3D (`public/assets/ikon/`), dan halaman Akun. Sudah dilihat di lebar 360 px dan 1280 px. Tab **Layar**, menu Layar TV dan Posisi TV, jumlah TV tersambung, dan pratinjau ditambahkan di fase 2.

### Fase 4: pemasangan dan TV otomatis
Pemasang satu perintah, layanan pembuka TV, dan README.

- [x] Pemasangan baru berhasil di Debian 12 dan Ubuntu 24.04
- [x] Menjalankan pemasang lagi memperbarui program tanpa menghapus `data/`
- [ ] TV membuka layar yang benar saat dinyalakan, termasuk setelah listrik padam
- [ ] Berjalan 24 jam tanpa macet di TV sungguhan

**Sebagian dikerjakan lebih dulu, 27 Desember 2026, atas permintaan pemilik proyek:** pencari TV, kolom IP, status TV, tombol buka, dan layanan pembuka lewat `adb` (`app/tv_adb.php`, `scripts/tv.php`, `scripts/pasang-tv.sh`), disalin dari jam-masjid. Tes: `php tests/tv.test.php`. Pencarian sudah menemukan TV di jaringan sungguhan, lalu berhasil membuka layar di AQUA MatrixTV CE (Android 14, WebView 159). Membuka otomatis setelah TV dimatikan dan dinyalakan belum dicoba. 

**Pemasang, 27 Desember 2026:** `scripts/pasang.sh` diuji GitHub Actions (`.github/workflows/pasang.yml`) di Debian 12 dan 13 serta Ubuntu 22.04 dan 24.04, di dalam kontainer dengan systemd: pasang dari nol, unggah video 190 MB, pasang ulang, listrik dicabut, dan berdampingan dengan jam-masjid. TV-nya tiruan. Belum dicoba di STB sungguhan, dan TV sungguhan belum dicoba setelah listrik padam.

**Docker dan CasaOS, 27 Desember 2026, atas permintaan pemilik proyek:** `Dockerfile`, `docker-compose.yml`, dan `scripts/kontainer.sh`. Satu kontainer berisi PHP, Nginx, dan pembuka TV, dengan jaringan `host`. Konfigurasi Nginx dan PHP dipakai bersama dengan `scripts/pasang.sh`. Image diterbitkan ke `ghcr.io/nanangmrk/kiosk-mrk` setelah lulus uji di `.github/workflows/docker.yml`. Belum dicoba di CasaOS sungguhan.

**Aplikasi Android dan akses internet, 27 Desember 2026, atas permintaan pemilik proyek:** `android/` membungkus dashboard dengan halaman login sendiri (link, username, password). `POST /api/masuk` menukar password dengan token yang berlaku sampai logout, ganti password, atau 400 hari tidak dipakai; database hanya menyimpan hash-nya. Untuk Cloudflare Tunnel: unggahan bertahap per 50 MB, IP pengunjung dari `CF-Connecting-IP`, alamat TV tetap IP WiFi, dan akun pertama tidak bisa dibuat dari internet. Diuji di emulator Android 13 dan 15 (`android/tes/emulator.py`). Dicoba di HP Samsung (Android 17): login, tetap masuk setelah ditutup paksa, dan unggah gambar berhasil. Belum dicoba lewat tunnel sungguhan.

### Tes otomatis
Cukup beberapa berkas kecil tanpa pustaka tambahan, seperti di jam-masjid:
- penyaringan tanggal tayang dan pemilihan isi berikutnya, termasuk daftar kosong dan satu isi
- pemeriksaan jenis file dan penolakan video selain H.264
- pembuatan `slug` yang unik
- alur pembuka TV

### Menjalankan di komputer

```bash
PHP_CLI_SERVER_WORKERS=6 php -d upload_max_filesize=200M -d post_max_size=210M -S 0.0.0.0:8001 -t public public/index.php
```

Buka `/dashboard`, lalu buat username dan password di formulir pertama. Lupa password: `php scripts/admin.php <username>`.

Tanpa `PHP_CLI_SERVER_WORKERS`, satu video yang sedang dikirim ke TV menahan dashboard dan TV lain.

Untuk membuka layar otomatis di TV, jalankan juga di terminal lain (butuh `adb`):

```bash
php scripts/tv.php
```

Port 8001 dipakai supaya tidak bentrok dengan jam-masjid di port 8000.

## 12. Keputusan

**Sudah diputuskan**
- Nama aplikasi: Kiosk MRK
- Layar informasi saja, dengan isi video dan gambar
- Posisi horizontal atau vertikal bisa diatur
- Sistem mengikuti jam-masjid
- Gaya dashboard HP seperti bagian 6.1

**Asumsi yang masih bisa diubah**

| Asumsi | Dampak kalau diubah |
|---|---|
| Video tanpa suara | Trek suara dibuang saat unggah, jadi video perlu diunggah ulang. Perlu juga saklar suara per TV dan pengujian izin putar otomatis di browser TV |
| Perangkatnya TV Android | Pembuka otomatis lewat `adb` tidak berlaku. Bagian lain tetap bisa dipakai di browser modern |
| Batas video 200 MB | Hanya mengubah pengaturan dan kebutuhan penyimpanan |

**Yang perlu diketahui sebelum fase 4:** model dan kapasitas penyimpanan server, serta merek dan versi Android TV.

**Link YouTube dan TikTok, 27 Desember 2026, atas permintaan pemilik proyek:** kolom `isi.sumber` berisi `youtube` atau `tiktok`, dan `isi.file` berisi ID videonya. TV memutarnya lewat iframe resmi (`pemutarLink()` di `tv.js`), tanpa suara, sampai selesai sebanyak `ulang`. Video tidak diunduh. Ini satu-satunya isi yang butuh internet di TV; saat internet putus, link dilewati dan isi lain tetap jalan. Diuji di TV AQUA dengan TV Bro: YouTube jalan, TikTok ditolak dengan kode 2005 (`TOO_MANY_REQUESTS`) walau di Chrome jalan. Setelah ditolak, TV baru mencoba lagi 15 menit kemudian.
