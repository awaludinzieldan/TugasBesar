<?php
/**
 * Kasir Galeri / Transaksi Penjualan Multi-Item.
 * - Staf Operasional: Mengoperasikan kasir penjualan & melihat riwayat transaksi terbaru.
 * - Pengelola Pusat: Hanya menerima & memantau Riwayat Transaksi Kasir Terbaru (real-time).
 * BR-01: jumlah_terjual > 0 dan <= stok_tercatat.
 * DC-01, DC-02, DC-03: Hitung total otomatis & simpan transaksi + item + kurangi stok secara ATOMIK.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat', 'Staf Operasional']);
$isStaf      = adalahStaf();
$isPengelola = adalahPengelola();
$pdo = getKoneksi();

pastikanSkemaPenjualan($pdo);
pastikanPerajinTunggal($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isStaf) {
        http_response_code(403);
        setFlash('danger', 'Akses ditolak. Kasir penjualan hanya dapat digunakan oleh Staf Operasional.');
        redirect('/pages/penjualan.php');
    }

    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/penjualan.php');
    }

    $metodeBayar  = trim((string) ($_POST['metode_bayar'] ?? ''));
    $tanggalInput = trim((string) ($_POST['tanggal_transaksi'] ?? ''));
    $produkIds    = $_POST['id_produk'] ?? [];
    $jumlahList   = $_POST['jumlah_terjual'] ?? [];

    $metodeValid = ['Tunai', 'QRIS', 'Transfer'];
    if (!in_array($metodeBayar, $metodeValid, true)) {
        setFlash('warning', 'Pilih metode pembayaran yang valid (Tunai, QRIS, atau Transfer).');
        redirect('/pages/penjualan.php');
    }

    // Normalisasi tanggal transaksi (datetime-local YYYY-MM-DDTHH:MM atau kosong = sekarang)
    $tanggalTransaksi = date('Y-m-d H:i:s');
    if ($tanggalInput !== '') {
        $ts = strtotime($tanggalInput);
        if ($ts === false) {
            setFlash('warning', 'Format waktu transaksi tidak valid.');
            redirect('/pages/penjualan.php');
        }
        $tanggalTransaksi = date('Y-m-d H:i:s', $ts);
    }

    if (!is_array($produkIds) || !is_array($jumlahList) || count($produkIds) === 0) {
        setFlash('warning', 'Tambahkan minimal satu produk ke dalam daftar belanja.');
        redirect('/pages/penjualan.php');
    }

    // Kumpulkan & gabungkan jumlah untuk setiap produk agar pengecekan stok akurat
    $keranjang = [];
    foreach ($produkIds as $idx => $rawId) {
        $idProd = trim((string) $rawId);
        $qty    = isset($jumlahList[$idx]) ? (int) $jumlahList[$idx] : 0;

        if ($idProd === '') {
            continue;
        }
        if ($qty <= 0) {
            setFlash('warning', 'Jumlah terjual untuk setiap produk wajib lebih dari 0 (BR-01).');
            redirect('/pages/penjualan.php');
        }
        $keranjang[$idProd] = ($keranjang[$idProd] ?? 0) + $qty;
    }

    if (empty($keranjang)) {
        setFlash('warning', 'Pilih minimal satu produk kerajinan untuk diproses.');
        redirect('/pages/penjualan.php');
    }

    // Urutkan key untuk mencegah potensi deadlock saat mengunci beberapa baris
    ksort($keranjang);

    try {
        $pdo->beginTransaction();

        $stmtCekProduk = $pdo->prepare(
            'SELECT id_produk, nama_produk, harga_jual, stok_tercatat
             FROM produk_kerajinan
             WHERE id_produk = :id
             FOR UPDATE'
        );

        $detailSiapSimpan = [];
        $totalBayar = 0.0;

        foreach ($keranjang as $idProd => $qtyDiminta) {
            $stmtCekProduk->execute([':id' => $idProd]);
            $prod = $stmtCekProduk->fetch();

            if (!$prod) {
                throw new RuntimeException("Produk dengan kode {$idProd} tidak ditemukan.");
            }

            $stokTersedia = (int) $prod['stok_tercatat'];
            if ($qtyDiminta > $stokTersedia) {
                throw new RuntimeException(
                    "Stok produk \"{$prod['nama_produk']}\" tidak mencukupi (tersedia: {$stokTersedia}, diminta: {$qtyDiminta}). Transaksi dibatalkan."
                );
            }

            $hargaSatuan = (float) $prod['harga_jual'];
            $subtotal    = $hargaSatuan * $qtyDiminta;
            $totalBayar += $subtotal;

            $detailSiapSimpan[] = [
                'id_produk'      => $idProd,
                'jumlah_terjual' => $qtyDiminta,
                'harga_satuan'   => $hargaSatuan,
            ];
        }

        $idTransaksi = buatIdHarian($pdo, 'transaksi_penjualan', 'id_transaksi', 'PNJ', $tanggalTransaksi);

        $stmtTransaksi = $pdo->prepare(
            'INSERT INTO transaksi_penjualan (id_transaksi, tanggal_transaksi, metode_bayar, total_bayar, kasir_oleh)
             VALUES (:id_transaksi, :tanggal, :metode, :total, :kasir)'
        );
        $stmtTransaksi->execute([
            ':id_transaksi' => $idTransaksi,
            ':tanggal'      => $tanggalTransaksi,
            ':metode'       => $metodeBayar,
            ':total'        => $totalBayar,
            ':kasir'        => $pengguna['nama_pengguna'],
        ]);

        $stmtItem = $pdo->prepare(
            'INSERT INTO item_penjualan (id_transaksi, id_produk, jumlah_terjual, harga_satuan)
             VALUES (:id_transaksi, :id_produk, :jumlah, :harga)'
        );
        $stmtKurangiStok = $pdo->prepare(
            'UPDATE produk_kerajinan
             SET stok_tercatat = stok_tercatat - :jumlah
             WHERE id_produk = :id_produk'
        );

        foreach ($detailSiapSimpan as $item) {
            $stmtItem->execute([
                ':id_transaksi' => $idTransaksi,
                ':id_produk'    => $item['id_produk'],
                ':jumlah'       => $item['jumlah_terjual'],
                ':harga'        => $item['harga_satuan'],
            ]);

            $stmtKurangiStok->execute([
                ':jumlah'    => $item['jumlah_terjual'],
                ':id_produk' => $item['id_produk'],
            ]);
        }

        $pdo->commit();

        setFlash('success', "Transaksi penjualan {$idTransaksi} berhasil disimpan dengan total " . formatRupiah($totalBayar) . '.');
        redirect('/pages/cetak_nota.php?jenis=penjualan&id=' . urlencode($idTransaksi) . '&baru=1');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pesan = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan saat memproses transaksi kasir. Seluruh perubahan stok dibatalkan.';
        setFlash('danger', $pesan);
        redirect('/pages/penjualan.php');
    }
}

$riwayatTransaksi = $pdo->query(
    "SELECT t.id_transaksi, t.tanggal_transaksi, t.metode_bayar, t.total_bayar, t.kasir_oleh, t.created_at,
            COUNT(i.id_item) AS jumlah_baris,
            COALESCE(SUM(i.jumlah_terjual), 0) AS total_unit,
            GROUP_CONCAT(CONCAT(p.nama_produk, ' (', i.jumlah_terjual, ' ', p.satuan, ')') ORDER BY i.id_item SEPARATOR ', ') AS ringkasan_item
     FROM transaksi_penjualan t
     LEFT JOIN item_penjualan i ON i.id_transaksi = t.id_transaksi
     LEFT JOIN produk_kerajinan p ON p.id_produk = i.id_produk
     GROUP BY t.id_transaksi, t.tanggal_transaksi, t.metode_bayar, t.total_bayar, t.kasir_oleh, t.created_at
     ORDER BY t.tanggal_transaksi DESC, t.created_at DESC
     LIMIT 25"
)->fetchAll();

$ringkasanHariIni = $pdo->query(
    'SELECT
        COUNT(DISTINCT t.id_transaksi) AS jumlah_trx,
        COALESCE(SUM(i.jumlah_terjual), 0) AS total_unit,
        COALESCE((SELECT SUM(t2.total_bayar) FROM transaksi_penjualan t2 WHERE DATE(t2.tanggal_transaksi) = CURDATE()), 0) AS omzet_hari_ini
     FROM transaksi_penjualan t
     LEFT JOIN item_penjualan i ON i.id_transaksi = t.id_transaksi
     WHERE DATE(t.tanggal_transaksi) = CURDATE()'
)->fetch();

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    $rowsOut = [];
    foreach ($riwayatTransaksi as $trx) {
        $rowsOut[] = [
            'id_transaksi'    => $trx['id_transaksi'],
            'tanggal_raw'     => $trx['tanggal_transaksi'],
            'tanggal_fmt'     => formatTanggalIndo($trx['tanggal_transaksi'], true),
            'metode_bayar'    => $trx['metode_bayar'],
            'kasir_oleh'      => $trx['kasir_oleh'] ?: 'staf',
            'total_unit'      => (int) $trx['total_unit'],
            'jumlah_baris'    => (int) $trx['jumlah_baris'],
            'ringkasan_item'  => (string) ($trx['ringkasan_item'] ?? ''),
            'total_bayar_fmt' => formatRupiah($trx['total_bayar']),
            'nota_url'        => BASE_URL . '/pages/cetak_nota.php?jenis=penjualan&id=' . urlencode($trx['id_transaksi']),
        ];
    }
    echo json_encode([
        'server_time' => date('H:i:s'),
        'summary_hari_ini' => [
            'jumlah_trx' => (int) ($ringkasanHariIni['jumlah_trx'] ?? 0),
            'total_unit' => (int) ($ringkasanHariIni['total_unit'] ?? 0),
            'omzet_fmt'  => formatRupiah($ringkasanHariIni['omzet_hari_ini'] ?? 0),
        ],
        'transaksi' => $rowsOut,
    ]);
    exit;
}

$daftarProduk = [];
if ($isStaf) {
    $daftarProduk = $pdo->query(
        'SELECT p.id_produk, p.nama_produk, p.kategori, p.satuan, p.harga_jual, p.stok_tercatat, m.nama_perajin
         FROM produk_kerajinan p
         JOIN perajin_mitra m ON m.id_perajin = p.id_perajin
         ORDER BY (p.stok_tercatat > 0) DESC, p.nama_produk ASC'
    )->fetchAll();
}

$judulHalaman = $isPengelola ? 'Riwayat Transaksi Kasir Terbaru' : 'Kasir Penjualan Galeri';
$halamanAktif = 'penjualan';
include __DIR__ . '/../includes/header.php';
?>

<?php if ($isStaf): ?>
<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Transaksi Penjualan Baru</h2>
      <p class="card-subtitle">Tambahkan satu atau beberapa produk kerajinan. Total bayar dan pengurangan stok diproses otomatis.</p>
    </div>
  </div>
  <div class="card-body">
    <form method="post" action="<?= e(BASE_URL) ?>/pages/penjualan.php" id="formKasirPenjualan">
      <?= csrfInput() ?>

      <div class="form-grid" style="margin-bottom: 18px;">
        <div class="form-group">
          <label class="form-label" for="tanggal_transaksi">Tanggal &amp; Waktu Transaksi</label>
          <input
            type="datetime-local"
            id="tanggal_transaksi"
            name="tanggal_transaksi"
            class="form-control"
            value="<?= e(date('Y-m-d\TH:i')) ?>"
            required
          >
        </div>

        <div class="form-group">
          <label class="form-label" for="metode_bayar">Metode Pembayaran</label>
          <select id="metode_bayar" name="metode_bayar" class="form-control" required>
            <option value="Tunai">Tunai</option>
            <option value="QRIS">QRIS</option>
            <option value="Transfer">Transfer Bank</option>
          </select>
        </div>
      </div>

      <div class="table-responsive" style="border: 1px solid var(--border-color); border-radius: var(--radius-md);">
        <table class="data-table kasir-items-table">
          <thead>
            <tr>
              <th style="min-width: 260px;">Produk Kerajinan</th>
              <th class="text-right" style="width: 130px;">Harga Satuan</th>
              <th class="text-right" style="width: 110px;">Sisa Stok</th>
              <th style="width: 115px;">Jumlah</th>
              <th class="text-right" style="width: 145px;">Subtotal</th>
              <th style="width: 80px;">Hapus</th>
            </tr>
          </thead>
          <tbody id="kasirItemsBody">
            <tr class="kasir-row">
              <td>
                <select name="id_produk[]" class="form-control kasir-produk" required>
                  <option value="">-- Pilih Produk --</option>
                  <?php foreach ($daftarProduk as $p): ?>
                    <option
                      value="<?= e($p['id_produk']) ?>"
                      data-nama="<?= e($p['nama_produk']) ?>"
                      data-harga="<?= e((string) $p['harga_jual']) ?>"
                      data-stok="<?= (int) $p['stok_tercatat'] ?>"
                      data-satuan="<?= e($p['satuan']) ?>"
                    >
                      <?= e($p['nama_produk']) ?> — <?= formatRupiah($p['harga_jual']) ?> (Stok: <?= (int) $p['stok_tercatat'] ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
                <span class="stok-warning-text"></span>
              </td>
              <td class="text-right num kasir-harga">-</td>
              <td class="text-right num kasir-stok">-</td>
              <td>
                <input
                  type="number"
                  name="jumlah_terjual[]"
                  class="form-control kasir-qty"
                  min="1"
                  value="1"
                  required
                >
              </td>
              <td class="text-right num kasir-subtotal"><strong>Rp 0</strong></td>
              <td>
                <button type="button" class="btn btn-danger btn-sm btn-hapus-baris">Hapus</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div style="margin-top: 12px;">
        <button type="button" id="btnTambahItem" class="btn btn-secondary btn-sm">+ Tambah Baris Produk</button>
      </div>

      <div class="kasir-summary-box">
        <div>
          <div class="kasir-total-label">Total Pembayaran</div>
          <div class="kasir-total-nilai" id="kasirGrandTotal">Rp 0</div>
        </div>
        <div class="form-actions" style="margin-top: 0;">
          <button type="submit" class="btn btn-primary">Simpan Transaksi &amp; Cetak Struk</button>
        </div>
      </div>
    </form>
  </div>
</section>
<?php else: ?>
<section class="stats-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
  <div class="stat-card">
    <div class="stat-label">Pesanan Kasir Hari Ini</div>
    <div class="stat-value" id="kasirLiveJumlahTrx"><?= (int) ($ringkasanHariIni['jumlah_trx'] ?? 0) ?></div>
    <div class="stat-note">Transaksi diterima oleh Staf Operasional hari ini</div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Unit Terjual Hari Ini</div>
    <div class="stat-value" id="kasirLiveTotalUnit"><?= number_format((int) ($ringkasanHariIni['total_unit'] ?? 0), 0, ',', '.') ?> unit</div>
    <div class="stat-note">Total barang kerajinan keluar melalui kasir</div>
  </div>

  <div class="stat-card" style="border-color: var(--accent-border); background-color: var(--accent-soft);">
    <div class="stat-label" style="color: var(--accent);">Omzet Kasir Hari Ini</div>
    <div class="stat-value" style="color: var(--accent);" id="kasirLiveOmzet"><?= formatRupiah($ringkasanHariIni['omzet_hari_ini'] ?? 0) ?></div>
    <div class="stat-note">Terhubung real-time dengan kasir Staf</div>
  </div>
</section>
<?php endif; ?>

<section class="card" data-kasir-realtime-url="<?= e(BASE_URL) ?>/pages/penjualan.php?ajax=1">
  <div class="card-header">
    <div>
      <h2 class="card-title">Riwayat Transaksi Kasir Terbaru</h2>
      <p class="card-subtitle">
        <?= $isPengelola
            ? 'Mode pemantauan Pengelola Pusat — transaksi kasir hanya diinput oleh Staf Operasional dan diperbarui otomatis secara real-time.'
            : 'Daftar 25 transaksi penjualan terakhir di galeri.' ?>
      </p>
    </div>
    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
      <span class="badge badge-success" id="kasirRealtimeBadge">
        Live Real-Time · <span id="kasirLastUpdate"><?= e(date('H:i:s')) ?></span> WIB
      </span>
      <?php if ($isPengelola): ?>
        <a href="<?= e(BASE_URL) ?>/pages/laporan.php" class="btn btn-secondary btn-sm">Buka Laporan Real-Time</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="table-toolbar">
    <input
      type="text"
      class="form-control search-input"
      id="searchRiwayatPenjualan"
      placeholder="Cari nomor transaksi, produk, kasir, atau metode bayar..."
      data-table-search="#tabelRiwayatPenjualan"
    >
  </div>

  <div class="table-responsive">
    <table class="data-table" id="tabelRiwayatPenjualan">
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal &amp; Waktu</th>
          <th>Kasir</th>
          <th>Metode Bayar</th>
          <th>Rincian Pesanan</th>
          <th class="text-right">Jumlah Item</th>
          <th class="text-right">Total Bayar</th>
          <th>Struk</th>
        </tr>
      </thead>
      <tbody id="tbodyRiwayatPenjualan">
        <?php if (empty($riwayatTransaksi)): ?>
          <tr>
            <td colspan="8" class="empty-state">Belum ada transaksi penjualan tercatat.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($riwayatTransaksi as $trx):
            $kasirNama = $trx['kasir_oleh'] ?: 'staf';
            $kataKunci = $trx['id_transaksi'] . ' ' . $trx['metode_bayar'] . ' ' . $trx['tanggal_transaksi'] . ' ' . $kasirNama . ' ' . ($trx['ringkasan_item'] ?? '');
          ?>
          <tr data-search="<?= e($kataKunci) ?>">
            <td><span class="kode-id"><?= e($trx['id_transaksi']) ?></span></td>
            <td><?= e(formatTanggalIndo($trx['tanggal_transaksi'], true)) ?></td>
            <td><?= e($kasirNama) ?></td>
            <td><span class="badge badge-neutral"><?= e($trx['metode_bayar']) ?></span></td>
            <td style="max-width: 260px; font-size: 12.5px; color: var(--text-muted);"><?= e($trx['ringkasan_item'] ?: '-') ?></td>
            <td class="text-right num"><?= (int) $trx['total_unit'] ?> unit (<?= (int) $trx['jumlah_baris'] ?> jenis)</td>
            <td class="text-right num"><strong><?= formatRupiah($trx['total_bayar']) ?></strong></td>
            <td>
              <a href="<?= e(BASE_URL) ?>/pages/cetak_nota.php?jenis=penjualan&id=<?= urlencode($trx['id_transaksi']) ?>" class="btn btn-secondary btn-sm">Lihat / Cetak</a>
            </td>
          </tr>
          <?php endforeach; ?>
          <tr class="js-empty-row" style="display: none;">
            <td colspan="8" class="empty-state">Tidak ada transaksi yang cocok dengan pencarian.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
