#!/usr/bin/env bash
# Memasang Kiosk MRK lengkap di Debian, Ubuntu, atau Armbian. Jalankan lagi untuk memperbarui; akun, isi, dan daftar TV tidak dihapus.
# Pakai: sudo bash -c "$(curl -fsSL https://raw.githubusercontent.com/NanangMrk/kiosk-mrk/main/scripts/pasang.sh)"
set -euo pipefail
umask 022
REPO=${REPO:-https://github.com/NanangMrk/kiosk-mrk.git}
app=/var/www/kiosk-mrk
nginx=/etc/nginx/conf.d/kiosk-mrk.conf
export DEBIAN_FRONTEND=noninteractive

langkah() { printf '\n== %s\n' "$1"; }
gagal() { printf '\nGAGAL: %s\n' "$1" >&2; exit 1; }
trap 'printf "\nBerhenti di baris %s. Perbaiki pesan di atas, lalu jalankan lagi.\n" "$LINENO" >&2' ERR

[ "$(id -u)" = 0 ] || gagal "jalankan dengan sudo."
command -v apt-get >/dev/null && command -v systemctl >/dev/null || gagal "butuh Debian, Ubuntu, atau Armbian dengan systemd."
[ ! -e "$app" ] || [ -d "$app/.git" ] || gagal "$app sudah ada tetapi bukan hasil pemasang ini. Pindahkan dulu folder itu."

langkah "Memasang paket yang dibutuhkan"
# Sistem yang baru menyala sering memperbarui paket sendiri, jadi apt ditunggu sampai bebas.
apt_pasang() { apt-get -o DPkg::Lock::Timeout=600 install -y "$@"; }
for i in $(seq 40); do
    apt-get update && break
    [ "$i" -lt 40 ] || gagal "daftar paket tidak bisa diambil. Periksa internet, lalu jalankan lagi."
    echo "apt sedang dipakai atau internet belum siap, dicoba lagi dalam 15 detik..."
    sleep 15
done
# Tanpa folder log ini, Nginx yang sudah terpasang tidak bisa dinyalakan atau diperiksa.
mkdir -p /var/log/nginx
if ! command -v php >/dev/null; then
    versi=$(apt-cache policy php-fpm | sed -nE 's/.*Candidate: ([0-9]+:)?([0-9]+\.[0-9]+).*/\2/p')
    [ -n "$versi" ] && dpkg --compare-versions "$versi" ge 8.1 || gagal "sistem ini hanya punya PHP ${versi:-?}, padahal butuh 8.1. Pakai Debian 12 atau Ubuntu 22.04 ke atas."
fi
apt_pasang ca-certificates curl git iproute2 adb ffmpeg nginx
command -v php >/dev/null || apt_pasang php-cli
versi=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')
dpkg --compare-versions "$versi" ge 8.1 || gagal "PHP di server ini versi $versi, padahal butuh 8.1 ke atas."
apt_pasang "php$versi-fpm" "php$versi-cli" "php$versi-sqlite3" "php$versi-mbstring"

langkah "Mengambil program ke $app"
if [ -d "$app/.git" ]; then
    # Dijalankan sebagai pemilik folder, karena git menolak folder milik pengguna lain.
    runuser -u "$(stat -c %U "$app/.git")" -- env HOME=/tmp git -C "$app" pull --ff-only
else
    git clone --depth 1 "$REPO" "$app"
fi
[ -d "$app/data" ] || install -d -o www-data -g www-data -m 750 "$app/data"
sebagai() { runuser -u www-data -- "$@"; }
sebagai mkdir -p "$app/data/tmp"
sebagai php -r 'require $argv[1]; db();' "$app/app/db.php"

langkah "Mengatur PHP dan Nginx"
port=$(sed -nE 's/^ *listen ([0-9]+).*/\1/p' "$nginx" 2>/dev/null || true)
if [ -z "$port" ]; then
    port=8001
    while [ -n "$(ss -ltnH "sport = :$port")" ]; do port=$((port + 1)); done
fi
# Pool sendiri, supaya batas unggah 200 MB tidak memengaruhi situs lain. File sementara ditaruh di disk, karena /tmp bisa berada di RAM.
rm -f /etc/php/*/fpm/pool.d/kiosk-mrk.conf
cat > "/etc/php/$versi/fpm/pool.d/kiosk-mrk.conf" <<EOF
; Ditulis ulang setiap scripts/pasang.sh dijalankan.
[kiosk-mrk]
user = www-data
group = www-data
listen = /run/php/kiosk-mrk.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 8
php_admin_value[upload_max_filesize] = 200M
php_admin_value[post_max_size] = 210M
php_admin_value[upload_tmp_dir] = $app/data/tmp
EOF
"php-fpm$versi" -t 2>&1 || gagal "konfigurasi PHP ditolak."
systemctl enable "php$versi-fpm"
systemctl restart "php$versi-fpm"

lama=$(cat "$nginx" 2>/dev/null || true)
cat > "$nginx" <<EOF
# Ditulis ulang setiap scripts/pasang.sh dijalankan. Hanya nomor port yang dipertahankan.
server {
    listen $port default_server;
    root $app/public;
    client_max_body_size 210m;
    client_body_timeout 300s;

    location /assets/ { expires 1y; }
    # Video dilayani langsung oleh Nginx, supaya bisa dibaca sebagian dan tidak menahan PHP.
    location ~ "^/uploads/[a-f0-9]{32}\.(png|jpg|webp|mp4)$" {
        root $app/data;
        expires 1y;
        add_header X-Content-Type-Options nosniff;
    }
    location / { try_files \$uri /index.php?\$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root/index.php;
        fastcgi_pass unix:/run/php/kiosk-mrk.sock;
        fastcgi_read_timeout 300s;
    }
    location ~ /\\. { deny all; }
}
EOF
if ! nginx -t; then
    if [ -n "$lama" ]; then printf '%s\n' "$lama" > "$nginx"; else rm "$nginx"; fi
    gagal "konfigurasi Nginx ditolak."
fi
# Armbian menyimpan log di RAM. Kalau listrik dicabut, /var/log/nginx bisa hilang dan Nginx menolak menyala.
mkdir -p /etc/systemd/system/nginx.service.d
cat > /etc/systemd/system/nginx.service.d/kiosk-mrk.conf <<EOF
[Service]
LogsDirectory=nginx
Restart=on-failure
RestartSec=5
EOF
systemctl daemon-reload
systemctl enable nginx
systemctl reset-failed nginx 2>/dev/null || true
systemctl reload-or-restart nginx || { journalctl -u nginx -n 15 --no-pager; gagal "Nginx tidak bisa menyala. Penyebabnya ada di pesan di atas."; }

langkah "Memasang pembuka layar di TV"
bash "$app/scripts/pasang-tv.sh"

langkah "Memeriksa hasil"
situs="http://127.0.0.1:$port"
periksa() { # nama, alamat, tulisan yang harus ada di jawabannya
    [[ "$(curl -fsS -m 20 "$situs$2")" == *"$3"* ]] || gagal "$1 tidak berjalan ($situs$2). Kirim pesan ini ke pembuat program."
    echo "OK  $1"
}
periksa "Server" /health '"ok":true'
periksa "Dashboard" /dashboard 'name="csrf"'
ip=$(ip -4 route get 192.0.2.1 2>/dev/null | sed -nE 's/.* src ([0-9.]+).*/\1/p' || true)
[ -n "$ip" ] || ip=$(hostname -I | awk '{print $1}')
alamat="http://$ip:$port"
# IP server yang berubah langsung dibetulkan di daftar TV, lalu layarnya dibuka lagi.
sebagai php -r 'require $argv[1]; q("UPDATE tv SET alamat = ? || slug, minta = ? WHERE ip IS NOT NULL AND alamat <> ? || slug", [$argv[2], "buka", $argv[2]]);' "$app/app/db.php" "$alamat/tv/"

akun() { sebagai php -r 'require $argv[1]; echo (int) ada_akun();' "$app/app/db.php"; }
if [ "$(akun)" = 0 ] && { : </dev/tty; } 2>/dev/null; then
    langkah "Membuat akun untuk masuk ke dashboard"
    until sebagai php "$app/scripts/admin.php" </dev/tty; do echo "Coba lagi."; done
fi

langkah "Selesai"
echo "Dashboard : $alamat/dashboard"
echo "Kunci IP $ip di router, lalu tambahkan TV di dashboard, menu Layar."
[ "$(akun)" = 1 ] || echo "PENTING: belum ada akun. Buka dashboard sekarang dan buat username serta password, sebelum orang lain di WiFi yang sama melakukannya."
! ufw status 2>/dev/null | grep -q '^Status: active' || echo "Perhatian: firewall ufw aktif. Kalau dashboard tidak terbuka dari HP, izinkan dengan: sudo ufw allow $port/tcp"
[ "$(timedatectl show -p NTPSynchronized --value 2>/dev/null)" != no ] || echo "Perhatian: jam server belum tersinkron dengan internet. Cek dengan: timedatectl"
