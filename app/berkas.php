<?php
const JENIS_GAMBAR = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
const PEMBACA_GAMBAR = ['png' => 'png_pipe', 'jpg' => 'jpeg_pipe', 'webp' => 'webp_pipe'];
const BATAS_GAMBAR = 10 * 1024 * 1024;
const BATAS_VIDEO = 200 * 1024 * 1024;
const SISA_RUANG = 500 * 1024 * 1024;

/** Menjalankan perintah tanpa shell; null kalau gagal atau melewati batas waktu. */
function jalankan(array $perintah, int $detik): ?string
{
    $p = @proc_open($perintah, [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipa);
    if (!$p) throw new DomainException("program $perintah[0] belum terpasang di server.");
    $batas = microtime(true) + $detik;
    $hasil = '';
    while (!feof($pipa[1])) {
        $sisa = $batas - microtime(true);
        $r = [$pipa[1]];
        $w = $x = null;
        if ($sisa <= 0 || !stream_select($r, $w, $x, (int) $sisa, (int) (fmod($sisa, 1) * 1e6))) {
            proc_terminate($p, 9);
            fclose($pipa[1]);
            proc_close($p);
            return null;
        }
        $hasil .= fread($pipa[1], 65536);
    }
    fclose($pipa[1]);
    $kode = proc_close($p);
    if ($kode === 127) throw new DomainException("program $perintah[0] belum terpasang di server.");
    return $kode === 0 ? $hasil : null;
}

/**
 * Memeriksa file dari isinya: ['jenis', 'ext', 'durasi', 'pembaca'].
 * 'pembaca' memaksa ffmpeg memakai satu format saja; tanpa itu, file berisi daftar putar bisa membuatnya membaca file lain di server.
 */
function periksa_file(string $f): array
{
    // getimagesize() PHP baru memuat bagian besar video ke memori sampai habis. Gambar sebesar itu tetap ditolak di bawah.
    $video = filesize($f) > BATAS_GAMBAR && file_get_contents($f, false, null, 4, 4) === 'ftyp';
    $gambar = $video ? false : @getimagesize($f);
    if ($gambar) {
        $ext = JENIS_GAMBAR[$gambar[2]] ?? null;
        if (!$ext) throw new DomainException('gambar harus berformat JPG, PNG, atau WebP.');
        if (filesize($f) > BATAS_GAMBAR) throw new DomainException('gambar lebih besar dari 10 MB.');
        if (max($gambar[0], $gambar[1]) > 1920) throw new DomainException('sisi terpanjang gambar melebihi 1920 piksel dan gagal dikecilkan. Kecilkan dulu gambarnya.');
        return ['jenis' => 'gambar', 'ext' => $ext, 'durasi' => 10, 'pembaca' => PEMBACA_GAMBAR[$ext]];
    }

    if (filesize($f) > BATAS_VIDEO) throw new DomainException('video lebih besar dari 200 MB.');
    $info = json_decode((string) jalankan(['ffprobe', '-v', 'error', '-f', 'mov', '-select_streams', 'V:0',
        '-show_entries', 'stream=codec_name,width,height,pix_fmt:format=duration', '-of', 'json', $f], 20), true);
    $v = $info['streams'][0] ?? null;
    $durasi = (float) ($info['format']['duration'] ?? 0);
    if (!$v || $durasi <= 0) throw new DomainException('file ini bukan gambar JPG, PNG, WebP, atau video MP4 yang bisa dibaca.');
    if ($v['codec_name'] !== 'h264') {
        throw new DomainException('video ini berformat ' . strtoupper($v['codec_name']) . ' dan belum tentu bisa diputar di TV. '
            . 'Ubah ke MP4 H.264, atau di iPhone pilih Pengaturan > Kamera > Format > Paling Kompatibel lalu rekam ulang.');
    }
    if (!in_array($v['pix_fmt'] ?? '', ['yuv420p', 'yuvj420p'], true)) {
        throw new DomainException('warna video ini (' . ($v['pix_fmt'] ?? 'tidak dikenal') . ') biasanya tidak bisa diputar di TV. Simpan ulang sebagai MP4 H.264 8-bit 4:2:0.');
    }
    if (max($v['width'], $v['height']) > 1920 || min($v['width'], $v['height']) > 1080) {
        throw new DomainException("ukuran video $v[width]×$v[height] terlalu besar. Batasnya 1920×1080 atau 1080×1920.");
    }
    return ['jenis' => 'video', 'ext' => 'mp4', 'durasi' => max(1, (int) round($durasi)), 'pembaca' => 'mov'];
}

/**
 * Menyimpan video sebagai MP4 (rekaman iPhone berupa .MOV) tanpa menyandikan ulang gambarnya.
 * Trek suara dibuang: layar selalu senyap, dan dekoder suara sebagian TV yang tersandung ikut menghentikan videonya.
 */
function simpan_video(string $f, string $tujuan): void
{
    if (jalankan(['ffmpeg', '-v', 'error', '-y', '-f', 'mov', '-i', $f, '-map', '0:V:0', '-c', 'copy', '-movflags', '+faststart', '-f', 'mp4', $tujuan], 120) === null) {
        throw new DomainException('video ini gagal disimpan sebagai MP4.');
    }
}

/** Gambar kecil untuk dashboard. Sekaligus membuktikan isi file bisa dibuka, bukan hanya kepalanya yang benar. */
function buat_thumb(string $f, array $info, string $tujuan): void
{
    $lompat = $info['jenis'] === 'video' && $info['durasi'] > 1 ? ['-ss', '1'] : [];
    $hasil = jalankan(['ffmpeg', '-v', 'error', '-y', ...$lompat, '-f', $info['pembaca'], '-i', $f, '-frames:v', '1', '-update', '1',
        '-vf', 'scale=640:640:force_original_aspect_ratio=decrease,format=yuvj420p', '-q:v', '4', '-f', 'image2', $tujuan], 30);
    if ($hasil === null || !is_file($tujuan) || !filesize($tujuan)) throw new DomainException('file ini rusak atau tidak bisa dibuka.');
}

/** Mengirim file dengan dukungan Range. Di server sungguhan tugas ini diambil Nginx. */
function kirim_berkas(string $f, string $tipe): void
{
    $ukuran = filesize($f);
    [$awal, $akhir] = [0, $ukuran - 1];
    header("Content-Type: $tipe");
    header('Accept-Ranges: bytes');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($f)) . ' GMT');
    if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m) && $m[1] . $m[2] !== '') {
        if ($m[1] === '') $awal = max(0, $ukuran - (int) $m[2]);
        else {
            $awal = (int) $m[1];
            if ($m[2] !== '') $akhir = min($akhir, (int) $m[2]);
        }
        if ($awal > $akhir) {
            http_response_code(416);
            header("Content-Range: bytes */$ukuran");
            return;
        }
        http_response_code(206);
        header("Content-Range: bytes $awal-$akhir/$ukuran");
    }
    header('Content-Length: ' . ($akhir - $awal + 1));
    $h = fopen($f, 'rb');
    fseek($h, $awal);
    for ($sisa = $akhir - $awal + 1; $sisa > 0 && !feof($h); $sisa -= strlen($isi)) {
        echo $isi = fread($h, min(262144, $sisa));
        flush();
    }
}
