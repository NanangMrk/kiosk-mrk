<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
// Server bawaan PHP (pengembangan): aset statis dilayani langsung.
const TIPE_ASET = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2'];
const SIMPAN_LAMA = 'Cache-Control: public, max-age=31536000';
if (PHP_SAPI === 'cli-server' && preg_match('~^/assets/[\w/-]+\.(\w+)$~D', $path, $m) && isset(TIPE_ASET[$m[1]]) && is_file(__DIR__ . $path)) {
    header('Content-Type: ' . TIPE_ASET[$m[1]]);
    header(SIMPAN_LAMA);
    readfile(__DIR__ . $path);
    return;
}

require dirname(__DIR__) . '/app/db.php';
require dirname(__DIR__) . '/app/berkas.php';
require dirname(__DIR__) . '/app/link.php';

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES);
}

function asset(string $f): string
{
    return "/assets/$f?v=" . filemtime(__DIR__ . "/assets/$f");
}

/** Berubah kalau kode layar TV berubah, supaya TV tahu kapan simpanannya harus diperbarui. */
function versi_app(): string
{
    return substr(md5(asset('tv.css') . asset('tv.js') . asset('putar.js') . filemtime(dirname(__DIR__) . '/app/layar.php')), 0, 8);
}

function json(array $data): void
{
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store');

if ($path === '/') {
    $tvs = semua_tv();
    if (count($tvs) === 1) header("Location: /tv/{$tvs[0]['slug']}");
    else {
        $judul = $tvs ? 'Pilih layar ini' : 'Belum ada TV. Tambahkan di dashboard, tab Layar.';
        require dirname(__DIR__) . '/app/pilih_tv.php';
    }
} elseif (preg_match('~^/tv/([a-z0-9-]+)/?$~D', $path, $m)) {
    if (cari_tv($m[1])) {
        // Disimpan browser TV supaya layar tetap terbuka walau server belum hidup; tv.js memuat ulang kalau versi_app berubah.
        header(SIMPAN_LAMA);
        require dirname(__DIR__) . '/app/layar.php';
    } else {
        http_response_code(404);
        [$tvs, $judul] = [semua_tv(), "Alamat TV \"$m[1]\" tidak dikenal."];
        require dirname(__DIR__) . '/app/pilih_tv.php';
    }
} elseif ($path === '/api/version' || $path === '/api/display') {
    $tv = cari_tv(is_string($_GET['tv'] ?? null) ? $_GET['tv'] : '');
    if (!$tv) {
        http_response_code(404);
        json(['salah' => 'TV tidak dikenal.']);
    } elseif ($path === '/api/version') {
        if (!isset($_GET['pratinjau'])) q('UPDATE tv SET terlihat = ? WHERE id = ? AND COALESCE(terlihat, 0) < ?', [time(), $tv['id'], time() - 3]);
        json(['app' => versi_app(), 'version' => data_version(), 'now' => (int) (microtime(true) * 1000)]);
    } else {
        $versi = data_version(); // dibaca lebih dulu: kalau data berubah di tengah jalan, TV akan mengambil ulang
        $isi = q('SELECT id, jenis, sumber, file, durasi, ulang, mulai, selesai FROM isi WHERE is_active AND (selesai IS NULL OR selesai >= ?)
            AND (semua_tv OR id IN (SELECT isi_id FROM isi_tv WHERE tv_id = ?)) ORDER BY urutan, id', [hari_ini(), $tv['id']])->fetchAll();
        json(['version' => $versi, 'tz' => settings()['tz'], 'tv' => ['nama' => $tv['nama'], 'posisi' => $tv['posisi']], 'isi' => $isi]);
    }
} elseif (rtrim($path, '/') === '/dashboard' || $path === '/api/masuk') {
    require dirname(__DIR__) . '/app/dashboard.php';
} elseif ($path === '/health') {
    json(['ok' => true]);
} elseif (preg_match('~^/uploads/([a-f0-9]{32}\.(png|jpg|webp|mp4))$~D', $path, $m) && is_file(DATA_DIR . "/uploads/$m[1]")) {
    header(SIMPAN_LAMA);
    kirim_berkas(DATA_DIR . "/uploads/$m[1]", ['jpg' => 'image/jpeg', 'mp4' => 'video/mp4'][$m[2]] ?? "image/$m[2]");
} else {
    http_response_code(404);
    echo 'Tidak ditemukan';
}
