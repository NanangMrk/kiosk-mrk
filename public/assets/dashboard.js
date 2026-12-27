const MB = 1024 * 1024;

document.addEventListener('click', ev => {
  const tombol = ev.target.closest('button');
  if (tombol?.dataset.buka) {
    const panel = document.getElementById(tombol.dataset.buka), layar = panel.querySelector('iframe');
    panel.showModal();
    if (layar) { // hanya berjalan selama dibuka, supaya HP tidak memutar video diam-diam
      layar.src = layar.dataset.src;
      panel.addEventListener('close', () => { layar.src = 'about:blank'; }, { once: true });
    }
  }
  const lihat = ev.target.closest('a[data-lihat]');
  if (lihat) {
    ev.preventDefault();
    const panel = document.getElementById('lihat'), { sumber, file } = lihat.dataset, video = !sumber && lihat.classList.contains('video');
    const media = document.createElement(sumber ? 'iframe' : video ? 'video' : 'img');
    if (sumber) {
      media.className = sumber;
      media.title = lihat.dataset.lihat;
      media.allow = 'autoplay; encrypted-media; fullscreen';
    } else if (video) Object.assign(media, { controls: true, autoplay: true, playsInline: true, poster: lihat.querySelector('img').src });
    else media.alt = lihat.dataset.lihat;
    media.src = sumber === 'youtube' ? `https://www.youtube.com/embed/${file}?autoplay=1&playsinline=1&rel=0` : sumber ? `https://www.tiktok.com/player/v1/${file}?autoplay=1&rel=0` : lihat.href;
    panel.querySelector('h2').textContent = lihat.dataset.lihat;
    panel.querySelector('div').replaceChildren(media);
    panel.addEventListener('close', () => { if (video) media.pause(); media.remove(); }, { once: true });
    panel.showModal();
  }
  if (tombol && 'tutup' in tombol.dataset) tombol.closest('dialog').close();
  if (tombol?.dataset.tanya && !confirm(tombol.dataset.tanya)) ev.preventDefault();
});

/** Pratinjau isi yang baru diunggah. Diketuk membuka panel yang sama dengan halaman Isi. */
function bingkai({ judul, jenis, file, thumb, sumber = '' }) {
  const a = document.createElement('a'), img = document.createElement('img');
  const gambar = thumb ? `/uploads/${thumb}` : document.querySelector('.tempel').dataset.ikon;
  a.className = `bingkai ${jenis}${thumb ? '' : ' polos'}`;
  a.href = `/uploads/${file}`;
  Object.assign(a.dataset, { lihat: judul, sumber, file });
  a.setAttribute('aria-label', `Lihat ${judul}`);
  a.style.setProperty('--gambar', `url(${gambar})`);
  img.src = gambar;
  img.alt = '';
  a.append(img);
  return a;
}

/** Gambar yang sisi terpanjangnya lebih dari 1920 px dikecilkan di HP; yang tidak bisa dibaca dikirim apa adanya dan ditolak server. */
async function kecilkan(file) {
  if (!file.type.startsWith('image/')) return file;
  const url = URL.createObjectURL(file);
  try {
    const img = new Image();
    img.src = url;
    await img.decode();
    const skala = 1920 / Math.max(img.naturalWidth, img.naturalHeight);
    if (skala >= 1) return file;
    const c = document.createElement('canvas');
    c.width = Math.round(img.naturalWidth * skala);
    c.height = Math.round(img.naturalHeight * skala);
    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    return await new Promise(r => c.toBlob(b => r(b || file), file.type, .9));
  } catch {
    return file;
  } finally {
    URL.revokeObjectURL(url);
  }
}

/** Cloudflare Tunnel menolak kiriman di atas 100 MB, jadi video besar dikirim per 50 MB dan disambung lagi di server. */
async function kirim(file, nama, isian, maju) {
  if (file.size <= 50 * MB) return kirimSatu(file, nama, isian, maju);
  const kunci = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
  let hasil;
  for (let mulai = 0; mulai < file.size; mulai += 50 * MB) {
    const bagian = file.slice(mulai, mulai + 50 * MB);
    hasil = await kirimSatu(bagian, nama, [...isian, ['kunci', kunci], ['mulai', mulai], ['total', file.size]], n => maju((mulai + n * bagian.size) / file.size));
    if (!hasil.ok) break;
  }
  return hasil;
}

