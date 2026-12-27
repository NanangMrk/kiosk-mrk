<?php
require __DIR__ . '/tv_adb.php';
const PAGES = ['beranda' => 'Beranda', 'isi' => 'Isi', 'unggah' => 'Unggah', 'layar' => 'Layar', 'posisi' => 'Posisi TV', 'akun' => 'Akun'];
const SARINGAN = ['' => 'Semua', 'video' => 'Video', 'gambar' => 'Gambar', 'jadwal' => 'Terjadwal'];
const POSISI = ['0' => 'Horizontal', '90' => 'Vertikal, diputar ke kanan (90°)', '270' => 'Vertikal, diputar ke kiri (270°)'];
const ZONA = ['7' => 'WIB', '8' => 'WITA', '9' => 'WIT'];

// Cookie tidak dipisah per port, jadi nama dan isi sesinya dibedakan dari jam-masjid di server yang sama.
session_name('kiosk_mrk');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'use_strict_mode' => true]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function str_in(string $key, int $max = 200): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim(mb_scrub($v)), 0, $max) : '';
}

function pilihan($v, array $daftar, string $bawaan): string
{
    return is_string($v) && isset($daftar[$v]) ? $v : $bawaan;
}

function login(): string
{
    $ip = $_SERVER['REMOTE_ADDR'];
    q('DELETE FROM login_fails WHERE at < ?', [time() - 300]);
    if (q('SELECT COUNT(*) FROM login_fails WHERE ip = ?', [$ip])->fetchColumn() >= 5) {
        return 'Terlalu banyak percobaan. Coba lagi 5 menit lagi.';
    }
    $admin = q('SELECT * FROM admins WHERE username = ?', [str_in('username')])->fetch();
    $pass = $_POST['password'] ?? '';
    if (!$admin || !is_string($pass) || !password_verify($pass, $admin['password_hash'])) {
        q('INSERT INTO login_fails VALUES (?, ?)', [$ip, time()]);
        return 'Username atau password salah.';
    }
    q('DELETE FROM login_fails WHERE ip = ?', [$ip]);
    session_regenerate_id(true);
    $_SESSION['kiosk_admin'] = $admin['username'];
    return '';
}

