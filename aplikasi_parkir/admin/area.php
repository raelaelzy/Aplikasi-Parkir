<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

cekAkses('admin');

$pesan_sukses = '';
$pesan_error  = '';

// TAMBAH AREA PARKIR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_area'])) {
    $nama_area = trim($_POST['nama_area'] ?? '');
    $kapasitas = max(1, (int)($_POST['kapasitas'] ?? 0));

    if ($nama_area === '' || $kapasitas <= 0) {
        $pesan_error = 'Nama area dan kapasitas wajib diisi dengan benar.';
    } else {
        $stmt = mysqli_prepare($koneksi, "INSERT INTO tb_area_parkir (nama_area, kapasitas, terisi) VALUES (?, ?, 0)");
        mysqli_stmt_bind_param($stmt, "si", $nama_area, $kapasitas);
        if (mysqli_stmt_execute($stmt)) {
            catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin menambahkan area parkir '{$nama_area}' dengan kapasitas {$kapasitas} slot");
            $pesan_sukses = 'Area parkir <strong>' . htmlspecialchars($nama_area) . '</strong> berhasil ditambahkan.';
        } else {
            $pesan_error = 'Gagal menambahkan area parkir: ' . mysqli_error($koneksi);
        }
    }
}

// UPDATE AREA PARKIR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_area'])) {
    $id_area   = (int)($_POST['id_area'] ?? 0);
    $nama_area = trim($_POST['nama_area'] ?? '');
    $kapasitas = max(1, (int)($_POST['kapasitas'] ?? 0));

    if ($id_area <= 0 || $nama_area === '' || $kapasitas <= 0) {
        $pesan_error = 'Data edit area tidak valid.';
    } else {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT terisi FROM tb_area_parkir WHERE id_area = ?");
        mysqli_stmt_bind_param($stmt_cek, "i", $id_area);
        mysqli_stmt_execute($stmt_cek);
        $cek = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek));

        if (!$cek) {
            $pesan_error = 'Area parkir tidak ditemukan.';
        } elseif ($kapasitas < (int)$cek['terisi']) {
            $pesan_error = 'Kapasitas tidak boleh lebih kecil dari jumlah kendaraan yang sedang terisi (' . (int)$cek['terisi'] . ').';
        } else {
            $stmt_up = mysqli_prepare($koneksi, "UPDATE tb_area_parkir SET nama_area = ?, kapasitas = ? WHERE id_area = ?");
            mysqli_stmt_bind_param($stmt_up, "sii", $nama_area, $kapasitas, $id_area);
            if (mysqli_stmt_execute($stmt_up)) {
                catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin memperbarui area parkir ID {$id_area} menjadi '{$nama_area}' (kapasitas {$kapasitas})");
                header("Location: area.php?pesan=sukses_edit");
                exit;
            } else {
                $pesan_error = 'Gagal memperbarui area parkir: ' . mysqli_error($koneksi);
            }
        }
    }
}

// HAPUS AREA PARKIR
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    if ($id_hapus > 0) {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT nama_area, terisi FROM tb_area_parkir WHERE id_area = ?");
        mysqli_stmt_bind_param($stmt_cek, "i", $id_hapus);
        mysqli_stmt_execute($stmt_cek);
        $cek = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek));

        if ($cek && (int)$cek['terisi'] > 0) {
            $pesan_error = 'Tidak bisa menghapus area yang masih ada kendaraan terparkir.';
        } else {
            $stmt_del = mysqli_prepare($koneksi, "DELETE FROM tb_area_parkir WHERE id_area = ?");
            mysqli_stmt_bind_param($stmt_del, "i", $id_hapus);
            if (mysqli_stmt_execute($stmt_del)) {
                catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin menghapus area parkir '{$cek['nama_area']}' (ID {$id_hapus})");
                header("Location: area.php?pesan=sukses_hapus");
                exit;
            } else {
                $pesan_error = 'Gagal menghapus area (mungkin masih terhubung dengan riwayat transaksi).';
            }
        }
    }
}

