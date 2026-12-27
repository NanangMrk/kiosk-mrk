<?php
require __DIR__ . '/tv_adb.php';
const PAGES = ['beranda' => 'Beranda', 'isi' => 'Isi', 'unggah' => 'Unggah', 'layar' => 'Layar', 'posisi' => 'Posisi TV', 'akun' => 'Akun'];
const SARINGAN = ['' => 'Semua', 'video' => 'Video', 'gambar' => 'Gambar', 'jadwal' => 'Terjadwal'];
const POSISI = ['0' => 'Horizontal', '90' => 'Vertikal, diputar ke kanan (90°)', '270' => 'Vertikal, diputar ke kiri (270°)'];
const ZONA = ['7' => 'WIB', '8' => 'WITA', '9' => 'WIT'];
const COOKIE_INGAT = 'kiosk_ingat';
const LAMA_INGAT = 400 * 86400; // batas terlama yang diterima browser, diperpanjang setiap dipakai

// Cookie tidak dipisah per port, jadi nama dan isi sesinya dibedakan dari jam-masjid di server yang sama.
session_name('kiosk_mrk');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => lewat_https(), 'use_strict_mode' => true]);
if (!isset($_SESSION['kiosk_admin'])) pulihkan_sesi();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function lewat_https(): bool
{
    return ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? $_SERVER['REQUEST_SCHEME'] ?? '') === 'https';
}

/** Permintaan dari internet lewat Cloudflare Tunnel. */
function lewat_tunnel(): bool
{
    return isset($_SERVER['HTTP_CF_CONNECTING_IP']);
}

/** Lewat tunnel semua pengunjung tampak berasal dari cloudflared, jadi IP aslinya diambil dari Cloudflare. */
function ip_pengunjung(): string
{
    $ip = $_SERVER['REMOTE_ADDR'];
    $asli = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    // Hanya dipercaya dari server ini sendiri atau dari kontainer Docker-nya, supaya tidak bisa dipalsukan dari WiFi.
    return preg_match('/^(127\.|::1$|172\.(1[6-9]|2\d|3[01])\.)/', $ip) && filter_var($asli, FILTER_VALIDATE_IP) ? $asli : $ip;
}

function cookie_ingat(string $token, int $sampai): void
{
    setcookie(COOKIE_INGAT, $token, ['expires' => $sampai, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => lewat_https()]);
}

function token_ingat(): string
{
    return is_string($_COOKIE[COOKIE_INGAT] ?? null) ? $_COOKIE[COOKIE_INGAT] : '';
}

/** Aplikasi HP: sesi PHP yang habis dibuat lagi dari token, tanpa login ulang. */
function pulihkan_sesi(): void
{
    $token = token_ingat();
    if ($token === '') return;
    $hash = hash('sha256', $token);
    $nama = q('SELECT username FROM ingat JOIN admins ON admins.id = admin_id WHERE token = ? AND dipakai > ?', [$hash, time() - LAMA_INGAT])->fetchColumn();
    if ($nama === false) {
        cookie_ingat('', 1);
        return;
    }
    q('UPDATE ingat SET dipakai = ? WHERE token = ?', [time(), $hash]);
    cookie_ingat($token, time() + LAMA_INGAT);
    $_SESSION['kiosk_admin'] = $nama;
    // Tetap sama walau sesinya diganti, supaya formulir yang lama terbuka di aplikasi masih bisa dikirim.
    $_SESSION['csrf'] = hash_hmac('sha256', 'csrf', $token);
}

/** Login dari aplikasi HP: password ditukar dengan token. */
function masuk_aplikasi(): array
{
    if (!ada_akun()) return ['ok' => false, 'pesan' => 'Belum ada akun di server ini. Buka dashboard di browser dari WiFi yang sama, lalu buat akun.'];
    $salah = login();
    if ($salah !== '') return ['ok' => false, 'pesan' => $salah];
    $token = bin2hex(random_bytes(32));
    q('DELETE FROM ingat WHERE dipakai < ?', [time() - LAMA_INGAT]);
    q('INSERT INTO ingat SELECT ?, id, ? FROM admins WHERE username = ?', [hash('sha256', $token), time(), $_SESSION['kiosk_admin']]);
    return ['ok' => true, 'token' => $token, 'umur' => LAMA_INGAT];
}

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
    $ip = ip_pengunjung();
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
    if (lewat_tunnel()) throw new DomainException('akun pertama hanya bisa dibuat dari WiFi yang sama dengan server, bukan lewat internet.');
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

