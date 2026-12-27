const $ = id => document.getElementById(id);
const slug = decodeURIComponent(location.pathname.split('/')[2]);
// Pratinjau di dashboard: tampil tegak dan tidak dihitung sebagai TV tersambung.
const pratinjau = new URLSearchParams(location.search).has('pratinjau');
const kunci = 'kiosk:' + slug;
const dibuka = Date.now();
const MACET = 10000, PUDAR = 600;
const tunggu = ms => new Promise(r => setTimeout(r, ms));
const batas = (janji, ms) => Promise.race([janji, tunggu(ms).then(() => { throw new Error('waktu habis'); })]);

let data = null, selisih = 0, gagal = 0, pesan = '';
const hariIni = () => tanggal(Date.now() + selisih, data.tz);

// ---------- Data ----------

async function ambil(alamat) {
  const r = await batas(fetch(alamat + '?tv=' + encodeURIComponent(slug) + (pratinjau ? '&pratinjau=1' : ''), { cache: 'no-store' }), 8000);
  if (!r.ok) throw Object.assign(new Error(alamat), { status: r.status });
  return r.json();
}

function pasang(baru) {
  data = baru;
  $('wadah').className = 'p' + (pratinjau ? 0 : data.tv.posisi);
}

// Data terakhir disimpan di browser, jadi layar tetap berjalan kalau TV menyala lebih dulu daripada server.
function simpan() {
  try { localStorage.setItem(kunci, JSON.stringify({ app: versiApp, data, selisih })); } catch { /* penyimpanan penuh atau dimatikan */ }
}
function pulihkan() {
  try {
    const s = JSON.parse(localStorage.getItem(kunci));
    if (s.app !== versiApp) return;
    selisih = s.selisih;
    pasang(s.data);
  } catch { /* belum ada simpanan */ }
}

async function sinkron() {
  try {
    const v = await ambil('/api/version');
    // Kode baru di server: muat ulang sekali untuk mengganti halaman yang tersimpan di browser.
    if (v.app !== versiApp && sessionStorage.muatUntuk !== v.app) {
      sessionStorage.muatUntuk = v.app;
      location.reload();
      return;
    }
    const geser = Math.abs(v.now - Date.now() - selisih) > 60000;
    selisih = v.now - Date.now();
    if (!data || v.version !== data.version) {
      pasang(await ambil('/api/display'));
      simpan();
    } else if (geser) simpan();
    gagal = 0;
    pesan = '';
    // Muat ulang harian pukul 02.00, hanya saat server terbukti hidup supaya tidak berakhir di halaman error.
    const jam = new Date(Date.now() + selisih + data.tz * 36e5).getUTCHours();
    if (jam === 2 && Date.now() - dibuka > 2 * 36e5) { location.reload(); return; }
  } catch (e) {
    if (e.status === 404) { // TV dihapus dari dashboard
      gagal = 0;
      pesan = 'Alamat TV ini tidak dikenal. Periksa tab Layar di dashboard.';
      data = { version: null, tz: 7, tv: { posisi: 0 }, isi: [] };
      localStorage.removeItem(kunci);
    } else gagal++;
  }
  $('status').hidden = gagal < 2;
  setTimeout(sinkron, 5000);
}

// ---------- Pemutar ----------

function buang(el) {
  if (el.tagName === 'VIDEO') { // melepas pemutar video TV, jumlahnya terbatas
    el.pause();
    el.removeAttribute('src');
    el.load();
  }
  el.remove();
}

/** Memuat satu isi di balik layar; null kalau gagal. */
async function muat(i) {
  const el = document.createElement(i.jenis === 'video' ? 'video' : 'img');
  const siap = new Promise((ya, tidak) => {
    el.addEventListener(i.jenis === 'video' ? 'canplay' : 'load', ya, { once: true });
    el.addEventListener('error', tidak, { once: true });
  });
  if (i.jenis === 'video') {
    el.muted = el.playsInline = true;
    el.preload = 'metadata'; // 'auto' menyalakan dekoder yang lalu macet di sebagian TV kalau videonya lama menunggu giliran
  } else el.alt = '';
  el.src = '/uploads/' + i.file;
  $('isi').append(el);
  try {
    await batas(siap, MACET);
    if (i.jenis === 'gambar' && el.decode) await batas(el.decode(), MACET);
    return el;
  } catch {
    buang(el);
    return null;
  }
}

