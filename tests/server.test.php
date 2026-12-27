<?php
// Jalankan: php tests/server.test.php
// Menjalankan server sungguhan dengan folder data sementara. Butuh ffmpeg dengan libx264 dan libx265.
$akar = dirname(__DIR__);
$D = sys_get_temp_dir() . '/kiosk-test-' . getmypid();
$port = 8099;
mkdir("$D/bahan", 0770, true);
$srv = null;
register_shutdown_function(function () use (&$srv, $D) {
    if ($srv) proc_terminate($srv);
    exec('rm -rf ' . escapeshellarg($D));
});

function cek(bool $ok, string $pesan): void
{
    if ($ok) return;
    echo "GAGAL: $pesan
";
    exit(1);
}
function minta(string $path, ?array $post = null, array $kepala = []): array
{
    global $D, $port;
    $c = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$D/kue", CURLOPT_COOKIEJAR => "$D/kue", CURLOPT_HTTPHEADER => $kepala]);
    if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $post);
    $isi = curl_exec($c);
    $kode = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    unset($c); // menulis cookie
    return [$kode, (string) $isi];
}
function csrf(): string
{
    [$kode, $isi] = minta('/dashboard?hal=unggah');
    cek(preg_match('/name="csrf" value="(\w+)"/', $isi, $m) === 1, "tidak ada csrf, jawaban $kode: " . substr($isi, 0, 300));
    return $m[1];
}
/** Mengirim perintah, lalu mengembalikan pesan yang tampil. */
function aksi(string $a, array $isi = []): string
{
    minta('/dashboard', ['csrf' => csrf(), 'action' => $a] + $isi);
    return preg_match('/<p class="toast[^>]*>(.*?)<\/p>/', minta('/dashboard')[1], $m) ? html_entity_decode($m[1]) : '';
}
function unggah(string $f, string $nama): array
{
    $r = minta('/dashboard?unggah=1', ['csrf' => csrf(), 'action' => 'unggah', 'file' => new CURLFile($f, 'video/mp4', $nama)])[1];
    return json_decode($r, true) ?? ['ok' => false, 'pesan' => "bukan JSON: $r"];
}
function baris(string $sql): array
{
    global $D;
    return (new PDO("sqlite:$D/kiosk.db"))->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
$jumlahFile = fn() => count(glob("$D/uploads/*"));

$buat = function (string $nama, string $argumen) use ($D) {
    exec("ffmpeg -v error -y $argumen " . escapeshellarg("$D/bahan/$nama") . ' 2>&1', $o, $k);
    cek($k === 0, "membuat $nama: " . implode(' ', $o));
    return "$D/bahan/$nama";
};
$pola = '-f lavfi -i testsrc2=s=%s:d=2:r=10 ';
$h264 = $buat('a.mp4', sprintf($pola, '640x360') . '-f lavfi -i sine=d=2 -c:a aac -c:v libx264 -pix_fmt yuv420p');
$mov = $buat('a.mov', sprintf($pola, '360x640') . '-c:v libx264 -pix_fmt yuv420p');
$hevc = $buat('b.mp4', sprintf($pola, '640x360') . '-c:v libx265 -x265-params log-level=error');
$besar = $buat('c.mp4', sprintf($pola, '2560x1440') . '-c:v libx264 -pix_fmt yuv420p');
$sepuluhBit = $buat('d.mp4', sprintf($pola, '640x360') . '-c:v libx264 -pix_fmt yuv420p10le');
$jpg = $buat('a.jpg', sprintf($pola, '800x600') . '-frames:v 1 -update 1');
$jpgBesar = $buat('b.jpg', sprintf($pola, '3000x2000') . '-frames:v 1 -update 1');
file_put_contents($palsu = "$D/bahan/palsu.mp4", "<?php echo 'x';");
file_put_contents($daftarPutar = "$D/bahan/putar.mp4", "#EXTM3U\n#EXTINF:1,\nfile://$h264\n#EXT-X-ENDLIST\n");
file_put_contents($rusak = "$D/bahan/rusak.png", substr(file_get_contents($buat('x.png', sprintf($pola, '800x600') . '-frames:v 1 -update 1')), 0, 40));
file_put_contents($gemuk = "$D/bahan/gemuk.jpg", file_get_contents($jpg) . str_repeat("\0", 11 << 20));

putenv("KIOSK_DATA=$D");
$srv = proc_open([PHP_BINARY, '-d', 'upload_max_filesize=12M', '-d', 'post_max_size=13M', '-S', "127.0.0.1:$port", '-t', "$akar/public", "$akar/public/index.php"],
    [['file', '/dev/null', 'r'], ['file', "$D/log", 'w'], ['file', "$D/log", 'a']], $_);
for ($i = 0; $i < 50 && minta('/health')[0] !== 200; $i++) usleep(100000);
cek(minta('/health') === [200, '{"ok":true}'], 'server tidak menjawab');

// Pemasangan pertama: akun dibuat lewat dashboard, sekali saja
cek(str_contains(minta('/dashboard')[1], 'value="buat_akun"'), 'formulir buat akun');
$akun = ['username' => 'uji', 'baru' => 'rahasia-uji', 'ulang' => 'rahasia-uji'];
foreach ([['username' => ' '], ['baru' => 'pendek', 'ulang' => 'pendek'], ['ulang' => 'lain']] as $salah) cek(str_contains(aksi('buat_akun', $salah + $akun), 'Belum tersimpan') && !baris('SELECT * FROM admins'), 'akun ditolak');
minta('/dashboard', ['csrf' => csrf(), 'action' => 'buat_akun'] + $akun, ['CF-Connecting-IP: 203.0.113.7']);
cek(!baris('SELECT * FROM admins'), 'akun pertama tidak bisa dibuat dari internet');
cek(aksi('buat_akun', $akun) === 'Akun dibuat. Selamat datang!' && str_contains(minta('/dashboard')[1], 'Halo, uji'), 'buat akun langsung masuk');
aksi('logout');
cek(!str_contains(minta('/dashboard')[1], 'buat_akun') && str_contains(aksi('buat_akun', ['username' => 'penyusup'] + $akun), 'sudah pernah') && count(baris('SELECT * FROM admins')) === 1, 'akun kedua lewat dashboard ditolak');
$p = proc_open([PHP_BINARY, "$akar/scripts/admin.php"], [['pipe', 'r'], ['file', '/dev/null', 'w'], STDERR], $pipa);
fwrite($pipa[0], "kedua\nrahasia-kedua\n");
fclose($pipa[0]);
cek(proc_close($p) === 0, 'membuat admin');
cek(array_column(baris('SELECT username FROM admins ORDER BY id'), 'username') === ['uji', 'kedua'], 'akun lewat terminal');

// Login
cek(!unggah($h264, 'x.mp4')['ok'] && $jumlahFile() === 0, 'unggah tanpa login harus ditolak');
cek(str_contains(aksi('login', ['username' => 'uji', 'password' => 'salah']), 'salah'), 'password salah');
aksi('login', ['username' => 'uji', 'password' => 'rahasia-uji']);
cek(str_contains(minta('/dashboard')[1], 'Halo, uji'), 'login gagal');
cek(!json_decode(minta('/dashboard?unggah=1', ['csrf' => 'x', 'action' => 'unggah', 'file' => new CURLFile($h264)])[1], true)['ok'], 'CSRF salah harus ditolak');

// Unggahan yang ditolak tidak meninggalkan file
foreach ([[$hevc, 'Paling Kompatibel'], [$palsu, 'bukan gambar'], [$daftarPutar, 'bukan gambar'], [$rusak, 'rusak'], [$besar, 'terlalu besar'], [$sepuluhBit, '8-bit'],
    [$jpgBesar, '1920'], [$gemuk, '10 MB']] as [$f, $harap]) {
    $r = unggah($f, basename($f));
    cek(!$r['ok'] && str_contains($r['pesan'], $harap), basename($f) . ": $r[pesan]");
}
file_put_contents($raksasa = "$D/bahan/raksasa.mp4", str_repeat("\0", 12800000)); // di atas upload_max_filesize
cek(str_contains(unggah($raksasa, 'r.mp4')['pesan'], 'terlalu besar'), 'melebihi upload_max_filesize');
file_put_contents($raksasa, str_repeat("\0", 15 << 20)); // di atas post_max_size
$r = unggah($raksasa, 'r.mp4');
cek(!$r['ok'] && $jumlahFile() === 0 && !baris('SELECT * FROM isi'), 'unggahan yang ditolak meninggalkan sisa');

// Unggahan yang diterima
foreach ([[$h264, 'Promo & <b>.mp4'], [$mov, 'IMG_1.MOV'], [$jpg, 'menu.jpg']] as [$f, $n]) cek(unggah($f, $n)['ok'], "unggah $n");
$isi = baris('SELECT * FROM isi ORDER BY urutan');
cek(array_column($isi, 'judul') === ['Promo & <b>', 'IMG_1', 'menu'], 'judul dan urutan: ' . json_encode(array_column($isi, 'judul')));
cek(array_column($isi, 'durasi') === [2, 2, 10] && $jumlahFile() === 6, 'durasi dan jumlah file');
cek(str_contains(minta('/dashboard?hal=isi')[1], '<strong>Promo &amp; &lt;b&gt;</strong>') && !str_contains(minta('/dashboard?hal=isi')[1], '& <b>'), 'judul harus di-escape');
cek(str_contains((string) shell_exec('ffprobe -v error -show_entries format_tags=major_brand -of csv=p=0 ' . escapeshellarg("$D/uploads/{$isi[1]['file']}")), 'isom'), 'MOV dibungkus jadi MP4');

cek(trim((string) shell_exec('ffprobe -v error -show_entries stream=codec_type -of csv=p=0 ' . escapeshellarg("$D/uploads/{$isi[0]['file']}"))) === 'video', 'trek suara dibuang');

// Range
$asli = file_get_contents("$D/uploads/{$isi[0]['file']}");
$u = "/uploads/{$isi[0]['file']}";
cek(minta($u) === [200, $asli], 'file utuh');
cek(minta($u, null, ['Range: bytes=100-199']) === [206, substr($asli, 100, 100)], 'Range tengah');
cek(minta($u, null, ['Range: bytes=-50']) === [206, substr($asli, -50)], 'Range akhir');
cek(minta($u, null, ['Range: bytes=99999999-'])[0] === 416, 'Range di luar file');
foreach (['/uploads/kiosk.db', '/uploads/..%2fkiosk.db', '/data/kiosk.db', '/kiosk.db'] as $x) cek(minta($x)[0] === 404, "$x harus tertutup");

// Ubah, urutkan, matikan, hapus
[$a, $b, $c] = array_column($isi, 'id');
$versi = fn() => baris('SELECT value FROM meta')[0]['value'];
$v = $versi();
$ubah = ['id' => $c, 'judul' => 'Menu baru', 'durasi' => '15', 'mulai' => '2026-01-01', 'selesai' => '2026-01-01'];
cek(aksi('isi_simpan', $ubah) === 'Tersimpan.' && $versi() === $v + 1, 'simpan menaikkan versi');
cek(str_contains(minta('/dashboard?hal=isi')[1], 'Selesai'), 'status selesai');
foreach ([['durasi' => '2'], ['durasi' => '601'], ['judul' => ' '], ['selesai' => '2025-12-31'], ['mulai' => '2026-02-30']] as $salah) {
    cek(str_contains(aksi('isi_simpan', $salah + $ubah), 'Belum tersimpan'), 'harus ditolak: ' . json_encode($salah));
}
cek($versi() === $v + 1, 'perubahan yang ditolak tidak menaikkan versi');
aksi('isi_naik', ['id' => $c]);
aksi('isi_turun', ['id' => $a]);
aksi('isi_naik', ['id' => $c]); // sudah paling atas
cek(array_column(baris('SELECT id FROM isi ORDER BY urutan'), 'id') === [$c, $a, $b], 'urutan');
aksi('isi_aktif', ['id' => $a, 'aktif' => '0']);
cek(baris("SELECT is_active FROM isi WHERE id = $a")[0]['is_active'] === 0, 'matikan');
aksi('isi_hapus', ['id' => $a]);
cek(count(baris('SELECT id FROM isi')) === 2 && $jumlahFile() === 4 && minta($u)[0] === 404, 'hapus beserta filenya');

// Saringan, pencarian, dan akun
$judul = fn(string $x) => preg_match_all('/<div class="rincian">\s*<strong>(.*?)</', minta("/dashboard?hal=isi&$x")[1], $m) ? $m[1] : [];
cek($judul('saring=video') === ['IMG_1'] && $judul('saring=jadwal') === ['Menu baru'] && $judul('cari=MENU') === ['Menu baru'] && $judul('cari=%25') === [], 'saringan dan pencarian');
aksi('zona', ['tz' => '9']);
cek(baris("SELECT value FROM settings WHERE key = 'tz'")[0]['value'] === '9', 'zona waktu');
$ganti = ['lama' => 'rahasia-uji', 'baru' => 'rahasia-baru', 'ulang' => 'rahasia-baru'];
foreach ([['lama' => 'x'], ['baru' => 'pendek', 'ulang' => 'pendek'], ['ulang' => 'lain']] as $salah) cek(str_contains(aksi('password', $salah + $ganti), 'Belum tersimpan'), 'password ditolak');
cek(aksi('password', $ganti) === 'Password sudah diganti.', 'ganti password');
foreach ([['lama' => 'salah'], ['username' => ' '], ['username' => 'KEDUA']] as $salah) cek(str_contains(aksi('username', $salah + ['username' => 'baru', 'lama' => 'rahasia-baru']), 'Belum tersimpan'), 'username ditolak: ' . json_encode($salah));
cek(aksi('username', ['username' => 'Pemilik', 'lama' => 'rahasia-baru']) === 'Username sudah diganti.' && str_contains(minta('/dashboard')[1], 'Halo, Pemilik'), 'ganti username tetap masuk');
aksi('username', ['username' => 'uji', 'lama' => 'rahasia-baru']);
aksi('logout');
aksi('login', ['username' => 'uji', 'password' => 'rahasia-baru']);
cek(str_contains(minta('/dashboard')[1], 'Halo, uji'), 'masuk dengan password baru');

// Layar TV
$api = fn(string $x) => json_decode(minta("/api/$x")[1], true);
cek(str_contains(minta('/')[1], 'Belum ada TV') && minta('/tv/lobi')[0] === 404 && minta('/api/version?tv=lobi')[0] === 404 && minta('/api/version?tv[]=x')[0] === 404, 'TV tidak dikenal');
cek(str_contains(aksi('tv_simpan', ['nama' => ' ']), 'Belum tersimpan'), 'nama TV wajib');
aksi('tv_simpan', ['nama' => 'Lobi & Kasir!', 'posisi' => '90']);
cek(minta('/')[0] === 302 && minta('/tv/lobi-kasir')[0] === 200, 'satu TV langsung dibuka');
aksi('tv_simpan', ['nama' => 'lobi kasir', 'posisi' => '45']);
aksi('tv_simpan', ['nama' => '***']);
$tv = baris('SELECT * FROM tv ORDER BY id');
cek(array_column($tv, 'slug') === ['lobi-kasir', 'lobi-kasir-2', 'tv'] && array_column($tv, 'posisi') === [90, 0, 0], 'slug unik dan posisi');
cek(str_contains(minta('/')[1], 'href="/tv/lobi-kasir-2"'), 'daftar TV');
aksi('tv_simpan', ['id' => $tv[0]['id'], 'nama' => 'Teras', 'posisi' => '270']);
$d = $api('display?tv=lobi-kasir');
cek($d['tv'] === ['nama' => 'Teras', 'posisi' => 270] && $d['tz'] === 9 && $d['version'] === $versi(), "slug tetap saat nama diganti: " . minta("/api/display?tv=lobi-kasir")[1]);
cek(array_column($d['isi'], 'judul') === [] && array_column($d['isi'], 'id') === [$b], 'yang sudah lewat tidak dikirim');
aksi('isi_simpan', ['mulai' => '2999-01-01', 'selesai' => ''] + $ubah);
cek(array_column($api('display?tv=tv')['isi'], 'id') === [$c, $b], 'yang belum mulai ikut dikirim');
aksi('isi_aktif', ['id' => $c, 'aktif' => '0']);
cek(array_column($api('display?tv=tv')['isi'], 'id') === [$b], 'yang dimatikan tidak dikirim');
$v = $versi();
$api('version?tv=tv&pratinjau=1');
cek(baris("SELECT terlihat FROM tv WHERE slug = 'tv'")[0]['terlihat'] === null, 'pratinjau bukan TV');
cek(abs($api('version?tv=tv')['now'] / 1000 - time()) < 2 && baris("SELECT terlihat FROM tv WHERE slug = 'tv'")[0]['terlihat'] >= time() - 2 && $versi() === $v, 'terlihat dicatat tanpa menaikkan versi');
cek(substr_count(minta('/dashboard?hal=layar')[1], 'Tersambung</b>') === 1, 'status sambungan');
aksi('tv_posisi', ['id' => $tv[1]['id'], 'posisi' => '90']);
cek($api('display?tv=lobi-kasir-2')['tv']['posisi'] === 90 && $api('display?tv=lobi-kasir')['tv']['posisi'] === 270, 'ganti posisi satu TV');
cek(substr_count(minta('/dashboard?hal=posisi')[1], 'aria-pressed="true"') === 3, 'halaman posisi');
// TV per isi dan jumlah putar
$idTv = array_column($tv, 'id');
$ids = fn(string $slug) => array_column($api("display?tv=$slug")['isi'], 'id');
$video = ['id' => $b, 'judul' => 'IMG_1', 'ulang' => '3'];
aksi('isi_simpan', $video);
cek($api('display?tv=tv')['isi'][0]['ulang'] === 3 && str_contains(minta('/dashboard?hal=isi')[1], '2 detik × 3'), 'jumlah putar');
foreach (['0', '100', 'x', ''] as $n) cek(str_contains(aksi('isi_simpan', ['ulang' => $n] + $video), 'Belum tersimpan'), "jumlah putar '$n' ditolak");
foreach ([[], ['tv[0]' => '999'], ['tv' => 'x']] as $salah) cek(str_contains(aksi('isi_simpan', $video + ['semua_tv' => '0'] + $salah), 'minimal satu TV'), 'tanpa TV ditolak');
aksi('isi_simpan', $video + ['semua_tv' => '0', 'tv[0]' => $idTv[0], 'tv[1]' => $idTv[2]]);
cek($ids('lobi-kasir') === [$b] && $ids('tv') === [$b] && $ids('lobi-kasir-2') === [], 'hanya di TV yang dipilih');
cek(json_decode(minta('/dashboard?unggah=1', ['csrf' => csrf(), 'action' => 'unggah', 'file' => new CURLFile($jpg, 'image/jpeg', 'khusus.jpg'), 'semua_tv' => '0', 'tv[0]' => $idTv[2]])[1], true)['ok'], 'unggah untuk satu TV');
$khusus = baris("SELECT id FROM isi WHERE judul = 'khusus'")[0]['id'];
cek($ids('tv') === [$b, $khusus] && $ids('lobi-kasir') === [$b], 'unggahan hanya di TV yang dipilih');
// Pembuka otomatis
$t0 = ['id' => $tv[0]['id'], 'nama' => 'Teras', 'posisi' => '270'];
foreach (['10.0.0', 'x; reboot', '::1'] as $ip) cek(str_contains(aksi('tv_simpan', ['ip' => $ip] + $t0), 'IP TV tidak valid'), "IP $ip ditolak");
cek(aksi('tv_simpan', ['ip' => '10.0.0.9'] + $t0) === 'TV tersimpan.', 'IP benar');
cek(str_ends_with(baris("SELECT alamat FROM tv WHERE ip = '10.0.0.9'")[0]['alamat'], ":$port/tv/lobi-kasir"), 'alamat yang dibuka di TV');
cek(str_contains(aksi('tv_simpan', ['nama' => 'Lain', 'ip' => '10.0.0.9']), 'sudah dipakai'), 'IP ganda ditolak');
cek(!str_contains(minta('/api/display?tv=lobi-kasir')[1] . minta('/')[1], '10.0.0.9'), 'IP TV tidak bocor');
cek(str_contains(aksi('tv_buka', ['id' => $t0['id']]), 'belum berjalan'), 'layanan mati');
file_put_contents("$D/tv-status.json", json_encode([$t0['id'] => ['status' => 'izin', 'dibuka' => null]]));
cek(aksi('tv_buka', ['id' => $t0['id']]) === 'Perintah dikirim ke TV.' && baris("SELECT minta FROM tv WHERE ip = '10.0.0.9'")[0]['minta'] === 'buka', 'perintah buka');
cek(str_contains(minta('/dashboard?hal=layar')[1], 'Tekan Izinkan di layar TV</span>'), 'keadaan TV');
aksi('tv_hapus', ['id' => $tv[2]['id']]);
cek(minta('/api/display?tv=tv')[0] === 404, 'hapus TV');
aksi('tv_simpan', ['nama' => 'TV']); // bisa memakai ulang id TV yang dihapus
cek($ids('tv') === [] && str_contains(minta('/dashboard?hal=isi')[1], 'Belum ada TV</b>'), 'isi khusus TV yang dihapus tidak pindah ke TV lain');
aksi('isi_simpan', $video);
cek($ids('tv') === [$b] && $ids('lobi-kasir-2') === [$b], 'kembali ke semua TV');

// Batas percobaan login
aksi('logout');
$tanpaCookie = function (string $path, array $kepala, ?array $post = null) use ($port): array {
    $c = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $kepala] + ($post === null ? [] : [CURLOPT_POSTFIELDS => $post]));
    $r = explode("\r\n\r\n", curl_exec($c), 2);
    return [$r[0], $r[1]];
};
$masukApp = fn(string $pass, array $kepala = []) => $tanpaCookie('/api/masuk', $kepala, ['username' => 'uji', 'password' => $pass]);