function kirimSatu(file, nama, isian, maju) {
  return new Promise(selesai => {
    const x = new XMLHttpRequest(), data = new FormData();
    for (const [k, v] of isian) data.append(k, v);
    data.append('action', 'unggah');
    data.append('file', file, nama);
    x.open('POST', '/dashboard?unggah=1');
    x.upload.onprogress = e => maju(e.loaded / e.total);
    x.onload = () => {
      try { selesai(JSON.parse(x.responseText)); }
      catch { selesai({ ok: false, pesan: x.status === 413 ? 'File terlalu besar untuk server.' : `Server gagal memproses file (kode ${x.status}).` }); }
    };
    x.onerror = () => selesai({ ok: false, pesan: 'Koneksi ke server terputus. Coba lagi.' });
    x.send(data);
  });
}

// Tab Layar: status tiap TV diperbarui tanpa memuat ulang halaman
if (document.querySelector('[data-status]')) (async () => {
  for (;;) {
    await new Promise(r => setTimeout(r, 2000));
    if (document.hidden) continue;
    const teks = await fetch(location.href, { signal: AbortSignal.timeout?.(8000) }).then(r => r.ok ? r.text() : null).catch(() => null);
    const baru = teks && new DOMParser().parseFromString(teks, 'text/html');
    document.querySelectorAll('[data-status]').forEach(el => {
      const b = baru && baru.querySelector(`[data-status="${el.dataset.status}"]`);
      const isi = b ? b.innerHTML : !baru && el.dataset.status === 'layanan' ? '<div class="kartu peringatan">Server tidak menjawab, status di bawah mungkin sudah lama. Mencoba lagi…</div>' : el.innerHTML;
      if (isi !== el.innerHTML) el.innerHTML = isi;
    });
  }
})();

// Tambah TV: jaringan terus dicari selama panel terbuka, ketuk TV untuk langsung menambahkan
if (document.getElementById('pindai')) {
  const ket = document.getElementById('pindai'), hasil = document.getElementById('hasil-pindai');
  const panel = hasil.closest('dialog'), f = hasil.closest('form');
  const ada = JSON.parse(hasil.dataset.ada), temuan = new Map();
  let tampil = '', berjalan = false;
  const tulis = (tag, teks, induk) => {
    const el = induk.appendChild(document.createElement(tag));
    el.textContent = teks;
    return el;
  };
  const gambar = () => {
    const daftar = [...temuan.values()].map(t => t.tv), isi = JSON.stringify(daftar);
    if (isi === tampil) return; // tombol tidak dibuat ulang kalau tidak berubah, supaya ketukan tidak meleset
    tampil = isi;
    hasil.replaceChildren();
    for (const tv of daftar) {
      const b = tulis('button', '', hasil), nama = tulis('span', tv.nama, b), sudah = ada.includes(tv.ip);
      b.type = 'button';
      b.className = 'temuan';
      b.disabled = sudah || !tv.siap;
      tulis('small', tv.siap ? tv.ip : tv.ip + ' · Debugging belum menyala', nama);
      tulis('b', sudah ? 'Sudah ada' : tv.siap ? 'Tambah' : 'Belum siap', b);
      b.onclick = () => {
        f.nama.value ||= tv.nama;
        f.ip.value = tv.ip;
        f.requestSubmit(f.querySelector('[value=tv_simpan]'));
      };
    }
  };
  const cari = async () => {
    if (berjalan) return;
    berjalan = true;
    ket.textContent = 'Mencari…';
    while (panel.open) {
      const daftar = await fetch('/dashboard?pindai=1').then(r => r.json()).catch(() => null);
      if (daftar) {
        // TV yang sekali tidak menjawab belum tentu mati, jadi baru dihapus setelah tiga kali.
        for (const [ip, t] of temuan) if (++t.luput > 2) temuan.delete(ip);
        for (const tv of daftar) temuan.set(tv.ip, { tv, luput: 0 });
        gambar();
      }
      ket.textContent = !daftar ? 'Server tidak menjawab' : temuan.size ? 'Mencari terus…' : 'Belum ada TV, mencari terus…';
      await new Promise(r => setTimeout(r, 1000));
    }
    berjalan = false;
  };
  document.querySelector('[data-buka="tv-0"]').addEventListener('click', () => setTimeout(cari)); // panel dibuka oleh pendengar di document, sesudah yang ini
}

