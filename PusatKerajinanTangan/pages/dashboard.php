<?php
/**
 * Halaman Beranda / Ringkasan Operasional & Pemantauan Stok Galeri.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat', 'Staf Operasional']);
$isStaf      = adalahStaf();
$isPengelola = adalahPengelola();

$pdo = getKoneksi();
pastikanPerajinTunggal($pdo);

// Ringkasan angka utama
$ringkasan = $pdo->query(
    'SELECT
        COUNT(*) AS total_produk,
        COALESCE(SUM(stok_tercatat), 0) AS total_unit_stok,
        SUM(CASE WHEN stok_tercatat <= batas_minimum THEN 1 ELSE 0 END) AS perlu_restock,
        SUM(CASE WHEN stok_tercatat = 0 THEN 1 ELSE 0 END) AS stok_habis
     FROM produk_kerajinan'
)->fetch();

$totalPerajin = (int) $pdo->query('SELECT COUNT(*) FROM perajin_mitra')->fetchColumn();

pastikanTabelRestok($pdo);
$antreanRestok = (int) $pdo->query(
    "SELECT COUNT(*) FROM permintaan_restok WHERE status_restok IN ('Menunggu Barang', 'Diterima Sebagian')"
)->fetchColumn();

$penjualanHariIni = $pdo->query(
    'SELECT COUNT(*) AS jumlah_trx, COALESCE(SUM(total_bayar), 0) AS omzet_hari_ini
     FROM transaksi_penjualan
     WHERE DATE(tanggal_transaksi) = CURDATE()'
)->fetch();

// Filter tampilan stok di dasbor: default tampilkan semua atau perlu restock
$modeStok = ($_GET['stok'] ?? 'restock') === 'semua' ? 'semua' : 'restock';

$sqlProduk = 'SELECT p.*, m.nama_perajin
              FROM produk_kerajinan p
              JOIN perajin_mitra m ON m.id_perajin = p.id_perajin';
if ($modeStok === 'restock') {
    $sqlProduk .= ' WHERE p.stok_tercatat <= p.batas_minimum';
}
$sqlProduk .= ' ORDER BY (p.stok_tercatat <= p.batas_minimum) DESC, p.stok_tercatat ASC, p.nama_produk ASC';
$daftarStok = $pdo->query($sqlProduk)->fetchAll();

// Transaksi penjualan terbaru
$transaksiTerbaru = $pdo->query(
    'SELECT t.id_transaksi, t.tanggal_transaksi, t.metode_bayar, t.total_bayar,
            COALESCE(SUM(i.jumlah_terjual), 0) AS total_item
     FROM transaksi_penjualan t
     LEFT JOIN item_penjualan i ON i.id_transaksi = t.id_transaksi
     GROUP BY t.id_transaksi, t.tanggal_transaksi, t.metode_bayar, t.total_bayar, t.created_at
     ORDER BY t.tanggal_transaksi DESC, t.created_at DESC
     LIMIT 6'
)->fetchAll();

$judulHalaman = 'Beranda Galeri';
$halamanAktif = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>

<section class="gallery-hero-card">
  <div class="gallery-hero-info">
    <div class="gallery-hero-kicker">Operasional Internal <?= e(APP_NAME) ?></div>
    <h2 class="gallery-hero-title">Galeri Karya Kriya Lokal Nusantara</h2>
    <p class="gallery-hero-desc">
      Pantau ketersediaan stok perajin mitra, catat barang masuk, dan layani transaksi kasir galeri dalam satu tempat.
    </p>
    <div class="toolbar-group">
      <?php if ($isStaf): ?>
        <a href="<?= e(BASE_URL) ?>/pages/penjualan.php" class="btn btn-primary btn-sm">Buka Kasir Galeri</a>
      <?php else: ?>
        <a href="<?= e(BASE_URL) ?>/pages/penjualan.php" class="btn btn-primary btn-sm">Riwayat Transaksi Kasir</a>
        <a href="<?= e(BASE_URL) ?>/pages/laporan.php" class="btn btn-secondary btn-sm">Laporan Real-Time</a>
      <?php endif; ?>
      <a href="<?= e(BASE_URL) ?>/pages/produk.php" class="btn btn-secondary btn-sm">Lihat Katalog Produk</a>
    </div>
  </div>
  <div class="gallery-hero-media">
    <img src="<?= e(BASE_URL) ?>/assets/img/gallery-hero.jpg" alt="Rak pajangan galeri kerajinan tangan RumahKriya">
  </div>
</section>

<section class="stats-grid">
  <div class="stat-card">
    <div class="stat-label">Total Katalog Produk</div>
    <div class="stat-value"><?= (int) ($ringkasan['total_produk'] ?? 0) ?></div>
    <div class="stat-note">Total <?= number_format((int) ($ringkasan['total_unit_stok'] ?? 0), 0, ',', '.') ?> unit tersedia di galeri</div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Perajin Mitra Aktif</div>
    <div class="stat-value"><?= $totalPerajin ?></div>
    <div class="stat-note">1 perajin mencakup semua kategori kriya</div>
  </div>

  <div class="stat-card <?= ((int) ($ringkasan['perlu_restock'] ?? 0)) > 0 ? 'stat-alert' : '' ?>">
    <div class="stat-label">Produk Perlu Restock</div>
    <div class="stat-value"><?= (int) ($ringkasan['perlu_restock'] ?? 0) ?></div>
    <div class="stat-note">
      <?= (int) ($ringkasan['stok_habis'] ?? 0) ?> habis ·
      <a href="<?= e(BASE_URL) ?>/pages/restok.php" style="font-weight: 600;">
        <?= $antreanRestok ?> antrean restok
      </a>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Penjualan Hari Ini</div>
    <div class="stat-value"><?= formatRupiah($penjualanHariIni['omzet_hari_ini'] ?? 0) ?></div>
    <div class="stat-note"><?= (int) ($penjualanHariIni['jumlah_trx'] ?? 0) ?> transaksi tercatat hari ini</div>
  </div>
</section>

<div class="split-grid">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Pemantauan Stok Kerajinan</h2>
        <p class="card-subtitle">Pantau sisa stok terkini terhadap batas minimum pemesanan ulang.</p>
      </div>
      <div class="filter-tabs">
        <a href="?stok=restock" class="filter-tab <?= $modeStok === 'restock' ? 'active' : '' ?>">Perlu Restock</a>
        <a href="?stok=semua" class="filter-tab <?= $modeStok === 'semua' ? 'active' : '' ?>">Semua Produk</a>
      </div>
    </div>

    <div class="table-toolbar">
      <input
        type="text"
        class="form-control search-input"
        placeholder="Cari produk, kategori, atau perajin..."
        data-table-search="#tabelStokDasbor"
      >
      <a href="<?= e(BASE_URL) ?>/pages/penerimaan.php" class="btn btn-primary btn-sm">Riwayat Penerimaan Masuk</a>
    </div>

    <div class="table-responsive">
      <table class="data-table" id="tabelStokDasbor">
        <thead>
          <tr>
            <th>Produk</th>
            <th>Perajin Mitra</th>
            <th class="text-right">Stok</th>
            <th class="text-right">Min.</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($daftarStok)): ?>
            <tr>
              <td colspan="6" class="empty-state">
                <?= $modeStok === 'restock'
                    ? 'Seluruh stok produk masih berada di atas batas minimum.'
                    : 'Belum ada data produk terdaftar.' ?>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($daftarStok as $item):
              $status = statusStokProduk((int) $item['stok_tercatat'], (int) $item['batas_minimum']);
              $kataKunci = $item['id_produk'] . ' ' . $item['nama_produk'] . ' ' . $item['kategori'] . ' ' . $item['nama_perajin'];
            ?>
            <tr data-search="<?= e($kataKunci) ?>">
              <td>
                <div class="product-cell">
                  <img src="<?= e(fotoProduk($item['kategori'])) ?>" alt="<?= e($item['nama_produk']) ?>" class="product-thumb">
                  <div>
                    <strong><?= e($item['nama_produk']) ?></strong><br>
                    <span class="kode-id"><?= e($item['id_produk']) ?></span>
                    <span style="font-size: 12px; color: var(--text-muted);"><?= e($item['kategori']) ?></span>
                  </div>
                </div>
              </td>
              <td><?= e($item['nama_perajin']) ?></td>
              <td class="text-right num"><strong><?= (int) $item['stok_tercatat'] ?></strong> <?= e($item['satuan']) ?></td>
              <td class="text-right num"><?= (int) $item['batas_minimum'] ?></td>
              <td><span class="badge <?= e($status['kelas']) ?>"><?= e($status['label']) ?></span></td>
              <td>
                <a href="<?= e(BASE_URL) ?>/pages/restok.php" class="btn btn-secondary btn-sm">Restock</a>
              </td>
            </tr>
            <?php endforeach; ?>
            <tr class="js-empty-row" style="display: none;">
              <td colspan="6" class="empty-state">Tidak ada produk yang cocok dengan kata kunci pencarian.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Transaksi Penjualan Terbaru</h2>
        <p class="card-subtitle">Aktivitas kasir galeri terkini.</p>
      </div>
      <a href="<?= e(BASE_URL) ?>/pages/penjualan.php" class="btn btn-primary btn-sm"><?= $isStaf ? 'Buka Kasir' : 'Lihat Riwayat' ?></a>
    </div>

    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>No. Transaksi</th>
            <th>Metode</th>
            <th class="text-right">Total</th>
            <th>Struk</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($transaksiTerbaru)): ?>
            <tr>
              <td colspan="4" class="empty-state">Belum ada transaksi penjualan tercatat.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($transaksiTerbaru as $trx): ?>
            <tr>
              <td>
                <span class="kode-id"><?= e($trx['id_transaksi']) ?></span><br>
                <span style="font-size: 12px; color: var(--text-muted);">
                  <?= e(formatTanggalIndo($trx['tanggal_transaksi'], true)) ?> · <?= (int) $trx['total_item'] ?> item
                </span>
              </td>
              <td><span class="badge badge-neutral"><?= e($trx['metode_bayar']) ?></span></td>
              <td class="text-right num"><strong><?= formatRupiah($trx['total_bayar']) ?></strong></td>
              <td>
                <a href="<?= e(BASE_URL) ?>/pages/cetak_nota.php?jenis=penjualan&id=<?= urlencode($trx['id_transaksi']) ?>" class="btn btn-secondary btn-sm">Lihat</a>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
