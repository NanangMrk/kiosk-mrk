<?php
const IKON = [
    'beranda' => '<path d="m3 11 9-8 9 8v9a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
    'isi' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
    'unggah' => '<path d="M12 16V4m-5 5 5-5 5 5M4 20h16"/>',
    'layar' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8"/>',
    'posisi' => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M3 8v8M21 8v8"/>',
    'akun' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.5-6.5 8-6.5s8 2.5 8 6.5"/>',
    'cari' => '<circle cx="11" cy="11" r="7"/><path d="m16.5 16.5 4.5 4.5"/>',
    'logo' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M9 21h6"/><path d="m10.5 8 4 2.5-4 2.5z" fill="currentColor"/>',
];
const PINTASAN = [ // ikon di Beranda => [label, tujuan]
    'unggah' => ['Unggah', 'hal=unggah'], 'video' => ['Video', 'hal=isi&saring=video'], 'gambar' => ['Gambar', 'hal=isi&saring=gambar'],
    'urutan' => ['Urutan', 'hal=isi'], 'jadwal' => ['Jadwal Tayang', 'hal=isi&saring=jadwal'],
    'layar' => ['Layar TV', 'hal=layar'], 'posisi' => ['Posisi TV', 'hal=posisi'], 'akun' => ['Akun', 'hal=akun'],
];

function ikon(string $n): string
{
    return '<svg class="ikon" viewBox="0 0 24 24" aria-hidden="true">' . IKON[$n] . '</svg>';
}

function kolom_cari(string $v): string
{
    return '<form class="cari" role="search"><input type="hidden" name="hal" value="isi">' . ikon('cari')
        . '<input type="search" name="cari" value="' . e($v) . '" placeholder="Cari video atau gambar..." aria-label="Cari video atau gambar" maxlength="100"></form>';
}

function tgl(string $v): string
{
    return date('d/m/Y', strtotime($v));
}

/** Sambungan layar, ditambah keadaan TV menurut layanan pembuka kalau IP-nya diisi. */
function status_tv_html(array $t, ?array $semua): string
{
    $h = tersambung($t) ? '<b class="status baik">Tersambung</b>' : '<b class="status">' . ($t['terlihat'] ? 'Terputus' : 'Belum pernah tersambung') . '</b>';
    $st = $t['ip'] ? $semua[$t['id']] ?? null : null;
    if ($st) $h .= '<span>TV: ' . e(STATUS_TV[$st['status']]) . ($st['dibuka'] ? ', layar dibuka ' . gmdate('H:i', $st['dibuka'] + settings()['tz'] * 3600) : '') . '</span>';
    $server = ip_server();
    if ($t['ip'] && $server && !tersambung($t) && dirname(strtr($t['ip'], '.', '/')) !== dirname(strtr($server, '.', '/'))) {
        $h .= '<span class="beda">IP TV ini beda jaringan dengan server (' . e($server) . '). Sambungkan keduanya ke WiFi yang sama.</span>';
    }
    return $h;
}

function layanan_tv_html(?array $status): string
{
    if ($status !== null) return '';
    $perintah = PHP_OS_FAMILY === 'Linux' ? 'sudo bash ' . dirname(__DIR__) . '/scripts/pasang-tv.sh' : 'php ' . dirname(__DIR__) . '/scripts/tv.php';
    return '<div class="kartu peringatan">Pembuka TV otomatis belum berjalan. Jalankan di terminal server:<code>' . e($perintah) . '</code></div>';
}

function masa_tayang(array $i): string
{
    return match (true) {
        $i['mulai'] && $i['selesai'] => tgl($i['mulai']) . ' sampai ' . tgl($i['selesai']),
        (bool) $i['mulai'] => 'Mulai ' . tgl($i['mulai']),
        (bool) $i['selesai'] => 'Sampai ' . tgl($i['selesai']),
        default => 'Tanpa batas tanggal',
    };
}

function tujuan_tv(array $i, array $tvs): string
{
    return $i['semua_tv'] ? 'Semua TV' : (implode(', ', array_column(array_filter($tvs, fn($t) => in_array($t['id'], $i['tv'], true)), 'nama')) ?: 'Belum ada TV');
}

