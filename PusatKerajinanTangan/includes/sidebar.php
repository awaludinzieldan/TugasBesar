<?php
/**
 * Sidebar navigasi kiri yang ringkas dan menyesuaikan hak akses peran pengguna.
 */

$isPengelola = adalahPengelola();
$isPerajin   = adalahPerajin();
$penggunaAktifSidebar = penggunaAktif();
$jumlahRestokAktif = 0;

try {
    $pdoSidebar = getKoneksi();
    pastikanTabelRestok($pdoSidebar);
    $jumlahRestokAktif = (int) $pdoSidebar->query(
        "SELECT COUNT(*) FROM permintaan_restok WHERE status_restok IN ('Menunggu Barang', 'Diterima Sebagian')"
    )->fetchColumn();
} catch (Throwable $e) {
    $jumlahRestokAktif = 0;
}
?>
<aside class="sidebar" id="appSidebar">
  <div class="sidebar-brand">
    <div class="brand-title"><?= e(APP_NAME) ?></div>
    <div class="brand-subtitle"><?= $isPerajin ? 'Portal Perajin Mitra' : 'Sistem Internal Galeri UMKM' ?></div>
  </div>

  <nav class="sidebar-nav" aria-label="Navigasi utama">
    <?php if ($isPerajin): ?>
      <div class="nav-section-label">Portal Perajin</div>
      <a href="<?= e(BASE_URL) ?>/pages/portal_perajin.php" class="nav-link <?= $halamanAktif === 'portal_perajin' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path>
          <path d="M3 3v5h5"></path>
          <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"></path>
          <path d="M16 16h5v5"></path>
        </svg>
        <span style="flex: 1;">Pesanan Restok</span>
        <?php if ($jumlahRestokAktif > 0): ?>
          <span class="nav-badge"><?= $jumlahRestokAktif ?></span>
        <?php endif; ?>
      </a>
    <?php else: ?>
      <div class="nav-section-label">Ringkasan</div>
      <a href="<?= e(BASE_URL) ?>/pages/dashboard.php" class="nav-link <?= $halamanAktif === 'dashboard' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <rect x="3" y="3" width="7" height="9" rx="1"></rect>
          <rect x="14" y="3" width="7" height="5" rx="1"></rect>
          <rect x="14" y="12" width="7" height="9" rx="1"></rect>
          <rect x="3" y="16" width="7" height="5" rx="1"></rect>
        </svg>
        <span>Beranda</span>
      </a>

      <div class="nav-section-label">Katalog &amp; Mitra</div>
      <a href="<?= e(BASE_URL) ?>/pages/produk.php" class="nav-link <?= $halamanAktif === 'produk' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path>
          <path d="m3.3 7 8.7 5 8.7-5"></path>
          <path d="M12 22V12"></path>
        </svg>
        <span><?= $isPengelola ? 'Katalog Produk' : 'Katalog &amp; Stok' ?></span>
      </a>

      <?php if ($isPengelola): ?>
      <a href="<?= e(BASE_URL) ?>/pages/perajin.php" class="nav-link <?= $halamanAktif === 'perajin' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
          <circle cx="9" cy="7" r="4"></circle>
          <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
          <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
        </svg>
        <span>Perajin Mitra</span>
      </a>
      <?php endif; ?>

      <div class="nav-section-label">Operasional Galeri</div>
      <a href="<?= e(BASE_URL) ?>/pages/restok.php" class="nav-link <?= $halamanAktif === 'restok' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path>
          <path d="M3 3v5h5"></path>
          <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"></path>
          <path d="M16 16h5v5"></path>
        </svg>
        <span style="flex: 1;">Barang Perlu Restok</span>
        <?php if ($jumlahRestokAktif > 0): ?>
          <span class="nav-badge"><?= $jumlahRestokAktif ?></span>
        <?php endif; ?>
      </a>

      <a href="<?= e(BASE_URL) ?>/pages/penerimaan.php" class="nav-link <?= $halamanAktif === 'penerimaan' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 3v12"></path>
          <path d="m8 11 4 4 4-4"></path>
          <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"></path>
        </svg>
        <span>Penerimaan Masuk</span>
      </a>

      <a href="<?= e(BASE_URL) ?>/pages/penjualan.php" class="nav-link <?= $halamanAktif === 'penjualan' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <rect x="2" y="5" width="20" height="14" rx="2"></rect>
          <line x1="2" y1="10" x2="22" y2="10"></line>
        </svg>
        <span><?= $isPengelola ? 'Riwayat Transaksi Kasir' : 'Kasir Penjualan' ?></span>
      </a>

      <?php if ($isPengelola): ?>
      <div class="nav-section-label">Evaluasi &amp; Akun</div>
      <a href="<?= e(BASE_URL) ?>/pages/laporan.php" class="nav-link <?= $halamanAktif === 'laporan' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
          <polyline points="14 2 14 8 20 8"></polyline>
          <line x1="8" y1="13" x2="16" y2="13"></line>
          <line x1="8" y1="17" x2="16" y2="17"></line>
        </svg>
        <span>Laporan Penjualan</span>
      </a>

      <a href="<?= e(BASE_URL) ?>/pages/pengguna.php" class="nav-link <?= $halamanAktif === 'pengguna' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
          <circle cx="12" cy="7" r="4"></circle>
        </svg>
        <span>Kelola Akun</span>
      </a>
      <?php endif; ?>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    Galeri Kerajinan UMKM<br>
    <?= $isPerajin ? 'Komunikasi Restok Perajin' : 'Pencatatan &amp; Kasir Internal' ?>
  </div>
</aside>
