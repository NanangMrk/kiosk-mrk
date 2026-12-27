"""Menjalankan aplikasi di emulator seperti pengguna. Dipakai .github/workflows/android.yml; butuh adb, php, dan ffmpeg."""
import os, re, signal, subprocess, sys, time
import xml.etree.ElementTree as ET

AKAR = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
DATA, FOTO, PAKET = '/tmp/kiosk-data', '/tmp/foto', 'com.nanangmrk.kiosk'
os.makedirs(FOTO, exist_ok=True); os.makedirs(DATA, exist_ok=True)
nomor = 0

def sh(*a, **k): return subprocess.run(a, capture_output=True, text=True, **k).stdout
def adb(*a): return sh('adb', *a)

def server():
    global srv
    srv = subprocess.Popen(['php', '-d', 'upload_max_filesize=52M', '-d', 'post_max_size=60M', '-S', '0.0.0.0:8001', '-t', 'public', 'public/index.php'],
        cwd=AKAR, env={**os.environ, 'KIOSK_DATA': DATA, 'PHP_CLI_SERVER_WORKERS': '4', 'XDEBUG_MODE': 'off'}, stdout=open('/tmp/server.log', 'a'), stderr=subprocess.STDOUT, start_new_session=True)
    time.sleep(1)
def matikan(): os.killpg(srv.pid, signal.SIGKILL); srv.wait(); time.sleep(1)

def foto(nama):
    global nomor
    nomor += 1
    with open(f'{FOTO}/{nomor:02}-{nama}.png', 'wb') as f: subprocess.run(['adb', 'exec-out', 'screencap', '-p'], stdout=f)
    if nama == 'GAGAL':  # membedakan aplikasi yang tertutup sendiri dari emulator yang lambat
        with open(f'{FOTO}/logcat.txt', 'w') as f: f.write(adb('logcat', '-d', '-b', 'main,system,events,crash'))
        print(adb('logcat', '-d', '-b', 'crash')[-3000:])

def layar():
    adb('shell', 'rm', '-f', '/sdcard/u.xml')
    adb('shell', 'uiautomator', 'dump', '/sdcard/u.xml')
    try: return list(ET.fromstring(adb('shell', 'cat', '/sdcard/u.xml')).iter('node'))
    except ET.ParseError: return []

def cari(teks=None, id=None, detik=40, wajib=True):
    akhir = time.time() + detik
    while True:
        simpul = layar()
        if any("isn't responding" in n.get('text', '') and 'Kiosk' not in n.get('text', '') for n in simpul):  # emulator lambat, bukan aplikasi ini
            for n in simpul:
                if n.get('text') == 'Wait': ketuk(simpul=n)
            continue
        for n in simpul:
            if id and n.get('resource-id', '').endswith('/' + id): return n
            if teks and re.search(teks, n.get('text', '') + '\n' + n.get('content-desc', ''), re.M): return n
        if time.time() > akhir: break
        time.sleep(1)
    if wajib:
        foto('GAGAL')
        sys.exit(f'GAGAL: tidak ada {teks or id}. Di layar: ' + ' | '.join(filter(None, (n.get("text") or n.get("content-desc") for n in simpul))))

