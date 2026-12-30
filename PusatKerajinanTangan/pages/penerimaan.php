<?php
/**
 * Riwayat Penerimaan Kerajinan Masuk (Staf Operasional & Pengelola Pusat).
 * Pengisian data barang masuk dilakukan otomatis melalui konfirmasi kedatangan di halaman Barang Perlu Restok.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat', 'Staf Operasional']);
$pdo = getKoneksi();

pastikanPerajinTunggal($pdo);

$riwayatPenerimaan = $pdo->query(
    'SELECT r.*, p.nama_produk, p.kategori, p.satuan, m.nama_perajin
     FROM penerimaan_kerajinan r
     JOIN produk_kerajinan p ON p.id_produk = r.id_produk
     JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
     ORDER BY r.tanggal_terima DESC, r.created_at DESC
     LIMIT 50'
)->fetchAll();

$judulHalaman = 'Penerimaan Kerajinan Masuk';
$halamanAktif = 'penerimaan';
include __DIR__ . '/../includes/header.php';
?>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Riwayat Penerimaan Terbaru</h2>
      <p class="card-subtitle">Pencatatan barang masuk tercatat otomatis saat penerimaan barang restok dikonfirmasi. Klik "Cetak Nota" untuk mencetak tanda terima perajin.</p>
    </div>
    <a href="<?= e(BASE_URL) ?>/pages/restok.php" class="btn btn-secondary btn-sm">Lihat Barang Perlu Restok</a>
  </div>

  <div class="table-toolbar">
    <input
      type="text"
      class="form-control search-input"
      placeholder="Cari nomor nota, produk, atau perajin..."
      data-table-search="#tabelPenerimaan"
    >
  </div>

  <div class="table-responsive">
    <table class="data-table" id="tabelPenerimaan">
      <thead>
        <tr>
          <th>No. Penerimaan</th>
          <th>Tanggal</th>
          <th>Produk</th>
          <th>Perajin Mitra</th>
          <th class="text-right">Jumlah</th>
          <th>Nota</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($riwayatPenerimaan)): ?>
          <tr>
            <td colspan="6" class="empty-state">Belum ada catatan penerimaan barang masuk.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($riwayatPenerimaan as $r):
            $kataKunci = $r['id_penerimaan'] . ' ' . $r['nama_produk'] . ' ' . $r['nama_perajin'] . ' ' . $r['tanggal_terima'];
          ?>
          <tr data-search="<?= e($kataKunci) ?>">
            <td><span class="kode-id"><?= e($r['id_penerimaan']) ?></span></td>
            <td><?= e(formatTanggalIndo($r['tanggal_terima'])) ?></td>
            <td>
              <div class="product-cell">
                <img src="<?= e(fotoProduk($r['kategori'])) ?>" alt="<?= e($r['nama_produk']) ?>" class="product-thumb">
                <strong><?= e($r['nama_produk']) ?></strong>
              </div>
            </td>
            <td><?= e($r['nama_perajin']) ?></td>
            <td class="text-right num">+<?= (int) $r['jumlah_masuk'] ?> <?= e($r['satuan']) ?></td>
            <td>
              <a href="<?= e(BASE_URL) ?>/pages/cetak_nota.php?jenis=penerimaan&id=<?= urlencode($r['id_penerimaan']) ?>" class="btn btn-secondary btn-sm">Cetak Nota</a>
            </td>
          </tr>
          <?php endforeach; ?>
          <tr class="js-empty-row" style="display: none;">
            <td colspan="6" class="empty-state">Tidak ada catatan yang cocok dengan pencarian.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
