<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
cekAkses('petugas');

$id_parkir = isset($_GET['id']) ? (int)$_GET['id'] : (int)($_POST['id_parkir'] ?? 0);
if ($id_parkir <= 0) {
    header("Location: pembayaran.php");
    exit;
}

$stmt = mysqli_prepare($koneksi, "
    SELECT t.id_parkir, t.nomor_slot, t.id_area, t.waktu_masuk, t.status,
           k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik,
           a.nama_area,
           tr.tarif_per_jam
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    JOIN tb_tarif tr ON t.id_tarif = tr.id_tarif
    WHERE t.id_parkir = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $id_parkir);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$data) {
    header("Location: pembayaran.php");
    exit;
}

if ($data['status'] === 'keluar') {
    header("Location: struk.php?id=" . $id_parkir);
    exit;
}

$metode_meta = [
    'tunai'             => ['label' => 'Tunai', 'group' => 'tunai', 'tujuan' => 'Kasir Tunai'],
    'qris'              => ['label' => 'QRIS', 'group' => 'qris', 'tujuan' => 'NMID GP-BDG-2026'],
    'ewallet_dana'      => ['label' => 'DANA', 'group' => 'ewallet', 'tujuan' => '0812-3456-7890'],
    'ewallet_ovo'       => ['label' => 'OVO', 'group' => 'ewallet', 'tujuan' => '0812-3456-7891'],
    'ewallet_gopay'     => ['label' => 'GoPay', 'group' => 'ewallet', 'tujuan' => '0812-3456-7892'],
    'ewallet_shopeepay' => ['label' => 'ShopeePay', 'group' => 'ewallet', 'tujuan' => '0812-3456-7893'],
    'ewallet_linkaja'   => ['label' => 'LinkAja', 'group' => 'ewallet', 'tujuan' => '0812-3456-7894'],
    'bank_bca'          => ['label' => 'BCA', 'group' => 'bank', 'tujuan' => '7740-1122-33'],
    'bank_bri'          => ['label' => 'BRI', 'group' => 'bank', 'tujuan' => '0341-01-009876-53-1'],
    'bank_mandiri'      => ['label' => 'Mandiri', 'group' => 'bank', 'tujuan' => '131-00-8877665-4'],
    'bank_bni'          => ['label' => 'BNI', 'group' => 'bank', 'tujuan' => '0987-6543-21'],
    'bank_bsi'          => ['label' => 'BSI', 'group' => 'bank', 'tujuan' => '7123-4567-89'],
];

function normalisasiMetodeBayar(string $raw, array $meta): string
{
    $m = strtolower(trim($raw));
    $m = str_replace(['-', ' ', '/'], '_', $m);
    $aliases = [
        'ewallet'      => 'ewallet_dana',
        'dana'         => 'ewallet_dana',
        'ovo'          => 'ewallet_ovo',
        'gopay'        => 'ewallet_gopay',
        'shopeepay'    => 'ewallet_shopeepay',
        'linkaja'      => 'ewallet_linkaja',
        'debit'        => 'bank_bca',
        'debit_kredit' => 'bank_bca',
        'transfer'     => 'bank_bca',
        'bca'          => 'bank_bca',
        'bri'          => 'bank_bri',
        'mandiri'      => 'bank_mandiri',
        'bni'          => 'bank_bni',
        'bsi'          => 'bank_bsi',
    ];
    $kode = $aliases[$m] ?? $m;
    return isset($meta[$kode]) ? $kode : 'tunai';
}

$kode_tiket   = "PKR-" . str_pad((int)$data['id_parkir'], 6, '0', STR_PAD_LEFT);
$waktu_masuk  = new DateTime((string)$data['waktu_masuk']);
$waktu_keluar = new DateTime();
$selisih      = max(0, $waktu_keluar->getTimestamp() - $waktu_masuk->getTimestamp());

