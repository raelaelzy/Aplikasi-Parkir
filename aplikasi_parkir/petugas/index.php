<?php
// Memulai sesi, memuat koneksi DB, dan membatasi akses petugas dengan idle timeout 5 menit (300 detik).
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
cekAkses('petugas', 300);

$pesan_sukses = '';
if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'sukses_masuk') $pesan_sukses = 'Kendaraan masuk berhasil dicatat dan slot sudah diperbarui.';
    if ($_GET['pesan'] === 'sukses_bayar') $pesan_sukses = 'Pembayaran parkir selesai dan slot sudah dikosongkan.';
}

// Filter pencarian plat / tiket di bagian denah & riwayat transaksi.
$cari_plat = strtoupper(trim((string)($_GET['plat'] ?? '')));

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

// Merender ikon SVG kendaraan pada bay/slot yang terisi (solid, tanpa gradasi).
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

// Merender badge jenis kendaraan pada tabel riwayat.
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

// Statistik kapasitas & keterisian area parkir.
$q_kapasitas = mysqli_query($koneksi, "SELECT COALESCE(SUM(kapasitas), 0) AS total_kap, COALESCE(SUM(terisi), 0) AS total_terisi FROM tb_area_parkir");
$stat_area   = mysqli_fetch_assoc($q_kapasitas) ?: ['total_kap' => 0, 'total_terisi' => 0];
$total_kap   = (int)$stat_area['total_kap'];
$total_isi   = (int)$stat_area['total_terisi'];
$total_sisa  = max(0, $total_kap - $total_isi);

// Daftar area parkir untuk denah live.
$query_area = mysqli_query($koneksi, "SELECT * FROM tb_area_parkir ORDER BY id_area ASC");
$area_list  = [];
while ($a = mysqli_fetch_assoc($query_area)) {
    $area_list[] = $a;
}

// Pagination & filter riwayat transaksi (bisa cari plat nomor).
$riwayat_all = (isset($_GET['riwayat']) && $_GET['riwayat'] === 'semua');
$per_page    = 15;
$page        = max(1, (int)($_GET['hal'] ?? 1));

$where_rw = '';
$params_rw = [];
$types_rw  = '';
if ($cari_plat !== '') {
    $where_rw = " WHERE UPPER(k.plat_nomor) LIKE ? ";
    $params_rw[] = '%' . $cari_plat . '%';
    $types_rw = 's';
}

$sql_cnt = "
    SELECT COUNT(*) AS total
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    {$where_rw}
";
$stmt_cnt = mysqli_prepare($koneksi, $sql_cnt);
if ($types_rw !== '') {
    mysqli_stmt_bind_param($stmt_cnt, $types_rw, ...$params_rw);
}
mysqli_stmt_execute($stmt_cnt);
$total_rw  = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cnt))['total'] ?? 0);
$total_hal = max(1, (int)ceil($total_rw / $per_page));
if ($page > $total_hal) $page = $total_hal;
$offset = ($page - 1) * $per_page;

$sql_rw = "
    SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, t.waktu_keluar, t.biaya_total, t.status,
           k.plat_nomor, k.jenis_kendaraan, a.nama_area
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    {$where_rw}
    ORDER BY t.id_parkir DESC
";
if (!$riwayat_all) {
    $sql_rw .= " LIMIT {$per_page} OFFSET {$offset}";
}