// Aplikasi HP: token menggantikan sesi, dan mati setelah logout atau ganti password
[$kepala, $isi] = $masukApp('rahasia-baru');
$token = json_decode($isi, true)['token'] ?? '';
cek(strlen($token) === 64 && !str_contains($kepala, 'Set-Cookie') && !str_contains(json_encode(baris('SELECT * FROM ingat')), $token), "masuk dari aplikasi: $isi");
cek(!json_decode($masukApp('salah')[1], true)['ok'] && !json_decode($tanpaCookie('/api/masuk', [])[1], true)['ok'], 'aplikasi dengan password salah');
$buka = fn(string $t) => $tanpaCookie('/dashboard?hal=akun', ["Cookie: kiosk_ingat=$t"]);
[$kepala, $isi] = $buka($token);
cek(str_contains($isi, 'Masuk sebagai <strong>uji') && str_contains($kepala, "kiosk_ingat=$token") && preg_match('/value="(\w{64})"/', $isi, $m), 'token membuka dashboard');
$kirimApp = fn(string $t, array $post) => $tanpaCookie('/dashboard', ["Cookie: kiosk_ingat=$t"], ['csrf' => hash_hmac('sha256', 'csrf', $t)] + $post);
cek($m[1] === hash_hmac('sha256', 'csrf', $token), 'csrf aplikasi tetap walau sesi berganti');
$token2 = json_decode($masukApp('rahasia-baru')[1], true)['token'];
$kirimApp($token, ['action' => 'password', 'lama' => 'rahasia-baru', 'baru' => 'rahasia-baru', 'ulang' => 'rahasia-baru']);
cek(str_contains($buka($token)[1], 'Masuk sebagai') && !str_contains($buka($token2)[1], 'Masuk sebagai'), 'ganti password mengeluarkan HP lain saja');
$kirimApp($token, ['action' => 'logout']);
[$kepala, $isi] = $buka($token);
cek(!str_contains($isi, 'Masuk sebagai') && str_contains($kepala, 'kiosk_ingat=deleted') && !baris('SELECT * FROM ingat'), 'logout mematikan token');

