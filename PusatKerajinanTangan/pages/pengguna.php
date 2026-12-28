<?php
/**
 * Halaman Kelola Akun Pengguna (Khusus Pengelola Pusat).
 * Memungkinkan pembuatan akun baru, reset kata sandi, dan penghapusan akun yang tidak aktif.
 */

require_once __DIR__ . '/../auth/cek_sesi.php';
$pengguna = wajibPeran(['Pengelola Pusat']);
$pdo = getKoneksi();
pastikanSkemaPengguna($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifikasiCsrf()) {
        setFlash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        redirect('/pages/pengguna.php');
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $namaPengguna    = trim((string) ($_POST['nama_pengguna'] ?? ''));
        $peranAkses      = trim((string) ($_POST['peran_akses'] ?? 'Staf Operasional'));
        $idPerajin       = trim((string) ($_POST['id_perajin'] ?? ''));
        $kataSandi       = (string) ($_POST['kata_sandi'] ?? '');
        $konfirmasiSandi = (string) ($_POST['konfirmasi_sandi'] ?? '');

        try {
            $hasil = daftarkanAkunBaru($pdo, $namaPengguna, $kataSandi, $konfirmasiSandi, $peranAkses, $idPerajin);
            setFlash($hasil['ok'] ? 'success' : 'warning', $hasil['pesan']);
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal menyimpan akun baru ke basis data.');
        }

        redirect('/pages/pengguna.php');
    }

    if ($aksi === 'reset_sandi') {
        $idTarget  = trim((string) ($_POST['id_pengguna'] ?? ''));
        $sandiBaru = (string) ($_POST['sandi_baru'] ?? '');

        if ($idTarget === '' || strlen($sandiBaru) < 6) {
            setFlash('warning', 'Kata sandi baru minimal harus 6 karakter.');
            redirect('/pages/pengguna.php');
        }

        try {
            $stmt = $pdo->prepare('UPDATE pengguna SET kata_sandi = :sandi WHERE id_pengguna = :id');
            $stmt->execute([
                ':sandi' => password_hash($sandiBaru, PASSWORD_BCRYPT),
                ':id'    => $idTarget,
            ]);
            setFlash('success', "Kata sandi untuk akun {$idTarget} berhasil diperbarui.");
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal memperbarui kata sandi akun.');
        }

        redirect('/pages/pengguna.php');
    }

    if ($aksi === 'hapus') {
        $idHapus = trim((string) ($_POST['id_pengguna'] ?? ''));

        if ($idHapus === $pengguna['id_pengguna']) {
            setFlash('warning', 'Anda tidak dapat menghapus akun yang sedang digunakan saat ini.');
            redirect('/pages/pengguna.php');
        }

        try {
            $stmtCek = $pdo->prepare('SELECT peran_akses FROM pengguna WHERE id_pengguna = :id LIMIT 1');
            $stmtCek->execute([':id' => $idHapus]);
            $target = $stmtCek->fetch();

            if ($target && $target['peran_akses'] === 'Pengelola Pusat') {
                $jumlahPengelola = (int) $pdo->query("SELECT COUNT(*) FROM pengguna WHERE peran_akses = 'Pengelola Pusat'")->fetchColumn();
                if ($jumlahPengelola <= 1) {
                    setFlash('warning', 'Minimal harus ada satu akun Pengelola Pusat yang aktif.');
                    redirect('/pages/pengguna.php');
                }
            }

            $stmtDel = $pdo->prepare('DELETE FROM pengguna WHERE id_pengguna = :id');
            $stmtDel->execute([':id' => $idHapus]);
            setFlash('success', "Akun {$idHapus} berhasil dihapus.");
        } catch (PDOException $e) {
            setFlash('danger', 'Gagal menghapus akun pengguna.');
        }

        redirect('/pages/pengguna.php');
    }
}

$daftarAkun = $pdo->query(
    'SELECT u.id_pengguna, u.nama_pengguna, u.peran_akses, u.id_perajin, u.created_at, m.nama_perajin
     FROM pengguna u
     LEFT JOIN perajin_mitra m ON m.id_perajin = u.id_perajin
     ORDER BY u.peran_akses ASC, u.nama_pengguna ASC'
)->fetchAll();

$daftarPerajin = $pdo->query('SELECT id_perajin, nama_perajin, kategori_kriya FROM perajin_mitra ORDER BY nama_perajin ASC')->fetchAll();

$judulHalaman = 'Kelola Akun Pengguna';
$halamanAktif = 'pengguna';
include __DIR__ . '/../includes/header.php';
?>

