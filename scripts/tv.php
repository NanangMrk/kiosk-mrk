<?php
// Layanan yang membuka layar Kiosk MRK di TV setiap kali TV dinyalakan. Daftar TV diatur di dashboard, tab Layar.
// Linux: sudo bash scripts/pasang-tv.sh. Mac: php scripts/tv.php, biarkan terminalnya terbuka.
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/db.php';
require dirname(__DIR__) . '/app/tv_adb.php';

// Port sendiri, supaya tidak bentrok dengan jam-masjid (5038) atau adb yang dijalankan manual (5037).
putenv('ANDROID_ADB_SERVER_PORT=5039');

$adb = function (array $argumen, int $detik): string {
    $keluar = tmpfile();
    $p = proc_open([getenv('ADB') ?: 'adb', ...$argumen], [['file', '/dev/null', 'r'], $keluar, $keluar], $_);
    if (!$p) return '';
    $batas = microtime(true) + $detik;
    while (proc_get_status($p)['running']) {
        if (microtime(true) > $batas) {
            proc_terminate($p, 9);
            break;
        }
        usleep(50_000);
    }
    proc_close($p);
    rewind($keluar);
    return stream_get_contents($keluar);
};
// adb bisa menunggu lama kalau TV mati, jadi port-nya dicoba dulu.
$terjangkau = function (string $ip): bool {
    $s = @fsockopen($ip, 5555, $_, $__, 1);
    return $s && fclose($s);
};

$file = DATA_DIR . '/tv-status.json';
$versi = fn() => filemtime(__FILE__) . filemtime(dirname(__DIR__) . '/app/tv_adb.php');
$awal = $versi();
$ditulis = 0;
// Kalau layanan hanya dimulai ulang sebentar, TV yang sudah menyala tidak dibuka lagi.
$status = status_tv() ?? [];
// Setelah server mati, catatan lama tidak berlaku: TV mungkin ikut mati dan menyala lebih dulu. Folder ini kosong setiap server baru menyala.
$tanda = getenv('RUNTIME_DIRECTORY');
if ($tanda && !is_file("$tanda/berjalan")) {
    $status = [];
    touch("$tanda/berjalan");
}

echo "Pembuka TV berjalan.\n";
while (true) {
    $baru = [];
    foreach (q('SELECT * FROM tv WHERE ip IS NOT NULL')->fetchAll() as $tv) {
        $id = $tv['id'];
        if ($tv['minta']) q('UPDATE tv SET minta = NULL WHERE id = ?', [$id]);
        $lama = ($status[$id]['ip'] ?? null) === $tv['ip'] ? $status[$id] : [];
        $baru[$id] = periksa_tv($tv, $lama, $adb, $terjangkau, time()) + ['ip' => $tv['ip']];
        if ($baru[$id]['status'] !== ($lama['status'] ?? null)) echo "$tv[nama] ($tv[ip]): ", STATUS_TV[$baru[$id]['status']], "\n";
        if ($baru[$id]['dibuka'] !== ($lama['dibuka'] ?? null)) echo "$tv[nama] ($tv[ip]): layar dibuka\n";
    }
    // Ditulis hanya saat berubah atau tiap 30 detik sebagai tanda hidup, supaya kartu memori server tidak cepat aus.
    if ($baru !== $status || time() - $ditulis >= 30) {
        file_put_contents("$file.baru", json_encode($baru, JSON_FORCE_OBJECT));
        rename("$file.baru", $file);
        $ditulis = time();
    }
    $status = $baru;
    sleep(2);
    clearstatcache();
    if ($versi() !== $awal) exit; // program diperbarui, systemd menjalankannya lagi
}