/** Pilihan TV untuk satu isi, dipakai saat mengunggah dan mengubah. */
function pilih_tv_html(array $tvs, bool $semua = true, array $dipilih = []): string
{
    if (!$tvs) return '';
    $h = '<fieldset class="pilih-tv"><legend>Tayang di</legend>'
        . '<label><input type="radio" name="semua_tv" value="1"' . ($semua ? ' checked' : '') . '>Semua TV</label>'
        . '<label><input type="radio" name="semua_tv" value="0"' . ($semua ? '' : ' checked') . '>TV tertentu</label><div>';
    foreach ($tvs as $t) $h .= '<label><input type="checkbox" name="tv[]" value="' . $t['id'] . '"' . (in_array($t['id'], $dipilih, true) ? ' checked' : '') . '>' . e($t['nama']) . '</label>';
    return $h . '</div></fieldset>';
}

const SUMBER = ['youtube' => 'YouTube', 'tiktok' => 'TikTok'];

/** Bingkai gambar kecil; $tag 'a' membuka panel lihat. */
function bingkai(array $i, string $tag): string
{
    $gambar = $i['thumb'] ? '/uploads/' . e($i['thumb']) : asset('ikon/video.svg');
    $lihat = $tag !== 'a' ? '' : ' href="/uploads/' . e($i['file']) . '" data-lihat="' . e($i['judul']) . '" data-sumber="' . e($i['sumber']) . '" data-file="' . e($i['file']) . '" aria-label="Lihat ' . e($i['judul']) . '"';
    return "<$tag class=\"bingkai" . ($tag === 'a' ? " $i[jenis]" : '') . ($i['thumb'] ? '' : ' polos') . "\" style=\"--gambar: url($gambar)\"$lihat><img src=\"$gambar\" alt=\"\" loading=\"lazy\"></$tag>";
}

function lama_tayang(array $i): string
{
    return ($i['sumber'] ? 'Video ' . SUMBER[$i['sumber']] : ucfirst($i['jenis']) . ', ' . durasi($i['durasi'])) . ($i['ulang'] > 1 ? " × $i[ulang]" : '');
}

function durasi(int $detik): string
{
    return $detik < 60 ? "$detik detik" : sprintf('%d:%02d menit', intdiv($detik, 60), $detik % 60);
}

$hal = pilihan($_GET['hal'] ?? '', PAGES, 'beranda');
$saring = pilihan($_GET['saring'] ?? '', SARINGAN, '');
$cari = is_string($_GET['cari'] ?? null) ? mb_substr(trim(mb_scrub($_GET['cari'])), 0, 100) : '';
$csrf = '';
foreach (['csrf' => $_SESSION['csrf'], 'hal' => $hal, 'saring' => $saring, 'cari' => $cari] as $k => $v) $csrf .= "<input type=\"hidden\" name=\"$k\" value=\"" . e($v) . '">';
$toast = $flash ? '<p class="toast ' . ($flashOk ? 'baik' : 'buruk') . '" role="' . ($flashOk ? 'status' : 'alert') . '">' . e($flash) . '</p>' : '';
$nama = $masuk ? $_SESSION['kiosk_admin'] : '';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0B5F50">
<title><?= $masuk ? PAGES[$hal] : 'Masuk' ?> · Kiosk MRK</title>
<link rel="stylesheet" href="<?= asset('dashboard.css') ?>">
</head>
<body class="hal-<?= $masuk ? $hal : 'masuk' ?>">
<header class="atas"><div>
  <?= ikon('logo') ?><strong>Kiosk MRK</strong>
  <?php if ($masuk): ?><a class="avatar" href="/dashboard?hal=akun" aria-label="Akun <?= e($nama) ?>"><?= e(mb_strtoupper(mb_substr($nama, 0, 1))) ?><span class="lebar"><?= e($nama) ?></span></a><?php endif ?>
</div></header>
<main>
<?= $toast ?>
<?php if (!$masuk && !ada_akun()): ?>
  <h1>Buat akun</h1>
  <p class="bantu">Akun ini dipakai untuk masuk ke dashboard. Simpan username dan password-nya baik-baik.</p>
  <form method="post" class="kartu tumpuk">
    <?= $csrf ?><input type="hidden" name="action" value="buat_akun">
    <label>Username<input name="username" required maxlength="50" autocomplete="username" autocapitalize="none"></label>
    <label>Password (minimal 8 karakter)<input type="password" name="baru" required minlength="8" autocomplete="new-password"></label>
    <label>Ulangi password<input type="password" name="ulang" required minlength="8" autocomplete="new-password"></label>
    <button class="utama">Buat akun</button>
  </form>

