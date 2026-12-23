<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

cekAkses('petugas');

$tab = (isset($_GET['tab']) && $_GET['tab'] === 'selesai') ? 'selesai' : 'aktif';

// Hitung jumlah untuk badge tab
$q_jml_aktif   = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM tb_transaksi WHERE status = 'masuk'");
$jml_aktif     = (int)(mysqli_fetch_assoc($q_jml_aktif)['total'] ?? 0);

$q_jml_selesai = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM tb_transaksi WHERE status = 'keluar'");
$jml_selesai   = (int)(mysqli_fetch_assoc($q_jml_selesai)['total'] ?? 0);

// PAGINATION (10 DATA PER HALAMAN)
$per_halaman   = 10;
$halaman       = isset($_GET['hal']) ? max(1, (int)$_GET['hal']) : 1;
$total_data    = ($tab === 'aktif') ? $jml_aktif : $jml_selesai;
$total_halaman = max(1, (int)ceil($total_data / $per_halaman));
if ($halaman > $total_halaman) {
    $halaman = $total_halaman;
}
$offset = ($halaman - 1) * $per_halaman;

if ($tab === 'aktif') {
    $q_data = mysqli_query($koneksi, "
        SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik, a.nama_area, tr.tarif_per_jam
        FROM tb_transaksi t
        JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
        JOIN tb_area_parkir a ON t.id_area = a.id_area
        JOIN tb_tarif tr ON t.id_tarif = tr.id_tarif
        WHERE t.status = 'masuk'
        ORDER BY t.waktu_masuk DESC
        LIMIT $per_halaman OFFSET $offset
    ");
} else {
    $q_data = mysqli_query($koneksi, "
        SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, t.waktu_keluar, t.durasi_jam, t.biaya_total, k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik, a.nama_area
        FROM tb_transaksi t
        JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
        JOIN tb_area_parkir a ON t.id_area = a.id_area
        WHERE t.status = 'keluar'
        ORDER BY t.waktu_keluar DESC
        LIMIT $per_halaman OFFSET $offset
    ");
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
    <title>Status Parkir — Petugas</title>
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

        .search-input {
            width: 280px;
            max-width: 100%;
            height: 42px;
            padding: 0 14px;
            font-size: 13px;
            font-weight: 700;
            background: #ffffff;
            color: #0f172a;
            border: 2.5px solid #0f172a;
            border-radius: 8px;
            box-shadow: 3px 3px 0px #0f172a;
            outline: none;
            transition: transform 0.12s ease, box-shadow 0.12s ease, background-color 0.12s ease;
        }

        .search-input:focus {
            background: #ecfeff;
            transform: translate(-1.5px, -1.5px);
            box-shadow: 4.5px 4.5px 0px #0d9488;
        }

        /* TABS — ULTRA NEO-BRUTALISM */
        .tabs-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }

        .tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            height: 42px;
            padding: 0 18px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            background: #ffffff;
            color: #0f172a;
            border: 2.5px solid #0f172a;
            box-shadow: 3.5px 3.5px 0px #0f172a;
            transition: transform 0.12s ease, box-shadow 0.12s ease, background-color 0.12s ease;
        }

        .tab-btn:hover {
            background: #fde047;
            transform: translate(-2px, -2px);
            box-shadow: 5.5px 5.5px 0px #0f172a;
        }

        .tab-btn.active {
            background: #0d9488;
            color: #ffffff;
            transform: translate(-1px, -1px);
        }

        .tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 22px;
            padding: 0 7px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 900;
            background: #f1f5f9;
            color: #0f172a;
            border: 2px solid #0f172a;
        }

        .tab-btn.active .tab-count {
            background: #a3e635;
            color: #0f172a;
        }

        .plat-badge {
            display: inline-block;
            font-family: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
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

        .slot-chip {
            display: inline-block;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 11px;
            font-weight: 800;
            background: #f1f5f9;
            color: #0f172a;
            border: 1.5px solid #0f172a;
            padding: 1px 6px;
            border-radius: 5px;
            margin-top: 3px;
        }

        /* Badge Pembeda Motor / Mobil */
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

        .aksi-group {
            display: flex;
            gap: 8px;
            flex-wrap: nowrap;
            align-items: center;
        }

        .pagination-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 16px;
            padding-top: 14px;
            border-top: 2.5px dashed #0f172a;
        }

        .pagination-info {
            font-size: 12.5px;
            font-weight: 700;
            color: #475569;
        }

        .pagination-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .page-btn-disabled {
            opacity: 0.45;
            pointer-events: none;
            box-shadow: none !important;
        }
    </style>
</head>

