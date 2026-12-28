<?php
/**
 * Halaman masuk internal untuk Pengelola Pusat dan Staf Operasional.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';

if (penggunaAktif() !== null) {
    header('Location: ' . (adalahPerajin() ? 'portal_perajin.php' : 'dashboard.php'));
    exit;
}

$peringatanDb = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? 'login';

    if (!verifikasiCsrf()) {
        setFlash('danger', 'Sesi formulir tidak valid atau cookie browser terblokir. Silakan muat ulang halaman dan coba lagi.');
        header('Location: login.php');
        exit;
    }

    if ($aksi === 'reset_demo') {
        try {
            resetAkunBawaan(getKoneksi());
            setFlash('success', 'Akun bawaan berhasil dipulihkan. Silakan masuk dengan pengelola / pengelola123 atau staf / staf123.');
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal memulihkan akun bawaan (' . $e->getCode() . '). Pastikan database.sql sudah diimpor.');
        }
        header('Location: login.php');
        exit;
    }

    $namaPengguna = trim((string) ($_POST['nama_pengguna'] ?? ''));
    $kataSandi    = (string) ($_POST['kata_sandi'] ?? '');

    try {
        $pdo = getKoneksi();
        $hasil = prosesLoginPengguna($pdo, $namaPengguna, $kataSandi);

        if (!$hasil['ok']) {
            $_SESSION['old_login_user'] = $namaPengguna;
            setFlash($hasil['tipe'], $hasil['pesan']);
            header('Location: login.php');
            exit;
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
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $tujuan = ($user['peran_akses'] === 'Perajin') ? 'portal_perajin.php' : 'dashboard.php';
        header('Location: ' . $tujuan);
        exit;
    } catch (PDOException $e) {
        $sqlState = $e->getCode();
        if ($sqlState === '42S02') {
            setFlash('danger', 'Tabel pengguna belum ada di basis data. Silakan impor file database.sql terlebih dahulu.');
        } else {
            setFlash('danger', 'Gagal memverifikasi akun di basis data (' . $sqlState . '). Pastikan database.sql sudah diimpor.');
        }
        header('Location: login.php');
        exit;
    }
}

try {
    pastikanAkunBawaan(getKoneksi());
} catch (PDOException $e) {
    if ($e->getCode() === '42S02') {
        $peringatanDb = 'Tabel "pengguna" belum tersedia di basis data. Silakan impor file database.sql melalui phpMyAdmin terlebih dahulu.';
    } else {
        $peringatanDb = 'Basis data belum siap (' . $e->getCode() . '). Pastikan layanan MySQL aktif dan database.sql sudah diimpor.';
    }
}

$oldUsername = (string) ($_SESSION['old_login_user'] ?? '');
unset($_SESSION['old_login_user']);

$flash = ambilFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk Sistem — <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body class="login-page">
  <div class="auth-split">
    <div class="auth-visual">
      <img src="<?= e(BASE_URL) ?>/assets/img/gallery-hero.jpg" alt="Suasana galeri kerajinan tangan RumahKriya">
      <div class="auth-visual-caption">
        <strong><?= e(APP_NAME) ?> — Galeri UMKM</strong>
        <span>Pencatatan katalog kriya lokal, perajin mitra, stok barang masuk, dan kasir galeri.</span>
      </div>
    </div>

    <div class="login-card">
    <div class="login-header">
      <div class="login-kicker">Sistem Internal Galeri UMKM</div>
      <h1 class="login-title"><?= e(APP_NAME) ?></h1>
      <p class="login-subtitle">Masuk menggunakan akun Pengelola Pusat atau Staf Operasional.</p>
    </div>

    <?php if (session_status() !== PHP_SESSION_ACTIVE): ?>
      <div class="alert alert-danger" role="alert">
        <span>Sesi PHP tidak aktif. Periksa pengaturan <code>session.save_path</code> di XAMPP Anda.</span>
      </div>
    <?php endif; ?>

    <?php if ($peringatanDb !== null): ?>
      <div class="alert alert-danger" role="alert">
        <span><?= e($peringatanDb) ?></span>
      </div>
    <?php endif; ?>

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['tipe']) ?>" role="alert">
        <span><?= e($flash['pesan']) ?></span>
      </div>
    <?php endif; ?>

    <form action="" method="post" autocomplete="off">
      <?= csrfInput() ?>
      <input type="hidden" name="aksi" value="login">

      <div class="form-group">
        <label class="form-label" for="nama_pengguna">Nama Pengguna</label>
        <input
          type="text"
          id="nama_pengguna"
          name="nama_pengguna"
          class="form-control"
          placeholder="Contoh: pengelola atau staf"
          value="<?= e($oldUsername) ?>"
          required
          autofocus
        >
      </div>

      <div class="form-group">
        <label class="form-label" for="kata_sandi">Kata Sandi</label>
        <div class="password-field">
          <input
            type="password"
            id="kata_sandi"
            name="kata_sandi"
            class="form-control"
            placeholder="Masukkan kata sandi"
            required
          >
          <button
            type="button"
            class="password-toggle"
            data-toggle-password="kata_sandi"
            aria-label="Tampilkan kata sandi"
            title="Lihat kata sandi"
          >
            <svg class="icon-eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"></path>
              <circle cx="12" cy="12" r="3"></circle>
            </svg>
            <svg class="icon-eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
              <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
              <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
              <line x1="1" y1="1" x2="23" y2="23"></line>
            </svg>
          </button>
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary" style="width: 100%;">Masuk ke Aplikasi</button>
      </div>
    </form>

    <div style="margin-top: 14px; text-align: center; font-size: 13px; color: var(--text-muted);">
      Belum punya akun?
      <a href="<?= e(BASE_URL) ?>/pages/daftar.php" style="font-weight: 600;">Buat Akun Baru</a>
    </div>

    <div class="login-demo-box">
      <strong>Akun Bawaan (Data Awal):</strong><br>
      Pengelola Pusat: <code>pengelola</code> / <code>pengelola123</code><br>
      Staf Operasional: <code>staf</code> / <code>staf123</code><br>
      Perajin Mitra: <code>perajin</code> / <code>perajin123</code>

      <form action="" method="post" style="margin-top: 10px;">
        <?= csrfInput() ?>
        <input type="hidden" name="aksi" value="reset_demo">
        <button type="submit" class="btn btn-secondary btn-sm" style="width: 100%;">
          Pulihkan / Reset Akun Bawaan di Basis Data
        </button>
      </form>
    </div>
    </div>
  </div>

  <script src="<?= e(BASE_URL) ?>/assets/js/app.js"></script>
</body>
</html>
