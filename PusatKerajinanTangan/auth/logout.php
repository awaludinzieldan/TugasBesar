<?php
/**
 * Mengakhiri sesi pengguna dan mengarahkan ke halaman login.
 */

require_once __DIR__ . '/cek_sesi.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

session_start();
setFlash('success', 'Anda telah keluar dari sistem.');
redirect('/pages/login.php');