$durasi_jam   = ($selisih <= 300) ? 0 : (int)ceil($selisih / 3600);
$biaya_total  = $durasi_jam * (int)$data['tarif_per_jam'];
$jam_berjalan = (int)floor($selisih / 3600);
$mnt_berjalan = (int)floor(($selisih % 3600) / 60);

$metode_terpilih = normalisasiMetodeBayar(
    (string)($_POST['metode_bayar'] ?? ($_GET['metode'] ?? 'tunai')),
    $metode_meta
);
$detail_bayar_input = trim((string)($_POST['detail_bayar'] ?? ''));

$has_detail_col = false;
$chk_detail = mysqli_query($koneksi, "SHOW COLUMNS FROM tb_transaksi LIKE 'detail_bayar'");
if ($chk_detail && mysqli_num_rows($chk_detail) > 0) {
    $has_detail_col = true;
}

$pesan_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $pesan_error = 'Token keamanan (CSRF) tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $wk_str  = date('Y-m-d H:i:s');
        $id_area = (int)$data['id_area'];
        $grp     = $metode_meta[$metode_terpilih]['group'] ?? 'tunai';

        if ($grp === 'tunai') {
            $detail_simpan = 'Tunai';
        } elseif ($grp === 'qris') {
            $detail_simpan = $detail_bayar_input !== '' ? $detail_bayar_input : 'QRIS-SCAN';
        } else {
            $detail_simpan = $detail_bayar_input !== '' ? $detail_bayar_input : $metode_meta[$metode_terpilih]['tujuan'];
        }

        mysqli_begin_transaction($koneksi);
        try {
            if ($has_detail_col) {
                $stmt_up = mysqli_prepare($koneksi, "
                    UPDATE tb_transaksi
                    SET waktu_keluar = ?, durasi_jam = ?, biaya_total = ?, metode_bayar = ?, detail_bayar = ?, status = 'keluar'
                    WHERE id_parkir = ? AND status = 'masuk'
                ");
                mysqli_stmt_bind_param($stmt_up, "siissi", $wk_str, $durasi_jam, $biaya_total, $metode_terpilih, $detail_simpan, $id_parkir);
            } else {
                $stmt_up = mysqli_prepare($koneksi, "
                    UPDATE tb_transaksi
                    SET waktu_keluar = ?, durasi_jam = ?, biaya_total = ?, metode_bayar = ?, status = 'keluar'
                    WHERE id_parkir = ? AND status = 'masuk'
                ");
                mysqli_stmt_bind_param($stmt_up, "siisi", $wk_str, $durasi_jam, $biaya_total, $metode_terpilih, $id_parkir);
            }

            mysqli_stmt_execute($stmt_up);
            if (mysqli_stmt_affected_rows($stmt_up) <= 0) {
                throw new RuntimeException('Transaksi sudah diproses sebelumnya.');
            }

            $stmt_ar = mysqli_prepare($koneksi, "
                UPDATE tb_area_parkir
                SET terisi = GREATEST(0, terisi - 1)
                WHERE id_area = ?
            ");
            mysqli_stmt_bind_param($stmt_ar, "i", $id_area);
            mysqli_stmt_execute($stmt_ar);

            mysqli_commit($koneksi);

            $label_metode = $metode_meta[$metode_terpilih]['label'] ?? strtoupper($metode_terpilih);
            catatLog(
                $koneksi,
                (int)($_SESSION['id_user'] ?? 0),
                "Pembayaran {$kode_tiket} ({$data['plat_nomor']}) Rp " . number_format($biaya_total, 0, ',', '.') . " via {$label_metode}"
            );

            header("Location: struk.php?id=" . $id_parkir . "&lunas=1");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($koneksi);
            $pesan_error = 'Gagal memproses pembayaran: ' . $e->getMessage();
        }
    }
}

$qris_file   = '../assets/img/qris-grand-parking.png';
$qris_exists = file_exists(dirname(__DIR__) . '/assets/img/qris-grand-parking.png');

// Isi string EMVCo QRIS asli dari merchant jika tersedia.
$qris_static_payload = '';
$qris_payload = $qris_static_payload !== ''
    ? $qris_static_payload
    : "GRANDPARKING|TIKET:{$kode_tiket}|PLAT:{$data['plat_nomor']}|AMOUNT:{$biaya_total}|NMID:GP-BDG-2026";
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran <?= htmlspecialchars($kode_tiket); ?> — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .pay-wrap {
            max-width: 780px;
            margin: 0 auto;
        }

        .pay-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .pay-header h1 {
            font-size: 24px;
            font-weight: 900;
            color: #0b1324;
            text-transform: uppercase;
            letter-spacing: -0.4px;
        }

        .summary-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.92), rgba(6, 182, 212, 0.9));
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            color: #ffffff;
            border: 3px solid #0b1324;
            border-radius: 16px;
            padding: 18px 22px;
            box-shadow: 7px 7px 0px #0b1324;
            margin-bottom: 20px;
        }

        .summary-plate {
            display: inline-block;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 22px;
            font-weight: 900;
            background: #bef264;
            color: #0b1324;
            border: 2.5px solid #0b1324;
            box-shadow: 3px 3px 0px #0b1324;
            padding: 4px 14px;
            border-radius: 8px;
            letter-spacing: 1px;
        }

        .summary-total-label {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            opacity: 0.92;
        }

        .summary-total-value {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 28px;
            font-weight: 900;
            line-height: 1.1;
            margin-top: 2px;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 18px;
            border-bottom: 2.5px dashed rgba(11, 19, 36, 0.35);
        }

        @media (max-width: 580px) {
            .detail-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .detail-item {
            background: rgba(255, 255, 255, 0.8);
            border: 2px solid #0b1324;
            border-radius: 10px;
            padding: 10px 12px;
        }

        .detail-item span {
            display: block;
            font-size: 10.5px;
            font-weight: 800;
            color: #475569;
            text-transform: uppercase;
        }

        .detail-item strong {
            display: block;
            font-size: 13.5px;
            font-weight: 800;
            color: #0b1324;
            margin-top: 2px;
            text-transform: capitalize;
        }

        .metode-group-title {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #334155;
            margin: 12px 0 8px;
        }

        .metode-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 9px;
            margin-bottom: 12px;
        }

        .metode-grid-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            margin-bottom: 14px;
        }

        @media (max-width: 640px) {
            .metode-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .metode-option {
            position: relative;
        }

        .metode-option input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .metode-label {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 40px;
            background: rgba(255, 255, 255, 0.86);
            color: #0b1324;
            border: 2px solid #0b1324;
            border-radius: 9px;
            box-shadow: 2.5px 2.5px 0px #0b1324;
            font-size: 12px;
            font-weight: 900;
            text-transform: uppercase;
            cursor: pointer;
            transition: transform 0.1s ease, box-shadow 0.1s ease, background-color 0.1s ease;
        }

        .metode-label:hover {
            background: #dbeafe;
            transform: translate(-1px, -1px);
            box-shadow: 4px 4px 0px #0b1324;
        }

        .metode-option input:checked+.metode-label {
            background: #bef264;
            color: #0b1324;
            transform: translate(-1px, -1px);
            box-shadow: 4px 4px 0px #0b1324;
        }

        .panel-bayar {
            background: rgba(255, 255, 255, 0.82);
            border: 2.5px solid #0b1324;
            border-radius: 14px;
            padding: 16px;
            box-shadow: 4px 4px 0px #0b1324;
            margin-bottom: 18px;
        }

        .qris-merchant-card {
            background: #ffffff;
            border: 2.5px solid #0b1324;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 5px 5px 0px #0b1324;
        }

        .qris-merchant-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 16px;
            background: linear-gradient(90deg, #dc2626 0%, #b91c1c 100%);
            color: #ffffff;
            border-bottom: 2.5px solid #0b1324;
        }

        .qris-logo-mark {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 16px;
            font-weight: 900;
            letter-spacing: 1px;
        }

        .qris-logo-chip {
            background: #ffffff;
            color: #0b1324;
            border: 2px solid #0b1324;
            border-radius: 6px;
            padding: 1px 6px;
            font-size: 10px;
            font-weight: 900;
        }

        .qris-merchant-body {
            display: grid;
            grid-template-columns: 210px minmax(0, 1fr);
            gap: 18px;
            align-items: center;
            padding: 18px;
        }

        @media (max-width: 620px) {
            .qris-merchant-body {
                grid-template-columns: 1fr;
                justify-items: center;
                text-align: center;
            }
        }

        .qris-scanner-box {
            position: relative;
            width: 196px;
            height: 196px;
            padding: 14px;
            background: #ffffff;
            border-radius: 14px;
            display: grid;
            place-items: center;
        }

        .qris-scanner-box::before,
        .qris-scanner-box::after,
        .qris-scanner-corners::before,
        .qris-scanner-corners::after {
            content: "";
            position: absolute;
            width: 22px;
            height: 22px;
            border-color: #0b1324;
            border-style: solid;
            pointer-events: none;
        }

        .qris-scanner-box::before {
            top: 0;
            left: 0;
            border-width: 4px 0 0 4px;
            border-top-left-radius: 8px;
        }

        .qris-scanner-box::after {
            top: 0;
            right: 0;
            border-width: 4px 4px 0 0;
            border-top-right-radius: 8px;
        }

        .qris-scanner-corners::before {
            bottom: 0;
            left: 0;
            border-width: 0 0 4px 4px;
            border-bottom-left-radius: 8px;
        }

        .qris-scanner-corners::after {
            bottom: 0;
            right: 0;
            border-width: 0 4px 4px 0;
            border-bottom-right-radius: 8px;
        }

        .qris-scanner-box img,
        .qris-scanner-box canvas {
            width: 162px !important;
            height: 162px !important;
            object-fit: contain;
            border-radius: 6px;
        }

        .qris-amount-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #bef264;
            color: #0b1324;
            border: 2px solid #0b1324;
            border-radius: 8px;
            padding: 5px 12px;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 15px;
            font-weight: 900;
            box-shadow: 2.5px 2.5px 0px #0b1324;
            margin-top: 8px;
        }

        .qris-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            border: 2px solid #0b1324;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            background: #fef9c3;
            color: #0b1324;
            margin-top: 8px;
            margin-left: 6px;
        }

        .qris-status-pill.paid {
            background: #bef264;
            color: #0b1324;
        }

        .qris-meta-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            margin-top: 12px;
        }

        .qris-meta-chip {
            background: #f8fafc;
            border: 1.5px solid #0b1324;
            border-radius: 8px;
            padding: 7px 10px;
            text-align: left;
        }

        .qris-meta-chip small {
            display: block;
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            color: #64748b;
        }

        .qris-meta-chip strong {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 12px;
            color: #0b1324;
        }

        .tujuan-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding: 10px 14px;
            border: 2px solid #0b1324;
            border-radius: 10px;
            background: rgba(207, 250, 254, 0.85);
            margin-bottom: 12px;
        }

        .kembalian-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: rgba(207, 250, 254, 0.85);
            border: 2px solid #0b1324;
            border-radius: 10px;
            margin-top: 10px;
            font-weight: 900;
        }

        .toast-notif {
            position: fixed;
            right: 20px;
            bottom: 20px;
            z-index: 9999;
            max-width: 360px;
            background: #0b1324;
            color: #ffffff;
            border: 2.5px solid #bef264;
            border-radius: 14px;
            padding: 14px 16px;
            box-shadow: 6px 6px 0px rgba(11, 19, 36, 0.9);
            display: none;
        }

        .toast-notif.show {
            display: block;
        }

        .toast-notif strong {
            display: block;
            color: #bef264;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .toast-notif p {
            font-size: 13px;
            margin-top: 4px;
            font-weight: 600;
        }
    </style>
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="pay-wrap">
            <div class="pay-header">
                <div>
                    <h1>Proses Pembayaran</h1>
                    <p style="font-size: 13px; font-weight: 600; color: #475569;">Tiket <strong><?= htmlspecialchars($kode_tiket); ?></strong> &bull; Pastikan metode bayar sesuai.</p>
                </div>
                <a href="pembayaran.php" class="btn btn-secondary">&larr; Kembali</a>
            </div>

            <?php if ($pesan_error !== ''): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($pesan_error); ?></div>
            <?php endif; ?>

            <div id="notifBanner" class="alert alert-success" style="display:none;"></div>

            <div class="summary-banner">
                <div>
                    <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; margin-bottom: 6px;">Nomor Polisi</div>
                    <span class="summary-plate"><?= htmlspecialchars((string)$data['plat_nomor']); ?></span>
                </div>
                <div style="text-align: right;">
                    <div class="summary-total-label">Total Tagihan</div>
                    <div class="summary-total-value">
                        <?= $biaya_total === 0 ? 'Rp 0 (Gratis)' : 'Rp ' . number_format($biaya_total, 0, ',', '.'); ?>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="detail-grid">
                    <div class="detail-item">
                        <span>Jenis / Warna</span>
                        <strong><?= htmlspecialchars((string)$data['jenis_kendaraan']); ?> &bull; <?= htmlspecialchars((string)$data['warna']); ?></strong>
                    </div>
                    <div class="detail-item">
                        <span>Pemilik</span>
                        <strong><?= htmlspecialchars((string)$data['pemilik']); ?></strong>
                    </div>
                    <div class="detail-item">
                        <span>Area &amp; Slot</span>
                        <strong><?= htmlspecialchars((string)$data['nama_area']); ?> <?= !empty($data['nomor_slot']) ? '(' . htmlspecialchars((string)$data['nomor_slot']) . ')' : ''; ?></strong>
                    </div>
                    <div class="detail-item">
                        <span>Waktu Masuk</span>
                        <strong><?= date('d/m/Y H:i', strtotime((string)$data['waktu_masuk'])); ?></strong>
                    </div>
                    <div class="detail-item">
                        <span>Lama Parkir</span>
                        <strong><?= $jam_berjalan; ?> jam <?= $mnt_berjalan; ?> mnt (<?= $durasi_jam; ?> jam tagihan)</strong>
                    </div>
                    <div class="detail-item">
                        <span>Tarif / Jam</span>
                        <strong>Rp <?= number_format((int)$data['tarif_per_jam'], 0, ',', '.'); ?></strong>
                    </div>
                </div>

                <form id="formBayar" method="POST" action="bayar.php?id=<?= $id_parkir; ?>">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="id_parkir" value="<?= $id_parkir; ?>">

                    <div class="metode-group-title">Langsung / QR</div>
                    <div class="metode-grid metode-grid-2">
                        <?php foreach (['tunai' => 'Tunai', 'qris' => 'QRIS'] as $val => $lbl): ?>
                            <div class="metode-option">
                                <input type="radio" id="m_<?= $val; ?>" name="metode_bayar" value="<?= $val; ?>" <?= $metode_terpilih === $val ? 'checked' : ''; ?> onchange="sinkronPanelBayar()">
                                <label for="m_<?= $val; ?>" class="metode-label"><?= $lbl; ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="metode-group-title">E-Wallet</div>
                    <div class="metode-grid">
                        <?php
                        $ewallets = [
                            'ewallet_dana'      => 'DANA',
                            'ewallet_ovo'       => 'OVO',
                            'ewallet_gopay'     => 'GoPay',
                            'ewallet_shopeepay' => 'ShopeePay',
                            'ewallet_linkaja'   => 'LinkAja',
                        ];
                        foreach ($ewallets as $val => $lbl):
                        ?>
                            <div class="metode-option">
                                <input type="radio" id="m_<?= $val; ?>" name="metode_bayar" value="<?= $val; ?>" <?= $metode_terpilih === $val ? 'checked' : ''; ?> onchange="sinkronPanelBayar()">
                                <label for="m_<?= $val; ?>" class="metode-label"><?= $lbl; ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="metode-group-title">Bank &amp; Debit</div>
                    <div class="metode-grid">
                        <?php
                        $banks = [
                            'bank_bca'     => 'BCA',
                            'bank_bri'     => 'BRI',
                            'bank_mandiri' => 'Mandiri',
                            'bank_bni'     => 'BNI',
                            'bank_bsi'     => 'BSI',
                        ];
                        foreach ($banks as $val => $lbl):
                        ?>
                            <div class="metode-option">
                                <input type="radio" id="m_<?= $val; ?>" name="metode_bayar" value="<?= $val; ?>" <?= $metode_terpilih === $val ? 'checked' : ''; ?> onchange="sinkronPanelBayar()">
                                <label for="m_<?= $val; ?>" class="metode-label"><?= $lbl; ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- PANEL TUNAI -->
                    <div id="panelTunai" class="panel-bayar" style="display:none;">
                        <div class="form-group" style="margin-bottom: 8px;">
                            <label for="uang_diterima">Uang Diterima (Rp)</label>
                            <input type="number" id="uang_diterima" class="form-control" min="0" step="500"
                                placeholder="Masukkan nominal uang tunai..."
                                value="<?= $biaya_total > 0 ? $biaya_total : 0; ?>"
                                oninput="hitungKembalian()">
                        </div>
                        <div class="kembalian-box">
                            <span>Kembalian</span>
                            <span id="teksKembalian" style="font-family: 'JetBrains Mono', ui-monospace, monospace; font-size: 16px;">Rp 0</span>
                        </div>
                    </div>

                    <!-- PANEL QRIS -->
                    <div id="panelQris" class="panel-bayar" style="display:none;padding:0;border:0;background:transparent;box-shadow:none;">
                        <div class="qris-merchant-card">
                            <div class="qris-merchant-head">
                                <div class="qris-logo-mark">
                                    <span>QRIS</span>
                                    <span class="qris-logo-chip">STANDAR NASIONAL</span>
                                </div>
                                <span style="font-size:11px;font-weight:800;letter-spacing:0.4px;">SCAN DGN HP / E-WALLET</span>
                            </div>

                            <div class="qris-merchant-body">
                                <div class="qris-scanner-box">
                                    <div class="qris-scanner-corners"></div>
                                    <?php if ($qris_exists): ?>
                                        <img src="<?= htmlspecialchars($qris_file); ?>" alt="QRIS Grand Parking">
                                    <?php else: ?>
                                        <div id="qrisCanvas"></div>
                                        <img id="qrisFallbackImg"
                                            src="https://api.qrserver.com/v1/create-qr-code/?size=168x168&data=<?= urlencode($qris_payload); ?>"
                                            alt="QR Code Pembayaran"
                                            style="display:none;">
                                    <?php endif; ?>
                                </div>

                                <div style="width:100%;">
                                    <div style="font-size:11px;font-weight:900;text-transform:uppercase;color:#2563eb;letter-spacing:0.4px;">
                                        <?= $qris_exists ? 'QRIS Merchant Resmi' : ($qris_static_payload !== '' ? 'QRIS EMVCo Aktif' : 'QR Code Aktif • Siap Di-scan'); ?>
                                    </div>
                                    <div style="font-size:18px;font-weight:900;color:#0b1324;margin-top:2px;">GRAND PARKING OFFICIAL</div>

                                    <div>
                                        <span class="qris-amount-pill">Rp <?= number_format($biaya_total, 0, ',', '.'); ?></span>
                                        <span id="qrisStatusBadge" class="qris-status-pill">Menunggu Scan</span>
                                    </div>

                                    <div class="qris-meta-list">
                                        <div class="qris-meta-chip">
                                            <small>No. Tiket</small>
                                            <strong><?= htmlspecialchars($kode_tiket); ?></strong>
                                        </div>
                                        <div class="qris-meta-chip">
                                            <small>Plat Nomor</small>
                                            <strong><?= htmlspecialchars((string)$data['plat_nomor']); ?></strong>
                                        </div>
                                    </div>

                                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
                                        <button type="button" class="btn btn-sm btn-secondary" onclick="salinPayloadQris()">Salin Payload</button>
                                        <button type="button" class="btn btn-sm btn-primary" onclick="simulasiScanTerbayar()">Simulasi Scan &amp; Bayar</button>
                                    </div>

                                    <div class="form-group" style="margin-top:10px;margin-bottom:0;">
                                        <label for="ref_qris">ID Referensi / RRN (Opsional)</label>
                                        <input type="text" id="ref_qris" class="form-control" placeholder="Contoh: RRN-20261222-001" oninput="sinkronDetailHidden()">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PANEL E-WALLET & BANK -->
                    <div id="panelRekening" class="panel-bayar" style="display:none;">
                        <div class="tujuan-bar">
                            <div>
                                <div id="lblTujuanJudul" style="font-size:10.5px;font-weight:900;text-transform:uppercase;color:#334155;">Tujuan Pembayaran</div>
                                <div id="lblTujuanNomor" style="font-family:'JetBrains Mono',monospace;font-size:15px;font-weight:900;color:#0b1324;">-</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-secondary" onclick="salinTujuan()">Salin</button>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label id="lblInputAkun" for="input_akun_bayar">Nomor HP / Akun Pengirim</label>
                            <input type="text" id="input_akun_bayar" class="form-control"
                                placeholder="Contoh: 081234567890 atau no. referensi"
                                value="<?= htmlspecialchars($detail_bayar_input); ?>"
                                oninput="sinkronDetailHidden()">
                        </div>
                    </div>

                    <input type="hidden" id="detail_bayar_hidden" name="detail_bayar" value="<?= htmlspecialchars($detail_bayar_input); ?>">

                    <button type="submit" class="btn btn-primary" style="width: 100%; height: 48px; font-size: 14px;">
                        &#10003; Konfirmasi Lunas &amp; Cetak Struk
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div id="toastNotif" class="toast-notif" role="status" aria-live="polite">
        <strong id="toastTitle">Pembayaran Diterima</strong>
        <p id="toastBody"></p>
    </div>

    <?php if (!$qris_exists): ?>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <?php endif; ?>
    <script>
        const idParkir = <?= (int)$id_parkir; ?>;
        const kodeTiket = <?= json_encode($kode_tiket, JSON_UNESCAPED_UNICODE); ?>;
        const totalTagihan = <?= (int)$biaya_total; ?>;
        const metaMetode = <?= json_encode($metode_meta, JSON_UNESCAPED_UNICODE); ?>;
        const qrisPayload = <?= json_encode($qris_payload, JSON_UNESCAPED_UNICODE); ?>;

        <?php if (!$qris_exists): ?>
                (function renderQrisCode() {
                    const container = document.getElementById('qrisCanvas');
                    const fallback = document.getElementById('qrisFallbackImg');
                    if (!container) return;
                    if (typeof QRCode === 'function') {
                        new QRCode(container, {
                            text: qrisPayload,
                            width: 162,
                            height: 162,
                            colorDark: '#0b1324',
                            colorLight: '#ffffff',
                            correctLevel: QRCode.CorrectLevel.M
                        });
                    } else if (fallback) {
                        fallback.style.display = 'block';
                    }
                })();
        <?php endif; ?>

        function tampilNotif(judul, pesan) {
            const banner = document.getElementById('notifBanner');
            banner.textContent = '✓ ' + judul + ' — ' + pesan;
            banner.style.display = 'block';

            const toast = document.getElementById('toastNotif');
            document.getElementById('toastTitle').textContent = judul;
            document.getElementById('toastBody').textContent = pesan;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 4500);
        }

        function simulasiScanTerbayar() {
            const refInput = document.getElementById('ref_qris');
            const rrn = 'RRN-' + Date.now().toString().slice(-8);
            if (!refInput.value.trim()) {
                refInput.value = rrn;
            }
            const badge = document.getElementById('qrisStatusBadge');
            badge.textContent = 'Terbayar (Simulasi)';
            badge.classList.add('paid');
            sinkronDetailHidden();
            tampilNotif('QRIS Terverifikasi', 'Tiket ' + kodeTiket + ' terdeteksi lunas (' + refInput.value + '). Klik Konfirmasi Lunas untuk mencetak struk.');
        }

        function salinPayloadQris() {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(qrisPayload).then(() => tampilNotif('Disalin', 'Payload QRIS berhasil disalin.')).catch(() => {});
            }
        }

        function getMetodeAktif() {
            const checked = document.querySelector('input[name="metode_bayar"]:checked');
            return checked ? checked.value : 'tunai';
        }

        function sinkronPanelBayar() {
            const kode = getMetodeAktif();
            const info = metaMetode[kode] || {
                label: kode.toUpperCase(),
                group: 'tunai',
                tujuan: '-'
            };

            document.getElementById('panelTunai').style.display = (info.group === 'tunai') ? 'block' : 'none';
            document.getElementById('panelQris').style.display = (info.group === 'qris') ? 'block' : 'none';
            document.getElementById('panelRekening').style.display = (info.group === 'ewallet' || info.group === 'bank') ? 'block' : 'none';

            if (info.group === 'ewallet' || info.group === 'bank') {
                document.getElementById('lblTujuanJudul').textContent =
                    (info.group === 'ewallet') ? ('Akun ' + info.label + ' Grand Parking') : ('Rekening ' + info.label + ' Grand Parking');
                document.getElementById('lblTujuanNomor').textContent = info.tujuan;

                const inp = document.getElementById('input_akun_bayar');
                document.getElementById('lblInputAkun').textContent =
                    (info.group === 'ewallet') ? ('Nomor HP / Akun ' + info.label + ' Pengirim') : ('Nomor Rekening / Ref ' + info.label + ' Pengirim');
                inp.placeholder = (info.group === 'ewallet') ?
                    'Contoh: 081234567890' :
                    'Contoh: 1234567890 atau no. bukti transfer';
            }

            sinkronDetailHidden();
            if (info.group === 'tunai') {
                hitungKembalian();
            }
        }

        function sinkronDetailHidden() {
            const kode = getMetodeAktif();
            const info = metaMetode[kode] || {
                label: kode.toUpperCase(),
                group: 'tunai',
                tujuan: '-'
            };
            const hidden = document.getElementById('detail_bayar_hidden');

            if (info.group === 'tunai') {
                const diterima = parseInt(document.getElementById('uang_diterima').value, 10) || 0;
                hidden.value = 'Tunai (Terima Rp ' + diterima.toLocaleString('id-ID') + ')';
            } else if (info.group === 'qris') {
                const ref = document.getElementById('ref_qris').value.trim();
                hidden.value = ref ? ('QRIS Ref: ' + ref) : 'QRIS Scan';
            } else {
                const akun = document.getElementById('input_akun_bayar').value.trim();
                hidden.value = akun ? (info.label + ' - ' + akun) : (info.label + ' (' + info.tujuan + ')');
            }
        }

        function salinTujuan() {
            const teks = document.getElementById('lblTujuanNomor').textContent.trim();
            if (!teks || teks === '-') return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(teks).then(() => tampilNotif('Disalin', 'Tujuan ' + teks + ' disalin.')).catch(() => {});
            }
        }

        function hitungKembalian() {
            const diterima = parseInt(document.getElementById('uang_diterima').value, 10) || 0;
            const kembali = diterima - totalTagihan;
            const el = document.getElementById('teksKembalian');
            if (kembali >= 0) {
                el.textContent = 'Rp ' + kembali.toLocaleString('id-ID');
                el.style.color = '#0b1324';
            } else {
                el.textContent = 'Kurang Rp ' + Math.abs(kembali).toLocaleString('id-ID');
                el.style.color = '#9f1239';
            }
            sinkronDetailHidden();
        }

        sinkronPanelBayar();
    </script>

</body>

</html>