/** Password baru dari formulir, sudah diperiksa bersama ulangannya. */
function password_baru(): string
{
    [$baru, $ulang] = array_map(fn($k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '', ['baru', 'ulang']);
    if (strlen($baru) < 8) throw new DomainException('password baru minimal 8 karakter.');
    if ($baru !== $ulang) throw new DomainException('ulangan password baru tidak sama.');
    return $baru;
}

/** Pemasangan pertama: akun dibuat lewat dashboard, hanya selama belum ada akun sama sekali. */
function buat_akun(): void
{
    $nama = str_in('username', 50);
    if ($nama === '') throw new DomainException('username wajib diisi.');
    $hash = password_hash(password_baru(), PASSWORD_DEFAULT);
    // Diperiksa di perintah yang sama, supaya dua orang yang mendaftar bersamaan tidak sama-sama berhasil.
    if (!q('INSERT INTO admins (username, password_hash) SELECT ?, ? WHERE NOT EXISTS (SELECT 1 FROM admins)', [$nama, $hash])->rowCount()) {
        throw new DomainException('akun sudah pernah dibuat. Silakan masuk.');
    }
    session_regenerate_id(true);
    $_SESSION['kiosk_admin'] = $nama;
}

/** Menjalankan perubahan dan menaikkan data_version dalam satu transaksi. */
function ubah(callable $kerja)
{
    db()->beginTransaction();
    try {
        // Ditulis lebih dulu supaya basis data terkunci sebelum $kerja membaca apa pun.
        q("UPDATE meta SET value = value + 1 WHERE key = 'data_version'");
        $hasil = $kerja();
        db()->commit();
        return $hasil;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

/** TV yang dipilih di formulir; null = semua TV. */
function pilihan_tv(): ?array
{
    if (str_in('semua_tv') !== '0') return null;
    $dipilih = is_array($_POST['tv'] ?? null) ? $_POST['tv'] : [];
    $ids = array_values(array_filter(array_column(semua_tv(), 'id'), fn($id) => in_array((string) $id, $dipilih, true)));
    if (!$ids) throw new DomainException('pilih minimal satu TV, atau pilih Semua TV.');
    return $ids;
}

function simpan_pilihan_tv(int $id, ?array $tv): void
{
    q('UPDATE isi SET semua_tv = ? WHERE id = ?', [(int) ($tv === null), $id]);
    q('DELETE FROM isi_tv WHERE isi_id = ?', [$id]);
    foreach ($tv ?? [] as $satu) q('INSERT INTO isi_tv VALUES (?, ?)', [$id, $satu]);
}

function unggah(): void
{
    $tv = pilihan_tv();
    $f = $_FILES['file'] ?? null;
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) throw new DomainException('tidak ada file yang dikirim.');
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) throw new DomainException('file terlalu besar. Batasnya 200 MB untuk video dan 10 MB untuk gambar.');
    if ($f['error'] !== UPLOAD_ERR_OK) throw new DomainException("file tidak sampai utuh ke server (kode $f[error]). Coba lagi.");

    // Di disk yang sama, file sementara sudah ikut terhitung.
    $tambahan = stat($f['tmp_name'])['dev'] === stat(DATA_DIR)['dev'] ? 0 : $f['size'];
    if (disk_free_space(DATA_DIR) - $tambahan < SISA_RUANG) throw new DomainException('ruang penyimpanan server hampir penuh. Hapus isi yang tidak dipakai, lalu coba lagi.');

    $info = periksa_file($f['tmp_name']);
    $nama = bin2hex(random_bytes(16)) . ".$info[ext]";
    $thumb = bin2hex(random_bytes(16)) . '.jpg';
    $folder = DATA_DIR . '/uploads';
    try {
        buat_thumb($f['tmp_name'], $info, "$folder/$thumb");
        if ($info['jenis'] === 'video') {
            simpan_video($f['tmp_name'], "$folder/$nama");
        } elseif (!move_uploaded_file($f['tmp_name'], "$folder/$nama")) {
            throw new DomainException('file tidak bisa disimpan di server.');
        }
        $judul = mb_substr(trim(pathinfo(mb_scrub($f['name']), PATHINFO_FILENAME)), 0, 100) ?: ucfirst($info['jenis']);
        ubah(function () use ($judul, $info, $nama, $thumb, $tv) {
            q('INSERT INTO isi (judul, jenis, file, thumb, durasi, urutan) SELECT ?, ?, ?, ?, ?, COALESCE(MAX(urutan), 0) + 1 FROM isi',
                [$judul, $info['jenis'], $nama, $thumb, $info['durasi']]);
            simpan_pilihan_tv((int) db()->lastInsertId(), $tv);
        });
    } catch (Throwable $e) {
        @unlink("$folder/$nama");
        @unlink("$folder/$thumb");
        throw $e;
    }
}

function tanggal(string $key): ?string
{
    $v = str_in($key);
    if ($v === '') return null;
    if ((DateTime::createFromFormat('!Y-m-d', $v) ?: null)?->format('Y-m-d') !== $v) throw new DomainException('tanggal tidak valid.');
    return $v;
}

function simpan_isi(int $id): void
{
    $lama = q('SELECT jenis, durasi FROM isi WHERE id = ?', [$id])->fetch();
    if (!$lama) throw new DomainException('isi ini sudah dihapus.');
    $judul = str_in('judul', 100);
    if ($judul === '') throw new DomainException('judul wajib diisi.');
    [$durasi, $ulang] = [$lama['durasi'], 1];
    if ($lama['jenis'] === 'gambar') {
        $durasi = filter_var(str_in('durasi'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 3, 'max_range' => 600]]);
        if ($durasi === false) throw new DomainException('durasi harus 3 sampai 600 detik.');
    } else {
        $ulang = filter_var(str_in('ulang'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
        if ($ulang === false) throw new DomainException('jumlah putar harus 1 sampai 99 kali.');
    }
    [$mulai, $selesai] = [tanggal('mulai'), tanggal('selesai')];
    if ($mulai && $selesai && $selesai < $mulai) throw new DomainException('tanggal selesai tidak boleh sebelum tanggal mulai.');
    $tv = pilihan_tv();
    q('UPDATE isi SET judul = ?, durasi = ?, ulang = ?, mulai = ?, selesai = ? WHERE id = ?', [$judul, $durasi, $ulang, $mulai, $selesai, $id]);
    simpan_pilihan_tv($id, $tv);
}

function geser_isi(int $id, int $arah): void
{
    $ids = array_column(semua_isi(), 'id');
    $i = array_search($id, $ids, true);
    if ($i === false || !isset($ids[$i + $arah])) return;
    [$ids[$i], $ids[$i + $arah]] = [$ids[$i + $arah], $ids[$i]];
    foreach ($ids as $urutan => $satu) q('UPDATE isi SET urutan = ? WHERE id = ?', [$urutan + 1, $satu]);
}

function hapus_isi(int $id): void
{
    $i = ubah(function () use ($id) {
        $i = q('SELECT file, thumb FROM isi WHERE id = ?', [$id])->fetch();
        q('DELETE FROM isi WHERE id = ?', [$id]);
        return $i;
    });
    foreach (array_filter($i ?: []) as $f) @unlink(DATA_DIR . "/uploads/$f");
}

/** IP komputer server di jaringan; null kalau tidak tersambung jaringan. */
function ip_server(): ?string
{
    // UDP connect tidak mengirim apa pun, hanya memilih alamat IP jaringan yang dipakai.
    $s = @stream_socket_client('udp://192.0.2.1:9');
    return $s ? explode(':', stream_socket_get_name($s, false))[0] : null;
}

/** Alamat yang diketik di browser TV, juga saat dashboard dibuka lewat localhost di komputer servernya. */
function alamat_tv(string $slug): string
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    // Nginx di beberapa sistem mengirim nama server tanpa port.
    $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
    if ($port !== 80 && !preg_match('/:\d+$/', $host)) $host .= ":$port";
    if (preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host, $m)) $host = (ip_server() ?? $m[1]) . ($m[2] ?? '');
    return "http://$host/tv/$slug";
}

