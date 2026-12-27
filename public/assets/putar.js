// Pemilihan isi, dipisah dari tv.js supaya bisa dites dengan node.

/** 'YYYY-MM-DD' pada waktu server (milidetik) dan zona waktu pengaturan. */
const tanggal = (ms, tz) => new Date(ms + tz * 36e5).toISOString().slice(0, 10);

const tayang = (i, hari) => (!i.mulai || hari >= i.mulai) && (!i.selesai || hari <= i.selesai);

/**
 * Isi setelah yang terakhir tampil, memutar ke awal; bisa isi yang sama kalau tidak ada yang lain.
 * terakhir: { id, indeks }. Indeks dipakai kalau isinya sudah dihapus, supaya urutan tidak kembali ke awal.
 */
function berikutnya(isi, hari, terakhir, gagal) {
  const ada = isi.findIndex(i => i.id === terakhir.id);
  const awal = ada < 0 ? terakhir.indeks : ada + 1;
  for (let k = 0; k < isi.length; k++) {
    const i = isi[(awal + k) % isi.length];
    if (tayang(i, hari) && !gagal.includes(i.id)) return i;
  }
  return null;
}

if (typeof module !== 'undefined') module.exports = { tanggal, tayang, berikutnya };