<div class="split-grid" style="grid-template-columns: 1fr 1.5fr;">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Buat Akun Baru</h2>
        <p class="card-subtitle">Tambahkan akun Pengelola Pusat atau Staf Operasional.</p>
      </div>
    </div>
    <div class="card-body">
      <form method="post" action="<?= e(BASE_URL) ?>/pages/pengguna.php" autocomplete="off">
        <?= csrfInput() ?>
        <input type="hidden" name="aksi" value="tambah">

        <div class="form-group">
          <label class="form-label" for="nama_pengguna">Nama Pengguna</label>
          <input
            type="text"
            id="nama_pengguna"
            name="nama_pengguna"
            class="form-control"
            minlength="3"
            maxlength="50"
            pattern="[a-zA-Z0-9_.-]+"
            placeholder="Contoh: budi_staf"
            required
          >
          <div class="form-hint">3–50 karakter tanpa spasi (huruf, angka, titik, atau garis bawah).</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="peran_akses">Peran Akses</label>
          <select id="peran_akses" name="peran_akses" class="form-control" required data-toggle-perajin-target="#groupPerajinPengguna">
            <option value="Staf Operasional">Staf Operasional</option>
            <option value="Pengelola Pusat">Pengelola Pusat</option>
            <option value="Perajin">Perajin (Portal Progres &amp; Pengiriman)</option>
          </select>
        </div>

        <div class="form-group" id="groupPerajinPengguna" style="display: none;">
          <label class="form-label" for="id_perajin_pengguna">Cakupan Sanggar Perajin (Opsional)</label>
          <select id="id_perajin_pengguna" name="id_perajin" class="form-control">
            <option value="">Menyeluruh — Semua Sanggar Perajin (Disarankan)</option>
            <?php foreach ($daftarPerajin as $m): ?>
              <option value="<?= e($m['id_perajin']) ?>">Khusus: <?= e($m['nama_perajin']) ?> (<?= e($m['kategori_kriya']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="kata_sandi">Kata Sandi</label>
          <div class="password-field">
            <input
              type="password"
              id="kata_sandi"
              name="kata_sandi"
              class="form-control"
              minlength="6"
              placeholder="Minimal 6 karakter"
              required
            >
            <button
              type="button"
              class="password-toggle"
              data-toggle-password="kata_sandi"
              aria-label="Tampilkan kata sandi"
              title="Lihat kata sandi"
            >
              <svg class="icon-eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
              <svg class="icon-eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
              </svg>
            </button>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="konfirmasi_sandi">Konfirmasi Kata Sandi</label>
          <div class="password-field">
            <input
              type="password"
              id="konfirmasi_sandi"
              name="konfirmasi_sandi"
              class="form-control"
              minlength="6"
              placeholder="Ulangi kata sandi"
              required
            >
            <button
              type="button"
              class="password-toggle"
              data-toggle-password="konfirmasi_sandi"
              aria-label="Tampilkan konfirmasi kata sandi"
              title="Lihat kata sandi"
            >
              <svg class="icon-eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
              <svg class="icon-eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
              </svg>
            </button>
          </div>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary">Simpan Akun Baru</button>
        </div>
      </form>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Daftar Akun Terdaftar</h2>
        <p class="card-subtitle">Total <?= count($daftarAkun) ?> akun internal aktif.</p>
      </div>
    </div>

    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama Pengguna</th>
            <th>Peran Akses</th>
            <th>Dibuat</th>
            <th>Atur Ulang Sandi &amp; Hapus</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($daftarAkun)): ?>
            <tr>
              <td colspan="5" class="empty-state">Belum ada akun terdaftar.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($daftarAkun as $akun):
              $adalahDiriSendiri = $akun['id_pengguna'] === $pengguna['id_pengguna'];
            ?>
            <tr>
              <td><span class="kode-id"><?= e($akun['id_pengguna']) ?></span></td>
              <td>
                <strong><?= e($akun['nama_pengguna']) ?></strong>
                <?php if ($adalahDiriSendiri): ?>
                  <span class="badge badge-success" style="margin-left: 4px;">Sedang Aktif</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $akun['peran_akses'] === 'Pengelola Pusat' ? 'badge-success' : ($akun['peran_akses'] === 'Perajin' ? 'badge-warning' : 'badge-neutral') ?>">
                  <?= e($akun['peran_akses']) ?>
                </span>
                <?php if (!empty($akun['nama_perajin'])): ?>
                  <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 3px;"><?= e($akun['nama_perajin']) ?></div>
                <?php elseif ($akun['peran_akses'] === 'Perajin'): ?>
                  <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 3px;">Menyeluruh (Semua Sanggar)</div>
                <?php endif; ?>
              </td>
              <td><?= e(formatTanggalIndo($akun['created_at'])) ?></td>
              <td>
                <div class="aksi-kolom" style="flex-wrap: wrap;">
                  <form method="post" action="<?= e(BASE_URL) ?>/pages/pengguna.php" style="display: flex; gap: 6px; align-items: center;">
                    <?= csrfInput() ?>
                    <input type="hidden" name="aksi" value="reset_sandi">
                    <input type="hidden" name="id_pengguna" value="<?= e($akun['id_pengguna']) ?>">
                    <input
                      type="password"
                      name="sandi_baru"
                      class="form-control"
                      minlength="6"
                      placeholder="Sandi baru..."
                      required
                      style="width: 120px; padding: 5px 8px; font-size: 12.5px;"
                    >
                    <button type="submit" class="btn btn-secondary btn-sm">Ubah Sandi</button>
                  </form>

                  <?php if (!$adalahDiriSendiri): ?>
                  <form method="post" action="<?= e(BASE_URL) ?>/pages/pengguna.php" onsubmit="return confirm('Hapus akun pengguna ini?');">
                    <?= csrfInput() ?>
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id_pengguna" value="<?= e($akun['id_pengguna']) ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                  </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