function slug_unik(string $nama): string
{
    $dasar = trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($nama)), '-'), 0, 40), '-') ?: 'tv';
    for ($slug = $dasar, $n = 2; cari_tv($slug); $n++) $slug = "$dasar-$n";
    return $slug;
}

function simpan_tv(int $id): void
{
    $nama = str_in('nama', 60);
    if ($nama === '') throw new DomainException('nama TV wajib diisi.');
    $posisi = (int) pilihan($_POST['posisi'] ?? '', POSISI, '0');
    $ip = str_in('ip') ?: null;
    if ($ip && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) throw new DomainException('IP TV tidak valid. Contoh yang benar: 192.168.1.50');
    if ($ip && q('SELECT 1 FROM tv WHERE ip = ? AND id <> ?', [$ip, $id])->fetch()) throw new DomainException('IP itu sudah dipakai TV lain di daftar.');
    $slug = $id ? q('SELECT slug FROM tv WHERE id = ?', [$id])->fetchColumn() : slug_unik($nama);
    if (!$slug) throw new DomainException('TV ini sudah dihapus.');
    $alamat = alamat_tv($slug);
    // Alamat ini dijalankan di TV, jadi bentuknya dibatasi.
    if ($ip && !preg_match('~^http://[\w.-]+(:\d+)?/tv/[a-z0-9-]+$~D', $alamat)) throw new DomainException('buka dashboard lewat alamat IP server, lalu coba lagi.');
    $id ? q('UPDATE tv SET nama = ?, posisi = ?, ip = ?, alamat = ? WHERE id = ?', [$nama, $posisi, $ip, $alamat, $id])
        : q('INSERT INTO tv (nama, posisi, ip, alamat, slug) VALUES (?, ?, ?, ?, ?)', [$nama, $posisi, $ip, $alamat, $slug]);
}

function periksa_password_lama(): void
{
    $hash = q('SELECT password_hash FROM admins WHERE username = ?', [$_SESSION['kiosk_admin']])->fetchColumn();
    $lama = $_POST['lama'] ?? '';
    if (!is_string($lama) || !password_verify($lama, $hash)) throw new DomainException('password sekarang salah.');
}

function ganti_username(): void
{
    periksa_password_lama();
    $nama = str_in('username', 50);
    if ($nama === '') throw new DomainException('username wajib diisi.');
    // OR IGNORE: username akun lain ditolak lewat UNIQUE, tanpa membedakan huruf besar dan kecil.
    if (!q('UPDATE OR IGNORE admins SET username = ? WHERE username = ?', [$nama, $_SESSION['kiosk_admin']])->rowCount()) {
        throw new DomainException('username itu sudah dipakai akun lain.');
    }
    $_SESSION['kiosk_admin'] = $nama;
}

