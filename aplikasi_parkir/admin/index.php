<?php
// Memulai sesi PHP dan memuat koneksi database + fungsi utilitas (auth, CSRF, log).
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

// Mengunci halaman ini agar hanya bisa diakses oleh role admin (dan memicu timeout jika idle).
cekAkses('admin');

// Mengambil metrik statistik utama untuk kartu ringkasan dashboard admin.
$q_aktif     = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM tb_transaksi WHERE status = 'masuk'");
$jml_aktif   = (int)(mysqli_fetch_assoc($q_aktif)['total'] ?? 0);

$q_kapasitas = mysqli_query($koneksi, "SELECT COALESCE(SUM(kapasitas), 0) AS total_kap, COALESCE(SUM(terisi), 0) AS total_terisi FROM tb_area_parkir");
$stat_area   = mysqli_fetch_assoc($q_kapasitas) ?: ['total_kap' => 0, 'total_terisi' => 0];
$total_kap   = (int)$stat_area['total_kap'];
$total_isi   = (int)$stat_area['total_terisi'];
$total_sisa  = max(0, $total_kap - $total_isi);

$q_omzet     = mysqli_query($koneksi, "SELECT COALESCE(SUM(biaya_total), 0) AS total FROM tb_transaksi WHERE status = 'keluar' AND DATE(waktu_keluar) = CURDATE()");
$omzet_hari  = (int)(mysqli_fetch_assoc($q_omzet)['total'] ?? 0);

$q_user      = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM tb_user");
$jml_user    = (int)(mysqli_fetch_assoc($q_user)['total'] ?? 0);

// Mengambil seluruh area parkir untuk dirender menjadi denah slot per area.
$query_area = mysqli_query($koneksi, "SELECT * FROM tb_area_parkir ORDER BY id_area ASC");
$area_list  = [];
while ($a = mysqli_fetch_assoc($query_area)) {
    $area_list[] = $a;
}

