<?php
/**
 * Kelola Data Perajin Mitra (CRUD Lengkap — Khusus Pengelola Pusat).
 * Menangani pembatasan ON DELETE RESTRICT secara ramah Bahasa Indonesia.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat']);
$pdo = getKoneksi();

// Proses simpan (tambah / ubah) dan hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/perajin.php');
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah' || $aksi === 'ubah') {
        $idPerajin     = trim((string) ($_POST['id_perajin'] ?? ''));
        $namaPerajin   = trim((string) ($_POST['nama_perajin'] ?? ''));
        $kategoriKriya = trim((string) ($_POST['kategori_kriya'] ?? ''));
        $kontakAlamat  = trim((string) ($_POST['kontak_alamat'] ?? ''));

        if ($namaPerajin === '' || $kategoriKriya === '') {
            setFlash('warning', 'Nama perajin dan kategori kriya wajib diisi.');
            redirect('/pages/perajin.php' . ($aksi === 'ubah' && $idPerajin !== '' ? '?edit=' . urlencode($idPerajin) : ''));
        }

        try {
            if ($aksi === 'tambah') {
                $idBaru = buatIdMaster($pdo, 'perajin_mitra', 'id_perajin', 'PRJ-', 3);
                $stmt = $pdo->prepare(
                    'INSERT INTO perajin_mitra (id_perajin, nama_perajin, kategori_kriya, kontak_alamat)
                     VALUES (:id, :nama, :kategori, :kontak)'
                );
                $stmt->execute([
                    ':id'       => $idBaru,
                    ':nama'     => $namaPerajin,
                    ':kategori' => $kategoriKriya,
                    ':kontak'   => $kontakAlamat,
                ]);
                setFlash('success', "Perajin mitra \"$namaPerajin\" ($idBaru) berhasil ditambahkan.");
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE perajin_mitra
                     SET nama_perajin = :nama, kategori_kriya = :kategori, kontak_alamat = :kontak
                     WHERE id_perajin = :id'
                );
                $stmt->execute([
                    ':id'       => $idPerajin,
                    ':nama'     => $namaPerajin,
                    ':kategori' => $kategoriKriya,
                    ':kontak'   => $kontakAlamat,
                ]);
                setFlash('success', "Data perajin mitra \"$namaPerajin\" berhasil diperbarui.");
            }
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal menyimpan data perajin mitra.');
        }

        redirect('/pages/perajin.php');
    }

    if ($aksi === 'hapus') {
        $idHapus = trim((string) ($_POST['id_perajin'] ?? ''));
        if ($idHapus !== '') {
            try {
                $stmt = $pdo->prepare('DELETE FROM perajin_mitra WHERE id_perajin = :id');
                $stmt->execute([':id' => $idHapus]);
                setFlash('success', "Data perajin ($idHapus) berhasil dihapus.");
            } catch (PDOException $e) {
                setFlash('danger', pesanErrorRelasi($e, 'perajin'));
            }
        }
        redirect('/pages/perajin.php');
    }
}

// Mode edit jika ada parameter ?edit=
$dataEdit = null;
if (!empty($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM perajin_mitra WHERE id_perajin = :id LIMIT 1');
    $stmt->execute([':id' => trim((string) $_GET['edit'])]);
    $dataEdit = $stmt->fetch() ?: null;
}

// Ambil seluruh daftar perajin beserta jumlah produknya
$daftarPerajin = $pdo->query(
    'SELECT m.id_perajin, m.nama_perajin, m.kategori_kriya, m.kontak_alamat,
            (SELECT COUNT(*) FROM produk_kerajinan p WHERE p.id_perajin = m.id_perajin) AS jumlah_produk
     FROM perajin_mitra m
     ORDER BY m.nama_perajin ASC'
)->fetchAll();

$opsiKategori = ['Anyaman Bambu', 'Batik Tulis', 'Gerabah & Keramik', 'Ukiran Kayu', 'Tenun Tradisional', 'Kulit & Logam', 'Lainnya'];

$judulHalaman = 'Data Perajin Mitra';
$halamanAktif = 'perajin';
include __DIR__ . '/../includes/header.php';
?>

<div class="split-grid" style="grid-template-columns: 1fr 1.6fr;">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= $dataEdit ? 'Ubah Perajin Mitra' : 'Tambah Perajin Mitra' ?></h2>
        <p class="card-subtitle"><?= $dataEdit ? 'Perbarui informasi perajin terdaftar.' : 'Daftarkan sanggar atau perajin lokal baru.' ?></p>
      </div>
    </div>
    <div class="card-body">
      <form method="post" action="<?= e(BASE_URL) ?>/pages/perajin.php">
        <?= csrfInput() ?>
        <input type="hidden" name="aksi" value="<?= $dataEdit ? 'ubah' : 'tambah' ?>">
        <?php if ($dataEdit): ?>
          <input type="hidden" name="id_perajin" value="<?= e($dataEdit['id_perajin']) ?>">
          <div class="form-group">
            <label class="form-label">Kode Perajin</label>
            <input type="text" class="form-control" value="<?= e($dataEdit['id_perajin']) ?>" readonly>
          </div>
        <?php endif; ?>

        <div class="form-group">
          <label class="form-label" for="nama_perajin">Nama Perajin / Sanggar</label>
          <input
            type="text"
            id="nama_perajin"
            name="nama_perajin"
            class="form-control"
            maxlength="100"
            required
            placeholder="Misal: Sanggar Anyaman Pringgondani"
            value="<?= e($dataEdit['nama_perajin'] ?? '') ?>"
          >
        </div>

        <div class="form-group">
          <label class="form-label" for="kategori_kriya">Kategori Kriya</label>
          <select id="kategori_kriya" name="kategori_kriya" class="form-control" required>
            <option value="">-- Pilih Kategori Kriya --</option>
            <?php
              $katTerpilih = $dataEdit['kategori_kriya'] ?? '';
              foreach ($opsiKategori as $kat):
            ?>
              <option value="<?= e($kat) ?>" <?= $katTerpilih === $kat ? 'selected' : '' ?>><?= e($kat) ?></option>
            <?php endforeach; ?>
            <?php if ($katTerpilih !== '' && !in_array($katTerpilih, $opsiKategori, true)): ?>
              <option value="<?= e($katTerpilih) ?>" selected><?= e($katTerpilih) ?></option>
            <?php endif; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="kontak_alamat">Kontak &amp; Alamat Lengkap</label>
          <textarea
            id="kontak_alamat"
            name="kontak_alamat"
            class="form-control"
            placeholder="Nomor telepon / WhatsApp dan alamat bengkel kerja"
          ><?= e($dataEdit['kontak_alamat'] ?? '') ?></textarea>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $dataEdit ? 'Simpan Perubahan' : 'Simpan Perajin' ?></button>
          <?php if ($dataEdit): ?>
            <a href="<?= e(BASE_URL) ?>/pages/perajin.php" class="btn btn-secondary">Batal</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Daftar Perajin Mitra</h2>
        <p class="card-subtitle">Total <?= count($daftarPerajin) ?> perajin mitra terdaftar.</p>
      </div>
    </div>

    <div class="table-toolbar">
      <input
        type="text"
        class="form-control search-input"
        placeholder="Cari nama perajin, kategori, atau alamat..."
        data-table-search="#tabelPerajin"
      >
    </div>

    <div class="table-responsive">
      <table class="data-table" id="tabelPerajin">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama Perajin</th>
            <th>Kategori</th>
            <th>Kontak &amp; Alamat</th>
            <th class="text-right">Produk</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($daftarPerajin)): ?>
            <tr>
              <td colspan="6" class="empty-state">Belum ada data perajin mitra.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($daftarPerajin as $row):
              $kataKunci = $row['id_perajin'] . ' ' . $row['nama_perajin'] . ' ' . $row['kategori_kriya'] . ' ' . $row['kontak_alamat'];
            ?>
            <tr data-search="<?= e($kataKunci) ?>">
              <td><span class="kode-id"><?= e($row['id_perajin']) ?></span></td>
              <td><strong><?= e($row['nama_perajin']) ?></strong></td>
              <td><span class="badge badge-neutral"><?= e($row['kategori_kriya']) ?></span></td>
              <td style="max-width: 260px;"><?= e($row['kontak_alamat'] ?: '-') ?></td>
              <td class="text-right num"><?= (int) $row['jumlah_produk'] ?></td>
              <td>
                <div class="aksi-kolom">
                  <a href="?edit=<?= urlencode($row['id_perajin']) ?>" class="btn btn-secondary btn-sm">Ubah</a>
                  <form method="post" action="<?= e(BASE_URL) ?>/pages/perajin.php" onsubmit="return confirm('Hapus perajin mitra ini? Data yang memiliki riwayat produk/penerimaan tidak dapat dihapus.');">
                    <?= csrfInput() ?>
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id_perajin" value="<?= e($row['id_perajin']) ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <tr class="js-empty-row" style="display: none;">
              <td colspan="6" class="empty-state">Tidak ada perajin yang cocok dengan pencarian Anda.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