function ganti_password(): void
{
    periksa_password_lama();
    q('UPDATE admins SET password_hash = ? WHERE username = ?', [password_hash(password_baru(), PASSWORD_DEFAULT), $_SESSION['kiosk_admin']]);
}

function handle(string $action): string
{
    $id = (int) str_in('id');
    switch ($action) {
        case 'unggah': unggah(); return 'Tersimpan.';
        case 'isi_simpan': ubah(fn() => simpan_isi($id)); return 'Tersimpan.';
        case 'isi_aktif': ubah(fn() => q('UPDATE isi SET is_active = ? WHERE id = ?', [(int) (str_in('aktif') === '1'), $id])); return 'Tersimpan.';
        case 'isi_naik': ubah(fn() => geser_isi($id, -1)); return 'Urutan diubah.';
        case 'isi_turun': ubah(fn() => geser_isi($id, 1)); return 'Urutan diubah.';
        case 'isi_hapus': hapus_isi($id); return 'Isi dihapus.';
        case 'tv_simpan': ubah(fn() => simpan_tv($id)); return 'TV tersimpan.';
        case 'tv_posisi':
            $posisi = (int) pilihan($_POST['posisi'] ?? '', POSISI, '0');
            ubah(fn() => q('UPDATE tv SET posisi = ? WHERE id = ?', [$posisi, $id]));
            return 'Posisi diubah. TV menyesuaikan dalam beberapa detik.';
        case 'tv_hapus': ubah(fn() => q('DELETE FROM tv WHERE id = ?', [$id])); return 'TV dihapus.';
        case 'tv_buka':
            if (status_tv() === null) throw new DomainException('layanan pembuka TV belum berjalan.');
            q("UPDATE tv SET minta = 'buka' WHERE id = ? AND ip IS NOT NULL", [$id]);
            return 'Perintah dikirim ke TV.';
        case 'zona':
            $tz = (int) pilihan($_POST['tz'] ?? '', ZONA, '7');
            ubah(fn() => q('REPLACE INTO settings VALUES (?, ?)', ['tz', json_encode($tz)]));
            return 'Zona waktu tersimpan.';
        case 'username': ganti_username(); return 'Username sudah diganti.';
        case 'password': ganti_password(); return 'Password sudah diganti.';
        default: throw new DomainException('perintah tidak dikenal.');
    }
}

$masuk = isset($_SESSION['kiosk_admin']) && q('SELECT 1 FROM admins WHERE username = ?', [$_SESSION['kiosk_admin']])->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = str_in('action');
    $ok = false;
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // PHP membuang seluruh kiriman yang melebihi post_max_size.
        $msg = 'Belum tersimpan: file terlalu besar. Batasnya 200 MB untuk video dan 10 MB untuk gambar.';
    } elseif (!hash_equals($_SESSION['csrf'], str_in('csrf'))) {
        $msg = 'Belum tersimpan: sesi berakhir. Muat ulang halaman, lalu coba lagi.';
    } elseif ($action === 'login') {
        $msg = login();
    } elseif ($action === 'buat_akun') {
        try {
            buat_akun();
            [$ok, $msg] = [true, 'Akun dibuat. Selamat datang!'];
        } catch (DomainException $e) {
            $msg = 'Belum tersimpan: ' . $e->getMessage();
        }
    } elseif (!$masuk) {
        $msg = 'Silakan masuk dulu.';
    } elseif ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        $msg = '';
    } else {
        try {
            $msg = handle($action);
            $ok = true;
        } catch (DomainException $e) {
            $msg = 'Belum tersimpan: ' . $e->getMessage();
        }
    }
    if (isset($_GET['unggah'])) { // dikirim dashboard.js satu file per permintaan
        json(['ok' => $ok, 'pesan' => $msg]);
        exit;
    }
    $_SESSION['flash'] = [$ok, $msg];
    header('Location: /dashboard?' . http_build_query(['hal' => pilihan($_POST['hal'] ?? '', PAGES, 'beranda'), 'saring' => pilihan($_POST['saring'] ?? '', SARINGAN, ''), 'cari' => str_in('cari', 100)]), true, 303);
    exit;
}

if (isset($_GET['pindai']) && $masuk) {
    session_write_close(); // pemindaian beberapa detik, halaman lain jangan ikut menunggu
    json(pindai_tv(ip_server()));
    exit;
}

[$flashOk, $flash] = $_SESSION['flash'] ?? [true, ''];
unset($_SESSION['flash']);
require __DIR__ . '/dashboard_view.php';
