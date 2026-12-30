<?php
declare(strict_types=1);

// Konfigurasi koneksi database XAMPP (sedongkidul_20201008_1145.sql)
const DB_HOST = 'localhost';
const DB_NAME = 'sedongkidul';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

const APP_TITLE = 'SIDESA Data Penduduk';
const APP_SUBTITLE = 'Pengolahan, Sortir, Rekap & Ekspor Data';
const DEFAULT_DESA_ID = '32.09.09.2002';

function getDB(): PDO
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

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Koneksi Database Gagal</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;padding:40px}'
            . '.box{max-width:600px;margin:auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:24px}</style>'
            . '</head><body><div class="box"><h2>Koneksi Database Gagal</h2>'
            . '<p>Pastikan MySQL di XAMPP sudah berjalan dan database <strong>' . htmlspecialchars(DB_NAME) . '</strong> sudah diimpor dari file <code>sedongkidul_20201008_1145.sql</code>.</p>'
            . '<p style="color:#b91c1c;font-size:13px">' . htmlspecialchars($e->getMessage()) . '</p>'
            . '</div></body></html>';
        exit;
    }

    return $pdo;
}
