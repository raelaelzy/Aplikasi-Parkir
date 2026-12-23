-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 23, 2026 at 04:43 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_parkir`
--

-- --------------------------------------------------------

--
-- Table structure for table `tb_area_parkir`
--

CREATE TABLE `tb_area_parkir` (
  `id_area` int(11) NOT NULL,
  `nama_area` varchar(50) NOT NULL,
  `kapasitas` int(5) NOT NULL,
  `terisi` int(5) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_area_parkir`
--

INSERT INTO `tb_area_parkir` (`id_area`, `nama_area`, `kapasitas`, `terisi`) VALUES
(1, 'Area A - Motor', 15, 1),
(2, 'Area B - Mobil', 15, 0),
(3, 'Area C - VIP / Lainnya', 15, 2);

-- --------------------------------------------------------

--
-- Table structure for table `tb_kendaraan`
--

CREATE TABLE `tb_kendaraan` (
  `id_kendaraan` int(11) NOT NULL,
  `plat_nomor` varchar(15) NOT NULL,
  `jenis_kendaraan` varchar(20) NOT NULL,
  `warna` varchar(20) NOT NULL,
  `pemilik` varchar(100) NOT NULL,
  `id_user` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_kendaraan`
--

INSERT INTO `tb_kendaraan` (`id_kendaraan`, `plat_nomor`, `jenis_kendaraan`, `warna`, `pemilik`, `id_user`) VALUES
(1, 'D 1234-1122', 'lainnya', 'Merah', 'bb', 2),
(2, 'D 1234-10989', 'motor', 'Merah', 'SDA', 2),
(3, 'A 1234', 'motor', 'Merah', 'kIEL', 2),
(4, 'D 1111-2222-333', 'motor', 'Merah', 'a', 1),
(5, 'B 2013 ABCD', 'lainnya', 'Merah', 'kIEL', 2);

-- --------------------------------------------------------

--
-- Table structure for table `tb_log_aktivitas`
--

CREATE TABLE `tb_log_aktivitas` (
  `id_log` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `waktu_aktivitas` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_log_aktivitas`
--

INSERT INTO `tb_log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `waktu_aktivitas`) VALUES
(1, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 10:24:53'),
(2, 1, 'Logout dari sistem', '2026-12-02 10:24:55'),
(3, 3, 'Login ke dalam sistem sebagai owner', '2026-12-02 10:25:01'),
(4, 3, 'Login ke dalam sistem sebagai owner', '2026-12-02 10:25:27'),
(5, 3, 'Login ke dalam sistem sebagai owner', '2026-12-02 10:25:37'),
(6, 3, 'Logout dari sistem', '2026-12-02 10:27:48'),
(7, 3, 'Login ke dalam sistem sebagai owner', '2026-12-02 10:28:20'),
(8, 3, 'Logout dari sistem', '2026-12-02 10:28:23'),
(9, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 10:35:26'),
(10, 1, 'Logout dari sistem', '2026-12-02 10:35:36'),
(11, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-02 10:35:43'),
(12, 2, 'Logout dari sistem', '2026-12-02 10:42:04'),
(13, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 10:42:11'),
(14, 1, 'Logout dari sistem', '2026-12-02 10:44:59'),
(15, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-02 10:45:06'),
(16, 2, 'Logout dari sistem', '2026-12-02 10:48:52'),
(17, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 10:48:58'),
(18, 1, 'Logout dari sistem', '2026-12-02 10:50:32'),
(19, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 10:52:41'),
(20, 1, 'Logout dari sistem', '2026-12-02 10:59:30'),
(21, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 11:00:33'),
(22, 1, 'Logout dari sistem', '2026-12-02 11:03:08'),
(23, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-02 11:03:25'),
(24, 2, 'Transaksi masuk kendaraan D 1234-1122 di Area C - VIP / Lainnya', '2026-12-02 11:03:58'),
(25, 2, 'Transaksi masuk kendaraan D 1234-10989 di Area A - Motor', '2026-12-02 11:04:30'),
(26, 2, 'Transaksi keluar kendaraan D 1234-10989 (Durasi: 1 jam, Total: Rp 2000)', '2026-12-02 11:04:46'),
(27, 2, 'Logout dari sistem', '2026-12-02 11:05:08'),
(28, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 11:05:37'),
(29, 1, 'Logout dari sistem', '2026-12-02 11:07:13'),
(30, 3, 'Login ke dalam sistem sebagai owner', '2026-12-02 11:07:20'),
(31, 3, 'Logout dari sistem', '2026-12-02 11:07:31'),
(32, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 11:07:47'),
(33, 1, 'Logout dari sistem', '2026-12-02 11:13:12'),
(34, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-02 11:13:19'),
(35, 2, 'Transaksi masuk kendaraan A 1234 di Area A - Motor', '2026-12-02 11:13:40'),
(36, 2, 'Logout dari sistem', '2026-12-02 11:15:49'),
(37, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 11:15:57'),
(38, 1, 'Menambahkan tarif parkir: tank (Rp 250000/jam)', '2026-12-02 11:16:10'),
(39, 1, 'Logout dari sistem', '2026-12-02 11:16:57'),
(40, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-02 11:17:03'),
(41, 2, 'Transaksi keluar kendaraan A 1234 (Durasi: 1 jam, Total: Rp 2000)', '2026-12-02 11:18:12'),
(42, 2, 'Logout dari sistem', '2026-12-02 11:22:32'),
(43, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 11:22:39'),
(44, 1, 'Menghapus data tarif ID: 4', '2026-12-02 11:22:50'),
(45, 1, 'Logout dari sistem', '2026-12-02 11:24:28'),
(46, 1, 'Login ke dalam sistem sebagai admin', '2026-12-02 12:00:19'),
(47, 1, 'Logout dari sistem', '2026-12-02 12:00:23'),
(48, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-02 12:00:32'),
(49, 1, 'Login ke dalam sistem sebagai admin', '2026-12-21 10:19:26'),
(50, 1, 'Mengubah area parkir ID 1 menjadi Area A - Motor (Kapasitas: 100)', '2026-12-21 10:23:26'),
(51, 1, 'Mengubah area parkir ID 1 menjadi Area A - Motor (Kapasitas: 80)', '2026-12-21 10:23:32'),
(52, 1, 'Logout dari sistem', '2026-12-21 10:24:37'),
(53, 1, 'Login ke dalam sistem sebagai admin', '2026-12-21 10:32:47'),
(54, 1, 'Logout dari sistem', '2026-12-21 10:32:54'),
(55, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-21 10:33:32'),
(56, 2, 'Transaksi masuk kendaraan D 1234-10989 (mobil) di Area C - VIP / Lainnya', '2026-12-21 10:37:11'),
(57, 2, 'Transaksi keluar kendaraan D 1234-10989 (Durasi: 1 jam, Total: Rp 5000)', '2026-12-21 10:37:15'),
(58, 2, 'Logout dari sistem', '2026-12-21 10:37:25'),
(59, 3, 'Login ke dalam sistem sebagai owner', '2026-12-21 10:37:32'),
(60, 3, 'Logout dari sistem', '2026-12-21 10:38:24'),
(61, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-21 10:38:32'),
(62, 2, 'Transaksi keluar kendaraan D 1234-1122 (Durasi: 456 jam, Total: Rp 912000)', '2026-12-21 10:38:40'),
(63, 2, 'Logout dari sistem', '2026-12-21 10:39:34'),
(64, 3, 'Login ke dalam sistem sebagai owner', '2026-12-21 10:39:39'),
(65, 3, 'Logout dari sistem', '2026-12-21 10:41:35'),
(66, 1, 'Login ke dalam sistem sebagai admin', '2026-12-21 10:48:59'),
(67, 1, 'Logout dari sistem', '2026-12-21 10:49:08'),
(68, 3, 'Login ke dalam sistem sebagai owner', '2026-12-21 10:49:14'),
(69, 3, 'Logout dari sistem', '2026-12-21 10:49:21'),
(70, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-21 10:49:26'),
(71, 2, 'Logout dari sistem', '2026-12-21 10:55:57'),
(72, 3, 'Login ke dalam sistem sebagai owner', '2026-12-21 10:56:02'),
(73, 3, 'Logout dari sistem', '2026-12-21 10:57:50'),
(74, 1, 'Login ke dalam sistem sebagai admin', '2026-12-21 10:57:56'),
(75, 1, 'Logout dari sistem', '2026-12-21 11:01:56'),
(76, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-21 11:02:02'),
(77, 2, 'Logout dari sistem', '2026-12-21 11:02:09'),
(78, 3, 'Login ke dalam sistem sebagai owner', '2026-12-21 11:02:15'),
(79, 3, 'Logout dari sistem', '2026-12-21 11:05:11'),
(80, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-21 11:05:16'),
(81, 2, 'Transaksi masuk kendaraan D 1234-1122 (mobil) di Area B - Mobil - slot B-02', '2026-12-21 11:05:34'),
(82, 2, 'Transaksi keluar kendaraan D 1234-1122 (Durasi: 1 jam, Total: Rp 5000)', '2026-12-21 11:05:39'),
(83, 2, 'Transaksi masuk kendaraan A 1234 (motor) di Area A - Motor', '2026-12-21 11:14:13'),
(84, 2, 'Transaksi keluar kendaraan A 1234 (Durasi: 1 jam, Total: Rp 2000)', '2026-12-21 11:14:20'),
(85, 2, 'Logout dari sistem', '2026-12-21 11:16:20'),
(86, 3, 'Login ke dalam sistem sebagai owner', '2026-12-21 11:16:25'),
(87, 1, 'Login ke dalam sistem sebagai admin', '2026-12-21 14:34:40'),
(88, 1, 'Logout dari sistem', '2026-12-21 14:34:54'),
(89, 1, 'Login ke dalam sistem sebagai admin', '2026-12-21 14:35:15'),
(90, 1, 'Mengubah data user: petugas', '2026-12-21 14:35:26'),
(91, 1, 'Logout dari sistem', '2026-12-21 14:35:31'),
(92, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-21 14:35:47'),
(93, 2, 'Transaksi masuk kendaraan D 1234-1122 (motor) di Area A - Motor - slot A-01', '2026-12-21 14:36:31'),
(94, 2, 'Transaksi keluar kendaraan D 1234-1122 (Durasi: 1 jam, Total: Rp 2000)', '2026-12-21 14:36:38'),
(95, 2, 'Logout dari sistem', '2026-12-21 14:37:09'),
(96, 1, 'Login ke dalam sistem sebagai admin', '2026-12-21 14:37:18'),
(97, 1, 'Mengubah area parkir ID 1 menjadi Area A - Motor (Kapasitas: 20)', '2026-12-21 14:37:29'),
(98, 1, 'Menambahkan data kendaraan: D 1111-2222-333 (mobil)', '2026-12-21 14:38:35'),
(99, 1, 'Logout dari sistem', '2026-12-21 14:38:53'),
(100, 3, 'Login ke dalam sistem sebagai owner', '2026-12-21 14:38:57'),
(101, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 10:45:55'),
(102, 2, 'Transaksi masuk kendaraan A 1234 (motor) di Area C - VIP / Lainnya', '2026-12-22 10:46:20'),
(103, 2, 'Pembayaran keluar A 1234 via TUNAI (Total: Rp 0)', '2026-12-22 10:46:48'),
(104, 2, 'Transaksi masuk kendaraan D 1234-1122 (mobil) di Area B - Mobil - slot B-03', '2026-12-22 10:48:56'),
(105, 2, 'Pembayaran keluar D 1234-1122 via TUNAI (Total: Rp 0)', '2026-12-22 10:49:43'),
(106, 2, 'Transaksi masuk kendaraan D 1234-1122 (motor) di Area C - VIP / Lainnya - slot C-04', '2026-12-22 10:52:44'),
(107, 2, 'Pembayaran keluar D 1234-1122 via QRIS (Total: Rp 0)', '2026-12-22 10:58:00'),
(108, 2, 'Transaksi masuk kendaraan D 1234-1122 (mobil) di Area C - VIP / Lainnya - slot C-11', '2026-12-22 11:04:48'),
(109, 2, 'Transaksi masuk kendaraan D 1234-10989 (motor) di Area C - VIP / Lainnya - slot C-11', '2026-12-22 11:06:12'),
(110, 2, 'Pembayaran keluar D 1234-1122 via EWALLET (GoPay) (Total: Rp 0)', '2026-12-22 11:10:52'),
(111, 2, 'Pembayaran keluar D 1234-10989 via TUNAI (Total: Rp 0)', '2026-12-22 11:11:09'),
(112, 2, 'Transaksi masuk kendaraan D 1234-1122 (mobil) di Area B - Mobil - slot B-06', '2026-12-22 11:11:42'),
(113, 2, 'Logout dari sistem', '2026-12-22 11:18:39'),
(114, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 11:18:45'),
(115, 3, 'Logout dari sistem', '2026-12-22 11:18:54'),
(116, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 11:19:00'),
(117, 1, 'Logout dari sistem', '2026-12-22 11:19:19'),
(118, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 11:19:25'),
(119, 2, 'Pembayaran keluar D 1234-1122 via TUNAI (Total: Rp 0)', '2026-12-22 11:19:55'),
(120, 2, 'Pembayaran keluar D 1234-10989 via TUNAI (Total: Rp 0)', '2026-12-22 11:21:34'),
(121, 2, 'Pembayaran keluar A 1234 via QRIS (Total: Rp 0)', '2026-12-22 11:25:30'),
(122, 2, 'Pembayaran keluar D 1234-1122 via TUNAI (Total: Rp 0)', '2026-12-22 11:37:15'),
(123, 2, 'Logout dari sistem', '2026-12-22 11:44:52'),
(124, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 11:47:03'),
(125, 3, 'Logout dari sistem', '2026-12-22 11:48:00'),
(126, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 11:52:41'),
(127, 1, 'Logout dari sistem', '2026-12-22 11:54:11'),
(128, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 11:54:23'),
(129, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 13:18:01'),
(130, 2, 'Logout dari sistem', '2026-12-22 13:22:50'),
(131, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 13:25:02'),
(132, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 13:25:18'),
(133, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 13:28:51'),
(134, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 13:30:11'),
(135, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 13:31:16'),
(136, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 13:32:13'),
(137, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 13:33:46'),
(138, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 13:34:22'),
(139, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 13:42:09'),
(140, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 13:47:14'),
(141, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 13:47:40'),
(142, 2, 'Pembayaran PKR-000022 (D 1111-2222-333) Rp 0 via Mandiri', '2026-12-22 13:56:46'),
(143, 2, 'Pembayaran PKR-000023 (D 1111-2222-333) Rp 0 via QRIS (QRIS Ref: RRN-23377283)', '2026-12-22 14:09:44'),
(144, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 14:10:16'),
(145, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:19:46'),
(146, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:19:56'),
(147, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:20:12'),
(148, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 14:22:35'),
(149, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 14:26:05'),
(150, 3, 'Logout dari sistem', '2026-12-22 14:26:10'),
(151, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 14:27:08'),
(152, 1, 'Logout dari sistem', '2026-12-22 14:27:12'),
(153, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:27:17'),
(154, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:27:30'),
(155, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 14:27:59'),
(156, 1, 'Logout dari sistem', '2026-12-22 14:28:02'),
(157, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 14:28:05'),
(158, 3, 'Logout dari sistem', '2026-12-22 14:28:08'),
(159, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:29:31'),
(160, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:33:59'),
(161, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:35:14'),
(162, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:37:34'),
(163, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:38:10'),
(164, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 14:39:55'),
(165, 1, 'Logout dari sistem', '2026-12-22 14:40:29'),
(166, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:40:41'),
(167, 1, 'Login ke dalam sistem sebagai admin', '2026-12-22 14:40:52'),
(168, 1, 'Logout dari sistem', '2026-12-22 14:40:55'),
(169, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 14:41:00'),
(170, 3, 'Logout dari sistem', '2026-12-22 14:41:05'),
(171, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:41:19'),
(172, 2, 'Logout dari sistem', '2026-12-22 14:42:39'),
(173, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:42:51'),
(174, 2, 'Pembayaran PKR-000024 (D 1111-2222-333) Rp 0 via QRIS (QRIS Ref: RRN-25524567)', '2026-12-22 14:45:28'),
(175, 2, 'Logout dari sistem', '2026-12-22 14:45:52'),
(176, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 14:45:56'),
(177, 3, 'Logout dari sistem', '2026-12-22 14:46:30'),
(178, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:46:37'),
(179, 2, 'Logout dari sistem', '2026-12-22 14:47:29'),
(180, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-22 14:47:34'),
(181, 2, 'Logout dari sistem', '2026-12-22 14:53:22'),
(182, 3, 'Login ke dalam sistem sebagai owner', '2026-12-22 14:53:27'),
(183, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-23 07:08:20'),
(184, 2, 'Logout dari sistem', '2026-12-23 07:16:04'),
(185, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-23 07:16:08'),
(186, 2, 'Logout dari sistem', '2026-12-23 07:22:55'),
(187, 3, 'Login ke dalam sistem sebagai owner', '2026-12-23 07:23:05'),
(188, 3, 'Logout dari sistem', '2026-12-23 07:28:16'),
(189, 1, 'Login ke dalam sistem sebagai admin', '2026-12-23 07:28:20'),
(190, 1, 'Logout dari sistem', '2026-12-23 07:29:03'),
(191, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-23 07:29:11'),
(192, 2, 'Logout dari sistem', '2026-12-23 07:36:19'),
(193, 1, 'Login ke dalam sistem sebagai admin', '2026-12-23 07:39:42'),
(194, 1, 'Logout dari sistem', '2026-12-23 07:39:58'),
(195, 2, 'Login ke dalam sistem sebagai petugas', '2026-12-23 07:40:04'),
(196, 2, 'Logout dari sistem', '2026-12-23 07:45:05'),
(197, 1, 'Login ke dalam sistem sebagai admin', '2026-12-23 07:45:09'),
(198, 1, 'Logout dari sistem', '2026-12-23 07:46:45'),
(199, 3, 'Login ke dalam sistem sebagai owner', '2026-12-23 07:46:51'),
(200, 3, 'Logout dari sistem', '2026-12-23 08:16:52'),
(201, 1, 'Login ke dalam sistem sebagai admin', '2026-12-23 08:16:57'),
(202, 1, 'Admin memperbarui area parkir ID 2 menjadi \'Area B - Mobil\' (kapasitas 15)', '2026-12-23 08:29:53'),
(203, 1, 'Logout dari sistem', '2026-12-23 08:30:00'),
(204, 3, 'Login ke dalam sistem sebagai owner', '2026-12-23 10:19:35'),
(205, 3, 'Logout dari sistem', '2026-12-23 10:28:38');

-- --------------------------------------------------------

--
-- Table structure for table `tb_tarif`
--

CREATE TABLE `tb_tarif` (
  `id_tarif` int(11) NOT NULL,
  `jenis_kendaraan` enum('motor','mobil','lainnya') NOT NULL,
  `tarif_per_jam` decimal(10,0) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_tarif`
--

INSERT INTO `tb_tarif` (`id_tarif`, `jenis_kendaraan`, `tarif_per_jam`) VALUES
(1, 'motor', 2000),
(2, 'mobil', 5000),
(3, 'lainnya', 10000);

-- --------------------------------------------------------

--
-- Table structure for table `tb_transaksi`
--

CREATE TABLE `tb_transaksi` (
  `id_parkir` int(11) NOT NULL,
  `id_kendaraan` int(11) NOT NULL,
  `waktu_masuk` datetime NOT NULL,
  `waktu_keluar` datetime DEFAULT NULL,
  `id_tarif` int(11) NOT NULL,
  `durasi_jam` int(5) DEFAULT 0,
  `biaya_total` decimal(10,0) DEFAULT 0,
  `metode_bayar` varchar(32) DEFAULT NULL,
  `status` enum('masuk','keluar') NOT NULL DEFAULT 'masuk',
  `id_user` int(11) NOT NULL,
  `id_area` int(11) NOT NULL,
  `nomor_slot` varchar(10) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_transaksi`
--

INSERT INTO `tb_transaksi` (`id_parkir`, `id_kendaraan`, `waktu_masuk`, `waktu_keluar`, `id_tarif`, `durasi_jam`, `biaya_total`, `metode_bayar`, `status`, `id_user`, `id_area`, `nomor_slot`) VALUES
(1, 1, '2026-12-02 11:03:58', '2026-12-21 10:38:40', 1, 456, 912000, 'tunai', 'keluar', 2, 3, NULL),
(2, 2, '2026-12-02 11:04:30', '2026-12-02 11:04:46', 1, 1, 2000, 'tunai', 'keluar', 2, 1, NULL),
(3, 3, '2026-12-02 11:13:40', '2026-12-02 11:18:07', 1, 1, 2000, 'tunai', 'keluar', 2, 1, NULL),
(4, 2, '2026-12-21 10:37:11', '2026-12-21 10:37:15', 2, 1, 5000, 'tunai', 'keluar', 2, 3, NULL),
(5, 1, '2026-12-21 11:05:34', '2026-12-21 11:05:39', 2, 1, 5000, 'tunai', 'keluar', 2, 2, NULL),
(6, 3, '2026-12-21 11:14:13', '2026-12-21 11:14:20', 1, 1, 2000, 'tunai', 'keluar', 2, 1, NULL),
(7, 1, '2026-12-21 14:36:31', '2026-12-21 14:36:38', 1, 1, 2000, 'tunai', 'keluar', 2, 1, NULL),
(8, 3, '2026-12-22 10:46:20', '2026-12-22 10:46:48', 1, 0, 0, 'tunai', 'keluar', 2, 3, NULL),
(9, 1, '2026-12-22 10:48:56', '2026-12-22 10:49:43', 2, 0, 0, 'tunai', 'keluar', 2, 2, NULL),
(10, 1, '2026-12-22 10:52:44', '2026-12-22 10:58:00', 1, 0, 0, 'tunai', 'keluar', 2, 3, NULL),
(11, 1, '2026-12-22 11:04:48', '2026-12-22 11:10:52', 2, 0, 0, 'tunai', 'keluar', 2, 3, NULL),
(12, 2, '2026-12-22 11:06:12', '2026-12-22 11:11:09', 1, 0, 0, 'tunai', 'keluar', 2, 3, NULL),
(13, 1, '2026-12-22 11:11:41', '2026-12-22 11:19:55', 2, 0, 0, 'tunai', 'keluar', 2, 2, NULL),
(14, 2, '2026-12-22 11:21:26', '2026-12-22 11:21:34', 1, 0, 0, 'tunai', 'keluar', 2, 1, '11'),
(15, 3, '2026-12-22 11:25:07', '2026-12-22 11:25:30', 1, 0, 0, 'tunai', 'keluar', 2, 1, 'A-01'),
(16, 3, '2026-12-22 11:27:13', '2026-12-22 11:42:49', 1, 1, 2000, 'tunai', 'keluar', 2, 1, 'A-01'),
(17, 1, '2026-12-22 11:35:02', '2026-12-22 11:37:15', 2, 0, 0, 'tunai', 'keluar', 2, 3, NULL),
(18, 1, '2026-12-22 11:37:44', '2026-12-22 13:33:25', 2, 2, 10000, 'tunai', 'keluar', 2, 2, 'B-01'),
(19, 5, '2026-12-22 11:40:18', '2026-12-22 11:43:00', 1, 0, 0, 'tunai', 'keluar', 2, 1, 'A-02'),
(20, 4, '2026-12-22 13:33:00', '2026-12-22 13:51:04', 1, 1, 2000, 'tunai', 'keluar', 2, 1, 'A-01'),
(21, 4, '2026-12-22 13:53:20', '2026-12-22 13:53:37', 1, 0, 0, NULL, 'keluar', 2, 1, 'A-01'),
(22, 4, '2026-12-22 13:55:39', '2026-12-22 13:56:46', 1, 0, 0, 'bank_mandiri', 'keluar', 2, 1, 'A-01'),
(23, 4, '2026-12-22 13:58:18', '2026-12-22 14:09:41', 1, 0, 0, 'qris', 'keluar', 2, 1, 'A-01'),
(24, 4, '2026-12-22 14:44:06', '2026-12-22 14:45:28', 1, 0, 0, 'qris', 'keluar', 2, 1, 'A-01'),
(25, 4, '2026-12-23 07:35:34', NULL, 1, 0, 0, NULL, 'masuk', 2, 1, 'A-01'),
(26, 1, '2026-12-23 07:40:28', NULL, 3, 0, 0, NULL, 'masuk', 2, 3, 'C-01'),
(27, 5, '2026-12-23 07:41:00', NULL, 3, 0, 0, NULL, 'masuk', 2, 3, 'VIP-01');

-- --------------------------------------------------------

--
-- Table structure for table `tb_user`
--

CREATE TABLE `tb_user` (
  `id_user` int(11) NOT NULL,
  `nama_lengkap` varchar(50) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(100) NOT NULL,
  `role` enum('admin','petugas','owner') NOT NULL,
  `status_aktif` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_user`
--

INSERT INTO `tb_user` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `status_aktif`) VALUES
(1, 'Administrator Utama', 'admin', '$2y$10$Af/9lAkTSDiWk0MpL.IOB.nZDciYyj1KlIeSi2qyT9bqI0bIW7j9O', 'admin', 1),
(2, 'kaelzy', 'petugas', '$2y$10$F127SNkHpmweQUo1m8Ej8OvUTgMPGk2kUiUQIaV7d33w86gTZoQla', 'petugas', 1),
(3, 'K4EL Owner', 'owner', '$2y$10$815X4FwmuNESw1IWyBz3HOsc.WS6MjrPra9i1uB1ETsOkSO9Xluiq', 'owner', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `tb_area_parkir`
--
ALTER TABLE `tb_area_parkir`
  ADD PRIMARY KEY (`id_area`);

--
-- Indexes for table `tb_kendaraan`
--
ALTER TABLE `tb_kendaraan`
  ADD PRIMARY KEY (`id_kendaraan`),
  ADD KEY `fk_kendaraan_user` (`id_user`);

--
-- Indexes for table `tb_log_aktivitas`
--
ALTER TABLE `tb_log_aktivitas`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `fk_log_user` (`id_user`);

--
-- Indexes for table `tb_tarif`
--
ALTER TABLE `tb_tarif`
  ADD PRIMARY KEY (`id_tarif`);

--
-- Indexes for table `tb_transaksi`
--
ALTER TABLE `tb_transaksi`
  ADD PRIMARY KEY (`id_parkir`),
  ADD KEY `fk_transaksi_kendaraan` (`id_kendaraan`),
  ADD KEY `fk_transaksi_tarif` (`id_tarif`),
  ADD KEY `fk_transaksi_user` (`id_user`),
  ADD KEY `fk_transaksi_area` (`id_area`);

--
-- Indexes for table `tb_user`
--
ALTER TABLE `tb_user`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `tb_area_parkir`
--
ALTER TABLE `tb_area_parkir`
  MODIFY `id_area` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `tb_kendaraan`
--
ALTER TABLE `tb_kendaraan`
  MODIFY `id_kendaraan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `tb_log_aktivitas`
--
ALTER TABLE `tb_log_aktivitas`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=206;

--
-- AUTO_INCREMENT for table `tb_tarif`
--
ALTER TABLE `tb_tarif`
  MODIFY `id_tarif` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `tb_transaksi`
--
ALTER TABLE `tb_transaksi`
  MODIFY `id_parkir` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `tb_user`
--
ALTER TABLE `tb_user`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `tb_kendaraan`
--
ALTER TABLE `tb_kendaraan`
  ADD CONSTRAINT `fk_kendaraan_user` FOREIGN KEY (`id_user`) REFERENCES `tb_user` (`id_user`) ON UPDATE CASCADE;

--
-- Constraints for table `tb_log_aktivitas`
--
ALTER TABLE `tb_log_aktivitas`
  ADD CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `tb_user` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `tb_transaksi`
--
ALTER TABLE `tb_transaksi`
  ADD CONSTRAINT `fk_transaksi_area` FOREIGN KEY (`id_area`) REFERENCES `tb_area_parkir` (`id_area`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_transaksi_kendaraan` FOREIGN KEY (`id_kendaraan`) REFERENCES `tb_kendaraan` (`id_kendaraan`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_transaksi_tarif` FOREIGN KEY (`id_tarif`) REFERENCES `tb_tarif` (`id_tarif`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_transaksi_user` FOREIGN KEY (`id_user`) REFERENCES `tb_user` (`id_user`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
