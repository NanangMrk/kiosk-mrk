CREATE TABLE meta (key TEXT PRIMARY KEY, value INTEGER NOT NULL);
INSERT INTO meta VALUES ('data_version', 1);

CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL); -- JSON; saat ini hanya zona waktu

CREATE TABLE admins (
  id INTEGER PRIMARY KEY,
  username TEXT NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE login_fails (ip TEXT NOT NULL, at INTEGER NOT NULL);

CREATE TABLE isi (
  id INTEGER PRIMARY KEY,
  judul TEXT NOT NULL,
  jenis TEXT NOT NULL CHECK (jenis IN ('gambar', 'video')),
  file TEXT NOT NULL UNIQUE,
  thumb TEXT,
  durasi INTEGER NOT NULL DEFAULT 10, -- detik; untuk video diisi dari ffprobe
  mulai TEXT,   -- 'YYYY-MM-DD', NULL = tanpa batas
  selesai TEXT, -- 'YYYY-MM-DD', ikut tayang
  urutan INTEGER NOT NULL,
  is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE tv (
  id INTEGER PRIMARY KEY,
  nama TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  posisi INTEGER NOT NULL DEFAULT 0 CHECK (posisi IN (0, 90, 270)),
  ip TEXT UNIQUE,  -- NULL = tidak dibuka otomatis
  alamat TEXT,     -- alamat layar yang dibuka lewat adb
  minta TEXT,      -- perintah dari dashboard: 'buka'
  terlihat INTEGER -- waktu unix terakhir mengecek versi
);
