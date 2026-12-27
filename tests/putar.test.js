// Jalankan: node tests/putar.test.js
const assert = require('assert');
const { tanggal, tayang, berikutnya } = require('../public/assets/putar.js');

assert.equal(tanggal(Date.UTC(2026, 11, 26, 16, 59), 7), '2026-12-26');
assert.equal(tanggal(Date.UTC(2026, 11, 26, 17, 0), 7), '2026-12-27');
assert.equal(tanggal(Date.UTC(2026, 11, 26, 15, 0), 9), '2026-12-27');

const H = '2026-12-27';
assert(tayang({ mulai: null, selesai: null }, H));
assert(tayang({ mulai: H, selesai: H }, H), 'kedua tanggal ikut tayang');
assert(!tayang({ mulai: '2026-12-28', selesai: null }, H));
assert(!tayang({ mulai: null, selesai: '2026-12-26' }, H));

const isi = [{ id: 7 }, { id: 3 }, { id: 9, mulai: '2027-01-01' }, { id: 4 }];
const id = (id, indeks, gagal = [], hari = H, daftar = isi) => { const i = berikutnya(daftar, hari, { id, indeks }, gagal); return i && i.id; };
assert.equal(id(null, 0), 7, 'mulai dari awal');
assert.equal(id(7, 0), 3);
assert.equal(id(3, 1), 4, 'yang belum mulai dilewati');
assert.equal(id(3, 1, [], '2027-01-01'), 9, 'ikut tayang setelah tanggalnya tiba');
assert.equal(id(4, 3), 7, 'kembali ke awal');
assert.equal(id(7, 0, [3]), 4, 'yang gagal dilewati');
assert.equal(id(7, 0, [3, 4]), 7, 'tinggal dirinya sendiri');
assert.equal(id(7, 0, [3, 4, 7]), null, 'semua gagal');
assert.equal(id(99, 1), 3, 'isi terakhir dihapus: lanjut dari tempatnya');
assert.equal(id(99, 4), 7, 'isi paling akhir dihapus');
assert.equal(id(null, 0, [], H, []), null, 'daftar kosong');
assert.equal(id(5, 0, [], H, [{ id: 5 }]), 5, 'satu isi');
console.log('putar OK');