const form = document.getElementById('unggah');
if (form) {
  const input = form.querySelector('[type=file]');
  let berjalan = false;
  window.addEventListener('beforeunload', e => { if (berjalan) e.preventDefault(); });
  form.addEventListener('submit', async ev => {
    ev.preventDefault();
    const tombol = form.querySelector('.tempel button'), kolom = form.elements.link;
    if (!kolom.value.trim()) return kolom.focus();
    const data = new FormData(form), li = document.createElement('li'), nama = document.createElement('strong'), ket = document.createElement('span');
    data.append('action', 'link');
    li.className = 'kartu tumpuk';
    nama.textContent = kolom.value.trim();
    ket.textContent = 'Memeriksa link…';
    ket.setAttribute('role', 'status');
    li.append(nama, ket);
    document.getElementById('antrean').append(li);
    li.scrollIntoView({ block: 'nearest' });
    tombol.disabled = true;
    const hasil = await fetch('/dashboard?unggah=1', { method: 'POST', body: data }).then(r => r.json())
      .catch(() => ({ ok: false, pesan: 'Koneksi ke server terputus. Coba lagi.' }));
    tombol.disabled = false;
    ket.textContent = hasil.ok ? 'Tersimpan dan langsung aktif.' : hasil.pesan;
    if (!hasil.ok) return li.classList.add('buruk');
    kolom.value = '';
    nama.textContent = hasil.isi.judul;
    ket.className = 'status baik';
    li.prepend(bingkai(hasil.isi));
    li.scrollIntoView({ block: 'nearest' });
  });
  input.addEventListener('change', async () => {
    const antrean = [...input.files].map(file => {
      const li = document.createElement('li'), nama = document.createElement('strong'), bar = document.createElement('progress'), ket = document.createElement('span');
      li.className = 'kartu tumpuk';
      nama.textContent = file.name;
      bar.max = 1;
      bar.value = 0;
      bar.setAttribute('aria-label', `Kemajuan ${file.name}`);
      ket.textContent = 'Menunggu';
      ket.setAttribute('role', 'status');
      li.append(nama, bar, ket);
      document.getElementById('antrean').append(li);
      return { file, li, bar, ket };
    });
    const isian = new FormData(form); // pilihan TV saat file dipilih berlaku untuk semua file ini
    input.disabled = berjalan = true;
    for (const { file, li, bar, ket } of antrean) {
      li.scrollIntoView({ block: 'nearest' });
      const siap = await kecilkan(file);
      const batas = file.type.startsWith('image/') ? 10 : 200;
      const hasil = siap.size > batas * MB
        ? { ok: false, pesan: `File ini ${Math.ceil(siap.size / MB)} MB. Batasnya ${batas} MB.` }
        : await kirim(siap, file.name, isian, n => {
          bar.value = n;
          ket.textContent = n < 1 ? `Mengunggah ${Math.floor(n * 100)}%` : 'Memeriksa file…';
        });
      ket.textContent = hasil.ok ? 'Tersimpan dan langsung aktif.' : hasil.pesan;
      bar.remove();
      if (hasil.ok) {
        ket.className = 'status baik';
        li.prepend(bingkai(hasil.isi));
        li.scrollIntoView({ block: 'nearest' });
      } else li.classList.add('buruk');
    }
    input.disabled = berjalan = false;
    input.value = '';
  });
}
