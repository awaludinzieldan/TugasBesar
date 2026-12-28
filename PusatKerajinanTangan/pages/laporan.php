<?php
/**
 * Laporan Penjualan Berdasarkan Periode (Khusus Pengelola Pusat).
 * Menampilkan rincian transaksi, item terjual, subtotal per item, grand total, dan dukungan cetak.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat']);
$pdo = getKoneksi();

$tanggalAwal  = trim((string) ($_GET['tanggal_awal'] ?? date('Y-m-01')));
$tanggalAkhir = trim((string) ($_GET['tanggal_akhir'] ?? date('Y-m-d')));
$metodeFilter = trim((string) ($_GET['metode_bayar'] ?? ''));

// Validasi tanggal sederhana
if (!DateTime::createFromFormat('Y-m-d', $tanggalAwal)) {
    $tanggalAwal = date('Y-m-01');
}
if (!DateTime::createFromFormat('Y-m-d', $tanggalAkhir)) {
    $tanggalAkhir = date('Y-m-d');
}
if ($tanggalAwal > $tanggalAkhir) {
    [$tanggalAwal, $tanggalAkhir] = [$tanggalAkhir, $tanggalAwal];
}

$sql = 'SELECT
            t.id_transaksi,
            t.tanggal_transaksi,
            t.metode_bayar,
            t.total_bayar,
            i.jumlah_terjual,
            i.harga_satuan,
            (i.jumlah_terjual * i.harga_satuan) AS subtotal_item,
            p.id_produk,
            p.nama_produk,
            p.satuan
        FROM transaksi_penjualan t
        JOIN item_penjualan i ON i.id_transaksi = t.id_transaksi
        JOIN produk_kerajinan p ON p.id_produk = i.id_produk
        WHERE DATE(t.tanggal_transaksi) BETWEEN :tgl_awal AND :tgl_akhir';

$params = [
    ':tgl_awal'  => $tanggalAwal,
    ':tgl_akhir' => $tanggalAkhir,
];

if (in_array($metodeFilter, ['Tunai', 'QRIS', 'Transfer'], true)) {
    $sql .= ' AND t.metode_bayar = :metode';
    $params[':metode'] = $metodeFilter;
}

$sql .= ' ORDER BY t.tanggal_transaksi DESC, t.id_transaksi DESC, i.id_item ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$barisLaporan = $stmt->fetchAll();

// Hitung ringkasan periode
$transaksiUnik = [];
$totalUnitTerjual = 0;
$grandTotal = 0.0;

foreach ($barisLaporan as $row) {
    $transaksiUnik[$row['id_transaksi']] = true;
    $totalUnitTerjual += (int) $row['jumlah_terjual'];
    $grandTotal += (float) $row['subtotal_item'];
}

$jumlahTransaksi = count($transaksiUnik);

$judulHalaman = 'Laporan Penjualan Periode';
$halamanAktif = 'laporan';
include __DIR__ . '/../includes/header.php';
?>

<div class="print-only-header">
  <h2><?= e(APP_NAME) ?> — Laporan Penjualan Galeri</h2>
  <p>
    Periode: <?= e(formatTanggalIndo($tanggalAwal)) ?> s.d. <?= e(formatTanggalIndo($tanggalAkhir)) ?>
    <?= $metodeFilter !== '' ? ' | Metode Bayar: ' . e($metodeFilter) : ' | Semua Metode Pembayaran' ?>
    | Dicetak pada: <?= e(date('d/m/Y H:i')) ?> WIB
  </p>
</div>

<section class="card no-print">
  <div class="card-header">
    <div>
      <h2 class="card-title">Filter Periode Laporan</h2>
      <p class="card-subtitle">Tentukan rentang tanggal untuk melihat rincian penjualan dan total pendapatan galeri.</p>
    </div>
    <button type="button" onclick="window.print()" class="btn btn-terracotta">Cetak Laporan</button>
  </div>
  <div class="card-body">
    <form method="get" action="<?= e(BASE_URL) ?>/pages/laporan.php" class="form-grid-3" style="align-items: end;">
      <div class="form-group">
        <label class="form-label" for="tanggal_awal">Tanggal Awal</label>
        <input type="date" id="tanggal_awal" name="tanggal_awal" class="form-control" value="<?= e($tanggalAwal) ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="tanggal_akhir">Tanggal Akhir</label>
        <input type="date" id="tanggal_akhir" name="tanggal_akhir" class="form-control" value="<?= e($tanggalAkhir) ?>" required>
      </div>

      <div class="form-group" style="display: flex; gap: 10px; align-items: flex-end;">
        <div style="flex: 1;">
          <label class="form-label" for="metode_bayar">Metode Bayar</label>
          <select id="metode_bayar" name="metode_bayar" class="form-control">
            <option value="">Semua Metode</option>
            <option value="Tunai" <?= $metodeFilter === 'Tunai' ? 'selected' : '' ?>>Tunai</option>
            <option value="QRIS" <?= $metodeFilter === 'QRIS' ? 'selected' : '' ?>>QRIS</option>
            <option value="Transfer" <?= $metodeFilter === 'Transfer' ? 'selected' : '' ?>>Transfer</option>
          </select>
        </div>
        <button type="submit" class="btn btn-primary">Tampilkan</button>
      </div>
    </form>
  </div>
</section>

<section class="stats-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
  <div class="stat-card">
    <div class="stat-label">Jumlah Transaksi</div>
    <div class="stat-value"><?= $jumlahTransaksi ?></div>
    <div class="stat-note">Periode <?= e(formatTanggalIndo($tanggalAwal)) ?> – <?= e(formatTanggalIndo($tanggalAkhir)) ?></div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Total Kerajinan Terjual</div>
    <div class="stat-value"><?= number_format($totalUnitTerjual, 0, ',', '.') ?> unit</div>
    <div class="stat-note"><?= count($barisLaporan) ?> baris item transaksi</div>
  </div>

  <div class="stat-card" style="border-color: var(--accent-border); background-color: var(--accent-soft);">
    <div class="stat-label" style="color: var(--accent);">Grand Total Penjualan</div>
    <div class="stat-value" style="color: var(--accent);"><?= formatRupiah($grandTotal) ?></div>
    <div class="stat-note">Akumulasi nilai transaksi terpilih</div>
  </div>
</section>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Rincian Transaksi Penjualan</h2>
      <p class="card-subtitle">
        Periode <?= e(formatTanggalIndo($tanggalAwal)) ?> s.d. <?= e(formatTanggalIndo($tanggalAkhir)) ?>
        <?= $metodeFilter !== '' ? ' · Metode: ' . e($metodeFilter) : '' ?>
      </p>
    </div>
  </div>

  <div class="table-responsive">
    <table class="data-table">
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Metode</th>
          <th>Produk Kerajinan</th>
          <th class="text-right">Jumlah</th>
          <th class="text-right">Harga Satuan</th>
          <th class="text-right">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($barisLaporan)): ?>
          <tr>
            <td colspan="7" class="empty-state">Tidak ada transaksi penjualan pada rentang tanggal yang dipilih.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($barisLaporan as $row): ?>
          <tr>
            <td>
              <a href="<?= e(BASE_URL) ?>/pages/cetak_nota.php?jenis=penjualan&id=<?= urlencode($row['id_transaksi']) ?>" class="kode-id">
                <?= e($row['id_transaksi']) ?>
              </a>
            </td>
            <td><?= e(formatTanggalIndo($row['tanggal_transaksi'], true)) ?></td>
            <td><span class="badge badge-neutral"><?= e($row['metode_bayar']) ?></span></td>
            <td>
              <strong><?= e($row['nama_produk']) ?></strong>
              <span style="font-size: 12px; color: var(--text-muted);">(<?= e($row['id_produk']) ?>)</span>
            </td>
            <td class="text-right num"><?= (int) $row['jumlah_terjual'] ?> <?= e($row['satuan']) ?></td>
            <td class="text-right num"><?= formatRupiah($row['harga_satuan']) ?></td>
            <td class="text-right num"><strong><?= formatRupiah($row['subtotal_item']) ?></strong></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($barisLaporan)): ?>
      <tfoot>
        <tr>
          <td colspan="4">Grand Total Penjualan Periode Ini</td>
          <td class="text-right num"><?= number_format($totalUnitTerjual, 0, ',', '.') ?> unit</td>
          <td></td>
          <td class="text-right num" style="color: var(--accent); font-size: 15px;"><?= formatRupiah($grandTotal) ?></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
