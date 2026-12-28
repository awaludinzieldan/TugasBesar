<?php
/**
 * Pemroses autentikasi login menggunakan PDO prepared statement dan password_verify.
 */

require_once __DIR__ . '/cek_sesi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/login.php');
}

if (!verifikasiCsrf()) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.');
    redirect('/pages/login.php');
}

$namaPengguna = trim((string) ($_POST['nama_pengguna'] ?? ''));
$kataSandi    = (string) ($_POST['kata_sandi'] ?? '');

try {
    $pdo = getKoneksi();
    $hasil = prosesLoginPengguna($pdo, $namaPengguna, $kataSandi);

    if (!$hasil['ok']) {
        $_SESSION['old_login_user'] = $namaPengguna;
        setFlash($hasil['tipe'], $hasil['pesan']);
        redirect('/pages/login.php');
    }

    $user = $hasil['user'];
    unset($_SESSION['old_login_user']);
    @session_regenerate_id(false);
    $_SESSION['pengguna'] = [
        'id_pengguna'   => $user['id_pengguna'],
        'nama_pengguna' => $user['nama_pengguna'],
        'peran_akses'   => $user['peran_akses'],
        'id_perajin'    => $user['id_perajin'] ?? null,
    ];

    setFlash('success', $hasil['pesan']);
    redirect($user['peran_akses'] === 'Perajin' ? '/pages/portal_perajin.php' : '/pages/dashboard.php');
} catch (PDOException $e) {
    $sqlState = $e->getCode();
    if ($sqlState === '42S02') {
        setFlash('danger', 'Tabel pengguna belum ada di basis data. Silakan impor file database.sql terlebih dahulu.');
    } else {
        setFlash('danger', 'Gagal memverifikasi akun di basis data (' . $sqlState . '). Pastikan database.sql sudah diimpor.');
    }
    redirect('/pages/login.php');
}
