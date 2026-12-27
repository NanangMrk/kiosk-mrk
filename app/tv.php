<!doctype html>
<html lang="id">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kiosk MRK</title>
<link rel="stylesheet" href="<?= asset('tv.css') ?>">
<body>
<div id="wadah">
  <div id="cadangan"><h1>Kiosk MRK</h1><p id="pesan">Menyiapkan layar…</p></div>
  <div id="isi"></div>
  <p id="status" hidden>Menghubungkan…</p>
</div>
<script>const versiApp = '<?= versi_app() ?>';</script>
<script src="<?= asset('putar.js') ?>"></script>
<script src="<?= asset('tv.js') ?>"></script>
</body>
</html>
