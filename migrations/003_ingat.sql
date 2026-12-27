-- Aplikasi HP tetap masuk sampai logout. Hanya hash token yang disimpan.
CREATE TABLE ingat (
  token TEXT PRIMARY KEY,
  admin_id INTEGER NOT NULL REFERENCES admins (id) ON DELETE CASCADE,
  dipakai INTEGER NOT NULL
) WITHOUT ROWID;
