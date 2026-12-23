<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

cekAkses('admin');

$pesan_sukses = '';
$pesan_error  = '';

// TAMBAH TARIF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_tarif'])) {
    $jenis_kendaraan = strtolower(trim($_POST['jenis_kendaraan'] ?? ''));
    $tarif_per_jam   = max(0, (int)($_POST['tarif_per_jam'] ?? 0));

    if ($jenis_kendaraan === '' || $tarif_per_jam <= 0) {
        $pesan_error = 'Jenis kendaraan dan tarif per jam wajib diisi dengan benar.';
    } else {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT id_tarif FROM tb_tarif WHERE LOWER(jenis_kendaraan) = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_cek, "s", $jenis_kendaraan);
        mysqli_stmt_execute($stmt_cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek))) {
            $pesan_error = 'Tarif untuk jenis <strong>' . strtoupper(htmlspecialchars($jenis_kendaraan)) . '</strong> sudah ada. Gunakan tombol Edit untuk mengubah nominal.';
        } else {
            $stmt = mysqli_prepare($koneksi, "INSERT INTO tb_tarif (jenis_kendaraan, tarif_per_jam) VALUES (?, ?)");
            mysqli_stmt_bind_param($stmt, "si", $jenis_kendaraan, $tarif_per_jam);
            if (mysqli_stmt_execute($stmt)) {
                catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin menambahkan tarif {$jenis_kendaraan} sebesar Rp " . number_format($tarif_per_jam, 0, ',', '.'));
                $pesan_sukses = 'Tarif parkir baru berhasil ditambahkan.';
            } else {
                $pesan_error = 'Gagal menambahkan tarif: ' . mysqli_error($koneksi);
            }
        }
    }
}

// UPDATE TARIF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_tarif'])) {
    $id_tarif        = (int)($_POST['id_tarif'] ?? 0);
    $jenis_kendaraan = strtolower(trim($_POST['jenis_kendaraan'] ?? ''));
    $tarif_per_jam   = max(0, (int)($_POST['tarif_per_jam'] ?? 0));

    if ($id_tarif <= 0 || $jenis_kendaraan === '' || $tarif_per_jam <= 0) {
        $pesan_error = 'Data edit tarif tidak valid.';
    } else {
        $stmt_up = mysqli_prepare($koneksi, "UPDATE tb_tarif SET jenis_kendaraan = ?, tarif_per_jam = ? WHERE id_tarif = ?");
        mysqli_stmt_bind_param($stmt_up, "sii", $jenis_kendaraan, $tarif_per_jam, $id_tarif);
        if (mysqli_stmt_execute($stmt_up)) {
            catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin memperbarui tarif ID {$id_tarif} menjadi {$jenis_kendaraan}, Rp " . number_format($tarif_per_jam, 0, ',', '.') . ' per jam');
            header("Location: tarif.php?pesan=sukses_edit");
            exit;
        } else {
            $pesan_error = 'Gagal memperbarui tarif: ' . mysqli_error($koneksi);
        }
    }
}

// HAPUS TARIF
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    if ($id_hapus > 0) {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT jenis_kendaraan FROM tb_tarif WHERE id_tarif = ?");
        mysqli_stmt_bind_param($stmt_cek, "i", $id_hapus);
        mysqli_stmt_execute($stmt_cek);
        $tarif_dihapus = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek));
        $stmt_del = mysqli_prepare($koneksi, "DELETE FROM tb_tarif WHERE id_tarif = ?");
        mysqli_stmt_bind_param($stmt_del, "i", $id_hapus);
        if (mysqli_stmt_execute($stmt_del)) {
            if ($tarif_dihapus) {
                catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin menghapus tarif {$tarif_dihapus['jenis_kendaraan']} (ID {$id_hapus})");
            }
            header("Location: tarif.php?pesan=sukses_hapus");
            exit;
        } else {
            $pesan_error = 'Gagal menghapus tarif (mungkin masih digunakan pada transaksi aktif/riwayat).';
        }
    }
}

if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'sukses_edit')  $pesan_sukses = 'Tarif parkir berhasil diperbarui.';
    if ($_GET['pesan'] === 'sukses_hapus') $pesan_sukses = 'Tarif parkir berhasil dihapus.';
}

// DATA UNTUK FORM EDIT
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int)$_GET['edit'];
    $stmt_e = mysqli_prepare($koneksi, "SELECT * FROM tb_tarif WHERE id_tarif = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_e, "i", $id_edit);
    mysqli_stmt_execute($stmt_e);
    $data_edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_e));
}

