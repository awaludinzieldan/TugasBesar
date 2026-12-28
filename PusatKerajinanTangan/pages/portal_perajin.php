<?php
/**
 * Portal Perajin Mitra (Khusus Peran: Perajin — Menyeluruh untuk Semua Sanggar Perajin).
 * Menampilkan info pesanan restok dari Pengelola Pusat, pelaporan progres pengerjaan & pengiriman,
 * serta informasi konfirmasi saat barang pesanan restok sudah diterima oleh Pengelola atau Staf.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Perajin']);
$pdo = getKoneksi();

pastikanSkemaPengguna($pdo);
pastikanTabelRestok($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/portal_perajin.php');
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'update_progres_perajin') {
        $idRestok          = trim((string) ($_POST['id_restok'] ?? ''));
        $statusPerajin     = trim((string) ($_POST['status_perajin'] ?? ''));
        $progresPengerjaan = trim((string) ($_POST['progres_pengerjaan'] ?? ''));
        $infoPengiriman    = trim((string) ($_POST['info_pengiriman'] ?? ''));

        $statusValid = [
            'Menunggu Konfirmasi Perajin',
            'Masih Dalam Proses Pengerjaan',
            'Dalam Proses Pengiriman',
        ];

        if (!in_array($statusPerajin, $statusValid, true)) {
            setFlash('warning', 'Pilih status pengerjaan atau pengiriman yang valid.');
            redirect('/pages/portal_perajin.php');
        }

        try {
            $stmtCek = $pdo->prepare(
                'SELECT id_restok, status_restok
                 FROM permintaan_restok
                 WHERE id_restok = :id
                 LIMIT 1'
            );
            $stmtCek->execute([':id' => $idRestok]);
            $row = $stmtCek->fetch();

            if (!$row) {
                setFlash('danger', 'Pesanan restok tidak ditemukan.');
                redirect('/pages/portal_perajin.php');
            }

            if ($row['status_restok'] === 'Selesai') {
                setFlash('warning', 'Pesanan restok ini sudah diterima penuh oleh galeri dan berstatus Selesai.');
                redirect('/pages/portal_perajin.php');
            }

            $stmtUpd = $pdo->prepare(
                'UPDATE permintaan_restok
                 SET status_perajin = :status_perajin,
                     progres_pengerjaan = :progres,
                     info_pengiriman = :pengiriman
                 WHERE id_restok = :id_restok'
            );
            $stmtUpd->execute([
                ':status_perajin' => $statusPerajin,
                ':progres'        => $progresPengerjaan !== '' ? mb_substr($progresPengerjaan, 0, 255) : null,
                ':pengiriman'     => $infoPengiriman !== '' ? mb_substr($infoPengiriman, 0, 255) : null,
                ':id_restok'      => $idRestok,
            ]);

            setFlash('success', "Keterangan progres & status pengiriman untuk pesanan {$idRestok} berhasil diperbarui.");
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal memperbarui progres pengerjaan.');
        }

        $filterRedirect = trim((string) ($_POST['filter_perajin'] ?? ''));
        redirect('/pages/portal_perajin.php' . ($filterRedirect !== '' ? '?perajin=' . urlencode($filterRedirect) : ''));
    }
}

$daftarPerajin = $pdo->query(
    'SELECT id_perajin, nama_perajin, kategori_kriya FROM perajin_mitra ORDER BY nama_perajin ASC'
)->fetchAll();

// Filter opsional per sanggar (default kosong = tampilkan menyeluruh semua sanggar)
$filterPerajin = trim((string) ($_GET['perajin'] ?? ($pengguna['id_perajin'] ?? '')));
if (isset($_GET['perajin'])) {
    $filterPerajin = trim((string) $_GET['perajin']);
}

$sqlAktif = "SELECT r.*, p.nama_produk, p.kategori, p.satuan, m.nama_perajin, m.kategori_kriya
             FROM permintaan_restok r
             JOIN produk_kerajinan p ON p.id_produk = r.id_produk
             JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
             WHERE r.status_restok IN ('Menunggu Barang', 'Diterima Sebagian')";
$paramsAktif = [];
if ($filterPerajin !== '') {
    $sqlAktif .= ' AND r.id_perajin = :id_perajin';
    $paramsAktif[':id_perajin'] = $filterPerajin;
}
$sqlAktif .= ' ORDER BY r.tanggal_permintaan ASC, r.created_at ASC';
$stmtAktif = $pdo->prepare($sqlAktif);
$stmtAktif->execute($paramsAktif);
$pesananAktif = $stmtAktif->fetchAll();

$sqlSelesai = "SELECT r.*, p.nama_produk, p.kategori, p.satuan, m.nama_perajin, m.kategori_kriya
               FROM permintaan_restok r
               JOIN produk_kerajinan p ON p.id_produk = r.id_produk
               JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
               WHERE r.status_restok = 'Selesai'";
$paramsSelesai = [];
if ($filterPerajin !== '') {
    $sqlSelesai .= ' AND r.id_perajin = :id_perajin';
    $paramsSelesai[':id_perajin'] = $filterPerajin;
}
$sqlSelesai .= ' ORDER BY r.waktu_diterima DESC, r.updated_at DESC LIMIT 25';
$stmtSelesai = $pdo->prepare($sqlSelesai);
$stmtSelesai->execute($paramsSelesai);
$pesananSelesai = $stmtSelesai->fetchAll();

$jumlahDalamProses = 0;
$jumlahDikirim     = 0;
foreach ($pesananAktif as $p) {
    if ($p['status_perajin'] === 'Dalam Proses Pengiriman') {
        $jumlahDikirim++;
    } elseif ($p['status_perajin'] === 'Masih Dalam Proses Pengerjaan') {
        $jumlahDalamProses++;
    }
}

$judulHalaman = 'Portal Perajin — Info & Progres Restok';
$halamanAktif = 'portal_perajin';
include __DIR__ . '/../includes/header.php';
?>

<section class="gallery-hero-card">
  <div class="gallery-hero-info">
    <div class="gallery-hero-kicker">Portal Perajin Mitra · Akses Menyeluruh</div>
    <h2 class="gallery-hero-title">Daftar Pesanan Restok &amp; Status Pengiriman</h2>
    <p class="gallery-hero-desc">
      Satu akun Perajin dapat digunakan bersama oleh seluruh sanggar mitra (<?= count($daftarPerajin) ?> sanggar terdaftar) untuk melihat info restok, melaporkan progres pengerjaan, dan memantau penerimaan barang oleh galeri.
    </p>
  </div>
  <div class="gallery-hero-media">
    <img src="<?= e(BASE_URL) ?>/assets/img/gallery-hero.jpg" alt="Galeri kerajinan tangan RumahKriya">
  </div>
</section>

<section class="stats-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
  <div class="stat-card <?= count($pesananAktif) > 0 ? 'stat-alert' : '' ?>">
    <div class="stat-label">Pesanan Restok Aktif</div>
    <div class="stat-value"><?= count($pesananAktif) ?></div>
    <div class="stat-note">Permintaan restok dari Pengelola galeri</div>
  </div>

  <div class="stat-card">
    <div class="stat-label">Pengerjaan &amp; Pengiriman</div>
    <div class="stat-value"><?= $jumlahDalamProses ?> / <?= $jumlahDikirim ?></div>
    <div class="stat-note"><?= $jumlahDalamProses ?> dikerjakan · <?= $jumlahDikirim ?> dalam pengiriman</div>
  </div>

  <div class="stat-card" style="border-color: var(--accent-border); background-color: var(--accent-soft);">
    <div class="stat-label" style="color: var(--accent);">Sudah Diterima Galeri</div>
    <div class="stat-value" style="color: var(--accent);"><?= count($pesananSelesai) ?></div>
    <div class="stat-note">Dikonfirmasi masuk oleh Pengelola / Staf</div>
  </div>
</section>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Info Pesanan Restok &amp; Pembaruan Progres</h2>
      <p class="card-subtitle">Laporkan progres pengerjaan dan status pengiriman sesuai nama sanggar perajin pada tiap pesanan.</p>
    </div>
  </div>

  <div class="table-toolbar">
    <form method="get" action="<?= e(BASE_URL) ?>/pages/portal_perajin.php" class="toolbar-group" style="flex: 1;">
      <input
        type="text"
        class="form-control search-input"
        placeholder="Cari produk, kode restok, atau nama sanggar..."
        data-table-search="#tabelPortalPerajinAktif"
      >
      <select name="perajin" class="form-control" style="width: auto; min-width: 240px;" onchange="this.form.submit()">
        <option value="">Semua Sanggar / Perajin Mitra</option>
        <?php foreach ($daftarPerajin as $m): ?>
          <option value="<?= e($m['id_perajin']) ?>" <?= $filterPerajin === $m['id_perajin'] ? 'selected' : '' ?>>
            <?= e($m['nama_perajin']) ?> (<?= e($m['kategori_kriya']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
      <?php if ($filterPerajin !== ''): ?>
        <a href="<?= e(BASE_URL) ?>/pages/portal_perajin.php" class="btn btn-secondary btn-sm">Tampilkan Semua</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-responsive">
    <table class="data-table" id="tabelPortalPerajinAktif">
      <thead>
        <tr>
          <th>Kode &amp; Sanggar Perajin</th>
          <th>Produk Kerajinan</th>
          <th class="text-right">Jumlah Pesanan</th>
          <th>Info &amp; Status Terkini</th>
          <th style="min-width: 340px;">Perbarui Progres &amp; Pengiriman</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pesananAktif)): ?>
          <tr>
            <td colspan="5" class="empty-state">Belum ada pesanan restok aktif untuk filter ini.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($pesananAktif as $row):
            $sisa = max(0, (int) $row['jumlah_diminta'] - (int) $row['jumlah_diterima']);
            $badgePerajin = statusPerajinBadge((string) ($row['status_perajin'] ?? 'Menunggu Konfirmasi Perajin'));
            $kataKunci = $row['id_restok'] . ' ' . $row['nama_produk'] . ' ' . $row['kategori'] . ' ' . $row['nama_perajin'];
          ?>
          <tr data-search="<?= e($kataKunci) ?>">
            <td>
              <span class="kode-id"><?= e($row['id_restok']) ?></span><br>
              <strong style="display: inline-block; margin-top: 4px;"><?= e($row['nama_perajin']) ?></strong><br>
              <span style="font-size: 12px; color: var(--text-muted);"><?= e(formatTanggalIndo($row['tanggal_permintaan'])) ?> · Oleh: <?= e($row['dibuat_oleh']) ?></span>
            </td>
            <td>
              <div class="product-cell">
                <img src="<?= e(fotoProduk($row['kategori'])) ?>" alt="<?= e($row['nama_produk']) ?>" class="product-thumb">
                <div>
                  <strong><?= e($row['nama_produk']) ?></strong><br>
                  <span style="font-size: 12px; color: var(--text-muted);"><?= e($row['id_produk']) ?> · <?= e($row['kategori']) ?></span>
                </div>
              </div>
              <?php if (!empty($row['catatan'])): ?>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 6px;">
                  <strong>Catatan Galeri:</strong> <?= e($row['catatan']) ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="text-right num">
              <div><strong><?= (int) $row['jumlah_diminta'] ?> <?= e($row['satuan']) ?></strong></div>
              <div style="font-size: 12px; color: var(--text-muted);">Diterima: <?= (int) $row['jumlah_diterima'] ?> <?= e($row['satuan']) ?></div>
              <div style="font-size: 12px; color: var(--terracotta);">Sisa: <?= $sisa ?> <?= e($row['satuan']) ?></div>
            </td>
            <td style="min-width: 230px;">
              <span class="badge <?= e($badgePerajin['kelas']) ?>"><?= e($badgePerajin['label']) ?></span>
              <?php if (!empty($row['progres_pengerjaan'])): ?>
                <div style="font-size: 12.5px; color: var(--text-main); margin-top: 6px;">
                  <strong>Keterangan:</strong> <?= e($row['progres_pengerjaan']) ?>
                </div>
              <?php else: ?>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 6px;">Belum ada keterangan progres.</div>
              <?php endif; ?>
              <?php if (!empty($row['info_pengiriman'])): ?>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 3px;">
                  <strong>Pengiriman:</strong> <?= e($row['info_pengiriman']) ?>
                </div>
              <?php endif; ?>

              <?php if ((int) $row['jumlah_diterima'] > 0): ?>
                <div class="receipt-info-box">
                  <strong>Diterima Sebagian di Galeri:</strong><br>
                  <?= (int) $row['jumlah_diterima'] ?> dari <?= (int) $row['jumlah_diminta'] ?> <?= e($row['satuan']) ?> sudah diterima oleh
                  <strong><?= e($row['diterima_oleh'] ?: 'Staf Galeri') ?></strong>
                  <?php if (!empty($row['waktu_diterima'])): ?>
                    pada <?= e(formatTanggalIndo($row['waktu_diterima'], true)) ?> WIB
                  <?php endif; ?>.
                  <?php if (!empty($row['id_penerimaan_terakhir'])): ?>
                    <div style="margin-top: 4px;">
                      <a href="<?= e(BASE_URL) ?>/pages/cetak_nota.php?jenis=penerimaan&id=<?= urlencode($row['id_penerimaan_terakhir']) ?>">Lihat Tanda Terima (<?= e($row['id_penerimaan_terakhir']) ?>)</a>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </td>
            <td>
              <form method="post" action="<?= e(BASE_URL) ?>/pages/portal_perajin.php">
                <?= csrfInput() ?>
                <input type="hidden" name="aksi" value="update_progres_perajin">
                <input type="hidden" name="id_restok" value="<?= e($row['id_restok']) ?>">
                <input type="hidden" name="filter_perajin" value="<?= e($filterPerajin) ?>">

                <div style="margin-bottom: 8px;">
                  <label class="form-label" style="font-size: 12px; margin-bottom: 3px;">Status Pengerjaan / Pengiriman</label>
                  <select name="status_perajin" class="form-control" style="padding: 6px 8px; font-size: 12.5px;" required>
                    <option value="Masih Dalam Proses Pengerjaan" <?= $row['status_perajin'] === 'Masih Dalam Proses Pengerjaan' ? 'selected' : '' ?>>
                      Masih Dalam Proses Pengerjaan
                    </option>
                    <option value="Dalam Proses Pengiriman" <?= $row['status_perajin'] === 'Dalam Proses Pengiriman' ? 'selected' : '' ?>>
                      Dalam Proses Pengiriman
                    </option>
                    <option value="Menunggu Konfirmasi Perajin" <?= $row['status_perajin'] === 'Menunggu Konfirmasi Perajin' ? 'selected' : '' ?>>
                      Menunggu Konfirmasi Perajin
                    </option>
                  </select>
                </div>

                <div style="margin-bottom: 8px;">
                  <label class="form-label" style="font-size: 12px; margin-bottom: 3px;">Keterangan Progres</label>
                  <input
                    type="text"
                    name="progres_pengerjaan"
                    class="form-control"
                    maxlength="255"
                    placeholder="Misal: Sudah selesai 5 pcs, tinggal tahap finishing"
                    value="<?= e($row['progres_pengerjaan'] ?? '') ?>"
                    style="padding: 6px 8px; font-size: 12.5px;"
                  >
                </div>

                <div style="display: flex; gap: 8px; align-items: center;">
                  <input
                    type="text"
                    name="info_pengiriman"
                    class="form-control"
                    maxlength="255"
                    placeholder="Info pengiriman (misal: Dikirim kurir hari ini jam 15.00)"
                    value="<?= e($row['info_pengiriman'] ?? '') ?>"
                    style="padding: 6px 8px; font-size: 12.5px;"
                  >
                  <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                </div>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <tr class="js-empty-row" style="display: none;">
            <td colspan="5" class="empty-state">Tidak ada pesanan restok yang cocok dengan pencarian Anda.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Pesanan Restok Sudah Diterima Galeri</h2>
      <p class="card-subtitle">Konfirmasi penerimaan barang oleh Pengelola Pusat atau Staf Operasional RumahKriya.</p>
    </div>
  </div>

  <div class="table-responsive">
    <table class="data-table">
      <thead>
        <tr>
          <th>Kode &amp; Sanggar Perajin</th>
          <th>Produk Kerajinan</th>
          <th class="text-right">Jumlah Diterima</th>
          <th>Diterima Oleh &amp; Waktu</th>
          <th>Status</th>
          <th>Tanda Terima</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pesananSelesai)): ?>
          <tr>
            <td colspan="6" class="empty-state">Belum ada pesanan restok yang selesai diterima galeri.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($pesananSelesai as $sel): ?>
          <tr>
            <td>
              <span class="kode-id"><?= e($sel['id_restok']) ?></span><br>
              <strong style="display: inline-block; margin-top: 3px;"><?= e($sel['nama_perajin']) ?></strong><br>
              <span style="font-size: 12px; color: var(--text-muted);">Diminta: <?= e(formatTanggalIndo($sel['tanggal_permintaan'])) ?></span>
            </td>
            <td>
              <div class="product-cell">
                <img src="<?= e(fotoProduk($sel['kategori'])) ?>" alt="<?= e($sel['nama_produk']) ?>" class="product-thumb">
                <div>
                  <strong><?= e($sel['nama_produk']) ?></strong><br>
                  <span style="font-size: 12px; color: var(--text-muted);"><?= e($sel['id_produk']) ?></span>
                </div>
              </div>
            </td>
            <td class="text-right num"><strong><?= (int) $sel['jumlah_diterima'] ?></strong> / <?= (int) $sel['jumlah_diminta'] ?> <?= e($sel['satuan']) ?></td>
            <td>
              <strong><?= e($sel['diterima_oleh'] ?: 'Petugas Galeri') ?></strong><br>
              <span style="font-size: 12px; color: var(--text-muted);">
                <?= !empty($sel['waktu_diterima']) ? e(formatTanggalIndo($sel['waktu_diterima'], true)) . ' WIB' : e(formatTanggalIndo($sel['updated_at'], true)) ?>
              </span>
            </td>
            <td><span class="badge badge-success">Sudah Diterima Galeri</span></td>
            <td>
              <?php if (!empty($sel['id_penerimaan_terakhir'])): ?>
                <a href="<?= e(BASE_URL) ?>/pages/cetak_nota.php?jenis=penerimaan&id=<?= urlencode($sel['id_penerimaan_terakhir']) ?>" class="btn btn-secondary btn-sm">Lihat Nota</a>
              <?php else: ?>
                <span style="font-size: 12px; color: var(--text-muted);">-</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