// Lewat Cloudflare Tunnel
$cf = ['CF-Connecting-IP: 203.0.113.7', 'X-Forwarded-Proto: https', 'Host: kiosk.example.com'];
$token = json_decode($masukApp('rahasia-baru', $cf)[1], true)['token'];
[$kepala, $isi] = $tanpaCookie('/dashboard?hal=layar', [...$cf, "Cookie: kiosk_ingat=$token"]);
cek(substr_count(strtolower($kepala), '; secure') === 2, "cookie hanya lewat https: $kepala");
cek(!str_contains($isi, 'kiosk.example.com') && preg_match("~class=\"alamat\">http://[\d.]+:$port/tv/~", $isi), 'alamat TV tetap alamat WiFi');

// Link YouTube dan TikTok. Yang butuh internet tidak dites di sini.
require_once dirname(__DIR__) . '/app/link.php';
$kenali = function (string $t): string { try { return implode(' ', kenali_link($t)); } catch (DomainException) { return 'ditolak'; } };
foreach ([
    'https://www.youtube.com/watch?v=jNQXAC9IVRw&t=3s' => 'youtube jNQXAC9IVRw', 'https://youtu.be/jNQXAC9IVRw?si=abc' => 'youtube jNQXAC9IVRw',
    'm.youtube.com/watch?app=desktop&v=jNQXAC9IVRw' => 'youtube jNQXAC9IVRw', 'https://youtube.com/shorts/aqz-KE-bpKQ?feature=share' => 'youtube aqz-KE-bpKQ',
    'Lihat ini! https://www.tiktok.com/@toko.kopi/video/6718335390845095173?is_from=x keren' => 'tiktok 6718335390845095173',
    'https://vt.tiktok.com/ZSabc123/' => 'pendek https://vt.tiktok.com/ZSabc123/', 'https://www.tiktok.com/t/ZTabc/' => 'pendek https://www.tiktok.com/t/ZTabc/',
    'https://www.youtube.com/@channel' => 'ditolak', 'https://www.youtube.com/watch?v[]=x' => 'ditolak', 'https://www.youtube.com/playlist?list=PL1' => 'ditolak',
    'https://www.tiktok.com/@toko' => 'ditolak', 'http://127.0.0.1/x' => 'ditolak', 'https://vt.tiktok.com.jahat.com/x' => 'ditolak', '' => 'ditolak',
] as $t => $harap) cek($kenali($t) === $harap, "link $t: " . $kenali($t));
aksi('login', ['username' => 'uji', 'password' => 'rahasia-baru']);
$kirimLink = fn(string $l) => json_decode(minta('/dashboard?unggah=1', ['csrf' => csrf(), 'action' => 'link', 'link' => $l])[1], true);
cek(!$kirimLink('https://contoh.com/video')['ok'], 'link lain ditolak');
(new PDO("sqlite:$D/kiosk.db"))->exec("INSERT INTO isi (judul, jenis, file, durasi, urutan, sumber) VALUES ('TikTok <b>', 'video', '6718335390845095173', 0, 99, 'tiktok')");
$r = aksi('isi_aktif', ['id' => $idLink = baris("SELECT id FROM isi WHERE sumber = 'tiktok'")[0]['id'], 'aktif' => 1]);
cek(array_column(array_filter(json_decode(minta('/api/display?tv=tv')[1], true)['isi'], fn($i) => $i['sumber']), 'file') === ['6718335390845095173'], 'link dikirim ke TV');
$h = minta('/dashboard?hal=isi')[1];
cek(str_contains($h, 'data-sumber="tiktok"') && str_contains($h, 'Video TikTok') && !str_contains($h, 'TikTok <b>'), 'link di halaman Isi');
aksi('isi_hapus', ['id' => $idLink]);
cek(!baris("SELECT id FROM isi WHERE sumber = 'tiktok'"), 'link dihapus');
aksi('logout');

