<?php
// Membuat akun admin, atau mengganti password akun yang sudah ada.
// Pakai: php scripts/admin.php [username]
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/db.php';

$user = trim($argv[1] ?? '');
if ($user === '') {
    echo 'Username: ';
    $user = trim((string) fgets(STDIN));
}
if ($user === '') {
    fwrite(STDERR, "Username wajib diisi.\n");
    exit(1);
}
$tty = stream_isatty(STDIN);
$tanya = function (string $teks) use ($tty): string {
    echo $teks;
    if ($tty) system('stty -echo');
    $v = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) system('stty echo');
    echo "\n";
    return $v;
};
$pass = $tanya('Password (minimal 8 karakter, tidak terlihat saat diketik): ');
if (strlen($pass) < 8) {
    fwrite(STDERR, "Password terlalu pendek.\n");
    exit(1);
}
if ($tty && $tanya('Ulangi password: ') !== $pass) {
    fwrite(STDERR, "Ulangan password tidak sama.\n");
    exit(1);
}
q('INSERT INTO admins (username, password_hash) VALUES (?, ?)
   ON CONFLICT (username) DO UPDATE SET password_hash = excluded.password_hash', [$user, password_hash($pass, PASSWORD_DEFAULT)]);
echo "Akun \"$user\" siap dipakai.\n";