<?php elseif (!$masuk): ?>
  <h1>Masuk</h1>
  <form method="post" class="kartu tumpuk">
    <?= $csrf ?><input type="hidden" name="action" value="login">
    <label>Username<input name="username" required autocomplete="username" autocapitalize="none"></label>
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="utama">Masuk</button>
  </form>

<?php elseif ($hal === 'beranda'):
    $hariIni = hari_ini();
    $tayang = array_filter(semua_isi(), fn($i) => status_isi($i, $hariIni) === 'Tayang');
    $jenis = array_count_values(array_column($tayang, 'jenis'));
    $tvs = semua_tv();
    $jam = (int) gmdate('G', time() + settings()['tz'] * 3600);
    $sapa = match (true) { $jam < 4 => 'malam', $jam < 11 => 'pagi', $jam < 15 => 'siang', $jam < 18 => 'sore', default => 'malam' }; ?>
  <div class="judul"><h1>Halo, <?= e($nama) ?></h1>
  <p class="sapa">Selamat <?= $sapa ?> · Semoga hari ini lancar!</p></div>
  <section class="ringkasan">
    <h2>Sedang tayang</h2>
    <p class="besar"><?= array_sum($jenis) ?> isi</p>
    <p><?= $jenis['gambar'] ?? 0 ?> gambar<br><?= $jenis['video'] ?? 0 ?> video<br><?= count(array_filter($tvs, 'tersambung')) ?> TV tersambung</p>
    <a href="/dashboard?hal=isi">Lihat isi</a>
  </section>
  <?= kolom_cari('') ?>
  <nav class="menu" aria-label="Pintasan">
    <?php foreach (PINTASAN as $k => [$label, $tujuan]): ?>
    <a href="/dashboard?<?= e($tujuan) ?>"><img src="<?= asset("ikon/$k.svg") ?>" alt="" width="64" height="64"><span><?= $label ?></span></a>
    <?php endforeach ?>
  </nav>
  <section class="kartu panel lebar panel-tv"><h2>TV</h2><a href="/dashboard?hal=layar">Kelola TV</a>
    <?php if (!$tvs): ?><p class="bantu">Belum ada TV.</p><?php endif ?>
    <ul><?php foreach ($tvs as $t): ?>
      <li><?= ikon('layar') ?><div><strong><?= e($t['nama']) ?></strong><span><?= POSISI[$t['posisi']] ?></span></div>
        <b class="status <?= tersambung($t) ? 'baik' : '' ?>"><?= tersambung($t) ? 'Tersambung' : 'Terputus' ?></b></li>
    <?php endforeach ?></ul>
  </section>
  <section class="kartu panel lebar panel-isi"><h2>Urutan tayang</h2><a href="/dashboard?hal=isi">Kelola isi</a>
    <?php if (!$tayang): ?><p class="bantu">Belum ada isi yang tayang.</p><?php endif ?>
    <ul><?php foreach (array_slice($tayang, 0, 6) as $i): ?>
      <li><?= bingkai($i, 'span') ?><div><strong><?= e($i['judul']) ?></strong><span><?= lama_tayang($i) ?></span></div>
        <span><?= e(tujuan_tv($i, $tvs)) ?></span></li>
    <?php endforeach ?></ul>
  </section>

<?php elseif ($hal === 'unggah'): ?>
  <h1>Unggah</h1>
  <form id="unggah" class="kartu tumpuk">
    <?= $csrf ?>
    <?= pilih_tv_html(semua_tv()) ?>
    <label class="pilih-file"><img src="<?= asset('ikon/unggah.svg') ?>" alt="" width="72" height="72"><span>Pilih video atau gambar<span class="lebar">, atau seret ke sini</span></span>
      <input type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime"></label>
    <p>Video MP4 H.264 sampai 200 MB. Gambar JPG, PNG, atau WebP sampai 10 MB. Ukuran terbaik 1920×1080 untuk TV horizontal, 1080×1920 untuk TV vertikal.</p>
    <div class="tempel" data-ikon="<?= asset('ikon/video.svg') ?>"><label for="link">Atau tempel link YouTube / TikTok</label>
      <input id="link" name="link" inputmode="url" autocomplete="off" maxlength="2000" placeholder="https://youtu.be/...">
      <button class="utama">Tambah link</button></div>
    <p>Video dari link diputar langsung dari YouTube atau TikTok, jadi TV harus tersambung internet.</p>
  </form>
  <ul id="antrean" class="daftar"></ul>

