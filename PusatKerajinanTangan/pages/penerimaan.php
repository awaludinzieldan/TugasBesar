<?php
/**
 * Pencatatan Penerimaan Kerajinan Masuk (Staf Operasional & Pengelola Pusat).
 * BR-01: jumlah_masuk > 0.
 * DC-02: Transaksi PDO untuk insert penerimaan_kerajinan + update stok_tercatat secara atomik.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat', 'Staf Operasional']);
$pdo = getKoneksi();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/penerimaan.php');
    }

    $idProduk      = trim((string) ($_POST['id_produk'] ?? ''));
    $idPerajin     = trim((string) ($_POST['id_perajin'] ?? ''));
    $jumlahMasuk   = (int) ($_POST['jumlah_masuk'] ?? 0);
    $tanggalTerima = trim((string) ($_POST['tanggal_terima'] ?? ''));

    // Validasi BR-01
    if ($idProduk === '' || $idPerajin === '' || $tanggalTerima === '') {
        setFlash('warning', 'Produk, perajin mitra, dan tanggal terima wajib diisi.');
        redirect('/pages/penerimaan.php');
    }

    if ($jumlahMasuk <= 0) {
        setFlash('warning', 'Jumlah masuk wajib lebih dari 0 (BR-01). Pencatatan dibatalkan.');
        redirect('/pages/penerimaan.php');
    }

    $dt = DateTime::createFromFormat('Y-m-d', $tanggalTerima);
    if (!$dt || $dt->format('Y-m-d') !== $tanggalTerima) {
        setFlash('warning', 'Format tanggal terima tidak valid.');
        redirect('/pages/penerimaan.php');
    }

    try {
        $pdo->beginTransaction();

        // Kunci baris produk & pastikan produk serta perajin ada
        $stmtProd = $pdo->prepare('SELECT id_produk, nama_produk, stok_tercatat FROM produk_kerajinan WHERE id_produk = :id FOR UPDATE');
        $stmtProd->execute([':id' => $idProduk]);
        $produk = $stmtProd->fetch();

        if (!$produk) {
            throw new RuntimeException('Produk kerajinan tidak ditemukan di basis data.');
        }

        $stmtPerajin = $pdo->prepare('SELECT id_perajin FROM perajin_mitra WHERE id_perajin = :id LIMIT 1');
        $stmtPerajin->execute([':id' => $idPerajin]);
        if (!$stmtPerajin->fetch()) {
            throw new RuntimeException('Perajin mitra tidak ditemukan di basis data.');
        }

        $idPenerimaan = buatIdHarian($pdo, 'penerimaan_kerajinan', 'id_penerimaan', 'TRM', $tanggalTerima);

        $stmtIns = $pdo->prepare(
            'INSERT INTO penerimaan_kerajinan (id_penerimaan, id_produk, id_perajin, jumlah_masuk, tanggal_terima)
             VALUES (:id_penerimaan, :id_produk, :id_perajin, :jumlah_masuk, :tanggal_terima)'
        );
        $stmtIns->execute([
            ':id_penerimaan'  => $idPenerimaan,
            ':id_produk'      => $idProduk,
            ':id_perajin'     => $idPerajin,
            ':jumlah_masuk'   => $jumlahMasuk,
            ':tanggal_terima' => $tanggalTerima,
        ]);

        $stmtUpd = $pdo->prepare(
            'UPDATE produk_kerajinan
             SET stok_tercatat = stok_tercatat + :jumlah
             WHERE id_produk = :id_produk'
        );
        $stmtUpd->execute([
            ':jumlah'    => $jumlahMasuk,
            ':id_produk' => $idProduk,
        ]);

        $pdo->commit();

        setFlash('success', "Penerimaan {$produk['nama_produk']} (+{$jumlahMasuk}) berhasil dicatat dengan nomor {$idPenerimaan}.");
        redirect('/pages/cetak_nota.php?jenis=penerimaan&id=' . urlencode($idPenerimaan) . '&baru=1');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pesan = $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan penerimaan kerajinan. Perubahan dibatalkan.';
        setFlash('danger', $pesan);
        redirect('/pages/penerimaan.php');
    }
}

$produkPraPilih = trim((string) ($_GET['produk'] ?? ''));

$daftarProduk = $pdo->query(
    'SELECT id_produk, id_perajin, nama_produk, kategori, satuan, stok_tercatat
     FROM produk_kerajinan
     ORDER BY nama_produk ASC'
)->fetchAll();

$daftarPerajin = $pdo->query(
    'SELECT id_perajin, nama_perajin, kategori_kriya
     FROM perajin_mitra
     ORDER BY nama_perajin ASC'
)->fetchAll();

$riwayatPenerimaan = $pdo->query(
    'SELECT r.*, p.nama_produk, p.satuan, m.nama_perajin
     FROM penerimaan_kerajinan r
     JOIN produk_kerajinan p ON p.id_produk = r.id_produk
     JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
     ORDER BY r.tanggal_terima DESC, r.created_at DESC
     LIMIT 25'
)->fetchAll();

$judulHalaman = 'Penerimaan Kerajinan Masuk';
$halamanAktif = 'penerimaan';
include __DIR__ . '/../includes/header.php';
?>

<div class="split-grid" style="grid-template-columns: 1fr 1.5fr;">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Catat Barang Masuk</h2>
        <p class="card-subtitle">Stok produk otomatis bertambah setelah penerimaan disimpan.</p>
      </div>
    </div>
    <div class="card-body">
      <form method="post" action="<?= e(BASE_URL) ?>/pages/penerimaan.php">
        <?= csrfInput() ?>

        <div class="form-group">
          <label class="form-label" for="penerimaan_id_produk">Produk Kerajinan</label>
          <select id="penerimaan_id_produk" name="id_produk" class="form-control" required data-auto-sync="1">
            <option value="">-- Pilih Produk Kerajinan --</option>
            <?php foreach ($daftarProduk as $p): ?>
              <option
                value="<?= e($p['id_produk']) ?>"
                data-perajin="<?= e($p['id_perajin']) ?>"
                data-stok="<?= (int) $p['stok_tercatat'] ?>"
                data-satuan="<?= e($p['satuan']) ?>"
                <?= $produkPraPilih === $p['id_produk'] ? 'selected' : '' ?>
              >
                <?= e($p['nama_produk']) ?> (<?= e($p['id_produk']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-hint" id="penerimaan_info_stok">Pilih produk untuk melihat stok tercatat saat ini.</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="penerimaan_id_perajin">Perajin Mitra Penyetor</label>
          <select id="penerimaan_id_perajin" name="id_perajin" class="form-control" required>
            <option value="">-- Pilih Perajin Mitra --</option>
            <?php foreach ($daftarPerajin as $m): ?>
              <option value="<?= e($m['id_perajin']) ?>">
                <?= e($m['nama_perajin']) ?> (<?= e($m['kategori_kriya']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="jumlah_masuk">Jumlah Masuk</label>
            <input
              type="number"
              id="jumlah_masuk"
              name="jumlah_masuk"
              class="form-control"
              min="1"
              required
              placeholder="Contoh: 10"
            >
            <div class="form-hint">Wajib lebih dari 0.</div>
          </div>

          <div class="form-group">
            <label class="form-label" for="tanggal_terima">Tanggal Terima</label>
            <input
              type="date"
              id="tanggal_terima"
              name="tanggal_terima"
              class="form-control"
              value="<?= e(date('Y-m-d')) ?>"
              required
            >
          </div>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary">Simpan &amp; Buat Tanda Terima</button>
        </div>
      </form>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Riwayat Penerimaan Terbaru</h2>
        <p class="card-subtitle">Klik "Cetak Nota" untuk mencetak tanda terima perajin.</p>
      </div>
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
              <td><strong><?= e($r['nama_produk']) ?></strong></td>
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
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
