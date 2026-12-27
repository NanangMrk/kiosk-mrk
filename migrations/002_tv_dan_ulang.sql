ALTER TABLE isi ADD COLUMN ulang INTEGER NOT NULL DEFAULT 1;    -- video diputar berapa kali berturut-turut
ALTER TABLE isi ADD COLUMN semua_tv INTEGER NOT NULL DEFAULT 1; -- 0 = hanya TV di isi_tv

CREATE TABLE isi_tv (
  isi_id INTEGER NOT NULL REFERENCES isi (id) ON DELETE CASCADE,
  tv_id INTEGER NOT NULL REFERENCES tv (id) ON DELETE CASCADE,
  PRIMARY KEY (isi_id, tv_id)
) WITHOUT ROWID;