if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'sukses_edit')  $pesan_sukses = 'Data area parkir berhasil diperbarui.';
    if ($_GET['pesan'] === 'sukses_hapus') $pesan_sukses = 'Area parkir berhasil dihapus.';
}

// DATA UNTUK FORM EDIT
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int)$_GET['edit'];
    $stmt_e = mysqli_prepare($koneksi, "SELECT * FROM tb_area_parkir WHERE id_area = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_e, "i", $id_edit);
    mysqli_stmt_execute($stmt_e);
    $data_edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_e));
}

// AMBIL SEMUA AREA & STATISTIK
$q_area = mysqli_query($koneksi, "SELECT * FROM tb_area_parkir ORDER BY id_area ASC");
$area_list   = [];
$total_kap   = 0;
$total_isi   = 0;
while ($row = mysqli_fetch_assoc($q_area)) {
    $area_list[] = $row;
    $total_kap  += (int)$row['kapasitas'];
    $total_isi  += (int)$row['terisi'];
}
$total_sisa = max(0, $total_kap - $total_isi);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Area Parkir — Grand Parking</title>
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

        /* STAT RINGKAS */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 24px;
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

        /* LAYOUT 2 KOLOM: FORM & TABEL */
        .layout-split {
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 20px;
            align-items: start;
        }

        @media (max-width: 960px) {
            .layout-split {
                grid-template-columns: 1fr;
            }
        }

        /* PROGRESS BAR KETERISIAN */
        .prog-wrap {
            min-width: 120px;
        }

        .prog-track {
            width: 100%;
            height: 14px;
            background: #e2e8f0;
            border: 2px solid #0f172a;
            border-radius: 999px;
            overflow: hidden;
        }

        .prog-fill {
            height: 100%;
            border-right: 2px solid #0f172a;
            transition: width 0.3s ease;
        }

        .prog-lime {
            background: #a3e635;
        }

        .prog-orange {
            background: #fb923c;
        }

        .prog-rose {
            background: #f43f5e;
        }

        .prog-text {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 11px;
            font-weight: 800;
            color: #334155;
            margin-top: 4px;
        }

        .aksi-group {
            display: flex;
            gap: 6px;
            flex-wrap: nowrap;
        }

        .edit-badge {
            display: inline-block;
            padding: 2px 8px;
            background: #fde047;
            border: 2px solid #0f172a;
            border-radius: 6px;
            font-size: 10.5px;
            font-weight: 900;
            text-transform: uppercase;
            margin-left: 6px;
        }
    </style>
</head>

