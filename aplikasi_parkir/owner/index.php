<?php
// Memulai sesi PHP, memuat koneksi database, dan memanggil helper keamanan/otorisasi.
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
// Membatasi halaman ini agar hanya bisa dibuka oleh akun dengan role 'owner'.
cekAkses('owner');

// Mengambil agregat kapasitas dan keterisian slot dari seluruh area parkir.
$total_kap = 0;
$total_isi = 0;
$q_area = mysqli_query($koneksi, "SELECT COALESCE(SUM(kapasitas), 0) AS kap, COALESCE(SUM(terisi), 0) AS isi FROM tb_area_parkir");
if ($q_area && ($st_area = mysqli_fetch_assoc($q_area))) {
    $total_kap = (int)$st_area['kap'];
    $total_isi = (int)$st_area['isi'];
}
$total_sisa = max(0, $total_kap - $total_isi);

// Daftar area untuk panel okupansi per area (terasa beda dibanding dashboard standar).
$area_list = [];
$q_area_list = mysqli_query($koneksi, "
    SELECT id_area, nama_area, kapasitas, terisi
    FROM tb_area_parkir
    ORDER BY nama_area ASC
");
if ($q_area_list) {
    while ($ar = mysqli_fetch_assoc($q_area_list)) {
        $kap = max(0, (int)$ar['kapasitas']);
        $isi = max(0, (int)$ar['terisi']);
        $pct = $kap > 0 ? round(min(100, ($isi / $kap) * 100), 1) : 0;
        $area_list[] = [
            'nama_area' => (string)$ar['nama_area'],
            'kapasitas' => $kap,
            'terisi'    => $isi,
            'pct'       => $pct,
        ];
    }
}

// Menghitung ringkasan transaksi: total transaksi, masuk (aktif), keluar (lunas), dan pendapatan.
$st_trx = [
    'total_trx'           => 0,
    'trx_masuk'           => 0,
    'trx_keluar'          => 0,
    'pendapatan_total'    => 0,
    'pendapatan_hari_ini' => 0,
    'rata_rata_keluar'    => 0,
];
$q_trx = mysqli_query($koneksi, "
    SELECT COUNT(*) AS total_trx,
           COALESCE(SUM(CASE WHEN status = 'masuk' THEN 1 ELSE 0 END), 0) AS trx_masuk,
           COALESCE(SUM(CASE WHEN status = 'keluar' THEN 1 ELSE 0 END), 0) AS trx_keluar,
           COALESCE(SUM(CASE WHEN status = 'keluar' THEN biaya_total ELSE 0 END), 0) AS pendapatan_total,
           COALESCE(SUM(CASE WHEN status = 'keluar' AND DATE(waktu_keluar) = CURDATE() THEN biaya_total ELSE 0 END), 0) AS pendapatan_hari_ini,
           COALESCE(AVG(CASE WHEN status = 'keluar' THEN biaya_total END), 0) AS rata_rata_keluar
    FROM tb_transaksi
");
if ($q_trx && ($row_trx = mysqli_fetch_assoc($q_trx))) {
    $st_trx = $row_trx;
}

$total_trx        = (int)$st_trx['total_trx'];
$trx_masuk        = (int)$st_trx['trx_masuk'];
$trx_keluar       = (int)$st_trx['trx_keluar'];
$pendapatan_total = (int)$st_trx['pendapatan_total'];
$pendapatan_hari  = (int)$st_trx['pendapatan_hari_ini'];
$rata_rata_keluar = (int)round((float)$st_trx['rata_rata_keluar']);

// Menyiapkan struktur rekap kategori utama dan rincian provider/kanal pembayaran.
$rekap_metode = [
    'tunai'   => ['label' => 'Tunai', 'total' => 0, 'jml' => 0, 'color' => '#1f8a70'],
    'qris'    => ['label' => 'QRIS', 'total' => 0, 'jml' => 0, 'color' => '#d95d1a'],
    'ewallet' => ['label' => 'E-Wallet', 'total' => 0, 'jml' => 0, 'color' => '#f2c94c'],
    'bank'    => ['label' => 'Bank & Debit', 'total' => 0, 'jml' => 0, 'color' => '#6d28d9'],
];
$sub_metode = [];

// Menormalisasi string metode bayar mentah dari DB ke 4 kelompok utama.
function klasifikasiMetodeOwner(string $raw): string
{
    $m = strtolower(trim($raw));
    $m = str_replace(['-', ' ', '/'], '_', $m);

    if ($m === '' || $m === 'tunai' || $m === 'cash') return 'tunai';
    if ($m === 'qris') return 'qris';
    if (str_starts_with($m, 'ewallet') || in_array($m, ['dana', 'ovo', 'gopay', 'shopeepay', 'linkaja'], true)) {
        return 'ewallet';
    }
    if (str_starts_with($m, 'bank') || str_starts_with($m, 'debit') || in_array($m, ['transfer', 'bca', 'bri', 'mandiri', 'bni', 'bsi'], true)) {
        return 'bank';
    }
    return 'tunai';
}

// Mengubah kode provider/kanal pembayaran menjadi label tampilan yang rapi.
function labelSubMetodeOwner(string $raw): string
{
    $m = strtolower(trim($raw));
    $m = str_replace(['-', ' ', '/'], '_', $m);
    $map = [
        'tunai'             => 'Tunai',
        'qris'              => 'QRIS',
        'ewallet'           => 'E-Wallet',
        'ewallet_dana'      => 'DANA',
        'ewallet_ovo'       => 'OVO',
        'ewallet_gopay'     => 'GoPay',
        'ewallet_shopeepay' => 'ShopeePay',
        'ewallet_linkaja'   => 'LinkAja',
        'bank_bca'          => 'BCA',
        'bank_bri'          => 'BRI',
        'bank_mandiri'      => 'Mandiri',
        'bank_bni'          => 'BNI',
        'bank_bsi'          => 'BSI',
        'debit'             => 'Debit',
        'transfer'          => 'Transfer Bank',
    ];
    return $map[$m] ?? ($m !== '' ? strtoupper(str_replace('_', ' ', $m)) : 'Tunai');
}

// Mengecek kompatibilitas skema: apakah kolom metode_bayar sudah tersedia di tb_transaksi.
$has_metode_col = false;
$chk_metode = mysqli_query($koneksi, "SHOW COLUMNS FROM tb_transaksi LIKE 'metode_bayar'");
if ($chk_metode && mysqli_num_rows($chk_metode) > 0) {
    $has_metode_col = true;
}

$total_pendapatan_metode = 0;
$total_jml_lunas = 0;

// Mengelompokkan pendapatan transaksi lunas per metode/kanal; fallback ke tunai jika kolom belum ada.
if ($has_metode_col) {
    $q_metode = mysqli_query($koneksi, "
        SELECT COALESCE(NULLIF(TRIM(metode_bayar), ''), 'tunai') AS metode_raw,
               COUNT(*) AS jml,
               COALESCE(SUM(biaya_total), 0) AS total
        FROM tb_transaksi
        WHERE status = 'keluar'
        GROUP BY metode_raw
        ORDER BY total DESC
    ");
    if ($q_metode) {
        while ($row = mysqli_fetch_assoc($q_metode)) {
            $raw   = (string)$row['metode_raw'];
            $grp   = klasifikasiMetodeOwner($raw);
            $total = (int)$row['total'];
            $jml   = (int)$row['jml'];

            $rekap_metode[$grp]['total'] += $total;
            $rekap_metode[$grp]['jml']   += $jml;
            $total_pendapatan_metode     += $total;
            $total_jml_lunas             += $jml;

            $sub_lbl = labelSubMetodeOwner($raw);
            if (!isset($sub_metode[$sub_lbl])) {
                $sub_metode[$sub_lbl] = ['grp' => $grp, 'total' => 0, 'jml' => 0];
            }
            $sub_metode[$sub_lbl]['total'] += $total;
            $sub_metode[$sub_lbl]['jml']   += $jml;
        }
    }
} else {
    $q_fb = mysqli_query($koneksi, "SELECT COUNT(*) AS jml, COALESCE(SUM(biaya_total), 0) AS total FROM tb_transaksi WHERE status = 'keluar'");
    if ($q_fb && ($fb = mysqli_fetch_assoc($q_fb))) {
        $rekap_metode['tunai']['jml']   = (int)$fb['jml'];
        $rekap_metode['tunai']['total'] = (int)$fb['total'];
        $total_pendapatan_metode        = (int)$fb['total'];
        $total_jml_lunas                = (int)$fb['jml'];
    }
}

$max_metode_total = 0;
foreach ($rekap_metode as $info) {
    if ($info['total'] > $max_metode_total) {
        $max_metode_total = (int)$info['total'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Owner - Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .hero-owner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            background: var(--gp-primary);
            color: #ffffff;
            border: 2.5px solid var(--gp-border);
            border-radius: 14px;
            padding: 20px 24px;
            box-shadow: var(--gp-shadow);
            margin-bottom: 20px;
        }

        .hero-owner h1 {
            font-size: 22px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -0.4px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }

        @media (max-width: 900px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 520px) {
            .stats-grid { grid-template-columns: 1fr; }
        }

        .stat-card {
            border: 2.5px solid var(--gp-border);
            border-radius: 14px;
            padding: 16px 18px;
            background: var(--gp-surface);
            box-shadow: var(--gp-shadow);
        }

        .stat-label {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--gp-muted);
        }

        .stat-value {
            font-family: "JetBrains Mono", monospace;
            font-size: 22px;
            font-weight: 900;
            color: var(--gp-ink);
            margin-top: 4px;
        }

        /* Strip operasional: masuk / keluar / transaksi / rata-rata */
        .ops-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 22px;
        }

        @media (max-width: 900px) {
            .ops-strip { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 520px) {
            .ops-strip { grid-template-columns: 1fr; }
        }

        .ops-pill {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 15px;
            border: 2px solid var(--gp-border);
            border-radius: 12px;
            background: var(--gp-surface);
            box-shadow: var(--gp-shadow-sm);
        }

        .ops-pill.masuk { border-left: 6px solid var(--gp-accent); }
        .ops-pill.keluar { border-left: 6px solid var(--gp-mint); }
        .ops-pill.total { border-left: 6px solid var(--gp-primary); }
        .ops-pill.avg { border-left: 6px solid #6d28d9; }

        .ops-pill span {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--gp-muted);
        }

        .ops-pill strong {
            font-family: "JetBrains Mono", monospace;
            font-size: 15px;
            font-weight: 900;
            color: var(--gp-ink);
            white-space: nowrap;
        }

        .split-owner {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
            gap: 18px;
            margin-bottom: 22px;
        }

        @media (max-width: 960px) {
            .split-owner { grid-template-columns: 1fr; }
        }

        .area-row {
            margin-bottom: 12px;
        }

        .area-row:last-child {
            margin-bottom: 0;
        }

        .area-head {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            font-size: 12.5px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .area-track {
            height: 14px;
            background: #e7e5e4;
            border: 2px solid var(--gp-border);
            border-radius: 999px;
            overflow: hidden;
        }

        .area-fill {
            height: 100%;
            background: var(--gp-primary);
            border-right: 2px solid var(--gp-border);
        }

        .method-section { margin-top: 4px; }

        .method-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }

        @media (max-width: 900px) {
            .method-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 520px) {
            .method-grid { grid-template-columns: 1fr; }
        }

        .method-card {
            border: 2.5px solid var(--gp-border);
            border-radius: 14px;
            padding: 15px 17px;
            box-shadow: var(--gp-shadow);
        }

        .method-card.tunai { background: #d8f3e8; }
        .method-card.qris { background: #fde8d7; }
        .method-card.ewallet { background: #fef08a; }
        .method-card.bank { background: #ede6fa; }

        .method-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .method-name {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--gp-ink);
            letter-spacing: 0.4px;
        }

        .method-share {
            font-family: "JetBrains Mono", monospace;
            font-size: 11px;
            font-weight: 800;
            padding: 1px 7px;
            border-radius: 999px;
            border: 1.5px solid var(--gp-border);
            background: var(--gp-surface);
            color: var(--gp-ink);
        }

        .method-amount {
            font-family: "JetBrains Mono", monospace;
            font-size: 21px;
            font-weight: 900;
            color: var(--gp-ink);
            margin-top: 6px;
        }

        .method-count {
            font-size: 12px;
            font-weight: 700;
            color: var(--gp-muted);
            margin-top: 2px;
        }

        .bar-chart-box {
            background: var(--gp-surface);
            border: 2.5px solid var(--gp-border);
            border-radius: 14px;
            padding: 16px 18px;
            box-shadow: 4px 4px 0px var(--gp-ink);
            margin-bottom: 18px;
        }

        .bar-chart-title {
            font-size: 11.5px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--gp-ink);
            margin-bottom: 14px;
        }

        .bar-row {
            display: grid;
            grid-template-columns: 128px minmax(0, 1fr) 165px;
            gap: 12px;
            align-items: center;
            margin-bottom: 12px;
        }

        .bar-row:last-child { margin-bottom: 0; }

        @media (max-width: 640px) {
            .bar-row { grid-template-columns: 1fr; gap: 5px; }
        }

        .bar-label {
            font-size: 12.5px;
            font-weight: 900;
            color: var(--gp-ink);
            text-transform: uppercase;
        }

        .bar-track {
            position: relative;
            height: 26px;
            background: #e7e5e4;
            border: 2px solid var(--gp-border);
            border-radius: 8px;
            overflow: hidden;
        }

        .bar-fill {
            height: 100%;
            border-right: 2px solid var(--gp-border);
            transition: width 0.35s ease;
            min-width: 0;
        }

        .bar-meta {
            font-family: "JetBrains Mono", monospace;
            font-size: 12px;
            font-weight: 800;
            color: var(--gp-ink);
            text-align: right;
            white-space: nowrap;
        }

        @media (max-width: 640px) {
            .bar-meta { text-align: left; }
        }

        .sub-method-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .sub-method-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            border-radius: 999px;
            border: 2px solid var(--gp-border);
            background: var(--gp-surface);
            font-size: 12px;
            font-weight: 800;
            color: var(--gp-ink);
            box-shadow: var(--gp-shadow-sm);
        }

        .sub-method-pill code {
            font-family: "JetBrains Mono", monospace;
            font-size: 11.5px;
        }
    </style>
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="hero-owner">
            <div>
                <h1>Ringkasan Pendapatan Owner</h1>
                <p style="font-size:13px;font-weight:700;color:#fff7ed;margin-top:3px;">
                    Monitoring okupansi parkir, arus kendaraan, dan breakdown pendapatan.
                </p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <a href="laporan.php" class="btn btn-secondary">Laporan Detail</a>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Pendapatan Hari Ini</div>
                <div class="stat-value">Rp <?= number_format($pendapatan_hari, 0, ',', '.'); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Pendapatan</div>
                <div class="stat-value">Rp <?= number_format($pendapatan_total, 0, ',', '.'); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Slot Terisi / Total</div>
                <div class="stat-value"><?= $total_isi; ?> / <?= $total_kap; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Slot Kosong</div>
                <div class="stat-value"><?= $total_sisa; ?> Slot</div>
            </div>
        </div>

        <div class="ops-strip">
            <div class="ops-pill masuk">
                <span>Kendaraan Masuk</span>
                <strong><?= $trx_masuk; ?> unit</strong>
            </div>
            <div class="ops-pill keluar">
                <span>Kendaraan Keluar</span>
                <strong><?= $trx_keluar; ?> unit</strong>
            </div>
            <div class="ops-pill total">
                <span>Total Transaksi</span>
                <strong><?= $total_trx; ?> trx</strong>
            </div>
            <div class="ops-pill avg">
                <span>Rata-rata / Keluar</span>
                <strong>Rp <?= number_format($rata_rata_keluar, 0, ',', '.'); ?></strong>
            </div>
        </div>

        <div class="split-owner">
            <div class="card">
                <div class="card-title">Okupansi per Area Parkir</div>
                <?php if (count($area_list) > 0): ?>
                    <?php foreach ($area_list as $ar): ?>
                        <div class="area-row">
                            <div class="area-head">
                                <span><?= htmlspecialchars($ar['nama_area']); ?></span>
                                <span style="font-family:'JetBrains Mono',monospace;">
                                    <?= $ar['terisi']; ?>/<?= $ar['kapasitas']; ?> (<?= number_format($ar['pct'], 1); ?>%)
                                </span>
                            </div>
                            <div class="area-track">
                                <div class="area-fill" style="width:<?= $ar['pct']; ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="font-size:13px;color:var(--gp-muted);font-weight:700;">Belum ada data area parkir.</p>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-title">Ringkasan Arus Tiket</div>
                <table class="table-ledger">
                    <tbody>
                        <tr>
                            <td style="font-weight:800;">Masuk (Masih Parkir)</td>
                            <td style="text-align:right;font-family:'JetBrains Mono',monospace;font-weight:900;"><?= $trx_masuk; ?></td>
                        </tr>
                        <tr>
                            <td style="font-weight:800;">Keluar (Lunas)</td>
                            <td style="text-align:right;font-family:'JetBrains Mono',monospace;font-weight:900;"><?= $trx_keluar; ?></td>
                        </tr>
                        <tr>
                            <td style="font-weight:800;">Total Transaksi</td>
                            <td style="text-align:right;font-family:'JetBrains Mono',monospace;font-weight:900;"><?= $total_trx; ?></td>
                        </tr>
                        <tr class="total-row">
                            <td>Total Pendapatan</td>
                            <td style="text-align:right;font-family:'JetBrains Mono',monospace;">Rp <?= number_format($pendapatan_total, 0, ',', '.'); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card method-section">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
                <div class="card-title" style="margin-bottom:0;">Breakdown Pendapatan per Metode Pembayaran</div>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <span style="font-family:'JetBrains Mono',monospace;font-size:12.5px;font-weight:800;color:var(--gp-ink);">
                        Total Lunas: Rp <?= number_format($total_pendapatan_metode, 0, ',', '.'); ?>
                    </span>
                    <a href="laporan.php?view=pdf" target="_blank" class="btn btn-sm btn-danger">Export PDF</a>
                </div>
            </div>

            <div class="method-grid">
                <?php foreach ($rekap_metode as $key => $info):
                    $share = $total_pendapatan_metode > 0
                        ? round(($info['total'] / $total_pendapatan_metode) * 100, 1)
                        : 0;
                ?>
                    <div class="method-card <?= htmlspecialchars($key); ?>">
                        <div class="method-top">
                            <span class="method-name"><?= htmlspecialchars($info['label']); ?></span>
                            <span class="method-share"><?= number_format($share, 1); ?>%</span>
                        </div>
                        <div class="method-amount">Rp <?= number_format($info['total'], 0, ',', '.'); ?></div>
                        <div class="method-count"><?= (int)$info['jml']; ?> transaksi lunas</div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="bar-chart-box">
                <div class="bar-chart-title">Grafik Batang Perbandingan Pendapatan</div>
                <?php foreach ($rekap_metode as $key => $info):
                    $pct_max = $max_metode_total > 0
                        ? round(($info['total'] / $max_metode_total) * 100, 1)
                        : 0;
                    $share = $total_pendapatan_metode > 0
                        ? round(($info['total'] / $total_pendapatan_metode) * 100, 1)
                        : 0;
                ?>
                    <div class="bar-row" title="<?= htmlspecialchars($info['label']); ?>: Rp <?= number_format((int)$info['total'], 0, ',', '.'); ?> (<?= number_format($share, 1); ?>%)">
                        <div class="bar-label"><?= htmlspecialchars($info['label']); ?></div>
                        <div class="bar-track">
                            <div class="bar-fill" style="width: <?= $pct_max; ?>%; background: <?= htmlspecialchars($info['color']); ?>;"></div>
                        </div>
                        <div class="bar-meta">
                            Rp <?= number_format((int)$info['total'], 0, ',', '.'); ?> (<?= number_format($share, 1); ?>%)
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (count($sub_metode) > 0): ?>
                <div style="font-size:11px;font-weight:900;text-transform:uppercase;color:var(--gp-muted);margin-bottom:8px;">
                    Rincian Provider / Kanal
                </div>
                <div class="sub-method-pills">
                    <?php foreach ($sub_metode as $nama_sub => $s): ?>
                        <span class="sub-method-pill">
                            <span><?= htmlspecialchars($nama_sub); ?></span>
                            <code>Rp <?= number_format($s['total'], 0, ',', '.'); ?></code>
                            <span style="color:var(--gp-muted);">(<?= (int)$s['jml']; ?>)</span>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</body>

</html>