<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="page-heading">
            <div>
                <h1>Status Parkir</h1>
                <p>Pantau kendaraan yang masih berada di area parkir dan riwayat transaksi yang sudah selesai.</p>
            </div>
            <input type="text" id="cariData" class="search-input" placeholder="Cari plat, pemilik, atau area...">
        </div>

        <div class="tabs-bar">
            <a href="status.php?tab=aktif" class="tab-btn <?= $tab === 'aktif' ? 'active' : ''; ?>">
                Masih Parkir
                <span class="tab-count"><?= $jml_aktif; ?></span>
            </a>
            <a href="status.php?tab=selesai" class="tab-btn <?= $tab === 'selesai' ? 'active' : ''; ?>">
                Sudah Selesai
                <span class="tab-count"><?= $jml_selesai; ?></span>
            </a>
        </div>

        <div class="card">
            <div class="card-title">
                <?= $tab === 'aktif' ? 'Daftar Kendaraan Masih Parkir' : 'Daftar Transaksi Sudah Selesai'; ?>
            </div>
            <div class="table-responsive">
                <table id="tabelStatus">
                    <thead>
                        <?php if ($tab === 'aktif'): ?>
                            <tr>
                                <th>Tiket</th>
                                <th>Plat Nomor</th>
                                <th>Jenis &amp; Warna</th>
                                <th>Pemilik</th>
                                <th>Area &amp; Slot</th>
                                <th>Waktu Masuk</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <th>Tiket</th>
                                <th>Plat Nomor</th>
                                <th>Jenis</th>
                                <th>Pemilik</th>
                                <th>Area &amp; Slot</th>
                                <th>Masuk</th>
                                <th>Keluar</th>
                                <th>Durasi</th>
                                <th>Total Biaya</th>
                                <th>Status</th>
                                <th>Struk</th>
                            </tr>
                        <?php endif; ?>
                    </thead>
                    <tbody>
                        <?php if ($q_data && mysqli_num_rows($q_data) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($q_data)):
                                $kode = "PKR-" . str_pad($row['id_parkir'], 6, '0', STR_PAD_LEFT);
                            ?>
                                <?php if ($tab === 'aktif'): ?>
                                    <tr>
                                        <td style="font-family: 'JetBrains Mono', ui-monospace, monospace; font-weight: 800; color: #334155;"><?= $kode; ?></td>
                                        <td><span class="plat-badge"><?= htmlspecialchars($row['plat_nomor']); ?></span></td>
                                        <td>
                                            <?= renderBadgeJenis($row['jenis_kendaraan']); ?>
                                            <div style="font-size: 11.5px; font-weight: 600; color: #475569; margin-top: 3px; text-transform: capitalize;">
                                                <?= htmlspecialchars($row['warna']); ?>
                                            </div>
                                        </td>
                                        <td style="font-weight: 700;"><?= htmlspecialchars($row['pemilik']); ?></td>
                                        <td>
                                            <div style="font-weight: 700;"><?= htmlspecialchars($row['nama_area']); ?></div>
                                            <?php if (!empty($row['nomor_slot'])): ?>
                                                <span class="slot-chip"><?= htmlspecialchars($row['nomor_slot']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="white-space: nowrap; color: #475569; font-weight: 600;"><?= date('d/m/Y H:i', strtotime($row['waktu_masuk'])); ?></td>
                                        <td><span class="badge badge-role-item">Masih Parkir</span></td>
                                        <td>
                                            <div class="aksi-group">
                                                <a href="karcis_masuk.php?id=<?= $row['id_parkir']; ?>" class="btn btn-sm btn-secondary">Karcis</a>
                                                <a href="bayar.php?id=<?= $row['id_parkir']; ?>" class="btn btn-sm btn-danger">Keluar &amp; Bayar</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td style="font-family: 'JetBrains Mono', ui-monospace, monospace; font-weight: 800; color: #334155;"><?= $kode; ?></td>
                                        <td><span class="plat-badge"><?= htmlspecialchars($row['plat_nomor']); ?></span></td>
                                        <td><?= renderBadgeJenis($row['jenis_kendaraan']); ?></td>
                                        <td style="font-weight: 700;"><?= htmlspecialchars($row['pemilik']); ?></td>
                                        <td>
                                            <div style="font-weight: 700;"><?= htmlspecialchars($row['nama_area']); ?></div>
                                            <?php if (!empty($row['nomor_slot'])): ?>
                                                <span class="slot-chip"><?= htmlspecialchars($row['nomor_slot']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="white-space: nowrap; color: #475569; font-weight: 600;"><?= date('d/m H:i', strtotime($row['waktu_masuk'])); ?></td>
                                        <td style="white-space: nowrap; color: #475569; font-weight: 600;"><?= date('d/m H:i', strtotime($row['waktu_keluar'])); ?></td>
                                        <td><strong><?= (int)$row['durasi_jam']; ?> Jam</strong></td>
                                        <td><strong style="color: #0d9488;">Rp <?= number_format($row['biaya_total'], 0, ',', '.'); ?></strong></td>
                                        <td><span class="badge badge-aktif">Selesai</span></td>
                                        <td>
                                            <a href="struk.php?id=<?= $row['id_parkir']; ?>" class="btn btn-sm btn-secondary">Cetak Struk</a>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?= $tab === 'aktif' ? '8' : '11'; ?>" style="text-align: center; color: #475569; font-weight: 600; padding: 32px;">
                                    <?= $tab === 'aktif' ? 'Tidak ada kendaraan yang sedang parkir.' : 'Belum ada transaksi yang selesai.'; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_data > 0): ?>
                <div class="pagination-bar">
                    <div class="pagination-info">
                        Halaman <strong><?= $halaman; ?></strong> dari <strong><?= $total_halaman; ?></strong>
                        (Menampilkan <?= $offset + 1; ?>&ndash;<?= min($offset + $per_halaman, $total_data); ?> dari <?= $total_data; ?> data)
                    </div>
                    <div class="pagination-actions">
                        <a href="status.php?tab=<?= $tab; ?>&hal=<?= max(1, $halaman - 1); ?>"
                            class="btn btn-sm btn-secondary <?= $halaman <= 1 ? 'page-btn-disabled' : ''; ?>">
                            &larr; Sebelumnya
                        </a>
                        <a href="status.php?tab=<?= $tab; ?>&hal=<?= min($total_halaman, $halaman + 1); ?>"
                            class="btn btn-sm btn-primary <?= $halaman >= $total_halaman ? 'page-btn-disabled' : ''; ?>">
                            Berikutnya &rarr;
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.getElementById('cariData').addEventListener('input', function() {
            const kw = this.value.toLowerCase();
            document.querySelectorAll('#tabelStatus tbody tr').forEach(tr => {
                tr.style.display = tr.textContent.toLowerCase().includes(kw) ? '' : 'none';
            });
        });
    </script>
</body>

</html>