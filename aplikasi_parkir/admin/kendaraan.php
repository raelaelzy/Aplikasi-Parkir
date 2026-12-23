<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

cekAkses('admin');

$cari = trim($_GET['cari'] ?? '');

// STATISTIK KENDARAAN
$q_stat = mysqli_query($koneksi, "
    SELECT
        COUNT(*) AS total_all,
        SUM(CASE WHEN LOWER(jenis_kendaraan) = 'motor' THEN 1 ELSE 0 END) AS total_motor,
        SUM(CASE WHEN LOWER(jenis_kendaraan) = 'mobil' THEN 1 ELSE 0 END) AS total_mobil,
        SUM(CASE WHEN LOWER(jenis_kendaraan) NOT IN ('motor','mobil') THEN 1 ELSE 0 END) AS total_lain
    FROM tb_kendaraan
");
$stat = mysqli_fetch_assoc($q_stat) ?: ['total_all' => 0, 'total_motor' => 0, 'total_mobil' => 0, 'total_lain' => 0];

// QUERY DAFTAR KENDARAAN + STATUS PARKIR TERAKHIR
if ($cari !== '') {
    $like = '%' . $cari . '%';
    $stmt = mysqli_prepare($koneksi, "
        SELECT k.id_kendaraan, k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik,
               (SELECT COUNT(*) FROM tb_transaksi t WHERE t.id_kendaraan = k.id_kendaraan) AS jml_kunjungan,
               (SELECT t.status FROM tb_transaksi t WHERE t.id_kendaraan = k.id_kendaraan ORDER BY t.id_parkir DESC LIMIT 1) AS status_terakhir
        FROM tb_kendaraan k
        WHERE k.plat_nomor LIKE ? OR k.pemilik LIKE ? OR k.warna LIKE ?
        ORDER BY k.id_kendaraan DESC
    ");
    mysqli_stmt_bind_param($stmt, "sss", $like, $like, $like);
    mysqli_stmt_execute($stmt);
    $res_kendaraan = mysqli_stmt_get_result($stmt);
} else {
    $res_kendaraan = mysqli_query($koneksi, "
        SELECT k.id_kendaraan, k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik,
               (SELECT COUNT(*) FROM tb_transaksi t WHERE t.id_kendaraan = k.id_kendaraan) AS jml_kunjungan,
               (SELECT t.status FROM tb_transaksi t WHERE t.id_kendaraan = k.id_kendaraan ORDER BY t.id_parkir DESC LIMIT 1) AS status_terakhir
        FROM tb_kendaraan k
        ORDER BY k.id_kendaraan DESC
    ");
}

$kendaraan_list = [];
while ($row = mysqli_fetch_assoc($res_kendaraan)) {
    $kendaraan_list[] = $row;
}

function renderBadgeJenis($jenis)
{
    $j = strtolower(trim($jenis));
    if ($j === 'motor') {
        return '<span class="jenis-badge jenis-motor">&#127949; Motor</span>';
    }
    if ($j === 'mobil') {
        return '<span class="jenis-badge jenis-mobil">&#128663; Mobil</span>';
    }
    return '<span class="jenis-badge jenis-lain">' . htmlspecialchars(ucfirst($jenis)) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Kendaraan — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .page-heading h1 {
            font-size: 24px;
            font-weight: 900;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: -0.5px;
        }

        .page-heading p {
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            margin-top: 2px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }

        @media (max-width: 900px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }

        .stat-card {
            border: 3px solid #0f172a;
            border-radius: 12px;
            padding: 16px 18px;
            box-shadow: 5px 5px 0px #0f172a;
            transition: transform 0.14s ease, box-shadow 0.14s ease;
        }

        .stat-card:hover {
            transform: translate(-2px, -2px);
            box-shadow: 7px 7px 0px #0f172a;
        }

        .sc-yellow {
            background: #fef08a;
        }

        .sc-teal {
            background: #ccfbf1;
        }

        .sc-orange {
            background: #ffedd5;
        }

        .sc-lime {
            background: #ecfccb;
        }

        .stat-label {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            color: #334155;
            letter-spacing: 0.4px;
        }

        .stat-val {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 26px;
            font-weight: 900;
            color: #0f172a;
            margin-top: 4px;
        }

        .search-bar {
            background: #ffffff;
            border: 2.5px solid #0f172a;
            border-radius: 14px;
            padding: 16px 20px;
            box-shadow: 5px 5px 0px #0f172a;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .search-form {
            display: flex;
            gap: 8px;
            flex: 1;
            max-width: 460px;
            min-width: 240px;
        }

        .search-input {
            flex: 1;
            height: 40px;
            padding: 0 12px;
            border: 2px solid #0f172a;
            border-radius: 9px;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 13px;
            font-weight: 800;
            text-transform: uppercase;
            outline: none;
        }

        .search-input:focus {
            background: #f0fdfa;
            box-shadow: 3px 3px 0px #0d9488;
        }

        .plat-badge {
            display: inline-block;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-weight: 800;
            background: #fde047;
            color: #0f172a;
            border: 2px solid #0f172a;
            box-shadow: 2px 2px 0px #0f172a;
            padding: 3px 9px;
            border-radius: 6px;
            font-size: 12px;
            white-space: nowrap;
        }

        .jenis-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            border: 1.5px solid #0f172a;
            box-shadow: 1.5px 1.5px 0px #0f172a;
            white-space: nowrap;
        }

        .jenis-motor {
            background: #ccfbf1;
            color: #0f766e;
        }

        .jenis-mobil {
            background: #ffedd5;
            color: #c2410c;
        }

        .jenis-lain {
            background: #ecfccb;
            color: #3f6212;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            border: 1.5px solid #0f172a;
        }

        .sp-masuk {
            background: #a3e635;
            color: #0f172a;
        }

        .sp-keluar {
            background: #f1f5f9;
            color: #334155;
        }
    </style>
</head>

<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="page-heading">
            <div>
                <h1>Data Kendaraan</h1>
                <p>Database plat nomor, pemilik, jenis kendaraan, dan frekuensi kunjungan parkir.</p>
            </div>
            <a href="index.php" class="btn btn-secondary">&larr; Dashboard &amp; Denah</a>
        </div>

        <!-- STATISTIK -->
        <div class="stats-grid">
            <div class="stat-card sc-yellow">
                <div class="stat-label">Total Terdaftar</div>
                <div class="stat-val"><?= (int)$stat['total_all']; ?></div>
            </div>
            <div class="stat-card sc-teal">
                <div class="stat-label">Motor</div>
                <div class="stat-val"><?= (int)$stat['total_motor']; ?></div>
            </div>
            <div class="stat-card sc-orange">
                <div class="stat-label">Mobil</div>
                <div class="stat-val"><?= (int)$stat['total_mobil']; ?></div>
            </div>
            <div class="stat-card sc-lime">
                <div class="stat-label">Lainnya</div>
                <div class="stat-val"><?= (int)$stat['total_lain']; ?></div>
            </div>
        </div>

        <!-- PENCARIAN -->
        <div class="search-bar">
            <div>
                <strong style="font-size: 14px; font-weight: 900; text-transform: uppercase;">Cari Kendaraan</strong>
                <div style="font-size: 12px; font-weight: 600; color: #475569;">Filter berdasarkan plat nomor, nama pemilik, atau warna.</div>
            </div>
            <form method="GET" action="kendaraan.php" class="search-form">
                <input type="text" name="cari" class="search-input" placeholder="Contoh: D 1234 ABC / Budi"
                    value="<?= htmlspecialchars($cari); ?>">
                <button type="submit" class="btn btn-primary" style="height: 40px; padding: 0 16px;">Cari</button>
                <?php if ($cari !== ''): ?>
                    <a href="kendaraan.php" class="btn btn-secondary" style="height: 40px; padding: 0 12px;">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- TABEL KENDARAAN -->
        <div class="card">
            <div class="card-title">Daftar Kendaraan Terdaftar (<?= count($kendaraan_list); ?> data)</div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Plat Nomor</th>
                            <th>Jenis</th>
                            <th>Warna</th>
                            <th>Pemilik</th>
                            <th>Kunjungan</th>
                            <th>Status Terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($kendaraan_list) > 0): ?>
                            <?php foreach ($kendaraan_list as $i => $k):
                                $st = strtolower($k['status_terakhir'] ?? '');
                            ?>
                                <tr>
                                    <td style="font-weight: 800; color: #475569;"><?= $i + 1; ?></td>
                                    <td><span class="plat-badge"><?= htmlspecialchars($k['plat_nomor']); ?></span></td>
                                    <td><?= renderBadgeJenis($k['jenis_kendaraan']); ?></td>
                                    <td style="font-weight: 700; text-transform: capitalize;"><?= htmlspecialchars($k['warna']); ?></td>
                                    <td style="font-weight: 700;"><?= htmlspecialchars($k['pemilik']); ?></td>
                                    <td><span class="badge badge-role-item"><?= (int)$k['jml_kunjungan']; ?>x</span></td>
                                    <td>
                                        <?php if ($st === 'masuk'): ?>
                                            <span class="status-pill sp-masuk">● Sedang Parkir</span>
                                        <?php elseif ($st === 'keluar'): ?>
                                            <span class="status-pill sp-keluar">✓ Keluar</span>
                                        <?php else: ?>
                                            <span style="color: #64748b; font-weight: 700; font-size: 12px;">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; color: #475569; font-weight: 600; padding: 32px;">
                                    Tidak ada data kendaraan yang cocok.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>

</html>