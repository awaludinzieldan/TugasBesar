<?php
/**
 * Middleware pemeriksaan sesi login dan hak akses peran pengguna.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.use_only_cookies', '1');
    session_start();
}

function penggunaAktif(): ?array
{
    return $_SESSION['pengguna'] ?? null;
}

function adalahPengelola(): bool
{
    $user = penggunaAktif();
    return $user !== null && ($user['peran_akses'] ?? '') === 'Pengelola Pusat';
}

function adalahStaf(): bool
{
    $user = penggunaAktif();
    return $user !== null && ($user['peran_akses'] ?? '') === 'Staf Operasional';
}

function adalahPerajin(): bool
{
    $user = penggunaAktif();
    return $user !== null && ($user['peran_akses'] ?? '') === 'Perajin';
}

function wajibLogin(): array
{
    $user = penggunaAktif();
    if ($user === null) {
        setFlash('warning', 'Silakan masuk terlebih dahulu untuk mengakses halaman internal.');
        redirect('/pages/login.php');
    }
    return $user;
}

function wajibPeran(array $peranDiizinkan): array
{
    $user = wajibLogin();
    if (!in_array($user['peran_akses'], $peranDiizinkan, true)) {
        setFlash('danger', 'Akses ditolak. Halaman ini khusus untuk ' . implode(' / ', $peranDiizinkan) . '.');
        if (($user['peran_akses'] ?? '') === 'Perajin') {
            redirect('/pages/portal_perajin.php');
        }
        redirect('/pages/dashboard.php');
    }
    return $user;
}
