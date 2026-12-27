#!/bin/bash
# Uji TV fase 0: membuat bahan uji kalau belum ada, lalu menjalankan server. Matikan dengan Ctrl+C.
set -e
cd "$(dirname "$0")"
D=../../data/fase0
mkdir -p "$D"

# Derau membuat videonya seberat rekaman HP (sekitar 12 Mbps), bukan sekadar gambar uji yang ringan.
video() {
  [ -f "$D/$2" ] && return
  echo "Membuat $2..."
  ffmpeg -v error -y -f lavfi -i "testsrc2=s=$1:r=30:d=30,noise=alls=12:allf=t" -an -c:v libx264 -preset fast -profile:v high -level 4.1 \
    -pix_fmt yuv420p -b:v 12M -maxrate 14M -bufsize 24M -movflags +faststart "$D/tmp.mp4"
  mv "$D/tmp.mp4" "$D/$2"
}
video 1920x1080 horizontal.mp4
video 1080x1920 vertikal.mp4
[ -f "$D/gambar.jpg" ] || ffmpeg -v error -y -f lavfi -i testsrc2=s=1920x1080 -frames:v 1 -update 1 "$D/gambar.jpg"

IP=$(ipconfig getifaddr en0 2>/dev/null || ipconfig getifaddr en1 2>/dev/null || hostname -I 2>/dev/null | cut -d' ' -f1 || true)
echo "Buka di TV: http://${IP:-IP-KOMPUTER}:8001/"
# Tanpa beberapa pekerja, satu video yang sedang dikirim menahan semua permintaan lain.
PHP_CLI_SERVER_WORKERS=6 exec php -S 0.0.0.0:8001 server.php