<?php elseif ($hal === 'layar'): $tvs = semua_tv(); $status = status_tv(); ?>
  <div class="judul"><div><h1>Layar</h1>
  <p class="bantu">Layar terbuka sendiri setiap kali TV di daftar ini dinyalakan.</p></div>
  <button class="utama" data-buka="tv-0">Tambah TV</button></div>
  <div data-status="layanan"><?= layanan_tv_html($status) ?></div>
  <ul class="daftar">
    <?php foreach ($tvs as $t): ?>
    <li class="kartu tumpuk">
      <div class="rincian">
        <strong><?= e($t['nama']) ?></strong>
        <span><?= POSISI[$t['posisi']] ?><?= $t['ip'] ? ' · ' . e($t['ip']) : '' ?></span>
        <span>Alamat: <b class="alamat"><?= e(alamat_tv($t['slug'])) ?></b></span>
        <div class="keadaan" data-status="<?= $t['id'] ?>"><?= status_tv_html($t, $status) ?></div>
      </div>
      <form method="post" class="aksi"><?= $csrf ?><input type="hidden" name="id" value="<?= $t['id'] ?>">
        <button type="button" data-buka="lihat-<?= $t['id'] ?>">Pratinjau</button>
        <button type="button" data-buka="tv-<?= $t['id'] ?>">Ubah</button>
        <?php if ($t['ip']): ?><button name="action" value="tv_buka" aria-label="Buka layar di TV">Buka</button><?php endif ?>
      </form>
      <dialog id="lihat-<?= $t['id'] ?>" class="pratinjau <?= $t['posisi'] ? 'tegak' : '' ?>" aria-label="Pratinjau <?= e($t['nama']) ?>">
        <iframe data-src="/tv/<?= e($t['slug']) ?>?pratinjau" title="Pratinjau <?= e($t['nama']) ?>"></iframe>
        <button type="button" data-tutup>Tutup</button>
      </dialog>
    </li>
    <?php endforeach ?>
  </ul>
  <?php foreach ([null, ...$tvs] as $t): $id = $t['id'] ?? 0; ?>
  <dialog id="tv-<?= $id ?>" aria-label="<?= $t ? 'Ubah ' . e($t['nama']) : 'Tambah TV' ?>">
    <form method="post" class="tumpuk"><?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
      <?php if (!$t): ?>
      <div class="temukan"><h2>TV di jaringan ini</h2><span class="bantu" id="pindai">Mencari…</span></div>
      <div id="hasil-pindai" aria-live="polite" data-ada="<?= e(json_encode(array_values(array_filter(array_column($tvs, 'ip'))))) ?>"></div>
      <p class="bantu">Tidak ketemu? Isi sendiri di bawah ini.</p>
      <?php endif ?>
      <label>Nama TV<input name="nama" value="<?= e($t['nama'] ?? '') ?>" maxlength="60" placeholder="Misalnya Lobi" required></label>
      <label>IP TV<input name="ip" value="<?= e($t['ip'] ?? '') ?>" inputmode="decimal" placeholder="192.168.1.50" autocomplete="off"></label>
      <p class="bantu">Tanpa IP, layar harus dibuka sendiri di browser TV.</p>
      <fieldset><legend>Posisi</legend>
        <?php foreach (POSISI as $k => $label): ?>
        <label><input type="radio" name="posisi" value="<?= $k ?>" <?= (int) $k === ($t['posisi'] ?? 0) ? 'checked' : '' ?>><?= $label ?></label>
        <?php endforeach ?>
      </fieldset>
      <button class="utama" name="action" value="tv_simpan">Simpan</button>
      <button type="button" data-tutup>Batal</button>
      <?php if ($t): ?><button class="bahaya" formnovalidate name="action" value="tv_hapus" data-tanya="Hapus TV &quot;<?= e($t['nama']) ?>&quot;? Layarnya berhenti menampilkan isi.">Hapus TV ini</button><?php endif ?>
    </form>
  </dialog>
  <?php endforeach ?>
  <section class="kartu"><h2>Persiapan di TV, cukup sekali</h2>
    <ol class="langkah">
      <li><b>Kunci IP server dan TV</b> di pengaturan router, supaya tidak berubah.</li>
      <li><b>Nyalakan debugging di TV.</b> Biasanya: Setelan, Sistem, Tentang, lalu tekan OK 7 kali di nomor build. Setelah itu buka Opsi developer dan nyalakan debugging USB atau jaringan.</li>
      <li><b>Tekan Tambah TV di atas,</b> lalu pilih TV yang ditemukan. TV harus sedang menyala.</li>
      <li><b>Tekan Izinkan di layar TV.</b> Centang "Selalu izinkan" supaya tidak ditanya lagi. Browser TV Bro dipasang otomatis kalau belum ada.</li>
    </ol>
  </section>

