const $ = id => document.getElementById(id);
const slug = decodeURIComponent(location.pathname.split('/')[2]);
// Pratinjau di dashboard: tampil tegak dan tidak dihitung sebagai TV tersambung.
const pratinjau = new URLSearchParams(location.search).has('pratinjau');
const kunci = 'kiosk:' + slug;
const dibuka = Date.now();
const MACET = 10000, PUDAR = 600;
const tunggu = ms => new Promise(r => setTimeout(r, ms));
const lamaMacet = i => i.sumber ? 40000 : MACET; // internet lebih lambat, dan iklan YouTube menghentikan hitungan waktu
const batas = (janji, ms) => Promise.race([janji, tunggu(ms).then(() => { throw new Error('waktu habis'); })]);

// Pemutar link yang sedang tidak tampil. Dipakai lagi pada giliran berikutnya, karena TikTok menolak pemutar yang terlalu sering dimuat.
// shortcut: hanya 2 yang disimpan supaya memori TV cukup. Naikkan kalau ada lebih dari 3 link TikTok dan sebagian mulai dilewati.
const gudang = new Map(), SIMPAN = 2;
const tunda = new Map(), TUNDA = 60000; // link yang gagal baru dicoba lagi setelah satu menit
let lapis = 0;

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
  for (const [id, el] of gudang) if (!data.isi.some(i => i.id === id)) { el.remove(); gudang.delete(id); }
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

/** Pemutar resmi YouTube atau TikTok dalam iframe, dengan sifat seperti elemen video supaya pemutar di bawah memperlakukannya sama. */
function pemutarLink({ id, sumber, file }) {
  const el = document.createElement('iframe'), youtube = sumber === 'youtube', asal = `https://www.${sumber}.com`;
  const kirim = pesan => el.contentWindow && el.contentWindow.postMessage(youtube ? JSON.stringify({ id: 1, channel: 'widget', ...pesan }) : { 'x-tiktok-player': true, ...pesan }, asal);
  const suruh = (yt, tt, nilai) => kirim(youtube ? { event: 'command', func: yt, args: nilai === undefined ? [] : [nilai, true] } : { type: tt, value: nilai });
  let keadaan = -1, posisi = 0, siap = false, menunggu = []; // keadaan: 0 selesai, 1 diputar, 2 dijeda, 3 memuat; sama di keduanya
  Object.defineProperties(el, {
    ended: { get: () => keadaan === 0 },
    paused: { get: () => keadaan === 2 },
    currentTime: { get: () => posisi, set: t => { posisi = t; keadaan = 3; suruh('seekTo', 'seekTo', t); } },
  });
  el.isiId = id;
  el.pause = () => suruh('pauseVideo', 'pause');
  el.play = () => {
    keadaan = 3;
    suruh('playVideo', 'play');
    return new Promise(r => menunggu.push(r));
  };
  el.terima = d => {
    const info = d.info || {}, nilai = d.value || {};
    if (d.event === 'onError' || d.type === 'onPlayerError') {
      el.error = youtube ? d.info : nilai.errorCode;
      el.dispatchEvent(new Event('error'));
      return;
    }
    const waktu = youtube ? info.currentTime : nilai.currentTime, baru = youtube ? info.playerState : d.type === 'onStateChange' ? d.value : undefined;
    if (typeof waktu === 'number') posisi = waktu;
    if (typeof baru !== 'number') return;
    keadaan = baru;
    if (baru !== 1) return;
    // YouTube menyalakan subtitle sendiri untuk video tanpa suara, dan perintah mematikannya baru berlaku saat video diputar.
    if (youtube) kirim({ event: 'command', func: 'unloadModule', args: ['captions'] });
    if (!siap) { // TikTok baru memuat videonya setelah diputar, jadi diputar sekejap di balik layar lalu dijeda
      siap = true;
      el.pause();
      el.dispatchEvent(new Event('canplay'));
    } else menunggu = menunggu.filter(r => r());
  };
  el.addEventListener('load', () => {
    if (!youtube) return;
    kirim({ event: 'listening' });
    kirim({ event: 'command', func: 'addEventListener', args: ['onError'] });
  });
  el.allow = 'autoplay; encrypted-media';
  el.src = youtube
    ? `${asal}/embed/${file}?autoplay=1&mute=1&controls=0&disablekb=1&fs=0&iv_load_policy=3&playsinline=1&rel=0&enablejsapi=1&origin=${encodeURIComponent(location.origin)}`
    : `${asal}/player/v1/${file}?autoplay=1&force_muted=1&controls=0&rel=0`;
  return el;
}
addEventListener('message', e => {
  const el = [...document.querySelectorAll('iframe')].find(f => f.contentWindow === e.source);
  if (!el) return;
  try {
    const d = typeof e.data === 'string' ? JSON.parse(e.data) : e.data;
    if (d) el.terima(d);
  } catch { /* pesan lain dari halaman itu, bukan untuk kita */ }
});

