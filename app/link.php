<?php
/** Video YouTube dan TikTok. Yang disimpan hanya ID-nya; TV memutarnya lewat pemutar resmi, tidak diunduh. */

/** ['youtube' | 'tiktok', ID], atau ['pendek', URL] untuk link berbagi TikTok yang harus dibuka dulu. Teks lain di sekitar link diabaikan. */
function kenali_link(string $teks): array
{
    if (!preg_match('~(?:https?://)?((?:[a-z0-9-]+\.)*(?:youtube\.com|youtu\.be|tiktok\.com))(/[^\s"<>]*)~i', $teks, $m)) {
        throw new DomainException('tempel link video YouTube atau TikTok.');
    }
    $host = preg_replace('/^(www|m|music)\./', '', strtolower($m[1]));
    $path = parse_url("https://x$m[2]", PHP_URL_PATH) ?: '/';
    parse_str(parse_url("https://x$m[2]", PHP_URL_QUERY) ?: '', $isi);
    if ($host === 'youtu.be' || $host === 'youtube.com') {
        $id = $host === 'youtu.be' ? substr($path, 1) : ($path === '/watch' ? ($isi['v'] ?? '') : preg_replace('~^/(shorts|embed|live)/~', '', $path));
        if (is_string($id) && preg_match('~^([\w-]{11})/?$~D', $id, $v)) return ['youtube', $v[1]];
        throw new DomainException('link YouTube ini bukan link satu video. Buka videonya, tekan Bagikan, lalu salin link-nya.');
    }
    if ($host === 'tiktok.com' && preg_match('~^/@[^/]+/video/(\d{8,25})~', $path, $v)) return ['tiktok', $v[1]];
    if (in_array($host, ['vt.tiktok.com', 'vm.tiktok.com'], true) || ($host === 'tiktok.com' && str_starts_with($path, '/t/'))) return ['pendek', "https://$m[1]$path"];
    throw new DomainException('link TikTok ini bukan link satu video. Buka videonya, tekan Bagikan, lalu salin link-nya.');
}

/** Hanya untuk alamat YouTube dan TikTok yang disusun di file ini. [kode HTTP, isi, Location]; kode 0 kalau tidak terhubung. */
function ambil_internet(string $url): array
{
    $http_response_header = [];
    $isi = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true, 'follow_location' => 0, 'user_agent' => 'Mozilla/5.0']]), 0, 5 << 20);
    $kepala = implode("\n", $http_response_header);
    preg_match('/^Location:\s*(\S+)/mi', $kepala, $lokasi);
    return [preg_match('~^HTTP/\S+ (\d+)~', $kepala, $m) ? (int) $m[1] : 0, (string) $isi, $lokasi[1] ?? ''];
}

/** ['sumber', 'id', 'judul', 'gambar' => isi JPG atau null] */
function baca_link(string $teks): array
{
    $putus = fn() => new DomainException('server tidak bisa membuka YouTube atau TikTok. Periksa internetnya, lalu coba lagi.');
    [$sumber, $id] = kenali_link($teks);
    for ($i = 0; $sumber === 'pendek'; $i++) {
        [$kode, , $lokasi] = ambil_internet($id);
        if (!$kode) throw $putus();
        if ($i === 3 || $lokasi === '') throw new DomainException('link TikTok ini tidak ditemukan. Salin ulang dari videonya.');
        $teks = $lokasi;
        [$sumber, $id] = kenali_link($lokasi); // tujuan di luar TikTok dan YouTube ditolak di sini
    }
    if ($sumber === 'tiktok') { // TikTok tidak memberi judul dan gambar
        return ['sumber' => $sumber, 'id' => $id, 'judul' => preg_match('~/(@[\w.-]+)/video/~', $teks, $m) ? "TikTok $m[1]" : 'TikTok', 'gambar' => null];
    }
    [$kode, $isi] = ambil_internet('https://www.youtube.com/oembed?format=json&url=' . urlencode("https://www.youtube.com/watch?v=$id"));
    if (!$kode || $kode >= 500) throw $putus();
    if ($kode !== 200) throw new DomainException('video YouTube ini tidak ada, bersifat pribadi, atau pemiliknya melarang diputar di luar YouTube.');
    foreach (['maxresdefault', 'mqdefault'] as $ukuran) {
        [$kode, $gambar] = ambil_internet("https://i.ytimg.com/vi/$id/$ukuran.jpg");
        if ($kode === 200) break;
    }
    return ['sumber' => $sumber, 'id' => $id, 'judul' => mb_substr(trim((string) (json_decode($isi, true)['title'] ?? '')), 0, 100) ?: 'YouTube', 'gambar' => $kode === 200 ? $gambar : null];
}