/** Mengembalikan isi yang baru disimpan, atau null selama video besar belum lengkap. */
function unggah(): ?array
{
    $tv = pilihan_tv();
    $f = $_FILES['file'] ?? null;
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) throw new DomainException('tidak ada file yang dikirim.');
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) throw new DomainException('file terlalu besar. Batasnya 200 MB untuk video dan 10 MB untuk gambar.');
    if ($f['error'] !== UPLOAD_ERR_OK) throw new DomainException("file tidak sampai utuh ke server (kode $f[error]). Coba lagi.");

    // Di disk yang sama, file sementara sudah ikut terhitung.
    $tambahan = stat($f['tmp_name'])['dev'] === stat(DATA_DIR)['dev'] ? 0 : $f['size'];
    if (disk_free_space(DATA_DIR) - $tambahan < SISA_RUANG) throw new DomainException('ruang penyimpanan server hampir penuh. Hapus isi yang tidak dipakai, lalu coba lagi.');

    if (str_in('kunci') === '') return simpan_unggahan($f['tmp_name'], $f['name'], $tv);
    if (!$utuh = sambung_bagian($f['tmp_name'])) return null;
    try {
        return simpan_unggahan($utuh, $f['name'], $tv);
    } finally {
        unlink($utuh);
    }
}

/** Cloudflare menolak kiriman di atas 100 MB, jadi dashboard.js mengirim video besar bertahap. Mengembalikan file utuh setelah bagian terakhir. */
function sambung_bagian(string $bagian): ?string
{
    [$kunci, $mulai, $total] = [str_in('kunci'), (int) str_in('mulai'), (int) str_in('total')];
    if (!preg_match('/^[a-f0-9]{32}$/D', $kunci)) throw new DomainException('kiriman tidak dikenal.');
    if ($total > BATAS_VIDEO) throw new DomainException('video lebih besar dari 200 MB.');
    $folder = DATA_DIR . '/tmp';
    if (!is_dir($folder)) mkdir($folder, 0770, true);
    foreach (glob("$folder/unggah-*") as $lama) if (filemtime($lama) < time() - 3600) @unlink($lama); // sisa unggahan yang terputus
    $utuh = "$folder/unggah-$kunci";
    if ($mulai !== (is_file($utuh) ? filesize($utuh) : 0) || $mulai + filesize($bagian) > $total) {
        @unlink($utuh);
        throw new DomainException('kiriman tidak utuh. Unggah lagi dari awal.');
    }
    $tujuan = fopen($utuh, 'ab');
    $tersalin = stream_copy_to_stream(fopen($bagian, 'rb'), $tujuan);
    if ($tersalin !== filesize($bagian) || !fclose($tujuan)) {
        @unlink($utuh);
        throw new DomainException('file tidak bisa disimpan di server.');
    }
    clearstatcache();
    return filesize($utuh) === $total ? $utuh : null;
}

function simpan_unggahan(string $file, string $namaAsli, ?array $tv): array
{
    $info = periksa_file($file);
    $nama = bin2hex(random_bytes(16)) . ".$info[ext]";
    $thumb = bin2hex(random_bytes(16)) . '.jpg';
    $folder = DATA_DIR . '/uploads';
    try {
        buat_thumb($file, $info, "$folder/$thumb");
        if ($info['jenis'] === 'video') {
            simpan_video($file, "$folder/$nama");
        } elseif (!move_uploaded_file($file, "$folder/$nama")) {
            throw new DomainException('file tidak bisa disimpan di server.');
        }
        $judul = mb_substr(trim(pathinfo(mb_scrub($namaAsli), PATHINFO_FILENAME)), 0, 100) ?: ucfirst($info['jenis']);
        ubah(function () use ($judul, $info, $nama, $thumb, $tv) {
            q('INSERT INTO isi (judul, jenis, file, thumb, durasi, urutan) SELECT ?, ?, ?, ?, ?, COALESCE(MAX(urutan), 0) + 1 FROM isi',
                [$judul, $info['jenis'], $nama, $thumb, $info['durasi']]);
            simpan_pilihan_tv((int) db()->lastInsertId(), $tv);
        });
        return ['judul' => $judul, 'jenis' => $info['jenis'], 'file' => $nama, 'thumb' => $thumb];
    } catch (Throwable $e) {
        @unlink("$folder/$nama");
        @unlink("$folder/$thumb");
        throw $e;
    }
}

