#!/usr/bin/env bash
# Memasang layanan pembuka layar Kiosk MRK di TV (Debian/Ubuntu/Armbian). Aman dijalankan ulang.
# Pakai: sudo bash scripts/pasang-tv.sh
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Jalankan sebagai root: sudo bash $0"; exit 1; }
app=$(cd "$(dirname "$0")/.." && pwd)
[ -f "$app/data/kiosk.db" ] || { echo "Buka dashboard sekali dulu, supaya database-nya dibuat."; exit 1; }
php=$(command -v php) || { echo "Perintah php tidak ada. Pasang paket php-cli dan php-sqlite3."; exit 1; }
"$php" -r 'exit((int) !extension_loaded("pdo_sqlite"));' || { echo "Ekstensi pdo_sqlite untuk php-cli belum ada. Pasang paket php-sqlite3."; exit 1; }
# Sama dengan pemilik database, supaya dashboard tetap bisa menulis.
pemilik=$(stat -c %U "$app/data/kiosk.db")

command -v adb >/dev/null || { apt-get update && apt-get install -y adb; }

sh "$app/scripts/unduh-tvbro.sh" "$app/data/tvbro.apk"
[ ! -f "$app/data/tvbro.apk" ] || chown "$pemilik" "$app/data/tvbro.apk"

cat > /etc/systemd/system/kiosk-mrk-tv.service <<EOF
[Unit]
Description=Pembuka layar Kiosk MRK di TV
After=network-online.target
Wants=network-online.target

[Service]
User=$pemilik
StateDirectory=kiosk-mrk
RuntimeDirectory=kiosk-mrk
RuntimeDirectoryPreserve=yes
Environment=HOME=/var/lib/kiosk-mrk
ExecStart="$php" "$app/scripts/tv.php"
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable kiosk-mrk-tv
systemctl restart kiosk-mrk-tv
sleep 3
systemctl is-active --quiet kiosk-mrk-tv || { journalctl -u kiosk-mrk-tv -n 20 --no-pager; exit 1; }

echo "Selesai. Tambahkan TV di dashboard: tab Layar."