<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="page-heading">
            <div>
                <h1>Kelola Area Parkir</h1>
                <p>Atur zona parkir, kapasitas maksimal slot, dan pantau tingkat keterisian masing-masing area.</p>
            </div>
            <a href="index.php" class="btn btn-secondary">&larr; Dashboard &amp; Denah</a>
        </div>

        <?php if ($pesan_sukses !== ''): ?>
            <div class="alert alert-success">&#10003; <?= $pesan_sukses; ?></div>
        <?php endif; ?>

        <?php if ($pesan_error !== ''): ?>
            <div class="alert alert-danger">&#10005; <?= $pesan_error; ?></div>
        <?php endif; ?>

        <!-- STATISTIK RINGKAS -->
        <div class="stats-grid">
            <div class="stat-card sc-yellow">
                <div class="stat-label">Total Zona Area</div>
                <div class="stat-val"><?= count($area_list); ?></div>
            </div>
            <div class="stat-card sc-teal">
                <div class="stat-label">Total Kapasitas</div>
                <div class="stat-val"><?= $total_kap; ?></div>
            </div>
            <div class="stat-card sc-orange">
                <div class="stat-label">Slot Terisi</div>
                <div class="stat-val"><?= $total_isi; ?></div>
            </div>
            <div class="stat-card sc-lime">
                <div class="stat-label">Slot Tersedia</div>
                <div class="stat-val"><?= $total_sisa; ?></div>
            </div>
        </div>

        <div class="layout-split">
            <!-- KOLOM KIRI: FORM TAMBAH / EDIT -->
            <div class="card">
                <div class="card-title">
                    <?= $data_edit ? 'Edit Area Parkir <span class="edit-badge">Mode Edit</span>' : '+ Tambah Area Baru'; ?>
                </div>

                <form method="POST" action="area.php">
                    <?php if ($data_edit): ?>
                        <input type="hidden" name="id_area" value="<?= (int)$data_edit['id_area']; ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="nama_area">Nama Area</label>
                        <input type="text" id="nama_area" name="nama_area" class="form-control"
                            placeholder="Contoh: Area A - Motor" required
                            value="<?= htmlspecialchars($data_edit['nama_area'] ?? ''); ?>">
                        <small style="display:block; font-size:11px; font-weight:700; color:#475569; margin-top:4px;">
                            Gunakan kata <strong>Motor</strong>, <strong>Mobil</strong>, atau <strong>VIP</strong> agar filter jenis otomatis aktif.
                        </small>
                    </div>

                    <div class="form-group">
                        <label for="kapasitas">Kapasitas Slot</label>
                        <input type="number" id="kapasitas" name="kapasitas" class="form-control"
                            min="1" max="500" placeholder="Contoh: 20" required
                            value="<?= htmlspecialchars($data_edit['kapasitas'] ?? ''); ?>">
                    </div>

                    <div style="display: flex; gap: 8px; margin-top: 14px;">
                        <?php if ($data_edit): ?>
                            <button type="submit" name="edit_area" class="btn btn-primary" style="flex: 1;">Simpan Perubahan</button>
                            <a href="area.php" class="btn btn-secondary">Batal</a>
                        <?php else: ?>
                            <button type="submit" name="tambah_area" class="btn btn-primary" style="width: 100%;">+ Simpan Area Parkir</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- KOLOM KANAN: TABEL AREA PARKIR -->
            <div class="card">
                <div class="card-title">Daftar Area Parkir</div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Area</th>
                                <th>Kapasitas</th>
                                <th>Terisi / Sisa</th>
                                <th>Keterisian</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($area_list) > 0): ?>
                                <?php foreach ($area_list as $i => $ar):
                                    $kap   = max(1, (int)$ar['kapasitas']);
                                    $isi   = (int)$ar['terisi'];
                                    $sisa  = max(0, $kap - $isi);
                                    $persen = min(100, round(($isi / $kap) * 100));
                                    $bar_class = $persen >= 100 ? 'prog-rose' : ($persen >= 75 ? 'prog-orange' : 'prog-lime');
                                ?>
                                    <tr>
                                        <td style="font-weight: 800; color: #475569;"><?= $i + 1; ?></td>
                                        <td><strong style="font-size: 13.5px;"><?= htmlspecialchars($ar['nama_area']); ?></strong></td>
                                        <td><span class="badge badge-role-item"><?= (int)$ar['kapasitas']; ?> Slot</span></td>
                                        <td style="white-space: nowrap; font-weight: 800;">
                                            <span style="color: #c2410c;"><?= $isi; ?></span> /
                                            <span style="color: #15803d;"><?= $sisa; ?> kosong</span>
                                        </td>
                                        <td>
                                            <div class="prog-wrap">
                                                <div class="prog-track">
                                                    <div class="prog-fill <?= $bar_class; ?>" style="width: <?= $persen; ?>%;"></div>
                                                </div>
                                                <div class="prog-text"><?= $persen; ?>% terisi</div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="aksi-group">
                                                <a href="area.php?edit=<?= (int)$ar['id_area']; ?>" class="btn btn-sm btn-secondary">Edit</a>
                                                <a href="area.php?hapus=<?= (int)$ar['id_area']; ?>" class="btn btn-sm btn-danger"
                                                    onclick="return confirm('Yakin ingin menghapus area <?= htmlspecialchars(addslashes($ar['nama_area'])); ?>?')">
                                                    Hapus
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #475569; font-weight: 600; padding: 32px;">
                                        Belum ada data area parkir.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>

</html>