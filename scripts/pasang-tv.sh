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

apk="$app/data/tvbro.apk"
sha=4e610697825f57b468c5da13a66b9473411d0a39282d2cf4759ca475613de510
if ! echo "$sha  $apk" | sha256sum -c --status 2>/dev/null; then
    url=https://github.com/truefedex/tv-bro/releases/download/v3.2.0/tvbro-3.2.0-generic-geckoExcluded.apk
    if { curl -fL -o "$apk.unduh" "$url" || wget -O "$apk.unduh" "$url"; } && echo "$sha  $apk.unduh" | sha256sum -c --status; then
        mv "$apk.unduh" "$apk"
        chown "$pemilik" "$apk"
    else
        rm -f "$apk.unduh"
        echo "Peringatan: TV Bro gagal diunduh. TV yang belum punya TV Bro belum bisa membuka layar, jalankan skrip ini lagi nanti."
    fi
fi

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
