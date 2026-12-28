<?php
/**
 * Konfigurasi koneksi PDO MySQL & konstanta dasar aplikasi.
 */

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'RumahKriya');
define('APP_SHORT_NAME', 'RumahKriya');

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'db_kerajinan_tangan');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

if (!defined('BASE_URL')) {
    $appRootFs = str_replace('\\', '/', realpath(dirname(__DIR__)));
    $docRootFs = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])) : '';

    if ($docRootFs && stripos($appRootFs, $docRootFs) === 0) {
        $rel = substr($appRootFs, strlen($docRootFs));
        $baseUrl = rtrim($rel, '/');
    } else {
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $baseUrl = preg_replace('#/(pages|auth|includes|config)$#', '', rtrim($scriptDir, '/'));
    }

    define('BASE_URL', $baseUrl === '/' ? '' : $baseUrl);
}

function getKoneksi(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Koneksi Basis Data Gagal</title>'
            . '<style>body{font-family:sans-serif;background:#FAF9F6;color:#2C2C2C;padding:40px;max-width:600px;margin:auto;}'
            . '.box{background:#fff;border:1px solid #E5E5E0;border-radius:8px;padding:24px;}'
            . 'h1{font-size:18px;margin-top:0;color:#9B2C2C;}code{background:#F4F4F2;padding:2px 6px;border-radius:4px;}</style></head>'
            . '<body><div class="box"><h1>Koneksi ke Basis Data Gagal</h1>'
            . '<p>Aplikasi tidak dapat terhubung ke MySQL (<code>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</code>).</p>'
            . '<p>Pastikan layanan MySQL aktif dan file <code>database.sql</code> sudah diimpor.</p>'
            . '</div></body></html>';
        exit;
    }
}