// Mengambil 10 kendaraan yang masih aktif parkir (JOIN kendaraan & area).
$q_transaksi = mysqli_query($koneksi, "
    SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, k.plat_nomor, k.jenis_kendaraan, k.pemilik, a.nama_area
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    WHERE t.status = 'masuk'
    ORDER BY t.waktu_masuk DESC
    LIMIT 10
");

// Menentukan aturan jenis kendaraan berdasarkan nama area parkir.
if (!function_exists('deteksiJenisArea')) {
    function deteksiJenisArea($nama_area)
    {
        $nama = strtolower((string)$nama_area);
        if (strpos($nama, 'vip') !== false) return '';
        if (strpos($nama, 'motor') !== false) return 'motor';
        if (strpos($nama, 'mobil') !== false) return 'mobil';
        if (strpos($nama, 'lain') !== false || strpos($nama, 'truck') !== false || strpos($nama, 'bus') !== false) {
            return 'lainnya';
        }
        return '';
    }
}

// Menghasilkan SVG ikon kendaraan sesuai jenis pada slot denah yang terisi (solid, tanpa gradasi).
function renderIkonKendaraan($jenis_atau_area)
{
    $nama = strtolower(trim((string)$jenis_atau_area));

    if (strpos($nama, 'motor') !== false) {
        return '<svg width="24" height="44" viewBox="0 0 24 44" fill="none" aria-hidden="true">
            <rect x="9" y="2" width="6" height="9" rx="3" fill="#181412"/>
            <rect x="9" y="33" width="6" height="9" rx="3" fill="#181412"/>
            <rect x="3" y="11" width="18" height="3" rx="1.5" fill="#d6d3d1"/>
            <rect x="7" y="9" width="10" height="24" rx="5" fill="#0f766e" stroke="#181412" stroke-width="1.8"/>
            <rect x="8" y="18" width="8" height="11" rx="3" fill="#181412"/>
        </svg>';
    }

    if (strpos($nama, 'mobil') !== false) {
        return '<svg width="34" height="48" viewBox="0 0 36 52" fill="none" aria-hidden="true">
            <rect x="4" y="3" width="28" height="46" rx="7" fill="#6d28d9" stroke="#181412" stroke-width="1.8"/>
            <path d="M8 14C8 12 10 10 18 10C26 10 28 12 28 14L26 20H10L8 14Z" fill="#181412"/>
            <path d="M9 38L11 33H25L27 38C27 40 25 42 18 42C11 42 9 40 9 38Z" fill="#181412"/>
            <rect x="10" y="21" width="16" height="11" rx="2" fill="#ede6fa"/>
        </svg>';
    }

    // Truk / kendaraan kategori "lainnya" (tampilan atas)
    return '<svg width="36" height="50" viewBox="0 0 38 52" fill="none" aria-hidden="true">
        <rect x="4" y="3" width="30" height="31" rx="4" fill="#d95d1a" stroke="#181412" stroke-width="2"/>
        <line x1="9" y1="11" x2="29" y2="11" stroke="#181412" stroke-width="1.6"/>
        <line x1="9" y1="18" x2="29" y2="18" stroke="#181412" stroke-width="1.6"/>
        <line x1="9" y1="25" x2="29" y2="25" stroke="#181412" stroke-width="1.6"/>
        <path d="M6 34H32L30 47C29.7 48.8 28.2 50 26.4 50H11.6C9.8 50 8.3 48.8 8 47L6 34Z" fill="#fef08a" stroke="#181412" stroke-width="2"/>
        <rect x="9" y="38" width="20" height="6" rx="2" fill="#181412"/>
    </svg>';
}

// Merender badge warna jenis kendaraan pada tabel kendaraan aktif.
function renderBadgeJenis($jenis)
{
    $j = strtolower(trim((string)$jenis));
    if ($j === 'motor') {
        return '<span class="jenis-badge jenis-motor">&#127949; Motor</span>';
    }
    if ($j === 'mobil') {
        return '<span class="jenis-badge jenis-mobil">&#128663; Mobil</span>';
    }
    return '<span class="jenis-badge jenis-lain">&#128666; ' . htmlspecialchars(ucfirst((string)$jenis)) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/denah.css">
    <style>
        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .page-heading h1 {
            font-size: 24px;
            font-weight: 900;
            color: var(--gp-ink, #181412);
            text-transform: uppercase;
            letter-spacing: -0.5px;
        }

        .page-heading p {
            font-size: 13px;
            font-weight: 600;
            color: var(--gp-muted, #5c524a);
            margin-top: 2px;
        }

        /* STAT CARDS — NEO-BRUTALISM SOLID */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 26px;
        }

        @media (max-width: 960px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 520px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }

        .stat-card {
            background: var(--gp-surface, #ffffff);
            border: 2.5px solid var(--gp-ink, #181412);
            border-radius: 14px;
            padding: 18px 20px;
            box-shadow: 5px 5px 0px var(--gp-ink, #181412);
            transition: transform 0.14s ease, box-shadow 0.14s ease;
        }

        .stat-card:hover {
            transform: translate(-2px, -2px);
            box-shadow: 7px 7px 0px var(--gp-ink, #181412);
        }

        .stat-card.teal { background: #d8f3e8; }
        .stat-card.lime { background: #fef08a; }
        .stat-card.orange { background: #fde8d7; }
        .stat-card.yellow { background: #ede6fa; }

        .stat-label {
            font-size: 11.5px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--gp-muted, #5c524a);
        }

        .stat-value {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 26px;
            font-weight: 900;
            color: var(--gp-ink, #181412);
            margin-top: 6px;
            line-height: 1.1;
        }

        .stat-sub {
            font-size: 12px;
            font-weight: 700;
            color: var(--gp-muted, #5c524a);
            margin-top: 6px;
        }

        .area-tag {
            display: inline-block;
            padding: 2px 9px;
            font-size: 10.5px;
            font-weight: 900;
            text-transform: uppercase;
            background: #fef08a;
            color: var(--gp-ink, #181412);
            border: 1.5px solid var(--gp-ink, #181412);
            border-radius: 6px;
        }

        .plat-badge {
            display: inline-block;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-weight: 800;
            background: #fef08a;
            color: var(--gp-ink, #181412);
            border: 2px solid var(--gp-ink, #181412);
            box-shadow: 2px 2px 0px var(--gp-ink, #181412);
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
            background: #f5f3ef;
            color: var(--gp-ink, #181412);
            border: 1.5px solid var(--gp-ink, #181412);
            padding: 1px 6px;
            border-radius: 5px;
            margin-left: 4px;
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
            border: 1.5px solid var(--gp-ink, #181412);
            box-shadow: 1.5px 1.5px 0px var(--gp-ink, #181412);
            white-space: nowrap;
        }

        .jenis-motor { background: #d8f3e8; color: #104e3d; }
        .jenis-mobil { background: #ede6fa; color: #521cb0; }
        .jenis-lain { background: #fde8d7; color: #9a3412; }

        .section-divider {
            margin: 30px 0 18px;
            padding-top: 22px;
            border-top: 2.5px dashed rgba(24, 20, 18, 0.35);
        }

        .sisa-badge {
            display: inline-block;
            background: #d8f3e8;
            color: #104e3d;
            border: 1.5px solid var(--gp-ink, #181412);
            padding: 1px 8px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 12px;
        }
    </style>
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="page-heading">
            <div>
                <h1>Dashboard Admin</h1>
                <p>Ringkasan operasional, pendapatan hari ini, dan pantauan langsung denah parkir Grand Parking.</p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="area.php" class="btn btn-secondary">Kelola Area</a>
                <a href="tarif.php" class="btn btn-primary">Kelola Tarif</a>
            </div>
        </div>

        <!-- KARTU STATISTIK -->
        <div class="stats-grid">
            <div class="stat-card teal">
                <div class="stat-label">Sedang Parkir</div>
                <div class="stat-value"><?= $jml_aktif; ?></div>
                <div class="stat-sub">Kendaraan aktif saat ini</div>
            </div>
            <div class="stat-card lime">
                <div class="stat-label">Slot Tersedia</div>
                <div class="stat-value"><?= $total_sisa; ?></div>
                <div class="stat-sub">Dari total <?= $total_kap; ?> kapasitas</div>
            </div>
            <div class="stat-card yellow">
                <div class="stat-label">Pendapatan Hari Ini</div>
                <div class="stat-value" style="font-size: 22px;">Rp <?= number_format($omzet_hari, 0, ',', '.'); ?></div>
                <div class="stat-sub">Transaksi selesai hari ini</div>
            </div>
            <div class="stat-card orange">
                <div class="stat-label">Total Akun Staff</div>
                <div class="stat-value"><?= $jml_user; ?></div>
                <div class="stat-sub">Admin, Petugas &amp; Owner</div>
            </div>
        </div>

        <!-- DENAH LAPANGAN PARKIR (AUTO-ASSIGN SLOT KOSONG) -->
        <div class="map-header section-divider">
            <div>
                <h2 style="font-size: 20px; font-weight: 900; color: var(--gp-ink, #181412); text-transform: uppercase;">Denah Lapangan Parkir (Live)</h2>
                <p style="font-size: 13px; font-weight: 600; color: var(--gp-muted, #5c524a);">Kendaraan tanpa nomor slot otomatis ditampilkan pada slot kosong pertama.</p>
            </div>
            <div class="legend">
                <div class="legend-item"><span class="dot dot-kosong"></span> Slot Kosong</div>
                <div class="legend-item"><span class="dot dot-terisi"></span> Terisi</div>
            </div>
        </div>

        <?php foreach ($area_list as $area): ?>
            <?php
            $id_area   = (int)$area['id_area'];
            $kapasitas = (int)$area['kapasitas'];
            $terisi    = (int)$area['terisi'];
            $sisa      = max(0, $kapasitas - $terisi);
            $is_vip    = (stripos((string)$area['nama_area'], 'vip') !== false);
            $aturan_jk = deteksiJenisArea($area['nama_area']);
            $label_tag = $is_vip ? 'VIP • BEBAS' : ($aturan_jk !== '' ? strtoupper($aturan_jk) : 'UMUM');

            $slot_terisi = [];
            $tanpa_slot  = [];

            $stmt_plat = mysqli_prepare($koneksi, "
                SELECT t.nomor_slot, k.plat_nomor, k.jenis_kendaraan
                FROM tb_transaksi t
                JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
                WHERE t.id_area = ? AND t.status = 'masuk'
                ORDER BY t.id_parkir ASC
            ");
            mysqli_stmt_bind_param($stmt_plat, "i", $id_area);
            mysqli_stmt_execute($stmt_plat);
            $q_kendaraan = mysqli_stmt_get_result($stmt_plat);
            while ($row_k = mysqli_fetch_assoc($q_kendaraan)) {
                $ns = strtoupper(trim((string)($row_k['nomor_slot'] ?? '')));
                if ($ns !== '') {
                    $slot_terisi[$ns] = $row_k;
                } else {
                    $tanpa_slot[] = $row_k;
                }
            }

            $kode_area = $is_vip ? 'VIP' : strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)$area['nama_area']), 4, 1));
            if (empty($kode_area)) $kode_area = "P" . $id_area;

            $batas_tampil = min($kapasitas, 40);
            $setengah     = (int)ceil($batas_tampil / 2);

            $idx_auto = 0;
            for ($i = 1; $i <= $batas_tampil; $i++) {
                if ($idx_auto >= count($tanpa_slot)) break;
                $calon_slot = $kode_area . "-" . str_pad($i, 2, "0", STR_PAD_LEFT);
                if (!isset($slot_terisi[$calon_slot])) {
                    $slot_terisi[$calon_slot] = $tanpa_slot[$idx_auto];
                    $idx_auto++;
                }
            }
            ?>

            <div class="area-card">
                <div class="area-info">
                    <div class="area-title">
                        <?= htmlspecialchars($area['nama_area']); ?>
                        <span class="area-tag"><?= htmlspecialchars($label_tag); ?></span>
                    </div>
                    <div class="area-stats">
                        Terisi: <strong><?= $terisi; ?></strong> / <?= $kapasitas; ?> &bull;
                        Tersedia: <span class="sisa-badge"><?= $sisa; ?></span>
                    </div>
                </div>

                <div class="parking-blueprint">
                    <div class="gate-bar">
                        <div class="gate gate-in"><span class="barrier"></span><span>&#9660; Pintu Masuk (IN)</span></div>
                        <div class="gate gate-out"><span>Pintu Keluar (OUT) &#9650;</span><span class="barrier"></span></div>
                    </div>

                    <div class="parking-row row-top">
                        <?php for ($i = 1; $i <= $setengah; $i++):
                            $nomor_slot = $kode_area . "-" . str_pad($i, 2, "0", STR_PAD_LEFT);
                            $data_slot  = $slot_terisi[$nomor_slot] ?? null;
                            $is_terisi  = ($data_slot !== null);
                            $plat_nomor = $is_terisi ? $data_slot['plat_nomor'] : '';
                            $ikon_svg   = $is_terisi ? renderIkonKendaraan($data_slot['jenis_kendaraan']) : '';
                        ?>
                            <div class="bay <?= $is_terisi ? 'terisi' : 'kosong'; ?>">
                                <span class="bay-code"><?= htmlspecialchars($nomor_slot); ?></span>
                                <?php if ($is_terisi): ?>
                                    <?= $ikon_svg; ?>
                                    <span class="bay-plat"><?= htmlspecialchars($plat_nomor); ?></span>
                                <?php else: ?>
                                    <span class="bay-status">KOSONG</span>
                                    <span style="height: 12px;"></span>
                                <?php endif; ?>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <div class="driving-lane">
                        <div class="lane-dashes"></div>
                        <span class="lane-arrow">&#10140; JALUR MASUK</span>
                        <span class="lane-arrow">ARAH LALU LINTAS &#10140;</span>
                        <span class="lane-arrow">JALUR KELUAR &#10140;</span>
                    </div>

                    <?php if ($batas_tampil > $setengah): ?>
                        <div class="parking-row row-bottom">
                            <?php for ($i = $setengah + 1; $i <= $batas_tampil; $i++):
                                $nomor_slot = $kode_area . "-" . str_pad($i, 2, "0", STR_PAD_LEFT);
                                $data_slot  = $slot_terisi[$nomor_slot] ?? null;
                                $is_terisi  = ($data_slot !== null);
                                $plat_nomor = $is_terisi ? $data_slot['plat_nomor'] : '';
                                $ikon_svg   = $is_terisi ? renderIkonKendaraan($data_slot['jenis_kendaraan']) : '';
                            ?>
                                <div class="bay <?= $is_terisi ? 'terisi' : 'kosong'; ?>">
                                    <?php if ($is_terisi): ?>
                                        <span class="bay-plat"><?= htmlspecialchars($plat_nomor); ?></span>
                                        <?= $ikon_svg; ?>
                                    <?php else: ?>
                                        <span style="height: 12px;"></span>
                                        <span class="bay-status">KOSONG</span>
                                    <?php endif; ?>
                                    <span class="bay-code"><?= htmlspecialchars($nomor_slot); ?></span>
                                </div>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- KENDARAAN AKTIF TERBARU -->
        <div class="card" style="margin-top: 26px;">
            <div class="card-title">10 Kendaraan Aktif Terbaru</div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Plat Nomor</th>
                            <th>Jenis</th>
                            <th>Pemilik</th>
                            <th>Area &amp; Slot</th>
                            <th>Waktu Masuk</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($q_transaksi && mysqli_num_rows($q_transaksi) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($q_transaksi)): ?>
                                <tr>
                                    <td><span class="plat-badge"><?= htmlspecialchars($row['plat_nomor']); ?></span></td>
                                    <td><?= renderBadgeJenis($row['jenis_kendaraan']); ?></td>
                                    <td style="font-weight: 700;"><?= htmlspecialchars($row['pemilik']); ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['nama_area']); ?></strong>
                                        <?php if (!empty($row['nomor_slot'])): ?>
                                            <span class="slot-chip"><?= htmlspecialchars($row['nomor_slot']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space: nowrap; font-weight: 600; color: var(--gp-muted, #5c524a);"><?= date('d/m/Y H:i', strtotime($row['waktu_masuk'])); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--gp-muted, #5c524a); font-weight: 600; padding: 28px;">
                                    Belum ada kendaraan yang sedang parkir.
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