function buang(el) {
  if (el.tagName === 'IFRAME' && !el.error && data.isi.some(i => i.id === el.isiId)) {
    el.pause();
    el.classList.remove('tampil');
    gudang.set(el.isiId, el);
    if (gudang.size > SIMPAN) {
      const [id, lama] = gudang.entries().next().value;
      gudang.delete(id);
      lama.remove();
    }
    return;
  }
  if (el.error && el.isiId) {
    console.warn('Link gagal diputar', el.isiId, el.error);
    tunda.set(el.isiId, Date.now() + (el.error === 2005 ? 15 : 1) * TUNDA); // 2005: TikTok menolak karena terlalu sering dimuat, dan mencoba terus memperpanjangnya
  }
  if (el.tagName === 'VIDEO') { // melepas pemutar video TV, jumlahnya terbatas
    el.pause();
    el.removeAttribute('src');
    el.load();
  }
  el.remove();
}

/** Memuat satu isi di balik layar; null kalau gagal. */
async function muat(i) {
  if (Date.now() < (tunda.get(i.id) || 0)) return null;
  if (gudang.has(i.id)) {
    const lama = gudang.get(i.id);
    gudang.delete(i.id);
    return lama;
  }
  if (i.sumber) try { // saat internet putus, link langsung dilewati tanpa menahan isi lain
    await batas(fetch(`https://www.${i.sumber}.com/favicon.ico`, { mode: 'no-cors', cache: 'no-store' }), 8000);
  } catch {
    tunda.set(i.id, Date.now() + TUNDA);
    return null;
  }
  const el = i.sumber ? pemutarLink(i) : document.createElement(i.jenis === 'video' ? 'video' : 'img');
  const siap = new Promise((ya, tidak) => {
    el.addEventListener(i.jenis === 'video' ? 'canplay' : 'load', ya, { once: true });
    el.addEventListener('error', tidak, { once: true });
  });
  if (i.jenis === 'video' && !i.sumber) {
    el.muted = el.playsInline = true;
    el.preload = 'metadata'; // 'auto' menyalakan dekoder yang lalu macet di sebagian TV kalau videonya lama menunggu giliran
  } else if (!i.sumber) el.alt = '';
  if (!i.sumber) el.src = '/uploads/' + i.file;
  $('isi').append(el);
  try {
    await batas(siap, i.sumber ? 20000 : MACET);
    if (i.jenis === 'gambar' && el.decode) await batas(el.decode(), MACET);
    return el;
  } catch {
    if (i.sumber) el.error = el.error || 'macet';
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
    if (el.ended || (i.sumber && el.currentTime)) el.currentTime = 0;
    try { await batas(el.play(), lamaMacet(i)); } catch {
      if (i.sumber) el.error = 'macet';
      return false;
    }
  }
  el.style.zIndex = ++lapis; // pemutar yang dipakai lagi tidak boleh dipindah di DOM, karena iframe akan dimuat ulang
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
      el.play().catch(() => {}); // TikTok tidak mulai lagi hanya dengan kembali ke awal
    }
    if (el.error) {
      if (diulang || i.sumber) return false;
      diulang = true; // dekoder TV kadang tersandung sekali, jadi dilanjutkan dari posisi terakhir sebelum dianggap rusak
      el.load();
      el.currentTime = posisi;
      bergerak = t;
    }
    if (el.currentTime !== posisi) [posisi, bergerak] = [el.currentTime, t];
    else if (t - bergerak > lamaMacet(i)) {
      if (i.sumber) el.error = 'macet';
      return false;
    }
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