<?php elseif ($hal === 'posisi'): $tvs = semua_tv(); ?>
  <h1>Posisi TV</h1>
  <p class="bantu">Ketuk sesuai cara TV dipasang. Kalau gambarnya terbalik, pilih vertikal yang satunya.</p>
  <?php if (!$tvs): ?><p class="kartu">Belum ada TV. <a href="/dashboard?hal=layar">Tambahkan TV</a></p><?php endif ?>
  <?php foreach ($tvs as $t): ?>
  <form method="post" class="kartu tumpuk"><?= $csrf ?><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="hidden" name="action" value="tv_posisi">
    <h2><?= e($t['nama']) ?></h2>
    <div class="posisi">
      <?php foreach (['0' => 'Horizontal', '90' => 'Vertikal, putar kanan', '270' => 'Vertikal, putar kiri'] as $k => $label): ?>
      <button name="posisi" value="<?= $k ?>" aria-pressed="<?= (int) $k === $t['posisi'] ? 'true' : 'false' ?>"><i class="p<?= $k ?>"></i><?= $label ?></button>
      <?php endforeach ?>
    </div>
  </form>
  <?php endforeach ?>

<?php elseif ($hal === 'akun'): ?>
  <h1>Akun</h1>
  <form method="post" class="kartu tumpuk"><?= $csrf ?>
    <h2>Ganti username</h2>
    <label>Username<input name="username" value="<?= e($nama) ?>" required maxlength="50" autocomplete="username" autocapitalize="none"></label>
    <label>Password sekarang<input type="password" name="lama" required autocomplete="current-password"></label>
    <button class="utama" name="action" value="username">Ganti username</button>
  </form>
  <form method="post" class="kartu tumpuk"><?= $csrf ?>
    <h2>Ganti password</h2>
    <input type="text" name="username" value="<?= e($nama) ?>" autocomplete="username" hidden>
    <label>Password sekarang<input type="password" name="lama" required autocomplete="current-password"></label>
    <label>Password baru (minimal 8 karakter)<input type="password" name="baru" required minlength="8" autocomplete="new-password"></label>
    <label>Ulangi password baru<input type="password" name="ulang" required minlength="8" autocomplete="new-password"></label>
    <button class="utama" name="action" value="password">Ganti password</button>
  </form>
  <form method="post" class="kartu tumpuk"><?= $csrf ?>
    <h2>Zona waktu</h2>
    <label>Dipakai untuk tanggal tayang<select name="tz">
      <?php foreach (ZONA as $k => $label): ?><option value="<?= $k ?>" <?= (int) $k === settings()['tz'] ? 'selected' : '' ?>><?= $label ?></option><?php endforeach ?>
    </select></label>
    <button class="utama" name="action" value="zona">Simpan</button>
  </form>
  <form method="post" class="kartu tumpuk"><?= $csrf ?>
    <p>Masuk sebagai <strong><?= e($nama) ?></strong></p>
    <button class="bahaya" name="action" value="logout">Keluar</button>
  </form>

