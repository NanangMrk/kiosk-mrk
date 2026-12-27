#!/bin/sh
# Dijalankan di dalam kontainer Docker: PHP, Nginx, dan pembuka layar TV.
set -eu
app=/var/www/kiosk-mrk
sebagai() { su www-data -s /bin/sh -c "$1"; }
trap 'exit 0' TERM INT

mkdir -p "$app/data/tmp" "$app/data/adb"
rm -f "$app"/data/tmp/*
chown -R www-data:www-data "$app/data"
sed "s/@PORT@/$PORT/" "$app/scripts/nginx.conf" > /etc/nginx/http.d/kiosk-mrk.conf
sebagai "php -r 'require \"app/db.php\"; db();'"

# IP server atau port yang berubah langsung dibetulkan di daftar TV, lalu layarnya dibuka lagi.
cat > /tmp/alamat.php <<'PHP'
<?php
require '/var/www/kiosk-mrk/app/db.php';
$s = @stream_socket_client('udp://192.0.2.1:9'); // tidak mengirim apa pun, hanya memilih alamat IP jaringan
if (!$s) exit;
$dasar = 'http://' . explode(':', stream_socket_get_name($s, false))[0] . (getenv('PORT') === '80' ? '' : ':' . getenv('PORT')) . '/tv/';
q("UPDATE tv SET alamat = ? || slug, minta = 'buka' WHERE ip IS NOT NULL AND alamat <> ? || slug", [$dasar, $dasar]);
PHP
sebagai 'php /tmp/alamat.php'

sebagai "sh scripts/unduh-tvbro.sh $app/data/tvbro.apk" &
# Kunci adb disimpan di folder data, supaya TV tidak meminta izin lagi setelah program diperbarui.
# Nomor boot_id berganti setiap server menyala, sehingga layar TV dibuka lagi setelah listrik padam.
boot=/tmp/kiosk-$(cat /proc/sys/kernel/random/boot_id)
sebagai "mkdir -p $boot"
while :; do
    sebagai "HOME=$app/data/adb RUNTIME_DIRECTORY=$boot exec php scripts/tv.php" || true
    sleep 5
done &

php-fpm -F -O &
php=$!
nginx -g 'daemon off;' &
nginx=$!
# Kalau salah satunya mati, kontainer ikut berhenti dan Docker menyalakannya lagi.
while kill -0 "$php" 2>/dev/null && kill -0 "$nginx" 2>/dev/null; do sleep 2 & wait $!; done
echo "PHP atau Nginx berhenti. Kalau tertulis 'Address in use', port $PORT sudah dipakai: ganti PORT di compose."
exit 1
