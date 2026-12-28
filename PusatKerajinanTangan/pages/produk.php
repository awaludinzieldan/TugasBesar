<?php
/**
 * Katalog Produk Kerajinan & Pemantauan Stok.
 * Pengelola Pusat: CRUD penuh (dengan perlindungan ON DELETE RESTRICT).
 * Staf Operasional: Hanya baca + pencarian cepat & filter stok perlu restock.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat', 'Staf Operasional']);
$isPengelola = adalahPengelola();
$pdo = getKoneksi();

// Tangani aksi CRUD khusus Pengelola Pusat
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isPengelola) {
        http_response_code(403);
        setFlash('danger', 'Akses ditolak. Hanya Pengelola Pusat yang dapat mengubah katalog produk.');
        redirect('/pages/produk.php');
    }

    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        redirect('/pages/produk.php');
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah' || $aksi === 'ubah') {
        $idProduk     = trim((string) ($_POST['id_produk'] ?? ''));
        $idPerajin    = trim((string) ($_POST['id_perajin'] ?? ''));
        $namaProduk   = trim((string) ($_POST['nama_produk'] ?? ''));
        $kategori     = trim((string) ($_POST['kategori'] ?? ''));
        $satuan       = trim((string) ($_POST['satuan'] ?? ''));
        $hargaJual    = (float) ($_POST['harga_jual'] ?? 0);
        $stokTercatat = (int) ($_POST['stok_tercatat'] ?? 0);
        $batasMinimum = (int) ($_POST['batas_minimum'] ?? 0);

        if ($idPerajin === '' || $namaProduk === '' || $kategori === '' || $satuan === '') {
            setFlash('warning', 'Perajin mitra, nama produk, kategori, dan satuan wajib diisi.');
            redirect('/pages/produk.php' . ($aksi === 'ubah' && $idProduk !== '' ? '?edit=' . urlencode($idProduk) : ''));
        }

        if ($hargaJual <= 0 || $stokTercatat < 0 || $batasMinimum < 0) {
            setFlash('warning', 'Harga jual harus lebih dari 0, serta stok dan batas minimum tidak boleh negatif.');
            redirect('/pages/produk.php' . ($aksi === 'ubah' && $idProduk !== '' ? '?edit=' . urlencode($idProduk) : ''));
        }

        try {
            if ($aksi === 'tambah') {
                $idBaru = buatIdMaster($pdo, 'produk_kerajinan', 'id_produk', 'PRD-', 3);
                $stmt = $pdo->prepare(
                    'INSERT INTO produk_kerajinan
                        (id_produk, id_perajin, nama_produk, kategori, satuan, harga_jual, stok_tercatat, batas_minimum)
                     VALUES
                        (:id, :id_perajin, :nama, :kategori, :satuan, :harga, :stok, :batas)'
                );
                $stmt->execute([
                    ':id'         => $idBaru,
                    ':id_perajin' => $idPerajin,
                    ':nama'       => $namaProduk,
                    ':kategori'   => $kategori,
                    ':satuan'     => $satuan,
                    ':harga'      => $hargaJual,
                    ':stok'       => $stokTercatat,
                    ':batas'      => $batasMinimum,
                ]);
                setFlash('success', "Produk \"$namaProduk\" ($idBaru) berhasil ditambahkan ke katalog.");
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE produk_kerajinan
                     SET id_perajin = :id_perajin,
                         nama_produk = :nama,
                         kategori = :kategori,
                         satuan = :satuan,
                         harga_jual = :harga,
                         stok_tercatat = :stok,
                         batas_minimum = :batas
                     WHERE id_produk = :id'
                );
                $stmt->execute([
                    ':id'         => $idProduk,
                    ':id_perajin' => $idPerajin,
                    ':nama'       => $namaProduk,
                    ':kategori'   => $kategori,
                    ':satuan'     => $satuan,
                    ':harga'      => $hargaJual,
                    ':stok'       => $stokTercatat,
                    ':batas'      => $batasMinimum,
                ]);
                setFlash('success', "Data produk \"$namaProduk\" berhasil diperbarui.");
            }
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal menyimpan data produk. Pastikan perajin mitra yang dipilih valid.');
        }

        redirect('/pages/produk.php');
    }

    if ($aksi === 'hapus') {
        $idHapus = trim((string) ($_POST['id_produk'] ?? ''));
        if ($idHapus !== '') {
            try {
                $stmt = $pdo->prepare('DELETE FROM produk_kerajinan WHERE id_produk = :id');
                $stmt->execute([':id' => $idHapus]);
                setFlash('success', "Produk ($idHapus) berhasil dihapus dari katalog.");
            } catch (PDOException $e) {
                setFlash('danger', pesanErrorRelasi($e, 'produk'));
            }
        }
        redirect('/pages/produk.php');
    }
}

// Data perajin untuk dropdown (khusus Pengelola)
$daftarPerajin = $pdo->query('SELECT id_perajin, nama_perajin, kategori_kriya FROM perajin_mitra ORDER BY nama_perajin ASC')->fetchAll();

// Mode edit
$dataEdit = null;
if ($isPengelola && !empty($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM produk_kerajinan WHERE id_produk = :id LIMIT 1');
    $stmt->execute([':id' => trim((string) $_GET['edit'])]);
    $dataEdit = $stmt->fetch() ?: null;
}

// Parameter pencarian dan filter restock
$cari   = trim((string) ($_GET['q'] ?? ''));
$filter = ($_GET['filter'] ?? 'semua') === 'restock' ? 'restock' : 'semua';

$sql = 'SELECT p.*, m.nama_perajin
        FROM produk_kerajinan p
        JOIN perajin_mitra m ON m.id_perajin = p.id_perajin
        WHERE 1=1';
$params = [];

if ($filter === 'restock') {
    $sql .= ' AND p.stok_tercatat <= p.batas_minimum';
}
if ($cari !== '') {
    $sql .= ' AND (p.nama_produk LIKE :q1 OR p.kategori LIKE :q2 OR m.nama_perajin LIKE :q3 OR p.id_produk LIKE :q4)';
    $pola = '%' . $cari . '%';
    $params[':q1'] = $pola;
    $params[':q2'] = $pola;
    $params[':q3'] = $pola;
    $params[':q4'] = $pola;
}
$sql .= ' ORDER BY (p.stok_tercatat <= p.batas_minimum) DESC, p.nama_produk ASC';

$stmtProduk = $pdo->prepare($sql);
$stmtProduk->execute($params);
$daftarProduk = $stmtProduk->fetchAll();

$jumlahRestock = (int) $pdo->query('SELECT COUNT(*) FROM produk_kerajinan WHERE stok_tercatat <= batas_minimum')->fetchColumn();

$opsiKategori = ['Anyaman Bambu', 'Batik Tulis', 'Gerabah & Keramik', 'Ukiran Kayu', 'Tenun Tradisional', 'Kulit & Logam', 'Lainnya'];
$opsiSatuan   = ['pcs', 'set', 'lembar', 'kodi', 'pasang'];

$judulHalaman = $isPengelola ? 'Katalog Produk Kerajinan' : 'Katalog & Status Stok';
$halamanAktif = 'produk';
include __DIR__ . '/../includes/header.php';
?>

<section class="kriya-strip" aria-label="Galeri kategori kriya">
  <a href="?filter=<?= e($filter) ?>&q=Anyaman+Bambu" class="kriya-tile">
    <img src="<?= e(BASE_URL) ?>/assets/img/kriya-anyaman.jpg" alt="Kerajinan Anyaman Bambu">
    <div class="kriya-tile-label">Anyaman Bambu</div>
  </a>
  <a href="?filter=<?= e($filter) ?>&q=Batik+Tulis" class="kriya-tile">
    <img src="<?= e(BASE_URL) ?>/assets/img/kriya-batik.jpg" alt="Kerajinan Batik Tulis">
    <div class="kriya-tile-label">Batik Tulis</div>
  </a>
  <a href="?filter=<?= e($filter) ?>&q=Gerabah" class="kriya-tile">
    <img src="<?= e(BASE_URL) ?>/assets/img/kriya-gerabah.jpg" alt="Kerajinan Gerabah dan Keramik">
    <div class="kriya-tile-label">Gerabah &amp; Keramik</div>
  </a>
  <a href="?filter=<?= e($filter) ?>&q=Ukiran+Kayu" class="kriya-tile">
    <img src="<?= e(BASE_URL) ?>/assets/img/kriya-ukiran.jpg" alt="Kerajinan Ukiran Kayu">
    <div class="kriya-tile-label">Ukiran Kayu</div>
  </a>
  <a href="?filter=<?= e($filter) ?>&q=Tenun+Tradisional" class="kriya-tile">
    <img src="<?= e(BASE_URL) ?>/assets/img/kriya-tenun.jpg" alt="Kerajinan Tenun Tradisional">
    <div class="kriya-tile-label">Tenun Tradisional</div>
  </a>
</section>

<?php if ($isPengelola): ?>
<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title"><?= $dataEdit ? 'Ubah Data Produk Kerajinan' : 'Tambah Produk Kerajinan Baru' ?></h2>
      <p class="card-subtitle">Kelola harga jual, perajin pemasok, serta batas minimum stok galeri.</p>
    </div>
    <?php if ($dataEdit): ?>
      <a href="<?= e(BASE_URL) ?>/pages/produk.php" class="btn btn-secondary btn-sm">Buat Produk Baru</a>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <form method="post" action="<?= e(BASE_URL) ?>/pages/produk.php">
      <?= csrfInput() ?>
      <input type="hidden" name="aksi" value="<?= $dataEdit ? 'ubah' : 'tambah' ?>">
      <?php if ($dataEdit): ?>
        <input type="hidden" name="id_produk" value="<?= e($dataEdit['id_produk']) ?>">
      <?php endif; ?>

      <div class="form-grid-3">
        <div class="form-group">
          <label class="form-label" for="nama_produk">Nama Produk</label>
          <input
            type="text"
            id="nama_produk"
            name="nama_produk"
            class="form-control"
            maxlength="100"
            required
            placeholder="Misal: Vas Gerabah Terakota"
            value="<?= e($dataEdit['nama_produk'] ?? '') ?>"
          >
        </div>

        <div class="form-group">
          <label class="form-label" for="id_perajin">Perajin Mitra</label>
          <select id="id_perajin" name="id_perajin" class="form-control" required>
            <option value="">-- Pilih Perajin Mitra --</option>
            <?php
              $perajinDipilih = $dataEdit['id_perajin'] ?? '';
              foreach ($daftarPerajin as $m):
            ?>
              <option value="<?= e($m['id_perajin']) ?>" <?= $perajinDipilih === $m['id_perajin'] ? 'selected' : '' ?>>
                <?= e($m['nama_perajin']) ?> (<?= e($m['kategori_kriya']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="kategori">Kategori Produk</label>
          <select id="kategori" name="kategori" class="form-control" required>
            <option value="">-- Pilih Kategori --</option>
            <?php
              $katDipilih = $dataEdit['kategori'] ?? '';
              foreach ($opsiKategori as $kat):
            ?>
              <option value="<?= e($kat) ?>" <?= $katDipilih === $kat ? 'selected' : '' ?>><?= e($kat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="satuan">Satuan</label>
          <select id="satuan" name="satuan" class="form-control" required>
            <?php
              $satDipilih = $dataEdit['satuan'] ?? 'pcs';
              foreach ($opsiSatuan as $sat):
            ?>
              <option value="<?= e($sat) ?>" <?= $satDipilih === $sat ? 'selected' : '' ?>><?= e($sat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="harga_jual">Harga Jual (Rp)</label>
          <input
            type="number"
            id="harga_jual"
            name="harga_jual"
            class="form-control"
            min="100"
            step="100"
            required
            placeholder="0"
            value="<?= e(isset($dataEdit['harga_jual']) ? (string) (int) $dataEdit['harga_jual'] : '') ?>"
          >
        </div>

        <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
          <div>
            <label class="form-label" for="stok_tercatat">Stok Awal / Tercatat</label>
            <input
              type="number"
              id="stok_tercatat"
              name="stok_tercatat"
              class="form-control"
              min="0"
              required
              value="<?= e(isset($dataEdit['stok_tercatat']) ? (string) $dataEdit['stok_tercatat'] : '0') ?>"
            >
          </div>
          <div>
            <label class="form-label" for="batas_minimum">Batas Minimum</label>
            <input
              type="number"
              id="batas_minimum"
              name="batas_minimum"
              class="form-control"
              min="0"
              required
              value="<?= e(isset($dataEdit['batas_minimum']) ? (string) $dataEdit['batas_minimum'] : '5') ?>"
            >
          </div>
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $dataEdit ? 'Simpan Perubahan Produk' : 'Simpan ke Katalog' ?></button>
        <?php if ($dataEdit): ?>
          <a href="<?= e(BASE_URL) ?>/pages/produk.php" class="btn btn-secondary">Batal Ubah</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</section>
<?php endif; ?>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Daftar Produk Kerajinan</h2>
      <p class="card-subtitle">
        Menampilkan <?= count($daftarProduk) ?> produk.
        <?= !$isPengelola ? 'Mode lihat saja untuk Staf Operasional.' : '' ?>
      </p>
    </div>

    <div class="filter-tabs">
      <a href="?filter=semua<?= $cari !== '' ? '&q=' . urlencode($cari) : '' ?>" class="filter-tab <?= $filter === 'semua' ? 'active' : '' ?>">
        Semua Produk
      </a>
      <a href="?filter=restock<?= $cari !== '' ? '&q=' . urlencode($cari) : '' ?>" class="filter-tab <?= $filter === 'restock' ? 'active' : '' ?>">
        Perlu Restock (<?= $jumlahRestock ?>)
      </a>
    </div>
  </div>

  <div class="table-toolbar">
    <form method="get" action="<?= e(BASE_URL) ?>/pages/produk.php" class="toolbar-group" style="flex: 1;">
      <input type="hidden" name="filter" value="<?= e($filter) ?>">
      <input
        type="text"
        name="q"
        class="form-control search-input"
        placeholder="Cari nama produk, kategori, atau perajin..."
        value="<?= e($cari) ?>"
        data-table-search="#tabelProduk"
      >
      <button type="submit" class="btn btn-secondary btn-sm">Cari</button>
      <?php if ($cari !== ''): ?>
        <a href="?filter=<?= e($filter) ?>" class="btn btn-secondary btn-sm">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-responsive">
    <table class="data-table" id="tabelProduk">
      <thead>
        <tr>
          <th>Kode</th>
          <th>Nama Produk</th>
          <th>Kategori</th>
          <th>Perajin Mitra</th>
          <th class="text-right">Harga Jual</th>
          <th class="text-right">Stok</th>
          <th class="text-right">Batas Min.</th>
          <th>Status Stok</th>
          <?php if ($isPengelola): ?>
            <th>Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($daftarProduk)): ?>
          <tr>
            <td colspan="<?= $isPengelola ? 9 : 8 ?>" class="empty-state">Tidak ada produk kerajinan ditemukan.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($daftarProduk as $p):
            $status = statusStokProduk((int) $p['stok_tercatat'], (int) $p['batas_minimum']);
            $kataKunci = $p['id_produk'] . ' ' . $p['nama_produk'] . ' ' . $p['kategori'] . ' ' . $p['nama_perajin'];
          ?>
          <tr data-search="<?= e($kataKunci) ?>">
            <td><span class="kode-id"><?= e($p['id_produk']) ?></span></td>
            <td>
              <div class="product-cell">
                <img src="<?= e(fotoProduk($p['kategori'])) ?>" alt="<?= e($p['nama_produk']) ?>" class="product-thumb">
                <strong><?= e($p['nama_produk']) ?></strong>
              </div>
            </td>
            <td><?= e($p['kategori']) ?></td>
            <td><?= e($p['nama_perajin']) ?></td>
            <td class="text-right num"><?= formatRupiah($p['harga_jual']) ?></td>
            <td class="text-right num"><strong><?= (int) $p['stok_tercatat'] ?></strong> <?= e($p['satuan']) ?></td>
            <td class="text-right num"><?= (int) $p['batas_minimum'] ?> <?= e($p['satuan']) ?></td>
            <td><span class="badge <?= e($status['kelas']) ?>"><?= e($status['label']) ?></span></td>
            <?php if ($isPengelola): ?>
            <td>
              <div class="aksi-kolom">
                <a href="?edit=<?= urlencode($p['id_produk']) ?>" class="btn btn-secondary btn-sm">Ubah</a>
                <form method="post" action="<?= e(BASE_URL) ?>/pages/produk.php" onsubmit="return confirm('Hapus produk ini? Produk yang memiliki riwayat penerimaan atau penjualan tidak dapat dihapus.');">
                  <?= csrfInput() ?>
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_produk" value="<?= e($p['id_produk']) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                </form>
              </div>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
          <tr class="js-empty-row" style="display: none;">
            <td colspan="<?= $isPengelola ? 9 : 8 ?>" class="empty-state">Tidak ada produk yang cocok dengan kata kunci pencarian.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
