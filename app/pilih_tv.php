<?php
// Daftar TV di alamat utama, juga dipakai saat alamat TV tidak dikenal. $tvs dan $judul diisi public/index.php.
?>
<!doctype html>
<html lang="id" class="pilih-tv">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kiosk MRK</title>
<link rel="stylesheet" href="<?= asset('tv.css') ?>">
<body>
<div id="wadah"><div id="cadangan">
  <h1>Kiosk MRK</h1>
  <p><?= e($judul) ?></p>
  <?php foreach ($tvs as $t): ?><p><a href="/tv/<?= e($t['slug']) ?>"><?= e($t['nama']) ?></a></p><?php endforeach ?>
  <p><a href="/dashboard">Buka dashboard</a></p>
</div></div>
</body>
</html>
