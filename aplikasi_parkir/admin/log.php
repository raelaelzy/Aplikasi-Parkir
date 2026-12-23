<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

cekAkses('admin');

$logs = mysqli_query($koneksi, "
    SELECT l.id_log, l.aktivitas, l.waktu_aktivitas, u.nama_lengkap, u.username, u.role 
    FROM tb_log_aktivitas l
    JOIN tb_user u ON l.id_user = u.id_user
    ORDER BY l.waktu_aktivitas DESC
    LIMIT 100
");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Aktivitas - Admin</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="map-header">
            <div>
                <h2 style="font-size: 20px; font-weight: 700;">Log Aktivitas Sistem</h2>
                <p style="font-size: 13px; color: #71717a;">Riwayat 100 aktivitas terbaru dari seluruh pengguna sistem</p>
            </div>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Role</th>
                            <th>Aktivitas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($logs) > 0): ?>
                            <?php $no = 1;
                            while ($row = mysqli_fetch_assoc($logs)): ?>
                                <tr>
                                    <td><?= $no++; ?></td>
                                    <td style="white-space: nowrap;"><?= date('d/m/Y H:i:s', strtotime($row['waktu_aktivitas'])); ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['nama_lengkap']); ?></strong>
                                        <div style="font-size: 11px; color: #71717a;">@<?= htmlspecialchars($row['username']); ?></div>
                                    </td>
                                    <td><span class="badge badge-role-item"><?= htmlspecialchars($row['role']); ?></span></td>
                                    <td><?= htmlspecialchars($row['aktivitas']); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: #71717a; padding: 24px;">
                                    Belum ada aktivitas yang tercatat.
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