function tambah_link(): array
{
    $tv = pilihan_tv();
    ['sumber' => $sumber, 'id' => $file, 'judul' => $judul, 'gambar' => $gambar] = baca_link(str_in('link', 2000));
    $sudahAda = fn() => q('SELECT 1 FROM isi WHERE file = ?', [$file])->fetchColumn();
    if ($sudahAda()) throw new DomainException('video ini sudah ada di halaman Isi.');
    $thumb = null;
    if ($gambar) {
        $sementara = tempnam(sys_get_temp_dir(), 'kiosk');
        try {
            file_put_contents($sementara, $gambar);
            $thumb = bin2hex(random_bytes(16)) . '.jpg';
            buat_thumb($sementara, ['jenis' => 'gambar', 'pembaca' => PEMBACA_GAMBAR['jpg']], DATA_DIR . "/uploads/$thumb");
        } catch (DomainException) { // tanpa gambar kecil pun videonya tetap bisa diputar
            @unlink(DATA_DIR . "/uploads/$thumb");
            $thumb = null;
        } finally {
            unlink($sementara);
        }
    }
    ubah(function () use ($judul, $file, $thumb, $sumber, $tv) {
        q("INSERT INTO isi (judul, jenis, file, thumb, durasi, urutan, sumber) SELECT ?, 'video', ?, ?, 0, COALESCE(MAX(urutan), 0) + 1, ? FROM isi", [$judul, $file, $thumb, $sumber]);
        simpan_pilihan_tv((int) db()->lastInsertId(), $tv);
    });
    return ['judul' => $judul, 'jenis' => 'video', 'file' => $file, 'thumb' => $thumb, 'sumber' => $sumber];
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
    $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
    // Dashboard yang dibuka lewat localhost atau domain internet: TV tetap memakai alamat server di WiFi.
    if (!preg_match('/^\d+(\.\d+){3}(:\d+)?$/D', $host) || str_starts_with($host, '127.')) $host = ip_server() ?? $host;
    // Nginx di beberapa sistem mengirim nama server tanpa port.
    if ($port !== 80 && !preg_match('/:\d+$/', $host)) $host .= ":$port";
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
    // HP lain yang masih masuk dengan password lama harus login lagi.
    q('DELETE FROM ingat WHERE admin_id = (SELECT id FROM admins WHERE username = ?) AND token <> ?', [$_SESSION['kiosk_admin'], hash('sha256', token_ingat())]);
}

function handle(string $action): string
{
    $id = (int) str_in('id');
    switch ($action) {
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

if ($path === '/api/masuk') {
    json($_SERVER['REQUEST_METHOD'] === 'POST' ? masuk_aplikasi() : ['ok' => false, 'pesan' => 'Kirim dengan POST.']);
    // Aplikasi hanya memakai token. Tanpa cookie sesi, situs lain tidak bisa mengganti login di browser pengunjung.
    session_destroy();
    header_remove('Set-Cookie');
    exit;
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
        q('DELETE FROM ingat WHERE token = ?', [hash('sha256', token_ingat())]);
        cookie_ingat('', 1);
        $_SESSION = [];
        session_regenerate_id(true);
        $msg = '';
    } else {
        try {
            if ($action === 'unggah' || $action === 'link') [$isi, $msg] = [$action === 'link' ? tambah_link() : unggah(), 'Tersimpan.'];
            else $msg = handle($action);
            $ok = true;
        } catch (DomainException $e) {
            $msg = 'Belum tersimpan: ' . $e->getMessage();
        }
    }
    if (isset($_GET['unggah'])) { // dikirim dashboard.js satu file per permintaan
        json(['ok' => $ok, 'pesan' => $msg, 'isi' => $isi ?? null]);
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