$stmt_rw = mysqli_prepare($koneksi, $sql_rw);
if ($types_rw !== '') {
    mysqli_stmt_bind_param($stmt_rw, $types_rw, ...$params_rw);
}
mysqli_stmt_execute($stmt_rw);
$q_riwayat = mysqli_stmt_get_result($stmt_rw);
$riwayat_list = [];
while ($rw = mysqli_fetch_assoc($q_riwayat)) {
    $riwayat_list[] = $rw;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Denah Parkir Petugas — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/denah.css">
    <style>
        .hero-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            background: var(--gp-primary, #d95d1a);
            color: #ffffff;
            border: 2.5px solid var(--gp-ink, #181412);
            border-radius: 14px;
            padding: 20px 24px;
            box-shadow: 5px 5px 0px var(--gp-ink, #181412);
            margin-bottom: 20px;
        }

        .hero-strip h1 {
            font-size: 23px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -0.4px;
        }

        .hero-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }

        @media (max-width: 720px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }

        .stat-card {
            border: 2.5px solid var(--gp-ink, #181412);
            border-radius: 14px;
            padding: 16px 18px;
            background: var(--gp-surface, #ffffff);
            box-shadow: 5px 5px 0px var(--gp-ink, #181412);
        }

        .stat-label {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--gp-muted, #5c524a);
        }

        .stat-value {
            font-family: "JetBrains Mono", monospace;
            font-size: 26px;
            font-weight: 900;
            color: var(--gp-ink, #181412);
            margin-top: 4px;
        }

        .area-tag {
            display: inline-block;
            padding: 2px 9px;
            font-size: 10.5px;
            font-weight: 900;
            text-transform: uppercase;
            background: #fef08a;
            border: 1.5px solid var(--gp-ink, #181412);
            border-radius: 6px;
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

        .bay-link {
            text-decoration: none;
            color: inherit;
            cursor: pointer;
        }

        .bay-actions {
            display: flex;
            gap: 4px;
            margin-top: 4px;
            width: 100%;
            justify-content: center;
        }

        .bay-mini-btn {
            font-size: 9.5px;
            font-weight: 900;
            text-transform: uppercase;
            text-decoration: none;
            padding: 2px 6px;
            border: 1.5px solid var(--gp-ink, #181412);
            border-radius: 4px;
            background: #ffffff;
            color: var(--gp-ink, #181412);
            line-height: 1.2;
        }

        .bay-mini-btn.bayar {
            background: var(--gp-primary, #d95d1a);
            color: #ffffff;
        }

        .plat-badge {
            display: inline-block;
            font-family: "JetBrains Mono", monospace;
            font-weight: 800;
            background: #fef08a;
            color: var(--gp-ink, #181412);
            border: 2px solid var(--gp-ink, #181412);
            padding: 3px 9px;
            border-radius: 6px;
            font-size: 12px;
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
        }

        .jenis-motor {
            background: #d8f3e8;
            color: #104e3d;
        }

        .jenis-mobil {
            background: #ede6fa;
            color: #521cb0;
        }

        .jenis-lain {
            background: #fde8d7;
            color: #9a3412;
        }

        .cek-bar {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }
    </style>
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="hero-strip">
            <div>
                <h1>Denah Parkir &amp; Cek Kendaraan</h1>
                <p style="font-size:13px;font-weight:700;color:#fff7ed;margin-top:3px;">
                    Klik slot kosong untuk input masuk, cek plat aktif di denah, atau proses pembayaran slot terisi.
                </p>
            </div>
            <div class="hero-actions">
                <a href="masuk.php" class="btn btn-secondary">+ Input Masuk</a>
                <a href="pembayaran.php" class="btn btn-primary">Pembayaran</a>
            </div>
        </div>

        <?php if ($pesan_sukses !== ''): ?>
            <div class="alert alert-success">&#10003; <?= htmlspecialchars($pesan_sukses); ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total Kapasitas</div>
                <div class="stat-value"><?= $total_kap; ?> Slot</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Slot Kosong</div>
                <div class="stat-value"><?= $total_sisa; ?> Slot</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Sedang Terisi</div>
                <div class="stat-value"><?= $total_isi; ?> Slot</div>
            </div>
        </div>

        <div class="card" style="margin-bottom:18px;padding:14px 18px;">
            <form method="GET" class="cek-bar">
                <label for="plat" style="font-size:12px;font-weight:900;text-transform:uppercase;">Cek Plat Aktif:</label>
                <input type="text" id="plat" name="plat" class="form-control"
                    style="max-width:240px;font-family:'JetBrains Mono',monospace;text-transform:uppercase;"
                    placeholder="Contoh: D 1234 ABC" value="<?= htmlspecialchars($cari_plat); ?>">
                <button type="submit" class="btn btn-sm btn-primary">Cari Plat</button>
                <?php if ($cari_plat !== ''): ?>
                    <a href="index.php" class="btn btn-sm btn-secondary">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($cari_plat !== ''): ?>
            <div class="alert alert-success" id="plat-match-bar" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                <span id="plat-match-text">Mencari plat <strong><?= htmlspecialchars($cari_plat); ?></strong> di denah...</span>
                <div style="display:flex;gap:8px;align-items:center;">
                    <button type="button" class="btn btn-sm btn-secondary" id="btn-next-match" style="display:none;">Hasil Berikutnya &rarr;</button>
                    <a href="index.php" class="btn btn-sm btn-primary">Reset</a>
                </div>
            </div>
        <?php endif; ?>

        <div class="map-header">
            <div>
                <h2 style="font-size:20px;font-weight:900;text-transform:uppercase;">Denah Lapangan Parkir (Live)</h2>
                <p style="font-size:13px;font-weight:600;color:#5c524a;">Kendaraan tanpa nomor slot otomatis ditampilkan pada slot kosong pertama.</p>
            </div>
            <div class="legend">
                <div class="legend-item"><span class="dot dot-kosong"></span> Slot Kosong</div>
                <div class="legend-item"><span class="dot dot-terisi"></span> Terisi</div>
            </div>
        </div>

        <?php $match_idx = 0; ?>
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
                SELECT t.id_parkir, t.nomor_slot, k.plat_nomor, k.jenis_kendaraan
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
                            $is_match   = ($is_terisi && $cari_plat !== '' && stripos((string)$data_slot['plat_nomor'], $cari_plat) !== false);
                            $match_attr = '';
                            if ($is_match) {
                                $match_attr = ' id="slot-match-' . $match_idx . '" data-match-plat="1"';
                                $match_idx++;
                            }
                        ?>
                            <?php if ($is_terisi): ?>
                                <div class="bay terisi <?= $is_match ? 'match-plat' : ''; ?>" <?= $match_attr; ?>>
                                    <span class="bay-code"><?= htmlspecialchars($nomor_slot); ?></span>
                                    <?= renderIkonKendaraan($data_slot['jenis_kendaraan']); ?>
                                    <span class="bay-plat"><?= htmlspecialchars($data_slot['plat_nomor']); ?></span>
                                    <div class="bay-actions">
                                        <a href="bayar.php?id=<?= (int)$data_slot['id_parkir']; ?>" class="bay-mini-btn bayar">Bayar</a>
                                        <a href="karcis_masuk.php?id=<?= (int)$data_slot['id_parkir']; ?>" class="bay-mini-btn">Karcis</a>
                                    </div>
                                </div>
                            <?php else: ?>
                                <a href="masuk.php?area=<?= $id_area; ?>&amp;slot=<?= urlencode($nomor_slot); ?>" class="bay kosong bay-link">
                                    <span class="bay-code"><?= htmlspecialchars($nomor_slot); ?></span>
                                    <span class="bay-status">KOSONG</span>
                                    <span style="font-size:9.5px;font-weight:800;color:#d95d1a;">+ Masuk</span>
                                </a>
                            <?php endif; ?>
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
                                $is_match   = ($is_terisi && $cari_plat !== '' && stripos((string)$data_slot['plat_nomor'], $cari_plat) !== false);
                                $match_attr = '';
                                if ($is_match) {
                                    $match_attr = ' id="slot-match-' . $match_idx . '" data-match-plat="1"';
                                    $match_idx++;
                                }
                            ?>
                                <?php if ($is_terisi): ?>
                                    <div class="bay terisi <?= $is_match ? 'match-plat' : ''; ?>" <?= $match_attr; ?>>
                                        <div class="bay-actions" style="margin-top:0;margin-bottom:4px;">
                                            <a href="bayar.php?id=<?= (int)$data_slot['id_parkir']; ?>" class="bay-mini-btn bayar">Bayar</a>
                                            <a href="karcis_masuk.php?id=<?= (int)$data_slot['id_parkir']; ?>" class="bay-mini-btn">Karcis</a>
                                        </div>
                                        <span class="bay-plat"><?= htmlspecialchars($data_slot['plat_nomor']); ?></span>
                                        <?= renderIkonKendaraan($data_slot['jenis_kendaraan']); ?>
                                        <span class="bay-code"><?= htmlspecialchars($nomor_slot); ?></span>
                                    </div>
                                <?php else: ?>
                                    <a href="masuk.php?area=<?= $id_area; ?>&amp;slot=<?= urlencode($nomor_slot); ?>" class="bay kosong bay-link">
                                        <span style="font-size:9.5px;font-weight:800;color:#d95d1a;">+ Masuk</span>
                                        <span class="bay-status">KOSONG</span>
                                        <span class="bay-code"><?= htmlspecialchars($nomor_slot); ?></span>
                                    </a>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="card" id="riwayat-section" style="margin-top:26px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                <div class="card-title" style="margin-bottom:0;">
                    Riwayat Transaksi (<?= $riwayat_all ? 'Semua ' . $total_rw : count($riwayat_list) . ' dari ' . $total_rw; ?> Data)
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <?php $q_plat_param = $cari_plat !== '' ? '&plat=' . urlencode($cari_plat) : ''; ?>
                    <?php if ($riwayat_all): ?>
                        <a href="index.php?<?= ltrim($q_plat_param, '&'); ?>#riwayat-section" class="btn btn-sm btn-secondary">Tampilkan Per 15</a>
                    <?php else: ?>
                        <a href="index.php?riwayat=semua<?= $q_plat_param; ?>#riwayat-section" class="btn btn-sm btn-secondary">Tampilkan Semua</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Tiket</th>
                            <th>Plat Nomor</th>
                            <th>Jenis</th>
                            <th>Area &amp; Slot</th>
                            <th>Masuk</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($riwayat_list) > 0): ?>
                            <?php foreach ($riwayat_list as $rw):
                                $kode = 'PKR-' . str_pad((int)$rw['id_parkir'], 6, '0', STR_PAD_LEFT);
                                $is_masuk = ($rw['status'] === 'masuk');
                            ?>
                                <tr>
                                    <td style="font-family:'JetBrains Mono',monospace;font-weight:800;"><?= htmlspecialchars($kode); ?></td>
                                    <td><span class="plat-badge"><?= htmlspecialchars($rw['plat_nomor']); ?></span></td>
                                    <td><?= renderBadgeJenis($rw['jenis_kendaraan']); ?></td>
                                    <td style="font-weight:700;">
                                        <?= htmlspecialchars($rw['nama_area']); ?>
                                        <?= !empty($rw['nomor_slot']) ? '(' . htmlspecialchars($rw['nomor_slot']) . ')' : ''; ?>
                                    </td>
                                    <td style="white-space:nowrap;"><?= date('d/m H:i', strtotime($rw['waktu_masuk'])); ?></td>
                                    <td style="font-family:'JetBrains Mono',monospace;font-weight:800;white-space:nowrap;">
                                        <?= $is_masuk ? '<span style="color:#64748b;">-</span>' : 'Rp ' . number_format((int)$rw['biaya_total'], 0, ',', '.'); ?>
                                    </td>
                                    <td>
                                        <span class="badge" style="background:<?= $is_masuk ? '#d8f3e8' : '#ede6fa'; ?>;text-transform:uppercase;">
                                            <?= $is_masuk ? 'Masuk' : 'Lunas'; ?>
                                        </span>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <?php if ($is_masuk): ?>
                                            <a href="bayar.php?id=<?= (int)$rw['id_parkir']; ?>" class="btn btn-sm btn-primary">Bayar</a>
                                            <a href="karcis_masuk.php?id=<?= (int)$rw['id_parkir']; ?>" class="btn btn-sm btn-secondary">Karcis</a>
                                        <?php else: ?>
                                            <a href="struk.php?id=<?= (int)$rw['id_parkir']; ?>" class="btn btn-sm btn-secondary">Struk</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align:center;color:#64748b;padding:24px;">Belum ada riwayat transaksi.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!$riwayat_all && $total_hal > 1): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:16px;padding-top:14px;border-top:2px dashed rgba(24,20,18,0.2);">
                    <div style="font-size:12.5px;font-weight:700;color:#5c524a;">
                        Halaman <strong><?= $page; ?></strong> dari <strong><?= $total_hal; ?></strong> (<?= $total_rw; ?> transaksi)
                    </div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <?php if ($page > 1): ?>
                            <a href="?hal=<?= $page - 1; ?><?= $q_plat_param; ?>#riwayat-section" class="btn btn-sm btn-secondary">&larr; Sebelumnya</a>
                        <?php endif; ?>

                        <?php
                        $start_p = max(1, $page - 2);
                        $end_p   = min($total_hal, $page + 2);
                        for ($p = $start_p; $p <= $end_p; $p++):
                        ?>
                            <a href="?hal=<?= $p; ?><?= $q_plat_param; ?>#riwayat-section"
                                class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary'; ?>">
                                <?= $p; ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $total_hal): ?>
                            <a href="?hal=<?= $page + 1; ?><?= $q_plat_param; ?>#riwayat-section" class="btn btn-sm btn-secondary">Berikutnya &rarr;</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($cari_plat !== ''): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const matches = Array.from(document.querySelectorAll('.bay.match-plat'));
                const textEl = document.getElementById('plat-match-text');
                const nextBtn = document.getElementById('btn-next-match');

                if (!matches.length) {
                    if (textEl) {
                        textEl.innerHTML = 'Plat <strong><?= htmlspecialchars($cari_plat, ENT_QUOTES); ?></strong> tidak ditemukan di slot aktif denah (cek tabel riwayat di bawah).';
                    }
                    return;
                }

                let current = 0;
                const focusMatch = (idx, smooth = true) => {
                    current = ((idx % matches.length) + matches.length) % matches.length;
                    const target = matches[current];
                    target.scrollIntoView({
                        behavior: smooth ? 'smooth' : 'auto',
                        block: 'center',
                        inline: 'nearest'
                    });
                    if (textEl) {
                        textEl.innerHTML = `Ditemukan <strong>${matches.length}</strong> slot cocok untuk plat <strong><?= htmlspecialchars($cari_plat, ENT_QUOTES); ?></strong> (menampilkan #${current + 1}).`;
                    }
                };

                focusMatch(0, true);

                if (matches.length > 1 && nextBtn) {
                    nextBtn.style.display = 'inline-flex';
                    nextBtn.addEventListener('click', () => focusMatch(current + 1, true));
                }
            });
        </script>
    <?php endif; ?>

</body>

</html>