<?php
/**
 * Sistem Daftar Barang Perlu Restok:
 * - Pengelola Pusat: Menambahkan produk ke daftar barang yang perlu direstok & memantau progresnya.
 * - Staf Operasional: Melihat daftar restok dari Pengelola dan menambahkan stok saat barang kerajinan datang.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat', 'Staf Operasional']);
$isPengelola = adalahPengelola();
$pdo = getKoneksi();

pastikanTabelRestok($pdo);
pastikanPerajinTunggal($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/restok.php');
    }

    $aksi = $_POST['aksi'] ?? '';

    // 1. Pengelola Pusat menambahkan barang ke daftar perlu restok
    if ($aksi === 'tambah_daftar_restok') {
        if (!$isPengelola) {
            http_response_code(403);
            setFlash('danger', 'Akses ditolak. Hanya Pengelola Pusat yang dapat menambahkan daftar barang perlu restok.');
            redirect('/pages/restok.php');
        }

        $idProduk          = trim((string) ($_POST['id_produk'] ?? ''));
        $jumlahDiminta     = (int) ($_POST['jumlah_diminta'] ?? 0);
        $tanggalPermintaan = trim((string) ($_POST['tanggal_permintaan'] ?? date('Y-m-d')));
        $catatan           = trim((string) ($_POST['catatan'] ?? ''));

        if ($idProduk === '' || $jumlahDiminta <= 0) {
            setFlash('warning', 'Pilih produk kerajinan dan masukkan jumlah restok lebih dari 0.');
            redirect('/pages/restok.php');
        }

        $dt = DateTime::createFromFormat('Y-m-d', $tanggalPermintaan);
        if (!$dt || $dt->format('Y-m-d') !== $tanggalPermintaan) {
            setFlash('warning', 'Format tanggal permintaan tidak valid.');
            redirect('/pages/restok.php');
        }

        try {
            $stmtProd = $pdo->prepare('SELECT id_produk, id_perajin, nama_produk, satuan FROM produk_kerajinan WHERE id_produk = :id LIMIT 1');
            $stmtProd->execute([':id' => $idProduk]);
            $prod = $stmtProd->fetch();

            if (!$prod) {
                setFlash('danger', 'Produk kerajinan tidak ditemukan.');
                redirect('/pages/restok.php');
            }

            $idRestok = buatIdHarian($pdo, 'permintaan_restok', 'id_restok', 'RST', $tanggalPermintaan);
            $stmtIns = $pdo->prepare(
                'INSERT INTO permintaan_restok
                    (id_restok, id_produk, id_perajin, jumlah_diminta, jumlah_diterima, catatan, status_restok, dibuat_oleh, tanggal_permintaan)
                 VALUES
                    (:id_restok, :id_produk, :id_perajin, :jumlah_diminta, 0, :catatan, :status, :dibuat_oleh, :tanggal)'
            );
            $stmtIns->execute([
                ':id_restok'      => $idRestok,
                ':id_produk'      => $prod['id_produk'],
                ':id_perajin'     => $prod['id_perajin'],
                ':jumlah_diminta' => $jumlahDiminta,
                ':catatan'        => $catatan !== '' ? mb_substr($catatan, 0, 255) : null,
                ':status'         => 'Menunggu Barang',
                ':dibuat_oleh'    => $pengguna['nama_pengguna'],
                ':tanggal'        => $tanggalPermintaan,
            ]);

            setFlash(
                'success',
                "Produk \"{$prod['nama_produk']}\" (+{$jumlahDiminta} {$prod['satuan']}) berhasil ditambahkan ke daftar restok ({$idRestok}) dan siap diproses Staf Operasional saat barang datang."
            );
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal menyimpan daftar barang perlu restok.');
        }

        redirect('/pages/restok.php');
    }

    // 2. Pengelola Pusat membatalkan permintaan restok yang belum diterima sama sekali
    if ($aksi === 'hapus_restok') {
        if (!$isPengelola) {
            http_response_code(403);
            setFlash('danger', 'Hanya Pengelola Pusat yang dapat membatalkan daftar restok.');
            redirect('/pages/restok.php');
        }

        $idRestok = trim((string) ($_POST['id_restok'] ?? ''));
        if ($idRestok !== '') {
            try {
                $stmtCek = $pdo->prepare('SELECT jumlah_diterima FROM permintaan_restok WHERE id_restok = :id LIMIT 1');
                $stmtCek->execute([':id' => $idRestok]);
                $row = $stmtCek->fetch();

                if (!$row) {
                    setFlash('warning', 'Data permintaan restok tidak ditemukan.');
                } elseif ((int) $row['jumlah_diterima'] > 0) {
                    setFlash('warning', 'Permintaan restok yang sudah menerima barang sebagian tidak dapat dibatalkan.');
                } else {
                    $stmtDel = $pdo->prepare('DELETE FROM permintaan_restok WHERE id_restok = :id');
                    $stmtDel->execute([':id' => $idRestok]);
                    setFlash('success', "Daftar restok {$idRestok} berhasil dibatalkan.");
                }
            } catch (PDOException $e) {
                setFlash('danger', 'Gagal membatalkan permintaan restok.');
            }
        }
        redirect('/pages/restok.php');
    }

    // 3. Staf Operasional (atau Pengelola) menambahkan stok saat barang kerajinan datang
    if ($aksi === 'terima_barang_restok') {
        $idRestok      = trim((string) ($_POST['id_restok'] ?? ''));
        $jumlahDatang  = (int) ($_POST['jumlah_datang'] ?? 0);
        $tanggalTerima = trim((string) ($_POST['tanggal_terima'] ?? date('Y-m-d')));

        if ($idRestok === '' || $jumlahDatang <= 0) {
            setFlash('warning', 'Jumlah barang yang datang wajib lebih dari 0 (BR-01).');
            redirect('/pages/restok.php');
        }

        $dt = DateTime::createFromFormat('Y-m-d', $tanggalTerima);
        if (!$dt || $dt->format('Y-m-d') !== $tanggalTerima) {
            setFlash('warning', 'Format tanggal kedatangan barang tidak valid.');
            redirect('/pages/restok.php');
        }

        try {
            $pdo->beginTransaction();

            $stmtRestok = $pdo->prepare(
                'SELECT r.*, p.nama_produk, p.satuan
                 FROM permintaan_restok r
                 JOIN produk_kerajinan p ON p.id_produk = r.id_produk
                 WHERE r.id_restok = :id
                 FOR UPDATE'
            );
            $stmtRestok->execute([':id' => $idRestok]);
            $restok = $stmtRestok->fetch();

            if (!$restok) {
                throw new RuntimeException('Data permintaan restok tidak ditemukan.');
            }

            if ($restok['status_restok'] === 'Selesai') {
                throw new RuntimeException("Permintaan restok {$idRestok} sudah berstatus Selesai.");
            }

            $stmtProd = $pdo->prepare('SELECT id_produk, stok_tercatat FROM produk_kerajinan WHERE id_produk = :id FOR UPDATE');
            $stmtProd->execute([':id' => $restok['id_produk']]);
            if (!$stmtProd->fetch()) {
                throw new RuntimeException('Produk terkait tidak ditemukan.');
            }

            // Catat otomatis ke tabel penerimaan_kerajinan agar histori & tanda terima tetap lengkap
            $idPenerimaan = buatIdHarian($pdo, 'penerimaan_kerajinan', 'id_penerimaan', 'TRM', $tanggalTerima);
            $stmtInsTerima = $pdo->prepare(
                'INSERT INTO penerimaan_kerajinan (id_penerimaan, id_produk, id_perajin, jumlah_masuk, tanggal_terima)
                 VALUES (:id_penerimaan, :id_produk, :id_perajin, :jumlah_masuk, :tanggal_terima)'
            );
            $stmtInsTerima->execute([
                ':id_penerimaan'  => $idPenerimaan,
                ':id_produk'      => $restok['id_produk'],
                ':id_perajin'     => $restok['id_perajin'],
                ':jumlah_masuk'   => $jumlahDatang,
                ':tanggal_terima' => $tanggalTerima,
            ]);

            // Tambah stok tercatat di produk_kerajinan
            $stmtUpdStok = $pdo->prepare(
                'UPDATE produk_kerajinan
                 SET stok_tercatat = stok_tercatat + :jumlah
                 WHERE id_produk = :id_produk'
            );
            $stmtUpdStok->execute([
                ':jumlah'    => $jumlahDatang,
                ':id_produk' => $restok['id_produk'],
            ]);

            // Perbarui progres permintaan_restok & beri informasi penerimaan ke Perajin
            $totalDiterimaBaru = (int) $restok['jumlah_diterima'] + $jumlahDatang;
            $targetRestok = ($restok['jumlah_disanggupi'] !== null && (int) $restok['jumlah_disanggupi'] > 0)
                ? (int) $restok['jumlah_disanggupi']
                : (int) $restok['jumlah_diminta'];
            $statusBaru = $totalDiterimaBaru >= $targetRestok ? 'Selesai' : 'Diterima Sebagian';
            $penerimaLabel = $pengguna['nama_pengguna'] . ' (' . $pengguna['peran_akses'] . ')';
            $waktuTerima = date('Y-m-d H:i:s');

            if ($statusBaru === 'Selesai') {
                $stmtUpdRestok = $pdo->prepare(
                    'UPDATE permintaan_restok
                     SET jumlah_diterima = :diterima,
                         status_restok = :status,
                         status_perajin = :status_perajin,
                         diterima_oleh = :diterima_oleh,
                         waktu_diterima = :waktu_diterima,
                         id_penerimaan_terakhir = :id_penerimaan
                     WHERE id_restok = :id_restok'
                );
                $stmtUpdRestok->execute([
                    ':diterima'       => $totalDiterimaBaru,
                    ':status'         => $statusBaru,
                    ':status_perajin' => 'Sudah Diterima Galeri',
                    ':diterima_oleh'  => $penerimaLabel,
                    ':waktu_diterima' => $waktuTerima,
                    ':id_penerimaan'  => $idPenerimaan,
                    ':id_restok'      => $idRestok,
                ]);
            } else {
                $stmtUpdRestok = $pdo->prepare(
                    'UPDATE permintaan_restok
                     SET jumlah_diterima = :diterima,
                         status_restok = :status,
                         diterima_oleh = :diterima_oleh,
                         waktu_diterima = :waktu_diterima,
                         id_penerimaan_terakhir = :id_penerimaan
                     WHERE id_restok = :id_restok'
                );
                $stmtUpdRestok->execute([
                    ':diterima'       => $totalDiterimaBaru,
                    ':status'         => $statusBaru,
                    ':diterima_oleh'  => $penerimaLabel,
                    ':waktu_diterima' => $waktuTerima,
                    ':id_penerimaan'  => $idPenerimaan,
                    ':id_restok'      => $idRestok,
                ]);
            }

            $pdo->commit();

            $_SESSION['nota_restok_terakhir'] = $idPenerimaan;
            setFlash(
                'success',
                "Barang datang untuk \"{$restok['nama_produk']}\" (+{$jumlahDatang} {$restok['satuan']}) berhasil ditambahkan ke stok (Nota: {$idPenerimaan}). Status restok: {$statusBaru}."
            );
            redirect('/pages/restok.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pesan = $e instanceof RuntimeException ? $e->getMessage() : 'Gagal memproses penambahan stok barang datang.';
            setFlash('danger', $pesan);
            redirect('/pages/restok.php');
        }
    }
}

$notaTerakhir = (string) ($_SESSION['nota_restok_terakhir'] ?? '');
unset($_SESSION['nota_restok_terakhir']);

// Data daftar permintaan restok aktif (Menunggu Barang / Diterima Sebagian)
$daftarRestokAktif = $pdo->query(
    "SELECT r.*, p.nama_produk, p.kategori, p.satuan, p.stok_tercatat, p.batas_minimum,
            m.nama_perajin, m.kontak_alamat
     FROM permintaan_restok r
     JOIN produk_kerajinan p ON p.id_produk = r.id_produk
     JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
     WHERE r.status_restok IN ('Menunggu Barang', 'Diterima Sebagian')
     ORDER BY (p.stok_tercatat = 0) DESC, r.tanggal_permintaan ASC, r.created_at ASC"
)->fetchAll();

// Data riwayat restok yang sudah selesai
$riwayatRestokSelesai = $pdo->query(
    "SELECT r.*, p.nama_produk, p.kategori, p.satuan, m.nama_perajin
     FROM permintaan_restok r
     JOIN produk_kerajinan p ON p.id_produk = r.id_produk
     JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
     WHERE r.status_restok = 'Selesai'
     ORDER BY r.updated_at DESC
     LIMIT 15"
)->fetchAll();

// Produk untuk form Pengelola Pusat (urutkan yang stoknya menipis/habis di paling atas)
$daftarProduk = $pdo->query(
    'SELECT p.*, m.nama_perajin
     FROM produk_kerajinan p
     JOIN perajin_mitra m ON m.id_perajin = p.id_perajin
     ORDER BY (p.stok_tercatat <= p.batas_minimum) DESC, p.stok_tercatat ASC, p.nama_produk ASC'
)->fetchAll();

$produkStokRendah = array_filter($daftarProduk, function ($p) {
    return (int) $p['stok_tercatat'] <= (int) $p['batas_minimum'];
});

$jumlahMenunggu = count($daftarRestokAktif);
$totalUnitBelumDatang = 0;
foreach ($daftarRestokAktif as $row) {
    $targetRow = ($row['jumlah_disanggupi'] !== null && (int) $row['jumlah_disanggupi'] > 0)
        ? (int) $row['jumlah_disanggupi']
        : (int) $row['jumlah_diminta'];
    $totalUnitBelumDatang += max(0, $targetRow - (int) $row['jumlah_diterima']);
}

$judulHalaman = 'Barang Perlu Restok';
$halamanAktif = 'restok';
include __DIR__ . '/../includes/header.php';
?>

<div class="print-only-header">
  <h2><?= e(APP_NAME) ?> — Daftar Barang Perlu Restok</h2>
  <p>Dicetak pada <?= e(date('d/m/Y H:i')) ?> WIB oleh <?= e($pengguna['nama_pengguna']) ?> (<?= e($pengguna['peran_akses']) ?>)</p>
</div>

<?php if ($notaTerakhir !== ''): ?>
  <div class="alert alert-success no-print" role="alert">
    <span>Tanda terima penerimaan <strong><?= e($notaTerakhir) ?></strong> siap dicetak untuk perajin mitra.</span>
    <a href="<?= e(BASE_URL) ?>/pages/cetak_nota.php?jenis=penerimaan&id=<?= urlencode($notaTerakhir) ?>" class="btn btn-secondary btn-sm">Cetak Tanda Terima</a>
  </div>
<?php endif; ?>

<section class="stats-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
  <div class="stat-card <?= $jumlahMenunggu > 0 ? 'stat-alert' : '' ?>">
    <div class="stat-label">Antrean Daftar Restok</div>
    <div class="stat-value"><?= $jumlahMenunggu ?></div>
    <div class="stat-note">Permintaan restok menunggu barang datang</div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Sisa Unit Ditunggu</div>
    <div class="stat-value"><?= number_format($totalUnitBelumDatang, 0, ',', '.') ?> unit</div>
    <div class="stat-note">Total kekurangan dari daftar restok aktif</div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Stok di Bawah Batas Min.</div>
    <div class="stat-value"><?= count($produkStokRendah) ?></div>
    <div class="stat-note">Produk katalog berstatus menipis atau habis</div>
  </div>
</section>

<?php if ($isPengelola): ?>
<div class="split-grid" style="grid-template-columns: 1fr 1.35fr;">
  <section class="card no-print">
    <div class="card-header">
      <div>
        <h2 class="card-title">Tambah ke Daftar Barang Perlu Restok</h2>
        <p class="card-subtitle">Produk yang ditambahkan akan muncul di halaman Staf Operasional agar stoknya ditambah saat barang datang.</p>
      </div>
    </div>
    <div class="card-body">
      <form method="post" action="<?= e(BASE_URL) ?>/pages/restok.php" id="formTambahDaftarRestok">
        <?= csrfInput() ?>
        <input type="hidden" name="aksi" value="tambah_daftar_restok">

        <div class="form-group">
          <label class="form-label" for="restok_id_produk">Pilih Produk Kerajinan</label>
          <select id="restok_id_produk" name="id_produk" class="form-control" required>
            <option value="">-- Pilih Produk --</option>
            <?php foreach ($daftarProduk as $p):
              $stok = (int) $p['stok_tercatat'];
              $min  = (int) $p['batas_minimum'];
              $saran = max(5, ($min * 2 + 2) - $stok);
              $labelKondisi = $stok <= 0 ? ' [HABIS]' : ($stok <= $min ? ' [MENIPIS]' : '');
            ?>
              <option
                value="<?= e($p['id_produk']) ?>"
                data-saran="<?= $saran ?>"
              >
                <?= e($p['nama_produk']) ?> — Stok: <?= $stok ?> <?= e($p['satuan']) ?><?= $labelKondisi ?> (<?= e($p['nama_perajin']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="restok_jumlah_diminta">Jumlah Direstok</label>
            <input
              type="number"
              id="restok_jumlah_diminta"
              name="jumlah_diminta"
              class="form-control"
              min="1"
              required
              placeholder="Contoh: 10"
            >
          </div>

          <div class="form-group">
            <label class="form-label" for="tanggal_permintaan">Tanggal Permintaan</label>
            <input
              type="date"
              id="tanggal_permintaan"
              name="tanggal_permintaan"
              class="form-control"
              value="<?= e(date('Y-m-d')) ?>"
              required
            >
          </div>
        </div>

        <div class="form-group" style="margin-top: 14px;">
          <label class="form-label" for="catatan_restok">Catatan untuk Staf / Perajin (Opsional)</label>
          <input
            type="text"
            id="catatan_restok"
            name="catatan"
            class="form-control"
            maxlength="255"
            placeholder="Misal: Pesan ke perajin untuk stok akhir pekan"
          >
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary">Tambahkan ke Daftar Restok</button>
        </div>
      </form>
    </div>
  </section>

  <section class="card no-print">
    <div class="card-header">
      <div>
        <h2 class="card-title">Saran Produk Perlu Restok</h2>
        <p class="card-subtitle">Klik "Pilih" untuk langsung mengisi formulir daftar restok.</p>
      </div>
    </div>

    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Produk</th>
            <th class="text-right">Stok</th>
            <th class="text-right">Min.</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($produkStokRendah)): ?>
            <tr>
              <td colspan="5" class="empty-state">Semua produk saat ini berada di atas batas minimum.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($produkStokRendah as $pr):
              $status = statusStokProduk((int) $pr['stok_tercatat'], (int) $pr['batas_minimum']);
              $saran = max(5, ((int) $pr['batas_minimum'] * 2 + 2) - (int) $pr['stok_tercatat']);
            ?>
            <tr>
              <td>
                <div class="product-cell">
                  <img src="<?= e(fotoProduk($pr['kategori'])) ?>" alt="<?= e($pr['nama_produk']) ?>" class="product-thumb">
                  <div>
                    <strong><?= e($pr['nama_produk']) ?></strong><br>
                    <span style="font-size: 12px; color: var(--text-muted);"><?= e($pr['nama_perajin']) ?></span>
                  </div>
                </div>
              </td>
              <td class="text-right num"><strong><?= (int) $pr['stok_tercatat'] ?></strong> <?= e($pr['satuan']) ?></td>
              <td class="text-right num"><?= (int) $pr['batas_minimum'] ?></td>
              <td><span class="badge <?= e($status['kelas']) ?>"><?= e($status['label']) ?></span></td>
              <td>
                <button
                  type="button"
                  class="btn btn-secondary btn-sm btn-pilih-restok"
                  data-produk-id="<?= e($pr['id_produk']) ?>"
                  data-saran-qty="<?= $saran ?>"
                >
                  Pilih (+<?= $saran ?>)
                </button>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php endif; ?>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">
        <?= $isPengelola ? 'Daftar Barang Perlu Restok Aktif' : 'Daftar Barang Perlu Restok dari Pengelola' ?>
      </h2>
      <p class="card-subtitle">
        <?= $isPengelola
            ? 'Daftar di bawah ini tampil di akun Staf Operasional untuk pencatatan stok saat barang kiriman perajin tiba.'
            : 'Saat barang kerajinan dari perajin mitra tiba, masukkan jumlah barang datang dan klik "Tambah Stok".' ?>
      </p>
    </div>
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm no-print">Cetak Daftar Restok</button>
  </div>

  <div class="table-toolbar no-print">
    <input
      type="text"
      class="form-control search-input"
      placeholder="Cari nomor restok, produk, atau perajin..."
      data-table-search="#tabelRestokAktif"
    >
  </div>

  <div class="table-responsive">
    <table class="data-table" id="tabelRestokAktif">
      <thead>
        <tr>
          <th>Kode &amp; Tanggal</th>
          <th>Produk Kerajinan</th>
          <th>Perajin Mitra</th>
          <th class="text-right">Stok Kini</th>
          <th class="text-right">Target / Sisa</th>
          <th>Status &amp; Catatan</th>
          <th class="no-print" style="min-width: 265px;">Input Barang Datang</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($daftarRestokAktif)): ?>
          <tr>
            <td colspan="7" class="empty-state">
              <?= $isPengelola
                  ? 'Belum ada daftar barang perlu restok yang menunggu kiriman. Tambahkan produk melalui formulir di atas.'
                  : 'Tidak ada daftar barang perlu restok dari Pengelola saat ini.' ?>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($daftarRestokAktif as $item):
            $targetItem = ($item['jumlah_disanggupi'] !== null && (int) $item['jumlah_disanggupi'] > 0)
                ? (int) $item['jumlah_disanggupi']
                : (int) $item['jumlah_diminta'];
            $diubahPerajin = $item['jumlah_disanggupi'] !== null && $targetItem !== (int) $item['jumlah_diminta'];
            $sisaDiminta = max(1, $targetItem - (int) $item['jumlah_diterima']);
            $badge = statusRestokBadge($item['status_restok']);
            $kataKunci = $item['id_restok'] . ' ' . $item['nama_produk'] . ' ' . $item['kategori'] . ' ' . $item['nama_perajin'];
          ?>
          <tr data-search="<?= e($kataKunci) ?>">
            <td>
              <span class="kode-id"><?= e($item['id_restok']) ?></span><br>
              <span style="font-size: 12px; color: var(--text-muted);"><?= e(formatTanggalIndo($item['tanggal_permintaan'])) ?></span>
            </td>
            <td>
              <div class="product-cell">
                <img src="<?= e(fotoProduk($item['kategori'])) ?>" alt="<?= e($item['nama_produk']) ?>" class="product-thumb">
                <div>
                  <strong><?= e($item['nama_produk']) ?></strong><br>
                  <span style="font-size: 12px; color: var(--text-muted);"><?= e($item['id_produk']) ?> · <?= e($item['kategori']) ?></span>
                </div>
              </div>
            </td>
            <td>
              <strong><?= e($item['nama_perajin']) ?></strong><br>
              <span style="font-size: 12px; color: var(--text-muted);"><?= e($item['kontak_alamat'] ?: '-') ?></span>
            </td>
            <td class="text-right num">
              <strong><?= (int) $item['stok_tercatat'] ?></strong> <?= e($item['satuan']) ?>
            </td>
            <td class="text-right num">
              <div><strong><?= (int) $item['jumlah_diterima'] ?> / <?= $targetItem ?></strong> <?= e($item['satuan']) ?></div>
              <?php if ($diubahPerajin): ?>
                <div style="font-size: 11.5px; color: var(--text-muted);">Diminta awal: <?= (int) $item['jumlah_diminta'] ?> <?= e($item['satuan']) ?></div>
                <span class="badge badge-warning" style="margin-top: 3px;">Disanggupi Perajin: <?= $targetItem ?></span>
              <?php endif; ?>
              <div style="font-size: 12px; color: var(--terracotta); margin-top: 2px;">Sisa: <?= $sisaDiminta ?> <?= e($item['satuan']) ?></div>
            </td>
            <td style="max-width: 260px;">
              <span class="badge <?= e($badge['kelas']) ?>"><?= e($badge['label']) ?></span>
              <?php
                $badgePerajin = statusPerajinBadge((string) ($item['status_perajin'] ?? 'Menunggu Konfirmasi Perajin'));
              ?>
              <div style="margin-top: 6px;">
                <span class="badge <?= e($badgePerajin['kelas']) ?>"><?= e($badgePerajin['label']) ?></span>
              </div>
              <?php if (!empty($item['progres_pengerjaan'])): ?>
                <div style="font-size: 12px; color: var(--text-main); margin-top: 4px;">
                  <strong>Keterangan:</strong> <?= e($item['progres_pengerjaan']) ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($item['info_pengiriman'])): ?>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
                  <strong>Kirim:</strong> <?= e($item['info_pengiriman']) ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($item['catatan'])): ?>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 3px;">
                  <strong>Catatan Galeri:</strong> <?= e($item['catatan']) ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="no-print">
              <div style="display: flex; flex-direction: column; gap: 6px;">
                <form method="post" action="<?= e(BASE_URL) ?>/pages/restok.php" class="restok-terima-form">
                  <?= csrfInput() ?>
                  <input type="hidden" name="aksi" value="terima_barang_restok">
                  <input type="hidden" name="id_restok" value="<?= e($item['id_restok']) ?>">
                  <input type="hidden" name="tanggal_terima" value="<?= e(date('Y-m-d')) ?>">
                  <input
                    type="number"
                    name="jumlah_datang"
                    class="form-control restok-qty-input"
                    min="1"
                    value="<?= $sisaDiminta ?>"
                    required
                    title="Jumlah barang yang datang"
                  >
                  <button type="submit" class="btn btn-primary btn-sm">Tambah Stok</button>
                </form>

                <?php if ($isPengelola && (int) $item['jumlah_diterima'] === 0): ?>
                <form method="post" action="<?= e(BASE_URL) ?>/pages/restok.php" onsubmit="return confirm('Batalkan daftar restok ini?');">
                  <?= csrfInput() ?>
                  <input type="hidden" name="aksi" value="hapus_restok">
                  <input type="hidden" name="id_restok" value="<?= e($item['id_restok']) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Batalkan</button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          <tr class="js-empty-row" style="display: none;">
            <td colspan="7" class="empty-state">Tidak ada daftar restok yang cocok dengan pencarian Anda.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="card no-print">
  <div class="card-header">
    <div>
      <h2 class="card-title">Riwayat Restok Selesai</h2>
      <p class="card-subtitle">Permintaan restok yang barangnya telah datang dan ditambahkan ke stok galeri.</p>
    </div>
    <a href="<?= e(BASE_URL) ?>/pages/penerimaan.php" class="btn btn-secondary btn-sm">Lihat Semua Penerimaan Masuk</a>
  </div>

  <div class="table-responsive">
    <table class="data-table">
      <thead>
        <tr>
          <th>Kode Restok</th>
          <th>Tanggal Diminta</th>
          <th>Produk Kerajinan</th>
          <th>Perajin Mitra</th>
          <th class="text-right">Diterima</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($riwayatRestokSelesai)): ?>
          <tr>
            <td colspan="6" class="empty-state">Belum ada riwayat restok yang selesai.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($riwayatRestokSelesai as $s):
            $targetS = ($s['jumlah_disanggupi'] !== null && (int) $s['jumlah_disanggupi'] > 0)
                ? (int) $s['jumlah_disanggupi']
                : (int) $s['jumlah_diminta'];
          ?>
          <tr>
            <td><span class="kode-id"><?= e($s['id_restok']) ?></span></td>
            <td><?= e(formatTanggalIndo($s['tanggal_permintaan'])) ?></td>
            <td><strong><?= e($s['nama_produk']) ?></strong></td>
            <td><?= e($s['nama_perajin']) ?></td>
            <td class="text-right num">
              <strong><?= (int) $s['jumlah_diterima'] ?> / <?= $targetS ?></strong> <?= e($s['satuan']) ?>
              <?php if (!empty($s['diterima_oleh'])): ?>
                <div style="font-size: 11.5px; color: var(--text-muted);">Oleh: <?= e($s['diterima_oleh']) ?></div>
              <?php endif; ?>
            </td>
            <td><span class="badge badge-success">Barang Sudah Sampai (Selesai)</span></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