// Video besar dikirim bertahap
aksi('login', ['username' => 'uji', 'password' => 'rahasia-baru']);
$utuh = file_get_contents($h264);
$potong = function (string $kunci, int $mulai, int $panjang, ?int $total = null) use ($utuh, $D) {
    file_put_contents("$D/bahan/potong", substr($utuh, $mulai, $panjang));
    return json_decode(minta('/dashboard?unggah=1', ['csrf' => csrf(), 'action' => 'unggah', 'kunci' => $kunci, 'mulai' => $mulai, 'total' => $total ?? strlen($utuh), 'file' => new CURLFile("$D/bahan/potong", 'video/mp4', 'Besar.mp4')])[1], true);
};
$n = count(baris('SELECT id FROM isi'));
$kunci = str_repeat('ab', 16);
$awal = $potong($kunci, 0, 9000);
cek($awal['ok'] && $awal['isi'] === null && count(baris('SELECT id FROM isi')) === $n, 'bagian pertama belum disimpan sebagai isi');
$akhir = $potong($kunci, 9000, PHP_INT_MAX);
cek($akhir['ok'] && $akhir['isi'] === baris('SELECT judul, jenis, file, thumb FROM isi ORDER BY id DESC LIMIT 1')[0] && baris('SELECT judul FROM isi ORDER BY id DESC')[0]['judul'] === 'Besar' && count(baris('SELECT id FROM isi')) === $n + 1, 'bagian terakhir');
$potong($kunci, 0, 9000);
cek(!$potong($kunci, 9500, 100)['ok'] && !$potong('../../kiosk.db', 0, 100)['ok'] && !$potong($kunci, 0, 100, 300 << 20)['ok'], 'bagian yang salah ditolak');
cek(!glob("$D/tmp/*"), 'sisa bagian dihapus');
aksi('logout');

cek(!is_array(json_decode(minta('/dashboard?pindai=1')[1], true)), 'pindai tanpa login');
for ($i = 0; $i < 5; $i++) aksi('login', ['username' => 'uji', 'password' => 'salah']);
cek(str_contains(aksi('login', ['username' => 'uji', 'password' => 'rahasia-baru']), 'Terlalu banyak'), 'batas percobaan login');
cek(!preg_match('/PHP (Warning|Deprecated|Fatal)(?!.*POST Content-Length)/', file_get_contents("$D/log")), 'ada peringatan PHP: ' . file_get_contents("$D/log"));
echo "server OK\n";
