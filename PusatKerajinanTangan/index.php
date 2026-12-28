<?php
/**
 * Titik masuk utama aplikasi: arahkan sesuai peran pengguna jika sudah login, atau ke halaman login.
 */

require_once __DIR__ . '/auth/cek_sesi.php';

if (penggunaAktif() !== null) {
    if (adalahPerajin()) {
        redirect('/pages/portal_perajin.php');
    }
    redirect('/pages/dashboard.php');
}

redirect('/pages/login.php');
