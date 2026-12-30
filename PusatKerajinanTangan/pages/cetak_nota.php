<?php
/**
 * Halaman Cetak Nota / Struk (mendukung Tanda Terima Barang Masuk & Struk Penjualan Kasir).
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibLogin();
$isPerajin = adalahPerajin();
$pdo = getKoneksi();

$jenis = ($_GET['jenis'] ?? '') === 'penerimaan' ? 'penerimaan' : 'penjualan';
$id    = trim((string) ($_GET['id'] ?? ''));
$baru  = isset($_GET['baru']) && $_GET['baru'] === '1';

if ($isPerajin && $jenis !== 'penerimaan') {
    setFlash('danger', 'Akses ditolak. Akun Perajin hanya dapat melihat tanda terima penerimaan barang.');
    redirect('/pages/portal_perajin.php');
}

if ($id === '') {
    setFlash('warning', 'Nomor nota atau transaksi tidak ditemukan.');
    redirect($isPerajin ? '/pages/portal_perajin.php' : '/pages/dashboard.php');
}

$dataNota = null;
$itemPenjualan = [];

if ($jenis === 'penerimaan') {
    $stmt = $pdo->prepare(
        'SELECT r.*, p.nama_produk, p.kategori, p.satuan, p.stok_tercatat, m.nama_perajin, m.kontak_alamat
         FROM penerimaan_kerajinan r
         JOIN produk_kerajinan p ON p.id_produk = r.id_produk
         JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
         WHERE r.id_penerimaan = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $dataNota = $stmt->fetch();

    if (!$dataNota) {
        setFlash('warning', 'Data tanda terima penerimaan tidak ditemukan.');
        redirect($isPerajin ? '/pages/portal_perajin.php' : '/pages/penerimaan.php');
    }
    $judulHalaman = 'Tanda Terima Penerimaan Kerajinan';
    $halamanAktif = $isPerajin ? 'portal_perajin' : 'penerimaan';
} else {
    $stmt = $pdo->prepare(
        'SELECT * FROM transaksi_penjualan WHERE id_transaksi = :id LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $dataNota = $stmt->fetch();

    if (!$dataNota) {
        setFlash('warning', 'Data transaksi penjualan tidak ditemukan.');
        redirect('/pages/penjualan.php');
    }

    $stmtItem = $pdo->prepare(
        'SELECT i.*, p.nama_produk, p.satuan
         FROM item_penjualan i
         JOIN produk_kerajinan p ON p.id_produk = i.id_produk
         WHERE i.id_transaksi = :id
         ORDER BY i.id_item ASC'
    );
    $stmtItem->execute([':id' => $id]);
    $itemPenjualan = $stmtItem->fetchAll();

    $judulHalaman = 'Struk Transaksi Penjualan';
    $halamanAktif = 'penjualan';
}

include __DIR__ . '/../includes/header.php';
?>

<div class="no-print" style="max-width: 720px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
  <div>
    <?php if ($isPerajin): ?>
      <a href="<?= e(BASE_URL) ?>/pages/portal_perajin.php" class="btn btn-secondary">Kembali ke Portal Perajin</a>
    <?php elseif ($jenis === 'penerimaan'): ?>
      <a href="<?= e(BASE_URL) ?>/pages/penerimaan.php" class="btn btn-secondary">Kembali ke Penerimaan Masuk</a>
    <?php else: ?>
      <a href="<?= e(BASE_URL) ?>/pages/penjualan.php" class="btn btn-secondary"><?= adalahPengelola() ? 'Kembali ke Riwayat Transaksi' : 'Transaksi Kasir Baru' ?></a>
    <?php endif; ?>
  </div>
  <button type="button" onclick="window.print()" class="btn btn-primary">Cetak <?= $jenis === 'penerimaan' ? 'Tanda Terima' : 'Struk' ?></button>
</div>

<section class="nota-sheet">
  <div class="nota-header">
    <div>
      <h2 class="nota-gallery-name"><?= e(APP_NAME) ?> — Galeri UMKM</h2>
      <div style="font-size: 12.5px; color: var(--text-muted); margin-top: 2px;">
        <?= $jenis === 'penerimaan' ? 'Bukti Penerimaan Barang dari Perajin Mitra' : 'Bukti Transaksi Penjualan Resmi Galeri' ?>
      </div>
    </div>
    <div style="text-align: right;">
      <div style="font-size: 11.5px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em;">
        <?= $jenis === 'penerimaan' ? 'No. Penerimaan' : 'No. Transaksi' ?>
      </div>
      <div class="kode-id" style="font-size: 14px; font-weight: 700; color: var(--text-main);">
        <?= e($id) ?>
      </div>
    </div>
  </div>

  <?php if ($jenis === 'penerimaan'): ?>
    <table class="nota-meta-table">
      <tr>
        <td style="width: 170px; color: var(--text-muted);">Tanggal Terima</td>
        <td><strong><?= e(formatTanggalIndo($dataNota['tanggal_terima'])) ?></strong></td>
      </tr>
      <tr>
        <td style="color: var(--text-muted);">Perajin Mitra</td>
        <td><strong><?= e($dataNota['nama_perajin']) ?></strong> (<?= e($dataNota['id_perajin']) ?>)</td>
      </tr>
      <tr>
        <td style="color: var(--text-muted);">Kontak / Alamat</td>
        <td><?= e($dataNota['kontak_alamat'] ?: '-') ?></td>
      </tr>
      <tr>
        <td style="color: var(--text-muted);">Petugas Penerima</td>
        <td><?= e($pengguna['nama_pengguna']) ?> (<?= e($pengguna['peran_akses']) ?>)</td>
      </tr>
    </table>

    <table class="data-table" style="border: 1px solid var(--border-color);">
      <thead>
        <tr>
          <th>Kode Produk</th>
          <th>Nama Produk Kerajinan</th>
          <th>Kategori</th>
          <th class="text-right">Jumlah Diterima</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td><span class="kode-id"><?= e($dataNota['id_produk']) ?></span></td>
          <td><strong><?= e($dataNota['nama_produk']) ?></strong></td>
          <td><?= e($dataNota['kategori']) ?></td>
          <td class="text-right num"><strong><?= (int) $dataNota['jumlah_masuk'] ?> <?= e($dataNota['satuan']) ?></strong></td>
        </tr>
      </tbody>
    </table>

    <p style="font-size: 12.5px; color: var(--text-muted); margin-top: 14px;">
      Stok produk tercatat di galeri setelah penerimaan ini: <strong><?= (int) $dataNota['stok_tercatat'] ?> <?= e($dataNota['satuan']) ?></strong>.
    </p>

    <div class="nota-sign">
      <div>
        <div>Diserahkan oleh (Perajin Mitra),</div>
        <div class="nota-sign-space"></div>
        <div><strong><?= e($dataNota['nama_perajin']) ?></strong></div>
      </div>
      <div>
        <div>Diterima oleh (Petugas Galeri),</div>
        <div class="nota-sign-space"></div>
        <div><strong><?= e($pengguna['nama_pengguna']) ?></strong></div>
      </div>
    </div>

  <?php else: ?>
    <table class="nota-meta-table">
      <tr>
        <td style="width: 170px; color: var(--text-muted);">Tanggal &amp; Waktu</td>
        <td><strong><?= e(formatTanggalIndo($dataNota['tanggal_transaksi'], true)) ?> WIB</strong></td>
      </tr>
      <tr>
        <td style="color: var(--text-muted);">Metode Pembayaran</td>
        <td><strong><?= e($dataNota['metode_bayar']) ?></strong></td>
      </tr>
      <tr>
        <td style="color: var(--text-muted);">Petugas Kasir</td>
        <td><?= e(!empty($dataNota['kasir_oleh']) ? $dataNota['kasir_oleh'] : ($pengguna['nama_pengguna'] . ' (' . $pengguna['peran_akses'] . ')')) ?></td>
      </tr>
    </table>

    <table class="data-table" style="border: 1px solid var(--border-color);">
      <thead>
        <tr>
          <th>Produk Kerajinan</th>
          <th class="text-right">Qty</th>
          <th class="text-right">Harga Satuan</th>
          <th class="text-right">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($itemPenjualan as $it):
          $sub = (float) $it['harga_satuan'] * (int) $it['jumlah_terjual'];
        ?>
        <tr>
          <td>
            <strong><?= e($it['nama_produk']) ?></strong>
            <span style="font-size: 12px; color: var(--text-muted);">(<?= e($it['id_produk']) ?>)</span>
          </td>
          <td class="text-right num"><?= (int) $it['jumlah_terjual'] ?> <?= e($it['satuan']) ?></td>
          <td class="text-right num"><?= formatRupiah($it['harga_satuan']) ?></td>
          <td class="text-right num"><strong><?= formatRupiah($sub) ?></strong></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3" class="text-right">Total Bayar</td>
          <td class="text-right num" style="font-size: 16px; color: var(--accent);">
            <?= formatRupiah($dataNota['total_bayar']) ?>
          </td>
        </tr>
      </tfoot>
    </table>

    <p style="font-size: 12.5px; color: var(--text-muted); margin-top: 18px; text-align: center;">
      Terima kasih telah mendukung karya perajin lokal galeri UMKM kami.
    </p>
  <?php endif; ?>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
