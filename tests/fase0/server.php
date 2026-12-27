<?php
require dirname(__DIR__, 2) . '/app/berkas.php';
$d = dirname(__DIR__, 2) . '/data/fase0';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
const BERKAS = ['/horizontal.mp4' => 'video/mp4', '/vertikal.mp4' => 'video/mp4', '/gambar.jpg' => 'image/jpeg'];
// Sama seperti jam-masjid: halaman dan aset disimpan browser supaya bisa dibuka saat server mati.
const SIMPAN = 'Cache-Control: public, max-age=31536000';

if ($path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    header(SIMPAN);
    readfile(__DIR__ . '/uji.html');
} elseif ($path === '/health') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo '{"ok": true}';
} elseif ($path === '/lapor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
    if (!is_array($data)) {
        http_response_code(400);
        return;
    }
    $baris = json_encode(['diterima' => date('c'), 'ip' => $_SERVER['REMOTE_ADDR']] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (file_put_contents("$d/hasil.jsonl", "$baris\n", FILE_APPEND | LOCK_EX) === false) http_response_code(500);
} elseif (isset(BERKAS[$path]) && is_file($d . $path)) {
    header(SIMPAN);
    kirim_berkas($d . $path, BERKAS[$path]);
} else {
    http_response_code(404);
    echo 'Tidak ditemukan';
}
