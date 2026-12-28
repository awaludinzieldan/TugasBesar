<?php
/**
 * Header tata letak internal aplikasi beserta bilah atas (topbar) dan flash message.
 */

$judulHalaman = $judulHalaman ?? APP_NAME;
$halamanAktif = $halamanAktif ?? '';
$pengguna     = penggunaAktif();
$flash        = ambilFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($judulHalaman) ?> — <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body>
<div class="app-shell">
  <?php include __DIR__ . '/sidebar.php'; ?>
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <div class="main-area">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka menu navigasi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <line x1="3" y1="12" x2="21" y2="12"></line>
            <line x1="3" y1="18" x2="21" y2="18"></line>
          </svg>
        </button>
        <h1 class="page-title"><?= e($judulHalaman) ?></h1>
      </div>

      <?php if ($pengguna): ?>
      <div class="topbar-user">
        <div class="user-meta">
          <div class="user-name"><?= e($pengguna['nama_pengguna']) ?></div>
          <div class="user-role"><?= e($pengguna['peran_akses']) ?></div>
        </div>
        <a href="<?= e(BASE_URL) ?>/auth/logout.php" class="btn btn-secondary btn-sm">Keluar</a>
      </div>
      <?php endif; ?>
    </header>

    <main class="content-wrapper">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['tipe']) ?>" role="alert">
          <span><?= e($flash['pesan']) ?></span>
        </div>
      <?php endif; ?>
