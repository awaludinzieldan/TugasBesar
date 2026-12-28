<?php
/**
 * Halaman pendaftaran / buat akun baru untuk Pengelola Pusat, Staf Operasional, atau Perajin.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';

if (penggunaAktif() !== null) {
    redirect(adalahPerajin() ? '/pages/portal_perajin.php' : '/pages/dashboard.php');
}

$namaInput    = '';
$peranInput   = 'Staf Operasional';
$perajinInput = '';
$daftarPerajin = [];

try {
    $pdo = getKoneksi();
    $daftarPerajin = $pdo->query('SELECT id_perajin, nama_perajin, kategori_kriya FROM perajin_mitra ORDER BY nama_perajin ASC')->fetchAll();
} catch (PDOException $e) {
    $daftarPerajin = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.');
        redirect('/pages/daftar.php');
    }

    $namaInput       = trim((string) ($_POST['nama_pengguna'] ?? ''));
    $peranInput      = trim((string) ($_POST['peran_akses'] ?? 'Staf Operasional'));
    $perajinInput    = trim((string) ($_POST['id_perajin'] ?? ''));
    $kataSandi       = (string) ($_POST['kata_sandi'] ?? '');
    $konfirmasiSandi = (string) ($_POST['konfirmasi_sandi'] ?? '');

    try {
        $pdo = getKoneksi();
        $hasil = daftarkanAkunBaru($pdo, $namaInput, $kataSandi, $konfirmasiSandi, $peranInput, $perajinInput);

        if ($hasil['ok']) {
            setFlash('success', $hasil['pesan'] . ' Silakan masuk menggunakan akun baru Anda.');
            redirect('/pages/login.php');
        }

        setFlash('warning', $hasil['pesan']);
    } catch (PDOException $e) {
        setFlash('danger', 'Gagal membuat akun baru. Periksa koneksi basis data Anda.');
    }
}

$flash = ambilFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Buat Akun Baru — <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body class="login-page">
  <div class="auth-split">
    <div class="auth-visual">
      <img src="<?= e(BASE_URL) ?>/assets/img/gallery-hero.jpg" alt="Koleksi kerajinan tangan RumahKriya">
      <div class="auth-visual-caption">
        <strong>Bergabung dengan Tim <?= e(APP_NAME) ?></strong>
        <span>Kelola karya anyaman bambu, batik tulis, gerabah, ukiran kayu, dan tenun tradisional.</span>
      </div>
    </div>

    <div class="login-card">
      <div class="login-header">
        <div class="login-kicker">Pendaftaran Akun</div>
        <h1 class="login-title">Buat Akun Baru</h1>
        <p class="login-subtitle">Daftarkan akun Pengelola, Staf Operasional, atau Perajin Mitra <?= e(APP_NAME) ?>.</p>
      </div>

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['tipe']) ?>" role="alert">
          <span><?= e($flash['pesan']) ?></span>
        </div>
      <?php endif; ?>

      <form action="" method="post" autocomplete="off">
        <?= csrfInput() ?>

        <div class="form-group">
          <label class="form-label" for="nama_pengguna">Nama Pengguna</label>
          <input
            type="text"
            id="nama_pengguna"
            name="nama_pengguna"
            class="form-control"
            minlength="3"
            maxlength="50"
            pattern="[a-zA-Z0-9_.-]+"
            placeholder="Contoh: rina_kasir atau sanggar_batik"
            value="<?= e($namaInput) ?>"
            required
            autofocus
          >
          <div class="form-hint">3–50 karakter: huruf, angka, titik, garis bawah, atau tanda hubung tanpa spasi.</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="peran_akses">Peran Akses</label>
          <select id="peran_akses" name="peran_akses" class="form-control" required data-toggle-perajin-target="#groupPerajinTerkait">
            <option value="Staf Operasional" <?= $peranInput === 'Staf Operasional' ? 'selected' : '' ?>>Staf Operasional (Kasir &amp; Barang Masuk)</option>
            <option value="Pengelola Pusat" <?= $peranInput === 'Pengelola Pusat' ? 'selected' : '' ?>>Pengelola Pusat (Akses Penuh)</option>
            <option value="Perajin" <?= $peranInput === 'Perajin' ? 'selected' : '' ?>>Perajin (Info Restok, Progres &amp; Pengiriman)</option>
          </select>
        </div>

        <div class="form-group" id="groupPerajinTerkait" style="<?= $peranInput === 'Perajin' ? '' : 'display: none;' ?>">
          <label class="form-label" for="id_perajin_akun">Cakupan Sanggar Perajin (Opsional)</label>
          <select id="id_perajin_akun" name="id_perajin" class="form-control">
            <option value="">Menyeluruh — Semua Sanggar Perajin (Disarankan)</option>
            <?php foreach ($daftarPerajin as $m): ?>
              <option value="<?= e($m['id_perajin']) ?>" <?= $perajinInput === $m['id_perajin'] ? 'selected' : '' ?>>
                Khusus: <?= e($m['nama_perajin']) ?> (<?= e($m['kategori_kriya']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-hint">Pilih "Menyeluruh" agar satu akun Perajin dapat dipakai bersama oleh semua sanggar mitra.</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="kata_sandi">Kata Sandi</label>
          <div class="password-field">
            <input
              type="password"
              id="kata_sandi"
              name="kata_sandi"
              class="form-control"
              minlength="6"
              placeholder="Minimal 6 karakter"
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

        <div class="form-group">
          <label class="form-label" for="konfirmasi_sandi">Konfirmasi Kata Sandi</label>
          <div class="password-field">
            <input
              type="password"
              id="konfirmasi_sandi"
              name="konfirmasi_sandi"
              class="form-control"
              minlength="6"
              placeholder="Ulangi kata sandi"
              required
            >
            <button
              type="button"
              class="password-toggle"
              data-toggle-password="konfirmasi_sandi"
              aria-label="Tampilkan konfirmasi kata sandi"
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
          <button type="submit" class="btn btn-primary" style="width: 100%;">Daftarkan Akun</button>
        </div>
      </form>

      <div style="margin-top: 16px; text-align: center; font-size: 13px; color: var(--text-muted);">
        Sudah punya akun?
        <a href="<?= e(BASE_URL) ?>/pages/login.php" style="font-weight: 600;">Masuk di sini</a>
      </div>
    </div>
  </div>

  <script src="<?= e(BASE_URL) ?>/assets/js/app.js"></script>
</body>
</html>
