<?php
/**
 * Laporan Penjualan Real-Time Sesuai Pesanan yang Diterima Kasir (Khusus Pengelola Pusat).
 * Diperbarui otomatis secara berkala mengikuti transaksi yang masuk dari Kasir Staf Operasional.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat']);
$pdo = getKoneksi();

pastikanSkemaPenjualan($pdo);

$modeSemua    = isset($_GET['semua']) && $_GET['semua'] === '1';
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
            t.kasir_oleh,
            i.jumlah_terjual,
            i.harga_satuan,
            (i.jumlah_terjual * i.harga_satuan) AS subtotal_item,
            p.id_produk,
            p.nama_produk,
            p.satuan
        FROM transaksi_penjualan t
        JOIN item_penjualan i ON i.id_transaksi = t.id_transaksi
        JOIN produk_kerajinan p ON p.id_produk = i.id_produk
        WHERE 1=1';

$params = [];

if (!$modeSemua) {
    $sql .= ' AND DATE(t.tanggal_transaksi) BETWEEN :tgl_awal AND :tgl_akhir';
    $params[':tgl_awal']  = $tanggalAwal;
    $params[':tgl_akhir'] = $tanggalAkhir;
}

if (in_array($metodeFilter, ['Tunai', 'QRIS', 'Transfer'], true)) {
    $sql .= ' AND t.metode_bayar = :metode';
    $params[':metode'] = $metodeFilter;
}

$sql .= ' ORDER BY t.tanggal_transaksi DESC, t.id_transaksi DESC, i.id_item ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$barisLaporan = $stmt->fetchAll();

// Hitung ringkasan real-time berdasarkan pesanan yang diterima kasir
$transaksiUnik = [];
$totalUnitTerjual = 0;
$grandTotal = 0.0;

foreach ($barisLaporan as $row) {
    $transaksiUnik[$row['id_transaksi']] = true;
    $totalUnitTerjual += (int) $row['jumlah_terjual'];
    $grandTotal += (float) $row['subtotal_item'];
}

$jumlahTransaksi = count($transaksiUnik);

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    $rowsOut = [];
    foreach ($barisLaporan as $row) {
        $rowsOut[] = [
            'id_transaksi'     => $row['id_transaksi'],
            'nota_url'         => BASE_URL . '/pages/cetak_nota.php?jenis=penjualan&id=' . urlencode($row['id_transaksi']),
            'tanggal_fmt'      => formatTanggalIndo($row['tanggal_transaksi'], true),
            'metode_bayar'     => $row['metode_bayar'],
            'kasir_oleh'       => $row['kasir_oleh'] ?: 'staf',
            'id_produk'        => $row['id_produk'],
            'nama_produk'      => $row['nama_produk'],
            'jumlah_terjual'   => (int) $row['jumlah_terjual'],
            'satuan'           => $row['satuan'],
            'harga_satuan_fmt' => formatRupiah($row['harga_satuan']),
            'subtotal_fmt'     => formatRupiah($row['subtotal_item']),
        ];
    }

    echo json_encode([
        'server_time'        => date('H:i:s'),
        'jumlah_transaksi'   => $jumlahTransaksi,
        'total_unit_terjual' => $totalUnitTerjual,
        'total_baris'        => count($barisLaporan),
        'grand_total_fmt'    => formatRupiah($grandTotal),
        'rows'               => $rowsOut,
    ]);
    exit;
}

$hariIni = date('Y-m-d');
$awalBulan = date('Y-m-01');
$ajaxQuery = http_build_query([
    'ajax'          => '1',
    'tanggal_awal'  => $tanggalAwal,
    'tanggal_akhir' => $tanggalAkhir,
    'metode_bayar'  => $metodeFilter,
    'semua'         => $modeSemua ? '1' : '0',
]);

$judulHalaman = 'Laporan Penjualan Real-Time';
$halamanAktif = 'laporan';
include __DIR__ . '/../includes/header.php';
?>

<div class="print-only-header">
  <h2><?= e(APP_NAME) ?> — Laporan Penjualan Galeri (Real-Time)</h2>
  <p>
    Periode: <?= $modeSemua ? 'Semua Riwayat Transaksi' : e(formatTanggalIndo($tanggalAwal)) . ' s.d. ' . e(formatTanggalIndo($tanggalAkhir)) ?>
    <?= $metodeFilter !== '' ? ' | Metode Bayar: ' . e($metodeFilter) : ' | Semua Metode Pembayaran' ?>
    | Dicetak pada: <?= e(date('d/m/Y H:i')) ?> WIB
  </p>
</div>

<section class="card no-print" id="laporanRealtimeContainer" data-laporan-realtime-url="<?= e(BASE_URL) ?>/pages/laporan.php?<?= e($ajaxQuery) ?>">
  <div class="card-header">
    <div>
      <h2 class="card-title">Filter Laporan Penjualan Real-Time</h2>
      <p class="card-subtitle">Data diperbarui otomatis secara real-time mengikuti setiap pesanan yang diterima Staf di kasir.</p>
    </div>
    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
      <span class="badge badge-success" id="laporanRealtimeBadge">
        Live Real-Time · <span id="laporanLastUpdate"><?= e(date('H:i:s')) ?></span> WIB
      </span>
      <button type="button" onclick="window.print()" class="btn btn-terracotta btn-sm">Cetak Laporan</button>
    </div>
  </div>
  <div class="card-body">
    <div class="filter-tabs" style="margin-bottom: 14px; display: inline-flex;">
      <a href="?tanggal_awal=<?= e($hariIni) ?>&tanggal_akhir=<?= e($hariIni) ?><?= $metodeFilter !== '' ? '&metode_bayar=' . urlencode($metodeFilter) : '' ?>"
         class="filter-tab <?= !$modeSemua && $tanggalAwal === $hariIni && $tanggalAkhir === $hariIni ? 'active' : '' ?>">
        Hari Ini (Real-Time)
      </a>
      <a href="?tanggal_awal=<?= e($awalBulan) ?>&tanggal_akhir=<?= e($hariIni) ?><?= $metodeFilter !== '' ? '&metode_bayar=' . urlencode($metodeFilter) : '' ?>"
         class="filter-tab <?= !$modeSemua && $tanggalAwal === $awalBulan && $tanggalAkhir === $hariIni ? 'active' : '' ?>">
        Bulan Ini
      </a>
      <a href="?semua=1<?= $metodeFilter !== '' ? '&metode_bayar=' . urlencode($metodeFilter) : '' ?>"
         class="filter-tab <?= $modeSemua ? 'active' : '' ?>">
        Semua Transaksi
      </a>
    </div>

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
    <div class="stat-label">Pesanan Diterima Kasir</div>
    <div class="stat-value" id="laporanJumlahTransaksi"><?= $jumlahTransaksi ?></div>
    <div class="stat-note"><?= $modeSemua ? 'Semua periode transaksi kasir' : 'Periode ' . e(formatTanggalIndo($tanggalAwal)) . ' – ' . e(formatTanggalIndo($tanggalAkhir)) ?></div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Total Kerajinan Terjual</div>
    <div class="stat-value" id="laporanTotalUnit"><?= number_format($totalUnitTerjual, 0, ',', '.') ?> unit</div>
    <div class="stat-note"><span id="laporanTotalBaris"><?= count($barisLaporan) ?></span> baris item pesanan diterima kasir</div>
  </div>

  <div class="stat-card" style="border-color: var(--accent-border); background-color: var(--accent-soft);">
    <div class="stat-label" style="color: var(--accent);">Grand Total Penjualan</div>
    <div class="stat-value" style="color: var(--accent);" id="laporanGrandTotal"><?= formatRupiah($grandTotal) ?></div>
    <div class="stat-note">Akumulasi real-time sesuai pesanan kasir</div>
  </div>
</section>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Rincian Pesanan Diterima Kasir (Real-Time)</h2>
      <p class="card-subtitle">
        <?= $modeSemua ? 'Menampilkan seluruh transaksi kasir' : 'Periode ' . e(formatTanggalIndo($tanggalAwal)) . ' s.d. ' . e(formatTanggalIndo($tanggalAkhir)) ?>
        <?= $metodeFilter !== '' ? ' · Metode: ' . e($metodeFilter) : '' ?>
      </p>
    </div>
  </div>

  <div class="table-responsive">
    <table class="data-table" id="tabelLaporanPenjualan">
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Kasir</th>
          <th>Metode</th>
          <th>Produk Kerajinan</th>
          <th class="text-right">Jumlah</th>
          <th class="text-right">Harga Satuan</th>
          <th class="text-right">Subtotal</th>
        </tr>
      </thead>
      <tbody id="laporanTableBody">
        <?php if (empty($barisLaporan)): ?>
          <tr>
            <td colspan="8" class="empty-state">Tidak ada pesanan penjualan yang diterima kasir pada filter ini.</td>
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
            <td><?= e($row['kasir_oleh'] ?: 'staf') ?></td>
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
      <tfoot id="laporanTableFoot" style="<?= empty($barisLaporan) ? 'display: none;' : '' ?>">
        <tr>
          <td colspan="5">Grand Total Penjualan (Sesuai Pesanan Kasir)</td>
          <td class="text-right num" id="laporanFootUnit"><?= number_format($totalUnitTerjual, 0, ',', '.') ?> unit</td>
          <td></td>
          <td class="text-right num" id="laporanFootGrandTotal" style="color: var(--accent); font-size: 15px;"><?= formatRupiah($grandTotal) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
