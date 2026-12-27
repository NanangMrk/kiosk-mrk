#!/bin/sh
# Mengunduh TV Bro, browser yang dipasang ke TV. Pakai: sh unduh-tvbro.sh <tujuan.apk>
apk=$1
sha=4e610697825f57b468c5da13a66b9473411d0a39282d2cf4759ca475613de510
url=https://github.com/truefedex/tv-bro/releases/download/v3.2.0/tvbro-3.2.0-generic-geckoExcluded.apk
cocok() { [ "$(sha256sum "$1" 2>/dev/null | cut -d' ' -f1)" = "$sha" ]; }
cocok "$apk" && exit
if { curl -fsSL --retry 3 -o "$apk.unduh" "$url" || wget -q -O "$apk.unduh" "$url"; } && cocok "$apk.unduh"; then
    mv "$apk.unduh" "$apk"
else
    rm -f "$apk.unduh"
    echo "Peringatan: TV Bro gagal diunduh. TV yang belum punya TV Bro belum bisa membuka layar. Diunduh lagi saat pemasang atau kontainer dijalankan ulang."
fi