<?php else:
    $semua = semua_isi();
    $tvs = semua_tv();
    $hariIni = hari_ini();
    $tampil = array_filter($semua, fn($i) => ($cari === '' || mb_stripos($i['judul'], $cari) !== false)
        && match ($saring) { '' => true, 'jadwal' => $i['mulai'] || $i['selesai'], default => $i['jenis'] === $saring });
    $bisaUrut = $saring === '' && $cari === ''; ?>
  <div class="judul"><h1>Isi</h1>
  <?= kolom_cari($cari) ?></div>
  <nav class="saring" aria-label="Saringan">
    <?php foreach (SARINGAN as $k => $label): ?>
    <a href="/dashboard?<?= e(http_build_query(['hal' => 'isi', 'saring' => $k, 'cari' => $cari])) ?>" <?= $k === $saring ? 'aria-current="true"' : '' ?>><?= $label ?></a>
    <?php endforeach ?>
  </nav>
  <?php if (!$semua): ?>
  <p class="kartu">Belum ada isi. <a href="/dashboard?hal=unggah">Unggah video atau gambar</a></p>
  <?php elseif (!$tampil): ?>
  <p class="kartu">Tidak ada isi yang cocok. <a href="/dashboard?hal=isi">Tampilkan semua</a></p>
  <?php elseif (!$bisaUrut): ?>
  <p class="bantu">Untuk mengubah urutan, <a href="/dashboard?hal=isi">tampilkan semua isi</a>.</p>
  <?php endif ?>
  <ul class="daftar baris">
    <?php foreach ($tampil as $n => $i): $status = status_isi($i, $hariIni); ?>
    <li class="kartu">
      <?= bingkai($i, 'a') ?>
      <div class="rincian">
        <strong><?= e($i['judul']) ?></strong>
        <span><?= lama_tayang($i) ?></span>
        <span><?= masa_tayang($i) ?><br><?= e(tujuan_tv($i, $tvs)) ?></span>
        <b class="status <?= $status === 'Tayang' ? 'baik' : '' ?>"><?= $status ?></b>
      </div>
      <form method="post" class="aksi"><?= $csrf ?><input type="hidden" name="id" value="<?= $i['id'] ?>"><input type="hidden" name="aktif" value="<?= $i['is_active'] ? 0 : 1 ?>">
        <button class="saklar" name="action" value="isi_aktif" role="switch" aria-checked="<?= $i['is_active'] ? 'true' : 'false' ?>" aria-label="Aktif: <?= e($i['judul']) ?>"><i></i></button>
        <?php if ($bisaUrut): ?>
        <button name="action" value="isi_naik" <?= $n === 0 ? 'disabled' : '' ?>>Naik</button>
        <button name="action" value="isi_turun" <?= $n === count($semua) - 1 ? 'disabled' : '' ?>>Turun</button>
        <?php endif ?>
        <button type="button" data-buka="ubah-<?= $i['id'] ?>">Ubah</button>
      </form>
      <dialog id="ubah-<?= $i['id'] ?>" aria-label="Ubah <?= e($i['judul']) ?>">
        <form method="post" class="tumpuk"><?= $csrf ?><input type="hidden" name="id" value="<?= $i['id'] ?>">
          <label>Judul<input name="judul" value="<?= e($i['judul']) ?>" maxlength="100" required></label>
          <?php if ($i['jenis'] === 'gambar'): ?>
          <label>Durasi (detik)<input type="number" inputmode="numeric" name="durasi" value="<?= $i['durasi'] ?>" min="3" max="600" required></label>
          <?php else: ?>
          <label>Diputar berapa kali<input type="number" inputmode="numeric" name="ulang" value="<?= $i['ulang'] ?>" min="1" max="99" required></label>
          <p class="bantu"><?= $i['sumber'] ? 'Diputar sampai selesai. TV harus tersambung internet.' : 'Setiap kali diputar penuh, ' . durasi($i['durasi']) . '.' ?></p>
          <?php endif ?>
          <?= pilih_tv_html($tvs, (bool) $i['semua_tv'], $i['tv']) ?>
          <label>Tanggal mulai (boleh kosong)<input type="date" name="mulai" value="<?= e($i['mulai']) ?>"></label>
          <label>Tanggal selesai (boleh kosong, ikut tayang)<input type="date" name="selesai" value="<?= e($i['selesai']) ?>"></label>
          <button class="utama" name="action" value="isi_simpan">Simpan</button>
          <button type="button" data-tutup>Batal</button>
          <button class="bahaya" formnovalidate name="action" value="isi_hapus" data-tanya="Hapus &quot;<?= e($i['judul']) ?>&quot;? Filenya ikut dihapus dan tidak bisa dikembalikan.">Hapus isi ini</button>
        </form>
      </dialog>
    </li>
    <?php endforeach ?>
  </ul>
<?php endif ?>
</main>
<?php if ($masuk): ?>
<nav class="bawah" aria-label="Menu utama"><div>
  <?php foreach (PAGES as $k => $label): // Posisi TV hanya di menu samping; di HP yang menyala tab Layar ?>
  <a href="/dashboard?hal=<?= $k ?>" class="<?= $k === 'posisi' ? 'lebar' : ($k === 'layar' && $hal === 'posisi' ? 'induk' : '') ?>" <?= $k === $hal ? 'aria-current="page"' : '' ?>><?= ikon($k) ?><span><?= $label ?></span></a>
  <?php endforeach ?>
</div></nav>
<dialog id="lihat" aria-labelledby="lihat-judul"><h2 id="lihat-judul"></h2><div></div><button type="button" data-tutup>Tutup</button></dialog>
<?php endif ?>
<script src="<?= asset('dashboard.js') ?>"></script>
</body>
</html>
