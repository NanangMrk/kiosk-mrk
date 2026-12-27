<?php
define('DATA_DIR', getenv('KIOSK_DATA') ?: dirname(__DIR__) . '/data');

const DEFAULTS = ['tz' => 7];

function db(): PDO
{
    static $db;
    if ($db) return $db;
    if (!is_dir(DATA_DIR . '/uploads')) mkdir(DATA_DIR . '/uploads', 0770, true);
    $pdo = new PDO('sqlite:' . DATA_DIR . '/kiosk.db', null, null, [
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    migrate($pdo);
    return $db = $pdo;
}

/** Menjalankan migrations/NNN_*.sql yang belum dipakai; nomor terakhir disimpan di PRAGMA user_version. */
function migrate(PDO $pdo): void
{
    $files = glob(dirname(__DIR__) . '/migrations/*.sql');
    $version = fn() => (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version() >= count($files)) return;

    if ($version() > 0) {
        $backup = DATA_DIR . '/backup-v' . $version() . '-' . date('Ymd-His') . '-' . uniqid() . '.db';
        $pdo->exec('VACUUM INTO ' . $pdo->quote($backup));
    }
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        // Dibaca ulang setelah terkunci: permintaan lain mungkin sudah memigrasi.
        foreach (array_slice($files, $version(), null, true) as $i => $file) {
            $pdo->exec(file_get_contents($file));
            $pdo->exec('PRAGMA user_version = ' . ($i + 1));
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function settings(): array
{
    $rows = q('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_replace_recursive(DEFAULTS, array_map(fn($v) => json_decode($v, true), $rows));
}

function data_version(): int
{
    return (int) q("SELECT value FROM meta WHERE key = 'data_version'")->fetchColumn();
}

function ada_akun(): bool
{
    return (bool) q('SELECT COUNT(*) FROM admins')->fetchColumn();
}

function semua_isi(): array
{
    $tv = q('SELECT isi_id, tv_id FROM isi_tv')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
    return array_map(fn($i) => $i + ['tv' => $tv[$i['id']] ?? []], q('SELECT * FROM isi ORDER BY urutan, id')->fetchAll());
}

function semua_tv(): array
{
    return q('SELECT * FROM tv ORDER BY nama COLLATE NOCASE, id')->fetchAll();
}

function cari_tv(string $slug): array|false
{
    return q('SELECT * FROM tv WHERE slug = ?', [$slug])->fetch();
}

function tersambung(array $tv): bool
{
    return $tv['terlihat'] !== null && $tv['terlihat'] >= time() - 15;
}

/** Tanggal hari ini menurut zona waktu pengaturan. */
function hari_ini(): string
{
    return gmdate('Y-m-d', time() + settings()['tz'] * 3600);
}

function status_isi(array $i, string $hariIni): string
{
    return match (true) {
        !$i['is_active'] => 'Mati',
        $i['mulai'] !== null && $hariIni < $i['mulai'] => 'Belum mulai',
        $i['selesai'] !== null && $hariIni > $i['selesai'] => 'Selesai',
        !$i['semua_tv'] && !$i['tv'] => 'Belum ada TV', // semua TV pilihannya sudah dihapus
        default => 'Tayang',
    };
}