/** Isi berikutnya yang benar-benar bisa dimuat. Isi yang sedang tampil dipakai ulang tanpa mengambilnya lagi dari server. */
async function siapkan(kini, terakhir, gagalAwal) {
  const lewati = [...gagalAwal];
  for (;;) {
    const i = data && berikutnya(data.isi, hariIni(), terakhir, lewati);
    if (!i) return null;
    const el = kini && kini.i.id === i.id ? kini.el : await muat(i);
    if (el) return { i, el };
    lewati.push(i.id);
  }
}

async function mulai({ i, el }) {
  if (i.jenis === 'video') {
    if (el.ended) el.currentTime = 0;
    try { await batas(el.play(), MACET); } catch { return false; }
  }
  el.classList.add('tampil');
  return true;
}

/** Menunggu isi selesai tampil; false kalau isinya macet atau rusak. */
async function selesai({ i, el }) {
  const mulaiPada = performance.now();
  let posisi = 0, bergerak = mulaiPada, diulang = false, putaran = 1;
  for (;;) {
    await tunggu(100);
    const terbaru = data.isi.find(x => x.id === i.id);
    if (!terbaru) return true; // dihapus atau dimatikan: langsung diganti
    const t = performance.now();
    if (i.jenis === 'gambar') {
      if (t - mulaiPada >= i.durasi * 1000) return true;
      continue;
    }
    if (el.ended) {
      if (putaran >= terbaru.ulang) return true;
      putaran++;
      el.currentTime = 0;
    }
    if (el.error) {
      if (diulang) return false;
      diulang = true; // dekoder TV kadang tersandung sekali, jadi dilanjutkan dari posisi terakhir sebelum dianggap rusak
      el.load();
      el.currentTime = posisi;
      bergerak = t;
    }
    if (el.currentTime !== posisi) [posisi, bergerak] = [el.currentTime, t];
    else if (t - bergerak > MACET) return false;
    if (el.paused) el.play().catch(() => {});
  }
}

async function putar() {
  let kini = null, terakhir = { id: null, indeks: 0 };
  for (;;) {
    const [dataAwal, hariAwal] = [data, data && hariIni()];
    // shortcut: isi berikutnya dimuat saat yang ini masih diputar, jadi TV butuh dua pemutar video sekaligus. Muat bergantian kalau TV-nya hanya punya satu.
    const siap = siapkan(kini, terakhir, []);
    const lancar = kini ? await selesai(kini) : true;
    let baru = await siap;
    const gagalnya = lancar ? [] : [kini.i.id];
    if (data !== dataAwal || (data && hariIni() !== hariAwal) || (baru && gagalnya.includes(baru.i.id))) {
      if (baru && baru.el !== (kini && kini.el)) buang(baru.el);
      baru = await siapkan(kini, terakhir, gagalnya);
    }
    while (baru && !await mulai(baru)) {
      gagalnya.push(baru.i.id);
      if (kini && baru.el === kini.el) kini = null;
      buang(baru.el);
      baru = await siapkan(kini, terakhir, gagalnya);
    }
    if (kini && (!baru || baru.el !== kini.el)) {
      const lama = kini.el;
      if (baru) setTimeout(() => buang(lama), PUDAR + 100); // tetap di bawah sampai isi baru menutupinya
      else buang(lama);
    }
    kini = baru;
    if (kini) terakhir = { id: kini.i.id, indeks: Math.max(0, data.isi.findIndex(i => i.id === kini.i.id)) };
    else {
      $('pesan').textContent = pesan || (!data ? 'Menghubungkan ke server…' : data.isi.some(i => tayang(i, hariIni())) ? 'Isi belum bisa ditampilkan. Mencoba lagi…' : 'Belum ada isi yang tayang.');
      await tunggu(1000);
    }
  }
}

pulihkan();
sinkron();
putar();
