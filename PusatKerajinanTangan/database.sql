-- ============================================================================
-- Basis Data: RumahKriya (Aplikasi Pengelolaan Galeri UMKM)
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `db_kerajinan_tangan`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_kerajinan_tangan`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `permintaan_restok`;
DROP TABLE IF EXISTS `item_penjualan`;
DROP TABLE IF EXISTS `transaksi_penjualan`;
DROP TABLE IF EXISTS `penerimaan_kerajinan`;
DROP TABLE IF EXISTS `produk_kerajinan`;
DROP TABLE IF EXISTS `perajin_mitra`;
DROP TABLE IF EXISTS `pengguna`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Tabel pengguna
-- ----------------------------------------------------------------------------
CREATE TABLE `pengguna` (
  `id_pengguna` VARCHAR(10) NOT NULL,
  `nama_pengguna` VARCHAR(50) NOT NULL,
  `kata_sandi` VARCHAR(255) NOT NULL,
  `peran_akses` VARCHAR(30) NOT NULL,
  `id_perajin` VARCHAR(10) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pengguna`),
  UNIQUE KEY `uq_nama_pengguna` (`nama_pengguna`),
  KEY `idx_pengguna_perajin` (`id_perajin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel perajin_mitra
-- ----------------------------------------------------------------------------
CREATE TABLE `perajin_mitra` (
  `id_perajin` VARCHAR(10) NOT NULL,
  `nama_perajin` VARCHAR(100) NOT NULL,
  `kategori_kriya` VARCHAR(50) NOT NULL,
  `kontak_alamat` TEXT,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_perajin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel produk_kerajinan
-- ----------------------------------------------------------------------------
CREATE TABLE `produk_kerajinan` (
  `id_produk` VARCHAR(10) NOT NULL,
  `id_perajin` VARCHAR(10) NOT NULL,
  `nama_produk` VARCHAR(100) NOT NULL,
  `kategori` VARCHAR(50) NOT NULL,
  `satuan` VARCHAR(20) NOT NULL,
  `harga_jual` DECIMAL(15,2) NOT NULL,
  `stok_tercatat` INT NOT NULL DEFAULT 0,
  `batas_minimum` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_produk`),
  KEY `idx_produk_perajin` (`id_perajin`),
  KEY `idx_produk_kategori` (`kategori`),
  CONSTRAINT `fk_produk_perajin`
    FOREIGN KEY (`id_perajin`) REFERENCES `perajin_mitra` (`id_perajin`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel penerimaan_kerajinan
-- ----------------------------------------------------------------------------
CREATE TABLE `penerimaan_kerajinan` (
  `id_penerimaan` VARCHAR(15) NOT NULL,
  `id_produk` VARCHAR(10) NOT NULL,
  `id_perajin` VARCHAR(10) NOT NULL,
  `jumlah_masuk` INT NOT NULL,
  `tanggal_terima` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_penerimaan`),
  KEY `idx_penerimaan_produk` (`id_produk`),
  KEY `idx_penerimaan_perajin` (`id_perajin`),
  KEY `idx_penerimaan_tanggal` (`tanggal_terima`),
  CONSTRAINT `fk_penerimaan_produk`
    FOREIGN KEY (`id_produk`) REFERENCES `produk_kerajinan` (`id_produk`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_penerimaan_perajin`
    FOREIGN KEY (`id_perajin`) REFERENCES `perajin_mitra` (`id_perajin`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel transaksi_penjualan
-- ----------------------------------------------------------------------------
CREATE TABLE `transaksi_penjualan` (
  `id_transaksi` VARCHAR(15) NOT NULL,
  `tanggal_transaksi` DATETIME NOT NULL,
  `metode_bayar` VARCHAR(30) NOT NULL,
  `total_bayar` DECIMAL(15,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_transaksi`),
  KEY `idx_transaksi_tanggal` (`tanggal_transaksi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel item_penjualan
-- ----------------------------------------------------------------------------
CREATE TABLE `item_penjualan` (
  `id_item` INT NOT NULL AUTO_INCREMENT,
  `id_transaksi` VARCHAR(15) NOT NULL,
  `id_produk` VARCHAR(10) NOT NULL,
  `jumlah_terjual` INT NOT NULL,
  `harga_satuan` DECIMAL(15,2) NOT NULL,
  PRIMARY KEY (`id_item`),
  KEY `idx_item_transaksi` (`id_transaksi`),
  KEY `idx_item_produk` (`id_produk`),
  CONSTRAINT `fk_item_transaksi`
    FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi_penjualan` (`id_transaksi`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_item_produk`
    FOREIGN KEY (`id_produk`) REFERENCES `produk_kerajinan` (`id_produk`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabel permintaan_restok (Daftar barang perlu restok dari Pengelola ke Staf)
-- ----------------------------------------------------------------------------
CREATE TABLE `permintaan_restok` (
  `id_restok` VARCHAR(15) NOT NULL,
  `id_produk` VARCHAR(10) NOT NULL,
  `id_perajin` VARCHAR(10) NOT NULL,
  `jumlah_diminta` INT NOT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATA AWAL (DUMMY REALISTIS BAHASA INDONESIA)
-- ============================================================================

-- Akun login awal (bcrypt cost 10):
-- 1. pengelola / pengelola123 (Pengelola Pusat)
-- 2. staf      / staf123      (Staf Operasional)
-- 3. perajin   / perajin123   (Perajin - Akses Menyeluruh Semua Sanggar)
INSERT INTO `pengguna` (`id_pengguna`, `nama_pengguna`, `kata_sandi`, `peran_akses`, `id_perajin`) VALUES
('USR-001', 'pengelola', '$2y$10$yCWJLJPrV6XN9PYYJ5PQs.kI9wdI.wI0.SLGb/PGMKEZetVfb3hDi', 'Pengelola Pusat', NULL),
('USR-002', 'staf', '$2y$10$Di57lRsu8uv8pBYNNhy9lufKKYW8xQsivo6Xceccwk9Gn5cWyLeZ.', 'Staf Operasional', NULL),
('USR-003', 'perajin', '$2y$10$SZrH35E2PJtZA4hRssREK.mMMLAA9J696ClpNCRbkZEhpSzXd/NNy', 'Perajin', NULL);

INSERT INTO `perajin_mitra` (`id_perajin`, `nama_perajin`, `kategori_kriya`, `kontak_alamat`) VALUES
('PRJ-001', 'Sanggar Anyaman Pringgondani', 'Anyaman Bambu', '0812-2745-8810 | Dusun Brajan, Minggir, Sleman, DIY'),
('PRJ-002', 'Batik Tulis Sekar Arum', 'Batik Tulis', '0813-9012-4431 | Jl. Wijaya Kusuma No. 18, Laweyan, Surakarta'),
('PRJ-003', 'Studio Gerabah Kasongan Jaya', 'Gerabah & Keramik', '0856-4321-7790 | Sentra Gerabah Kasongan, Bangunjiwo, Bantul'),
('PRJ-004', 'Ukiran Kayu Jati Asri', 'Ukiran Kayu', '0811-2889-3304 | Jl. Soekarno-Hatta Km. 4, Tahunan, Jepara'),
('PRJ-005', 'Kelompok Tenun Sinar Timur', 'Tenun Tradisional', '0821-3877-6520 | Desa Troso RT 03/RW 02, Pecangaan, Jepara');

INSERT INTO `produk_kerajinan` (`id_produk`, `id_perajin`, `nama_produk`, `kategori`, `satuan`, `harga_jual`, `stok_tercatat`, `batas_minimum`) VALUES
('PRD-001', 'PRJ-001', 'Besek Bambu Hantaran Tutup Rapat', 'Anyaman Bambu', 'set', 45000.00, 28, 10),
('PRD-002', 'PRJ-001', 'Kap Lampu Anyaman Bambu Silinder', 'Anyaman Bambu', 'pcs', 135000.00, 5, 6),
('PRD-003', 'PRJ-002', 'Kain Batik Tulis Motif Parang Seling', 'Batik Tulis', 'lembar', 425000.00, 12, 4),
('PRD-004', 'PRJ-002', 'Syal Batik Tulis Sutra Alam', 'Batik Tulis', 'pcs', 185000.00, 3, 5),
('PRD-005', 'PRJ-003', 'Vas Gerabah Terakota Leher Tinggi', 'Gerabah & Keramik', 'pcs', 95000.00, 16, 5),
('PRD-006', 'PRJ-003', 'Set Cangkir Teko Tanah Liat', 'Gerabah & Keramik', 'set', 165000.00, 0, 4),
('PRD-007', 'PRJ-004', 'Nampan Saji Kayu Jati Ukir Daun', 'Ukiran Kayu', 'pcs', 210000.00, 9, 4),
('PRD-008', 'PRJ-004', 'Patung Hias Penari Tradisional Jati', 'Ukiran Kayu', 'pcs', 340000.00, 2, 3),
('PRD-009', 'PRJ-005', 'Taplak Meja Tenun Ikat Motif Klasik', 'Tenun Tradisional', 'pcs', 175000.00, 14, 5),
('PRD-010', 'PRJ-005', 'Sarung Bantal Tenun Troso (Isi 2)', 'Tenun Tradisional', 'set', 120000.00, 4, 5);

INSERT INTO `penerimaan_kerajinan` (`id_penerimaan`, `id_produk`, `id_perajin`, `jumlah_masuk`, `tanggal_terima`) VALUES
('TRM-261215-0001', 'PRD-001', 'PRJ-001', 20, '2026-12-15'),
('TRM-261216-0001', 'PRD-003', 'PRJ-002', 8, '2026-12-16'),
('TRM-261217-0001', 'PRD-005', 'PRJ-003', 12, '2026-12-17'),
('TRM-261218-0001', 'PRD-007', 'PRJ-004', 6, '2026-12-18'),
('TRM-261219-0001', 'PRD-009', 'PRJ-005', 10, '2026-12-19');

INSERT INTO `transaksi_penjualan` (`id_transaksi`, `tanggal_transaksi`, `metode_bayar`, `total_bayar`) VALUES
('PNJ-261218-0001', '2026-12-18 10:25:00', 'QRIS', 600000.00),
('PNJ-261219-0001', '2026-12-19 14:10:00', 'Tunai', 300000.00),
('PNJ-261220-0001', '2026-12-20 16:40:00', 'Transfer', 765000.00);

INSERT INTO `item_penjualan` (`id_transaksi`, `id_produk`, `jumlah_terjual`, `harga_satuan`) VALUES
('PNJ-261218-0001', 'PRD-003', 1, 425000.00),
('PNJ-261218-0001', 'PRD-009', 1, 175000.00),
('PNJ-261219-0001', 'PRD-001', 2, 45000.00),
('PNJ-261219-0001', 'PRD-007', 1, 210000.00),
('PNJ-261220-0001', 'PRD-003', 1, 425000.00),
('PNJ-261220-0001', 'PRD-008', 1, 340000.00);

INSERT INTO `permintaan_restok` (`id_restok`, `id_produk`, `id_perajin`, `jumlah_diminta`, `jumlah_diterima`, `catatan`, `status_restok`, `status_perajin`, `progres_pengerjaan`, `info_pengiriman`, `dibuat_oleh`, `tanggal_permintaan`) VALUES
('RST-261224-0001', 'PRD-006', 'PRJ-003', 10, 0, 'Stok habis, segera terima dari Studio Gerabah Kasongan Jaya', 'Menunggu Barang', 'Masih Dalam Proses Pengerjaan', '6 dari 10 set sedang tahap pembakaran akhir', 'Estimasi kirim 2 hari lagi', 'pengelola', '2026-12-24'),
('RST-261224-0002', 'PRD-002', 'PRJ-001', 8, 0, 'Stok menipis, tambah untuk pajangan galeri', 'Menunggu Barang', 'Masih Dalam Proses Pengerjaan', '5 dari 8 pcs kap lampu selesai dianyam', 'Belum dikirim, menunggu 3 pcs finishing', 'pengelola', '2026-12-24');