// AMBIL SEMUA TARIF
$q_tarif    = mysqli_query($koneksi, "SELECT * FROM tb_tarif ORDER BY id_tarif ASC");
$tarif_list = [];
while ($row = mysqli_fetch_assoc($q_tarif)) {
    $tarif_list[] = $row;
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
    <title>Kelola Tarif Parkir — Grand Parking</title>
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

        /* KARTU HIGHLIGHT TARIF */
        .tarif-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .tarif-card {
            border: 3px solid #0f172a;
            border-radius: 14px;
            padding: 18px 20px;
            box-shadow: 5px 5px 0px #0f172a;
            transition: transform 0.14s ease, box-shadow 0.14s ease;
        }

        .tarif-card:hover {
            transform: translate(-3px, -3px);
            box-shadow: 8px 8px 0px #0f172a;
        }

        .tc-motor {
            background: #ccfbf1;
        }

        .tc-mobil {
            background: #ffedd5;
        }

        .tc-lainnya {
            background: #ecfccb;
        }

        .tarif-kind {
            font-size: 12px;
            font-weight: 900;
            text-transform: uppercase;
            color: #0f172a;
            letter-spacing: 0.5px;
        }

        .tarif-price {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 24px;
            font-weight: 900;
            color: #0f172a;
            margin-top: 6px;
        }

        .tarif-unit {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            margin-top: 2px;
        }

        /* LAYOUT 2 KOLOM */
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

        .jenis-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 10px;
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
                <h1>Kelola Tarif Parkir</h1>
                <p>Atur nominal tarif per jam untuk setiap jenis kendaraan yang masuk ke Grand Parking.</p>
            </div>
            <a href="index.php" class="btn btn-secondary">&larr; Dashboard &amp; Denah</a>
        </div>

        <?php if ($pesan_sukses !== ''): ?>
            <div class="alert alert-success">&#10003; <?= $pesan_sukses; ?></div>
        <?php endif; ?>

        <?php if ($pesan_error !== ''): ?>
            <div class="alert alert-danger">&#10005; <?= $pesan_error; ?></div>
        <?php endif; ?>

        <!-- HIGHLIGHT TARIF AKTIF -->
        <?php if (count($tarif_list) > 0): ?>
            <div class="tarif-grid">
                <?php foreach ($tarif_list as $tr):
                    $j = strtolower($tr['jenis_kendaraan']);
                    $tc_class = ($j === 'motor') ? 'tc-motor' : (($j === 'mobil') ? 'tc-mobil' : 'tc-lainnya');
                ?>
                    <div class="tarif-card <?= $tc_class; ?>">
                        <div class="tarif-kind"><?= htmlspecialchars(strtoupper($tr['jenis_kendaraan'])); ?></div>
                        <div class="tarif-price">Rp <?= number_format($tr['tarif_per_jam'], 0, ',', '.'); ?></div>
                        <div class="tarif-unit">per jam (Grace period 15 menit gratis)</div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="layout-split">
            <!-- KOLOM KIRI: FORM TAMBAH / EDIT -->
            <div class="card">
                <div class="card-title">
                    <?= $data_edit ? 'Edit Tarif <span class="edit-badge">Mode Edit</span>' : '+ Tambah Tarif Baru'; ?>
                </div>

                <form method="POST" action="tarif.php">
                    <?php if ($data_edit): ?>
                        <input type="hidden" name="id_tarif" value="<?= (int)$data_edit['id_tarif']; ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="jenis_kendaraan">Jenis Kendaraan</label>
                        <select id="jenis_kendaraan" name="jenis_kendaraan" class="form-control" required>
                            <option value="">-- Pilih Jenis --</option>
                            <option value="motor" <?= (strtolower($data_edit['jenis_kendaraan'] ?? '') === 'motor') ? 'selected' : ''; ?>>Motor</option>
                            <option value="mobil" <?= (strtolower($data_edit['jenis_kendaraan'] ?? '') === 'mobil') ? 'selected' : ''; ?>>Mobil</option>
                            <option value="lainnya" <?= (strtolower($data_edit['jenis_kendaraan'] ?? '') === 'lainnya') ? 'selected' : ''; ?>>Lainnya</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="tarif_per_jam">Tarif per Jam (Rp)</label>
                        <input type="number" id="tarif_per_jam" name="tarif_per_jam" class="form-control"
                            min="500" step="500" placeholder="Contoh: 2000" required
                            value="<?= htmlspecialchars($data_edit['tarif_per_jam'] ?? ''); ?>">
                    </div>

                    <div style="display: flex; gap: 8px; margin-top: 14px;">
                        <?php if ($data_edit): ?>
                            <button type="submit" name="edit_tarif" class="btn btn-primary" style="flex: 1;">Simpan Perubahan</button>
                            <a href="tarif.php" class="btn btn-secondary">Batal</a>
                        <?php else: ?>
                            <button type="submit" name="tambah_tarif" class="btn btn-primary" style="width: 100%;">+ Simpan Tarif Parkir</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- KOLOM KANAN: TABEL TARIF -->
            <div class="card">
                <div class="card-title">Daftar Tarif Parkir</div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Jenis Kendaraan</th>
                                <th>Tarif / Jam</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($tarif_list) > 0): ?>
                                <?php foreach ($tarif_list as $i => $tr): ?>
                                    <tr>
                                        <td style="font-weight: 800; color: #475569;"><?= $i + 1; ?></td>
                                        <td><?= renderBadgeJenis($tr['jenis_kendaraan']); ?></td>
                                        <td>
                                            <strong style="font-family: 'JetBrains Mono', ui-monospace, monospace; font-size: 14px; color: #0d9488;">
                                                Rp <?= number_format($tr['tarif_per_jam'], 0, ',', '.'); ?>
                                            </strong>
                                        </td>
                                        <td>
                                            <div class="aksi-group">
                                                <a href="tarif.php?edit=<?= (int)$tr['id_tarif']; ?>" class="btn btn-sm btn-secondary">Edit</a>
                                                <a href="tarif.php?hapus=<?= (int)$tr['id_tarif']; ?>" class="btn btn-sm btn-danger"
                                                    onclick="return confirm('Yakin ingin menghapus tarif <?= htmlspecialchars(addslashes($tr['jenis_kendaraan'])); ?>?')">
                                                    Hapus
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" style="text-align: center; color: #475569; font-weight: 600; padding: 32px;">
                                        Belum ada data tarif parkir.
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