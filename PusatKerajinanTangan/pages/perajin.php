<?php
/**
 * Kelola Data Perajin Mitra Tunggal (Khusus Pengelola Pusat).
 * Sistem hanya menggunakan 1 perajin mitra terpadu yang mencakup seluruh barang kerajinan.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat']);
$pdo = getKoneksi();

$perajinUtama = pastikanPerajinTunggal($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/perajin.php');
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'ubah') {
        $namaPerajin   = trim((string) ($_POST['nama_perajin'] ?? ''));
        $kategoriKriya = trim((string) ($_POST['kategori_kriya'] ?? 'Semua Kategori Kriya'));
        $kontakAlamat  = trim((string) ($_POST['kontak_alamat'] ?? ''));

        if ($namaPerajin === '') {
            setFlash('warning', 'Nama perajin wajib diisi.');
            redirect('/pages/perajin.php');
        }

        if ($kategoriKriya === '') {
            $kategoriKriya = 'Semua Kategori Kriya';
        }

        try {
            $stmt = $pdo->prepare(
                'UPDATE perajin_mitra
                 SET nama_perajin = :nama, kategori_kriya = :kategori, kontak_alamat = :kontak
                 WHERE id_perajin = :id'
            );
            $stmt->execute([
                ':id'       => $perajinUtama['id_perajin'],
                ':nama'     => $namaPerajin,
                ':kategori' => $kategoriKriya,
                ':kontak'   => $kontakAlamat,
            ]);
            setFlash('success', "Profil perajin mitra \"$namaPerajin\" berhasil diperbarui.");
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal menyimpan pembaruan data perajin mitra.');
        }

        redirect('/pages/perajin.php');
    }

    if ($aksi === 'tambah' || $aksi === 'hapus') {
        setFlash('warning', 'Sistem hanya menggunakan 1 Perajin Mitra terpadu yang mencakup seluruh barang kerajinan.');
        redirect('/pages/perajin.php');
    }
}

// Muat ulang data terbaru
$stmtUtama = $pdo->prepare(
    'SELECT m.*,
            (SELECT COUNT(*) FROM produk_kerajinan p WHERE p.id_perajin = m.id_perajin) AS jumlah_produk
     FROM perajin_mitra m
     WHERE m.id_perajin = :id
     LIMIT 1'
);
$stmtUtama->execute([':id' => $perajinUtama['id_perajin']]);
$perajin = $stmtUtama->fetch() ?: $perajinUtama;

// Daftar semua barang kerajinan yang dicakup oleh perajin tunggal ini
$stmtProduk = $pdo->prepare(
    'SELECT id_produk, nama_produk, kategori, satuan, harga_jual, stok_tercatat, batas_minimum
     FROM produk_kerajinan
     WHERE id_perajin = :id
     ORDER BY kategori ASC, nama_produk ASC'
);
$stmtProduk->execute([':id' => $perajin['id_perajin']]);
$daftarProduk = $stmtProduk->fetchAll();

$judulHalaman = 'Data Perajin Mitra';
$halamanAktif = 'perajin';
include __DIR__ . '/../includes/header.php';
?>

<div class="split-grid" style="grid-template-columns: 1fr 1.6fr;">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Profil Perajin Mitra Terpadu</h2>
        <p class="card-subtitle">Hanya 1 perajin mitra yang mencakup seluruh produk dan kategori kerajinan di galeri.</p>
      </div>
    </div>
    <div class="card-body">
      <form method="post" action="<?= e(BASE_URL) ?>/pages/perajin.php">
        <?= csrfInput() ?>
        <input type="hidden" name="aksi" value="ubah">

        <div class="form-group">
          <label class="form-label">Kode Perajin</label>
          <input type="text" class="form-control" value="<?= e($perajin['id_perajin']) ?>" readonly>
        </div>

        <div class="form-group">
          <label class="form-label" for="nama_perajin">Nama Perajin / Sentra Mitra</label>
          <input
            type="text"
            id="nama_perajin"
            name="nama_perajin"
            class="form-control"
            maxlength="100"
            required
            placeholder="Misal: Perajin Mitra RumahKriya"
            value="<?= e($perajin['nama_perajin'] ?? '') ?>"
          >
        </div>

        <div class="form-group">
          <label class="form-label" for="kategori_kriya">Cakupan Kategori Kriya</label>
          <input
            type="text"
            id="kategori_kriya"
            name="kategori_kriya"
            class="form-control"
            maxlength="50"
            required
            value="<?= e($perajin['kategori_kriya'] ?: 'Semua Kategori Kriya') ?>"
          >
          <div class="form-hint">Mencakup seluruh kategori barang kerajinan di katalog galeri.</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="kontak_alamat">Kontak &amp; Alamat Lengkap</label>
          <textarea
            id="kontak_alamat"
            name="kontak_alamat"
            class="form-control"
            placeholder="Nomor telepon / WhatsApp dan alamat bengkel kerja"
          ><?= e($perajin['kontak_alamat'] ?? '') ?></textarea>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary">Simpan Profil Perajin</button>
        </div>
      </form>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Barang Kerajinan yang Dicakup</h2>
        <p class="card-subtitle">
          <strong><?= e($perajin['nama_perajin']) ?></strong> mencakup
          <strong><?= count($daftarProduk) ?> produk kerajinan</strong> dari seluruh kategori kriya.
        </p>
      </div>
      <a href="<?= e(BASE_URL) ?>/pages/produk.php" class="btn btn-secondary btn-sm">Kelola Katalog Produk</a>
    </div>

    <div class="table-toolbar">
      <input
        type="text"
        class="form-control search-input"
        placeholder="Cari produk atau kategori kerajinan..."
        data-table-search="#tabelProdukPerajin"
      >
    </div>

    <div class="table-responsive">
      <table class="data-table" id="tabelProdukPerajin">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Produk Kerajinan</th>
            <th>Kategori</th>
            <th class="text-right">Stok</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($daftarProduk)): ?>
            <tr>
              <td colspan="5" class="empty-state">Belum ada produk kerajinan terdaftar.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($daftarProduk as $p):
              $status = statusStokProduk((int) $p['stok_tercatat'], (int) $p['batas_minimum']);
              $kataKunci = $p['id_produk'] . ' ' . $p['nama_produk'] . ' ' . $p['kategori'];
            ?>
            <tr data-search="<?= e($kataKunci) ?>">
              <td><span class="kode-id"><?= e($p['id_produk']) ?></span></td>
              <td>
                <div class="product-cell">
                  <img src="<?= e(fotoProduk($p['kategori'])) ?>" alt="<?= e($p['nama_produk']) ?>" class="product-thumb">
                  <strong><?= e($p['nama_produk']) ?></strong>
                </div>
              </td>
              <td><span class="badge badge-neutral"><?= e($p['kategori']) ?></span></td>
              <td class="text-right num"><strong><?= (int) $p['stok_tercatat'] ?></strong> <?= e($p['satuan']) ?></td>
              <td><span class="badge <?= e($status['kelas']) ?>"><?= e($status['label']) ?></span></td>
            </tr>
            <?php endforeach; ?>
            <tr class="js-empty-row" style="display: none;">
              <td colspan="5" class="empty-state">Tidak ada produk yang cocok dengan pencarian Anda.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