def ketuk(**k):
    n = k.get('simpul')
    if n is None: n = cari(**k)
    x1, y1, x2, y2 = map(int, re.findall(r'\d+', n.get('bounds')))
    adb('shell', 'input', 'tap', str((x1 + x2) // 2), str((y1 + y2) // 2)); time.sleep(1)

def isi(id, teks):
    for _ in range(6):  # papan ketik yang sedang muncul bisa menggeser kolom, sehingga ketukan meleset
        ketuk(id=id)
        if cari(id=id).get('focused') != 'true': continue  # jangan sampai mengetik di kolom lain
        adb('shell', 'input', 'keycombination', '113', '29'); adb('shell', 'input', 'keyevent', '67')
        adb('shell', 'input', 'text', teks)
        for _ in range(8):  # emulator lambat menampilkan ketikan huruf demi huruf
            isinya = cari(id=id).get('text')
            if len(isinya) == len(teks) and (id == 'password' or isinya == teks): return
            time.sleep(1)
    foto('GAGAL'); sys.exit(f'GAGAL: kolom {id} tidak terisi')

def buka(): adb('shell', 'am', 'start', '-W', '-n', f'{PAKET}/.Utama')
def tutup(): time.sleep(1); adb('shell', 'am', 'force-stop', PAKET)
def cek(ok, pesan):
    if not ok: foto('GAGAL'); sys.exit('GAGAL: ' + pesan)
def ulangi_sampai(kerja, teks):
    for _ in range(6):
        if cari(teks=teks, detik=2, wajib=False) is not None: return
        kerja()
    cari(teks=teks, detik=2)
def gulir(): adb('shell', 'input', 'swipe', '500', '1500', '500', '600', '300'); time.sleep(1)
def php(kode): return sh('php', '-r', f"require '{AKAR}/app/db.php'; {kode}", env={**os.environ, 'KIOSK_DATA': DATA})

print(adb('install', '-r', sys.argv[1]))
# Tanpa papan ketik, tata letak tidak bergeser saat kolom atau tombol diketuk.
for papan in adb('shell', 'ime', 'list', '-s').split(): adb('shell', 'pm', 'disable-user', '--user', '0', papan.split('/')[0])
php("q('INSERT INTO admins (username, password_hash) VALUES (?, ?)', ['uji', password_hash('rahasia-uji', PASSWORD_DEFAULT)]);")
subprocess.run(['ffmpeg', '-nostdin', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc2=s=640x360:d=3:r=10', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '/tmp/promo.mp4'], check=True)
with open('/tmp/promo.mp4', 'ab') as f: f.write((60 << 20).to_bytes(4, 'big') + b'free' + bytes((60 << 20) - 8))  # di atas 50 MB, jadi dikirim bertahap
adb('push', '/tmp/promo.mp4', '/sdcard/Download/promo.mp4')
adb('shell', 'content', 'call', '--method', 'scan_volume', '--uri', 'content://media', '--arg', 'external_primary')

# Layanan Google suka memulai ulang dirinya, dan Android ikut menutup aplikasi yang sedang memakai font darinya. Uji ini tidak membutuhkannya.
print(adb('shell', 'pm', 'disable-user', '--user', '0', 'com.google.android.gms'))
# Sesaat setelah emulator menyala, layanan Google memulai ulang dirinya dan Android ikut menutup aplikasi yang memakainya.
try: subprocess.run(['adb', 'shell', 'am', 'wait-for-broadcast-idle'], capture_output=True, timeout=180)
except subprocess.TimeoutExpired: print('emulator masih sibuk setelah 3 menit')
server(); buka(); cari(id='masuk'); foto('login')
isi('link', 'http://kiosk.contoh.com'); isi('username', 'uji'); isi('password', 'salah'); ketuk(id='masuk')
cari(teks='harus memakai https'); foto('http-internet')
isi('link', '10.0.2.2:8001'); ketuk(id='masuk'); cari(teks='Username atau password salah'); foto('password-salah')
isi('password', 'rahasia-uji'); ketuk(id='masuk'); cari(teks='Halo, uji'); foto('beranda')
print('login OK')

tutup(); buka(); cari(teks='Halo, uji')
php("q('DELETE FROM login_fails');")
sh('bash', '-c', 'rm -f $(php -r "echo session_save_path() ?: sys_get_temp_dir();")/sess_*')
tutup(); buka(); cari(teks='Halo, uji')
print('tetap masuk OK')

tutup(); matikan(); buka(); cari(teks='Server tidak terhubung'); foto('server-mati')
server(); ketuk(id='ulang'); cari(teks='Halo, uji')
print('server mati lalu hidup OK')

ketuk(teks='^Unggah'); cari(teks='Pilih'); foto('unggah')
for _ in range(3):
    ketuk(teks='Pilih'); time.sleep(3)
    if cari(teks='^Kiosk MRK', detik=3, wajib=False) is None: break  # pemilih file sudah terbuka
foto('pemilih')
if cari(teks=r'^promo\.mp4', detik=6, wajib=False) is None:
    ketuk(teks='Show roots'); ketuk(teks='^Downloads$'); foto('unduhan')
ketuk(teks=r'^promo\.mp4')
tombol = cari(teks='^(Select|SELECT|Open|OPEN)$', detik=4, wajib=False)
if tombol is not None: ketuk(simpul=tombol)
ulangi_sampai(gulir, 'Tersimpan dan langsung aktif'); foto('terunggah')
cek(php("echo count(semua_isi()), semua_isi()[0]['judul'];").strip() == '1promo', 'video 60 MB tidak tersimpan')
print('unggah bertahap OK')

adb('shell', 'input', 'keyevent', '4'); cari(teks='Halo, uji'); adb('shell', 'input', 'keyevent', '4'); time.sleep(2)
cek(PAKET not in adb('shell', 'dumpsys', 'activity', 'activities').split('ResumedActivity', 1)[-1][:200], 'tombol kembali di Beranda harus menyembunyikan aplikasi')
buka(); cari(teks='Halo, uji')
print('tombol kembali OK')

# Di Android 15, uiautomator kadang tidak membaca isi halaman ini walau tampil di layar. Membukanya lagi memperbarui bacaannya.
for _ in range(3):
    ketuk(teks='^Akun$')
    if cari(teks='Ganti username', detik=12, wajib=False) is not None: break
    tutup(); buka(); cari(teks='Halo, uji') # menu pun bisa ikut tidak terbaca, jadi aplikasinya yang dibuka ulang
cari(teks='Ganti username')
cari(teks='^Keluar$')
for _ in range(4): gulir()
foto('akun'); ketuk(teks='^Keluar$')
cari(id='masuk'); foto('logout')
cek(cari(id='link').get('text') == 'http://10.0.2.2:8001' and php("echo q('SELECT COUNT(*) FROM ingat')->fetchColumn();").strip() == '0', 'logout')
tutup(); buka(); cari(id='masuk')
print('logout OK')
