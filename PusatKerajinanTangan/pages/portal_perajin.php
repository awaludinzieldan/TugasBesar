<?php
/**
 * Portal Perajin Mitra (Khusus Peran: Perajin — 1 Perajin Mencakup Semua Barang Kerajinan).
 * Menampilkan info pesanan restok dari Pengelola Pusat, pengubahan pengajuan jumlah barang
 * yang dapat disediakan, pelaporan progres pengerjaan & pengiriman, serta keterangan barang
 * sudah sampai saat dikonfirmasi diterima oleh Pengelola atau Staf.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Perajin']);
$pdo = getKoneksi();

pastikanSkemaPengguna($pdo);
pastikanTabelRestok($pdo);
$perajinUtama = pastikanPerajinTunggal($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/portal_perajin.php');
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'update_progres_perajin') {
        $idRestok          = trim((string) ($_POST['id_restok'] ?? ''));
        $jumlahDisanggupi  = (int) ($_POST['jumlah_disanggupi'] ?? 0);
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
                'SELECT id_restok, jumlah_diminta, jumlah_diterima, status_restok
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
                setFlash('warning', 'Pesanan restok ini barangnya sudah sampai dan dikonfirmasi selesai oleh galeri.');
                redirect('/pages/portal_perajin.php');
            }

            $sudahDiterima = (int) $row['jumlah_diterima'];
            $batasMinimal = max(1, $sudahDiterima);
            if ($jumlahDisanggupi < $batasMinimal) {
                setFlash(
                    'warning',
                    $sudahDiterima > 0
                        ? "Pengajuan jumlah yang dapat disediakan minimal {$batasMinimal} karena {$sudahDiterima} unit sudah diterima galeri."
                        : 'Pengajuan jumlah barang yang dapat disediakan wajib minimal 1.'
                );
                redirect('/pages/portal_perajin.php');
            }

            if ($sudahDiterima > 0 && $jumlahDisanggupi === $sudahDiterima) {
                $stmtUpd = $pdo->prepare(
                    'UPDATE permintaan_restok
                     SET jumlah_disanggupi = :jumlah_disanggupi,
                         status_restok = :status_restok,
                         status_perajin = :status_perajin,
                         progres_pengerjaan = :progres,
                         info_pengiriman = :pengiriman
                     WHERE id_restok = :id_restok'
                );
                $stmtUpd->execute([
                    ':jumlah_disanggupi' => $jumlahDisanggupi,
                    ':status_restok'     => 'Selesai',
                    ':status_perajin'    => 'Sudah Diterima Galeri',
                    ':progres'           => $progresPengerjaan !== '' ? mb_substr($progresPengerjaan, 0, 255) : null,
                    ':pengiriman'        => $infoPengiriman !== '' ? mb_substr($infoPengiriman, 0, 255) : null,
                    ':id_restok'         => $idRestok,
                ]);
                setFlash('success', "Pengajuan jumlah ({$jumlahDisanggupi}) untuk pesanan {$idRestok} sesuai dengan barang yang sudah diterima galeri dan ditandai Selesai.");
            } else {
                $stmtUpd = $pdo->prepare(
                    'UPDATE permintaan_restok
                     SET jumlah_disanggupi = :jumlah_disanggupi,
                         status_perajin = :status_perajin,
                         progres_pengerjaan = :progres,
                         info_pengiriman = :pengiriman
                     WHERE id_restok = :id_restok'
                );
                $stmtUpd->execute([
                    ':jumlah_disanggupi' => $jumlahDisanggupi,
                    ':status_perajin'    => $statusPerajin,
                    ':progres'           => $progresPengerjaan !== '' ? mb_substr($progresPengerjaan, 0, 255) : null,
                    ':pengiriman'        => $infoPengiriman !== '' ? mb_substr($infoPengiriman, 0, 255) : null,
                    ':id_restok'         => $idRestok,
                ]);
                setFlash('success', "Pengajuan jumlah ({$jumlahDisanggupi}), progres, & status pengiriman untuk pesanan {$idRestok} berhasil diperbarui.");
            }
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal memperbarui pengajuan dan progres pengerjaan.');
        }

        redirect('/pages/portal_perajin.php');
    }
}

$pesananAktif = $pdo->query(
    "SELECT r.*, p.nama_produk, p.kategori, p.satuan, m.nama_perajin, m.kategori_kriya
     FROM permintaan_restok r
     JOIN produk_kerajinan p ON p.id_produk = r.id_produk
     JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
     WHERE r.status_restok IN ('Menunggu Barang', 'Diterima Sebagian')
     ORDER BY r.tanggal_permintaan ASC, r.created_at ASC"
)->fetchAll();

$pesananSelesai = $pdo->query(
    "SELECT r.*, p.nama_produk, p.kategori, p.satuan, m.nama_perajin, m.kategori_kriya
     FROM permintaan_restok r
     JOIN produk_kerajinan p ON p.id_produk = r.id_produk
     JOIN perajin_mitra m ON m.id_perajin = r.id_perajin
     WHERE r.status_restok = 'Selesai'
     ORDER BY r.waktu_diterima DESC, r.updated_at DESC
     LIMIT 30"
)->fetchAll();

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
    <div class="gallery-hero-kicker">Portal Perajin Mitra Terpadu</div>
    <h2 class="gallery-hero-title"><?= e($perajinUtama['nama_perajin']) ?></h2>
    <p class="gallery-hero-desc">
      Satu akun perajin mencakup seluruh barang kerajinan galeri (<?= e($perajinUtama['kategori_kriya']) ?>). Sesuaikan pengajuan jumlah barang yang dapat disediakan, laporkan progres pengiriman, dan pantau keterangan barang sudah sampai setelah dikonfirmasi Pengelola atau Staf.
    </p>
  </div>
  <div class="gallery-hero-media">
    <img src="<?= e(BASE_URL) ?>/assets/img/gallery-hero.jpg" alt="Galeri kerajinan tangan RumahKriya">
  </div>
</section>

<?php if (!empty($pesananSelesai)): ?>
  <div class="alert alert-success" role="status">
    <span>
      <strong>Keterangan Penerimaan Galeri:</strong> Terdapat <strong><?= count($pesananSelesai) ?> pesanan restok</strong> yang <strong>barangnya sudah sampai</strong> dan telah dikonfirmasi diterima oleh Pengelola Pusat atau Staf Operasional. Lihat rincian di tabel bagian bawah.
    </span>
  </div>
<?php endif; ?>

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
    <div class="stat-label" style="color: var(--accent);">Barang Sudah Sampai</div>
    <div class="stat-value" style="color: var(--accent);"><?= count($pesananSelesai) ?></div>
    <div class="stat-note">Dikonfirmasi diterima Pengelola / Staf</div>
  </div>
</section>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Info Pesanan Restok, Pengajuan Jumlah &amp; Progres</h2>
      <p class="card-subtitle">Jika jumlah barang yang dapat disediakan berbeda dari permintaan Pengelola, ubah kolom <strong>Jumlah Dapat Disediakan</strong> lalu simpan.</p>
    </div>
  </div>

  <div class="table-toolbar">
    <input
      type="text"
      class="form-control search-input"
      placeholder="Cari produk, kode restok, atau kategori kerajinan..."
      data-table-search="#tabelPortalPerajinAktif"
    >
  </div>

  <div class="table-responsive">
    <table class="data-table" id="tabelPortalPerajinAktif">
      <thead>
        <tr>
          <th>Kode &amp; Tanggal</th>
          <th>Produk Kerajinan</th>
          <th class="text-right">Jumlah Pesanan</th>
          <th>Info &amp; Status Terkini</th>
          <th style="min-width: 340px;">Ubah Pengajuan Jumlah &amp; Progres</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pesananAktif)): ?>
          <tr>
            <td colspan="5" class="empty-state">Belum ada pesanan restok aktif saat ini.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($pesananAktif as $row):
            $jumlahDiminta    = (int) $row['jumlah_diminta'];
            $jumlahDisanggupi = ($row['jumlah_disanggupi'] !== null && (int) $row['jumlah_disanggupi'] > 0)
                ? (int) $row['jumlah_disanggupi']
                : $jumlahDiminta;
            $jumlahDiterima   = (int) $row['jumlah_diterima'];
            $diubahPerajin    = $row['jumlah_disanggupi'] !== null && $jumlahDisanggupi !== $jumlahDiminta;
            $sisa             = max(0, $jumlahDisanggupi - $jumlahDiterima);
            $badgePerajin     = statusPerajinBadge((string) ($row['status_perajin'] ?? 'Menunggu Konfirmasi Perajin'));
            $kataKunci        = $row['id_restok'] . ' ' . $row['nama_produk'] . ' ' . $row['kategori'] . ' ' . $row['nama_perajin'];
          ?>
          <tr data-search="<?= e($kataKunci) ?>">
            <td>
              <span class="kode-id"><?= e($row['id_restok']) ?></span><br>
              <span style="font-size: 12px; color: var(--text-muted); display: inline-block; margin-top: 4px;">
                <?= e(formatTanggalIndo($row['tanggal_permintaan'])) ?><br>
                Diminta oleh: <?= e($row['dibuat_oleh']) ?>
              </span>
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
              <div>Diminta Pengelola: <strong><?= $jumlahDiminta ?> <?= e($row['satuan']) ?></strong></div>
              <?php if ($diubahPerajin): ?>
                <div style="color: var(--terracotta); margin-top: 2px;">
                  Pengajuan Perajin: <strong><?= $jumlahDisanggupi ?> <?= e($row['satuan']) ?></strong>
                </div>
                <span class="badge badge-warning" style="margin-top: 3px;">Jumlah Disesuaikan</span>
              <?php endif; ?>
              <div style="font-size: 12px; color: var(--text-muted); margin-top: 3px;">
                Diterima Galeri: <?= $jumlahDiterima ?> <?= e($row['satuan']) ?>
              </div>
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

              <?php if ($jumlahDiterima > 0): ?>
                <div class="receipt-info-box">
                  <strong>Barang Sudah Sampai Sebagian:</strong><br>
                  <?= $jumlahDiterima ?> dari <?= $jumlahDisanggupi ?> <?= e($row['satuan']) ?> sudah sampai dan dikonfirmasi diterima oleh
                  <strong><?= e($row['diterima_oleh'] ?: 'Pengelola / Staf') ?></strong>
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

                <div style="display: grid; grid-template-columns: 1fr 1.3fr; gap: 8px; margin-bottom: 8px;">
                  <div>
                    <label class="form-label" style="font-size: 12px; margin-bottom: 3px;">Jumlah Dapat Disediakan</label>
                    <input
                      type="number"
                      name="jumlah_disanggupi"
                      class="form-control"
                      min="<?= max(1, $jumlahDiterima) ?>"
                      value="<?= $jumlahDisanggupi ?>"
                      required
                      title="Ubah jika jumlah barang yang dapat disediakan berbeda dari pesanan Pengelola (<?= $jumlahDiminta ?> <?= e($row['satuan']) ?>)"
                      style="padding: 6px 8px; font-size: 12.5px;"
                    >
                  </div>
                  <div>
                    <label class="form-label" style="font-size: 12px; margin-bottom: 3px;">Status Pengerjaan / Kirim</label>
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
                </div>

                <div style="margin-bottom: 8px;">
                  <label class="form-label" style="font-size: 12px; margin-bottom: 3px;">Keterangan Progres</label>
                  <input
                    type="text"
                    name="progres_pengerjaan"
                    class="form-control"
                    maxlength="255"
                    placeholder="Misal: Bisa menyediakan 7 pcs, sedang tahap finishing"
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
      <h2 class="card-title">Keterangan Barang Sudah Sampai di Galeri</h2>
      <p class="card-subtitle">Pesanan restok yang sudah dikonfirmasi diterima oleh Pengelola Pusat atau Staf Operasional RumahKriya.</p>
    </div>
  </div>

  <div class="table-responsive">
    <table class="data-table">
      <thead>
        <tr>
          <th>Kode &amp; Tanggal Diminta</th>
          <th>Produk Kerajinan</th>
          <th class="text-right">Jumlah Diterima</th>
          <th>Dikonfirmasi Diterima Oleh</th>
          <th>Keterangan Penerimaan</th>
          <th>Tanda Terima</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pesananSelesai)): ?>
          <tr>
            <td colspan="6" class="empty-state">Belum ada pesanan restok yang selesai diterima galeri.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($pesananSelesai as $sel):
            $targetSel = ($sel['jumlah_disanggupi'] !== null && (int) $sel['jumlah_disanggupi'] > 0)
                ? (int) $sel['jumlah_disanggupi']
                : (int) $sel['jumlah_diminta'];
          ?>
          <tr>
            <td>
              <span class="kode-id"><?= e($sel['id_restok']) ?></span><br>
              <span style="font-size: 12px; color: var(--text-muted);">Diminta: <?= e(formatTanggalIndo($sel['tanggal_permintaan'])) ?></span>
            </td>
            <td>
              <div class="product-cell">
                <img src="<?= e(fotoProduk($sel['kategori'])) ?>" alt="<?= e($sel['nama_produk']) ?>" class="product-thumb">
                <div>
                  <strong><?= e($sel['nama_produk']) ?></strong><br>
                  <span style="font-size: 12px; color: var(--text-muted);"><?= e($sel['id_produk']) ?> · <?= e($sel['kategori']) ?></span>
                </div>
              </div>
            </td>
            <td class="text-right num">
              <strong><?= (int) $sel['jumlah_diterima'] ?></strong> / <?= $targetSel ?> <?= e($sel['satuan']) ?>
              <?php if ($sel['jumlah_disanggupi'] !== null && (int) $sel['jumlah_disanggupi'] !== (int) $sel['jumlah_diminta']): ?>
                <div style="font-size: 11.5px; color: var(--text-muted);">Diminta awal: <?= (int) $sel['jumlah_diminta'] ?> <?= e($sel['satuan']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <strong><?= e($sel['diterima_oleh'] ?: 'Pengelola / Staf Galeri') ?></strong><br>
              <span style="font-size: 12px; color: var(--text-muted);">
                <?= !empty($sel['waktu_diterima']) ? e(formatTanggalIndo($sel['waktu_diterima'], true)) . ' WIB' : e(formatTanggalIndo($sel['updated_at'], true)) ?>
              </span>
            </td>
            <td>
              <span class="badge badge-success">Barang Sudah Sampai</span>
              <div style="font-size: 12px; color: var(--accent-hover); margin-top: 4px;">
                Barang sudah sampai &amp; dikonfirmasi diterima oleh <strong><?= e($sel['diterima_oleh'] ?: 'Pengelola / Staf') ?></strong>.
              </div>
            </td>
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
