<?php
/**
 * Fungsi pembantu umum: sanitasi output, format Rupiah/tanggal, flash message, CSRF, dan pembuat ID.
 */

function e(?string $nilai): string
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES, 'UTF-8');
}

function formatRupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function formatTanggalIndo(string $tanggal, bool $denganWaktu = false): string
{
    if ($tanggal === '') {
        return '-';
    }

    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $ts = strtotime($tanggal);
    if ($ts === false) {
        return e($tanggal);
    }

    $tgl = date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    if ($denganWaktu) {
        $tgl .= ', ' . date('H:i', $ts);
    }
    return $tgl;
}

function setFlash(string $tipe, string $pesan): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['flash'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function ambilFlash(): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function csrfToken(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function csrfInput(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifikasiCsrf(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function redirect(string $path): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Location: ' . BASE_URL . $path);
    exit;
}

/**
 * Memastikan kolom tambahan pada tabel pengguna & permintaan_restok tersedia otomatis.
 */
function pastikanSkemaPengguna(PDO $pdo): void
{
    static $sudah = false;
    if ($sudah) {
        return;
    }

    $cekKolom = $pdo->query("SHOW COLUMNS FROM `pengguna` LIKE 'id_perajin'")->fetch();
    if (!$cekKolom) {
        $pdo->exec("ALTER TABLE `pengguna` ADD COLUMN `id_perajin` VARCHAR(10) DEFAULT NULL AFTER `peran_akses`");
    }

    $sudah = true;
}

/**
 * Memastikan akun bawaan (pengelola, staf, & perajin) tersedia dengan hash bcrypt yang valid.
 */
function pastikanAkunBawaan(PDO $pdo): void
{
    pastikanSkemaPengguna($pdo);

    $akunDefault = [
        ['nama' => 'pengelola', 'sandi' => 'pengelola123', 'peran' => 'Pengelola Pusat', 'id_perajin' => null],
        ['nama' => 'staf', 'sandi' => 'staf123', 'peran' => 'Staf Operasional', 'id_perajin' => null],
        ['nama' => 'perajin', 'sandi' => 'perajin123', 'peran' => 'Perajin', 'id_perajin' => null],
    ];

    $stmtCek = $pdo->prepare('SELECT id_pengguna, kata_sandi, id_perajin FROM pengguna WHERE nama_pengguna = :nama LIMIT 1');
    $stmtUpd = $pdo->prepare('UPDATE pengguna SET kata_sandi = :sandi, id_perajin = COALESCE(id_perajin, :id_perajin) WHERE id_pengguna = :id');
    $stmtIns = $pdo->prepare(
        'INSERT INTO pengguna (id_pengguna, nama_pengguna, kata_sandi, peran_akses, id_perajin)
         VALUES (:id, :nama, :sandi, :peran, :id_perajin)'
    );

    foreach ($akunDefault as $akun) {
        $stmtCek->execute([':nama' => $akun['nama']]);
        $ada = $stmtCek->fetch();

        if (!$ada) {
            $idBaru = buatIdMaster($pdo, 'pengguna', 'id_pengguna', 'USR-', 3);
            $stmtIns->execute([
                ':id'         => $idBaru,
                ':nama'       => $akun['nama'],
                ':sandi'      => password_hash($akun['sandi'], PASSWORD_BCRYPT),
                ':peran'      => $akun['peran'],
                ':id_perajin' => $akun['id_perajin'],
            ]);
        } elseif ($ada['kata_sandi'] === $akun['sandi'] || strlen((string) $ada['kata_sandi']) < 60 || strpos((string) $ada['kata_sandi'], '$2') !== 0) {
            $stmtUpd->execute([
                ':sandi'      => password_hash($akun['sandi'], PASSWORD_BCRYPT),
                ':id_perajin' => $akun['id_perajin'],
                ':id'         => $ada['id_pengguna'],
            ]);
        }
    }
}

/**
 * Mengatur ulang akun bawaan (pengelola, staf, dan perajin) langsung di tabel pengguna.
 */
function resetAkunBawaan(PDO $pdo): void
{
    pastikanSkemaPengguna($pdo);

    $akunDefault = [
        ['nama' => 'pengelola', 'sandi' => 'pengelola123', 'peran' => 'Pengelola Pusat', 'id_perajin' => null],
        ['nama' => 'staf', 'sandi' => 'staf123', 'peran' => 'Staf Operasional', 'id_perajin' => null],
        ['nama' => 'perajin', 'sandi' => 'perajin123', 'peran' => 'Perajin', 'id_perajin' => null],
    ];

    $stmtCek = $pdo->prepare('SELECT id_pengguna FROM pengguna WHERE nama_pengguna = :nama LIMIT 1');
    $stmtUpd = $pdo->prepare('UPDATE pengguna SET kata_sandi = :sandi, peran_akses = :peran, id_perajin = :id_perajin WHERE id_pengguna = :id');
    $stmtIns = $pdo->prepare(
        'INSERT INTO pengguna (id_pengguna, nama_pengguna, kata_sandi, peran_akses, id_perajin)
         VALUES (:id, :nama, :sandi, :peran, :id_perajin)'
    );

    foreach ($akunDefault as $akun) {
        $stmtCek->execute([':nama' => $akun['nama']]);
        $ada = $stmtCek->fetch();
        $hashBaru = password_hash($akun['sandi'], PASSWORD_BCRYPT);

        if ($ada) {
            $stmtUpd->execute([
                ':sandi'      => $hashBaru,
                ':peran'      => $akun['peran'],
                ':id_perajin' => $akun['id_perajin'],
                ':id'         => $ada['id_pengguna'],
            ]);
        } else {
            $idBaru = buatIdMaster($pdo, 'pengguna', 'id_pengguna', 'USR-', 3);
            $stmtIns->execute([
                ':id'         => $idBaru,
                ':nama'       => $akun['nama'],
                ':sandi'      => $hashBaru,
                ':peran'      => $akun['peran'],
                ':id_perajin' => $akun['id_perajin'],
            ]);
        }
    }
}

/**
 * Memproses autentikasi login dan mengembalikan hasil terstruktur.
 */
function prosesLoginPengguna(PDO $pdo, string $namaPengguna, string $kataSandi): array
{
    $namaPengguna = trim($namaPengguna);

    if ($namaPengguna === '' || $kataSandi === '') {
        return ['ok' => false, 'tipe' => 'warning', 'pesan' => 'Nama pengguna dan kata sandi wajib diisi.', 'user' => null];
    }

    pastikanAkunBawaan($pdo);

    $stmt = $pdo->prepare(
        'SELECT id_pengguna, nama_pengguna, kata_sandi, peran_akses, id_perajin
         FROM pengguna
         WHERE nama_pengguna = :nama_pengguna
         LIMIT 1'
    );
    $stmt->execute([':nama_pengguna' => $namaPengguna]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['ok' => false, 'tipe' => 'danger', 'pesan' => "Akun dengan nama pengguna \"$namaPengguna\" tidak ditemukan.", 'user' => null];
    }

    if (!password_verify($kataSandi, $user['kata_sandi'])) {
        return ['ok' => false, 'tipe' => 'danger', 'pesan' => "Kata sandi untuk akun \"$namaPengguna\" tidak sesuai.", 'user' => null];
    }

    return ['ok' => true, 'tipe' => 'success', 'pesan' => 'Selamat datang kembali, ' . $user['nama_pengguna'] . '.', 'user' => $user];
}

/**
 * Memvalidasi dan mendaftarkan akun pengguna baru ke tabel pengguna.
 * Mengembalikan ['ok' => bool, 'pesan' => string, 'id_pengguna' => ?string].
 */
function daftarkanAkunBaru(
    PDO $pdo,
    string $namaPengguna,
    string $kataSandi,
    string $konfirmasiSandi,
    string $peranAkses,
    string $idPerajin = ''
): array {
    pastikanSkemaPengguna($pdo);

    $namaPengguna = trim($namaPengguna);
    $idPerajin    = trim($idPerajin);
    $peranValid   = ['Pengelola Pusat', 'Staf Operasional', 'Perajin'];

    if ($namaPengguna === '' || $kataSandi === '' || $konfirmasiSandi === '') {
        return ['ok' => false, 'pesan' => 'Nama pengguna, kata sandi, dan konfirmasi kata sandi wajib diisi.', 'id_pengguna' => null];
    }

    if (strlen($namaPengguna) < 3 || strlen($namaPengguna) > 50 || !preg_match('/^[a-zA-Z0-9_.-]+$/', $namaPengguna)) {
        return ['ok' => false, 'pesan' => 'Nama pengguna harus 3–50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung tanpa spasi).', 'id_pengguna' => null];
    }

    if (strlen($kataSandi) < 6) {
        return ['ok' => false, 'pesan' => 'Kata sandi minimal terdiri dari 6 karakter.', 'id_pengguna' => null];
    }

    if ($kataSandi !== $konfirmasiSandi) {
        return ['ok' => false, 'pesan' => 'Konfirmasi kata sandi tidak cocok.', 'id_pengguna' => null];
    }

    if (!in_array($peranAkses, $peranValid, true)) {
        return ['ok' => false, 'pesan' => 'Peran akses yang dipilih tidak valid.', 'id_pengguna' => null];
    }

    $idPerajinSimpan = null;
    if ($peranAkses === 'Perajin' && $idPerajin !== '') {
        $stmtPrj = $pdo->prepare('SELECT id_perajin FROM perajin_mitra WHERE id_perajin = :id LIMIT 1');
        $stmtPrj->execute([':id' => $idPerajin]);
        if ($stmtPrj->fetch()) {
            $idPerajinSimpan = $idPerajin;
        }
    }

    $stmtCek = $pdo->prepare('SELECT COUNT(*) FROM pengguna WHERE nama_pengguna = :nama');
    $stmtCek->execute([':nama' => $namaPengguna]);
    if ((int) $stmtCek->fetchColumn() > 0) {
        return ['ok' => false, 'pesan' => "Nama pengguna \"$namaPengguna\" sudah terdaftar. Silakan gunakan nama lain.", 'id_pengguna' => null];
    }

    $idBaru = buatIdMaster($pdo, 'pengguna', 'id_pengguna', 'USR-', 3);
    $hash   = password_hash($kataSandi, PASSWORD_BCRYPT);

    $stmtIns = $pdo->prepare(
        'INSERT INTO pengguna (id_pengguna, nama_pengguna, kata_sandi, peran_akses, id_perajin)
         VALUES (:id, :nama, :sandi, :peran, :id_perajin)'
    );
    $stmtIns->execute([
        ':id'         => $idBaru,
        ':nama'       => $namaPengguna,
        ':sandi'      => $hash,
        ':peran'      => $peranAkses,
        ':id_perajin' => $idPerajinSimpan,
    ]);

    return [
        'ok'          => true,
        'pesan'       => "Akun \"$namaPengguna\" ($idBaru) berhasil dibuat sebagai $peranAkses.",
        'id_pengguna' => $idBaru,
    ];
}

/**
 * Menghasilkan ID kode berurutan untuk entitas master (misal: PRJ-006, PRD-011).
 */
function buatIdMaster(PDO $pdo, string $tabel, string $kolom, string $awalan, int $digit = 3): string
{
    $stmt = $pdo->prepare("SELECT {$kolom} FROM {$tabel} WHERE {$kolom} LIKE :pola ORDER BY {$kolom} DESC LIMIT 1");
    $stmt->execute([':pola' => $awalan . '%']);
    $terakhir = $stmt->fetchColumn();

    $nomor = 1;
    if ($terakhir) {
        $angkaBagian = substr((string) $terakhir, strlen($awalan));
        if (ctype_digit($angkaBagian)) {
            $nomor = ((int) $angkaBagian) + 1;
        }
    }

    return $awalan . str_pad((string) $nomor, $digit, '0', STR_PAD_LEFT);
}

/**
 * Menghasilkan ID transaksi harian berformat PREFIX-YYMMDD-XXXX (15 karakter, muat di VARCHAR(15)).
 */
function buatIdHarian(PDO $pdo, string $tabel, string $kolom, string $awalan, ?string $tanggal = null): string
{
    $ts = $tanggal ? strtotime($tanggal) : time();
    if ($ts === false) {
        $ts = time();
    }
    $prefixHari = $awalan . '-' . date('ymd', $ts) . '-';
    $stmt = $pdo->prepare("SELECT {$kolom} FROM {$tabel} WHERE {$kolom} LIKE :pola ORDER BY {$kolom} DESC LIMIT 1");
    $stmt->execute([':pola' => $prefixHari . '%']);
    $terakhir = $stmt->fetchColumn();

    $urut = 1;
    if ($terakhir) {
        $ekor = substr((string) $terakhir, strlen($prefixHari));
        if (ctype_digit($ekor)) {
            $urut = ((int) $ekor) + 1;
        }
    }

    return $prefixHari . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
}

/**
 * Mengembalikan URL foto kerajinan berdasarkan kategori produk.
 */
function fotoProduk(string $kategori): string
{
    $k = strtolower(trim($kategori));
    if (strpos($k, 'anyam') !== false || strpos($k, 'bambu') !== false) {
        return BASE_URL . '/assets/img/kriya-anyaman.jpg';
    }
    if (strpos($k, 'batik') !== false) {
        return BASE_URL . '/assets/img/kriya-batik.jpg';
    }
    if (strpos($k, 'gerabah') !== false || strpos($k, 'keramik') !== false) {
        return BASE_URL . '/assets/img/kriya-gerabah.jpg';
    }
    if (strpos($k, 'ukir') !== false || strpos($k, 'kayu') !== false) {
        return BASE_URL . '/assets/img/kriya-ukiran.jpg';
    }
    if (strpos($k, 'tenun') !== false) {
        return BASE_URL . '/assets/img/kriya-tenun.jpg';
    }
    return BASE_URL . '/assets/img/gallery-hero.jpg';
}

/**
 * Mengembalikan label dan kelas CSS status stok produk.
 */
function statusStokProduk(int $stok, int $batasMin): array
{
    if ($stok <= 0) {
        return ['label' => 'Habis', 'kelas' => 'badge-danger'];
    }
    if ($stok <= $batasMin) {
        return ['label' => 'Stok Menipis', 'kelas' => 'badge-warning'];
    }
    return ['label' => 'Aman', 'kelas' => 'badge-success'];
}

/**
 * Mengembalikan badge status permintaan restok.
 */
function statusRestokBadge(string $status): array
{
    if ($status === 'Selesai') {
        return ['label' => 'Selesai', 'kelas' => 'badge-success'];
    }
    if ($status === 'Diterima Sebagian') {
        return ['label' => 'Diterima Sebagian', 'kelas' => 'badge-warning'];
    }
    return ['label' => 'Menunggu Barang', 'kelas' => 'badge-danger'];
}

/**
 * Mengembalikan badge status pengerjaan & pengiriman dari perajin.
 */
function statusPerajinBadge(string $status): array
{
    if ($status === 'Sudah Diterima Galeri') {
        return ['label' => 'Barang Sudah Sampai · Dikonfirmasi Galeri', 'kelas' => 'badge-success'];
    }
    if ($status === 'Dalam Proses Pengiriman') {
        return ['label' => 'Dalam Proses Pengiriman', 'kelas' => 'badge-warning'];
    }
    if ($status === 'Masih Dalam Proses Pengerjaan') {
        return ['label' => 'Masih Dalam Proses Pengerjaan', 'kelas' => 'badge-neutral'];
    }
    return ['label' => 'Menunggu Konfirmasi Perajin', 'kelas' => 'badge-danger'];
}

/**
 * Memastikan hanya terdapat 1 perajin mitra terpadu yang mencakup seluruh barang kerajinan,
 * dan mengembalikan baris data perajin mitra tunggal tersebut.
 */
function pastikanPerajinTunggal(PDO $pdo): array
{
    static $perajinUtama = null;
    if ($perajinUtama !== null) {
        return $perajinUtama;
    }

    $daftar = $pdo->query('SELECT * FROM perajin_mitra ORDER BY id_perajin ASC')->fetchAll();

    if (empty($daftar)) {
        $stmtIns = $pdo->prepare(
            'INSERT INTO perajin_mitra (id_perajin, nama_perajin, kategori_kriya, kontak_alamat)
             VALUES (:id, :nama, :kategori, :kontak)'
        );
        $stmtIns->execute([
            ':id'       => 'PRJ-001',
            ':nama'     => 'Perajin Mitra RumahKriya',
            ':kategori' => 'Semua Kategori Kriya',
            ':kontak'   => '0812-2745-8810 | Sentra Kriya Nusantara (Anyaman, Batik, Gerabah, Ukiran & Tenun)',
        ]);
        $perajinUtama = $pdo->query('SELECT * FROM perajin_mitra ORDER BY id_perajin ASC LIMIT 1')->fetch();
        return $perajinUtama;
    }

    $utama = $daftar[0];
    if (count($daftar) > 1) {
        $idUtama = $utama['id_perajin'];
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE produk_kerajinan SET id_perajin = :id_utama WHERE id_perajin <> :id_cek')
                ->execute([':id_utama' => $idUtama, ':id_cek' => $idUtama]);
            $pdo->prepare('UPDATE penerimaan_kerajinan SET id_perajin = :id_utama WHERE id_perajin <> :id_cek')
                ->execute([':id_utama' => $idUtama, ':id_cek' => $idUtama]);
            if ($pdo->query("SHOW TABLES LIKE 'permintaan_restok'")->fetch()) {
                $pdo->prepare('UPDATE permintaan_restok SET id_perajin = :id_utama WHERE id_perajin <> :id_cek')
                    ->execute([':id_utama' => $idUtama, ':id_cek' => $idUtama]);
            }
            $pdo->exec('UPDATE pengguna SET id_perajin = NULL WHERE id_perajin IS NOT NULL');
            $pdo->prepare('DELETE FROM perajin_mitra WHERE id_perajin <> :id_utama')
                ->execute([':id_utama' => $idUtama]);

            $pdo->prepare(
                'UPDATE perajin_mitra
                 SET nama_perajin = :nama,
                     kategori_kriya = :kategori,
                     kontak_alamat = :kontak
                 WHERE id_perajin = :id'
            )->execute([
                ':nama'     => 'Perajin Mitra RumahKriya',
                ':kategori' => 'Semua Kategori Kriya',
                ':kontak'   => '0812-2745-8810 | Sentra Kriya Nusantara (Anyaman, Batik, Gerabah, Ukiran & Tenun)',
                ':id'       => $idUtama,
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        $utama = $pdo->prepare('SELECT * FROM perajin_mitra WHERE id_perajin = :id LIMIT 1');
        $utama->execute([':id' => $idUtama]);
        $perajinUtama = $utama->fetch();
        return $perajinUtama;
    }

    $perajinUtama = $utama;
    return $perajinUtama;
}

/**
 * Memastikan kolom tambahan pada tabel transaksi_penjualan tersedia otomatis.
 */
function pastikanSkemaPenjualan(PDO $pdo): void
{
    static $sudah = false;
    if ($sudah) {
        return;
    }

    $cekKolom = $pdo->query("SHOW COLUMNS FROM `transaksi_penjualan` LIKE 'kasir_oleh'")->fetch();
    if (!$cekKolom) {
        $pdo->exec("ALTER TABLE `transaksi_penjualan` ADD COLUMN `kasir_oleh` VARCHAR(50) DEFAULT NULL AFTER `total_bayar`");
    }

    $sudah = true;
}

/**
 * Memastikan tabel permintaan_restok & kolom progres perajin tersedia otomatis.
 */
function pastikanTabelRestok(PDO $pdo): void
{
    static $sudahDicek = false;
    if ($sudahDicek) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `permintaan_restok` (
            `id_restok` VARCHAR(15) NOT NULL,
            `id_produk` VARCHAR(10) NOT NULL,
            `id_perajin` VARCHAR(10) NOT NULL,
            `jumlah_diminta` INT NOT NULL,
            `jumlah_disanggupi` INT DEFAULT NULL,
            `jumlah_diterima` INT NOT NULL DEFAULT 0,
            `catatan` VARCHAR(255) DEFAULT NULL,
            `status_restok` VARCHAR(20) NOT NULL DEFAULT 'Menunggu Barang',
            `status_perajin` VARCHAR(50) NOT NULL DEFAULT 'Menunggu Konfirmasi Perajin',
            `progres_pengerjaan` VARCHAR(255) DEFAULT NULL,
            `info_pengiriman` VARCHAR(255) DEFAULT NULL,
            `diterima_oleh` VARCHAR(80) DEFAULT NULL,
            `waktu_diterima` DATETIME DEFAULT NULL,
            `id_penerimaan_terakhir` VARCHAR(15) DEFAULT NULL,
            `dibuat_oleh` VARCHAR(50) NOT NULL,
            `tanggal_permintaan` DATE NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id_restok`),
            KEY `idx_restok_produk` (`id_produk`),
            KEY `idx_restok_status` (`status_restok`),
            CONSTRAINT `fk_restok_produk`
                FOREIGN KEY (`id_produk`) REFERENCES `produk_kerajinan` (`id_produk`)
                ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_restok_perajin`
                FOREIGN KEY (`id_perajin`) REFERENCES `perajin_mitra` (`id_perajin`)
                ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $kolomTambahan = [
        'jumlah_disanggupi'      => "ALTER TABLE `permintaan_restok` ADD COLUMN `jumlah_disanggupi` INT DEFAULT NULL AFTER `jumlah_diminta`",
        'status_perajin'         => "ALTER TABLE `permintaan_restok` ADD COLUMN `status_perajin` VARCHAR(50) NOT NULL DEFAULT 'Menunggu Konfirmasi Perajin' AFTER `status_restok`",
        'progres_pengerjaan'     => "ALTER TABLE `permintaan_restok` ADD COLUMN `progres_pengerjaan` VARCHAR(255) DEFAULT NULL AFTER `status_perajin`",
        'info_pengiriman'        => "ALTER TABLE `permintaan_restok` ADD COLUMN `info_pengiriman` VARCHAR(255) DEFAULT NULL AFTER `progres_pengerjaan`",
        'diterima_oleh'          => "ALTER TABLE `permintaan_restok` ADD COLUMN `diterima_oleh` VARCHAR(80) DEFAULT NULL AFTER `info_pengiriman`",
        'waktu_diterima'         => "ALTER TABLE `permintaan_restok` ADD COLUMN `waktu_diterima` DATETIME DEFAULT NULL AFTER `diterima_oleh`",
        'id_penerimaan_terakhir' => "ALTER TABLE `permintaan_restok` ADD COLUMN `id_penerimaan_terakhir` VARCHAR(15) DEFAULT NULL AFTER `waktu_diterima`",
    ];

    $kolomAda = [];
    foreach ($pdo->query("SHOW COLUMNS FROM `permintaan_restok`")->fetchAll() as $col) {
        $kolomAda[$col['Field']] = true;
    }

    foreach ($kolomTambahan as $namaKolom => $sqlAlter) {
        if (!isset($kolomAda[$namaKolom])) {
            $pdo->exec($sqlAlter);
        }
    }

    $sudahDicek = true;
}

/**
 * Menerjemahkan error PDO FK RESTRICT menjadi pesan ramah Bahasa Indonesia.
 */
function pesanErrorRelasi(PDOException $e, string $entitas): string
{
    $kode = $e->getCode();
    $driverCode = $e->errorInfo[1] ?? null;

    if ($kode === '23000' || $driverCode === 1451) {
        if ($entitas === 'perajin') {
            return 'Data perajin tidak dapat dihapus karena masih memiliki produk terdaftar atau riwayat penerimaan barang.';
        }
        if ($entitas === 'produk') {
            return 'Data produk tidak dapat dihapus karena sudah memiliki riwayat penerimaan barang atau transaksi penjualan.';
        }
        return 'Data tidak dapat dihapus karena masih digunakan oleh catatan transaksi lain.';
    }

    return 'Terjadi kesalahan saat memproses data di basis data.';
}
