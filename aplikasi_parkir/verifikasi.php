<?php
require_once 'config/koneksi.php';

/** @var mysqli $koneksi */

$id_parkir = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$data = null;

if ($id_parkir > 0) {
    $stmt = mysqli_prepare($koneksi, "
        SELECT t.id_parkir, t.waktu_masuk, t.waktu_keluar, t.durasi_jam, t.biaya_total, t.status,
               k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik,
               a.nama_area,
               tr.tarif_per_jam,
               u.nama_lengkap AS nama_petugas
        FROM tb_transaksi t
        JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
        JOIN tb_area_parkir a ON t.id_area = a.id_area
        JOIN tb_tarif tr ON t.id_tarif = tr.id_tarif
        JOIN tb_user u ON t.id_user = u.id_user
        WHERE t.id_parkir = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "i", $id_parkir);
    mysqli_stmt_execute($stmt);
    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$kode_tiket = $data ? "PKR-" . str_pad($data['id_parkir'], 6, '0', STR_PAD_LEFT) : '';
$is_keluar  = $data && $data['status'] === 'keluar';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Tiket — Grand Parking</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --bg: #f4f9f7;
            --surface: #ffffff;
            --primary: #0d9488;
            --orange: #fb923c;
            --lime: #a3e635;
            --rose: #f43f5e;
            --ink: #0f172a;
            --muted: #475569;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background-color: var(--bg);
            background-image:
                radial-gradient(#99f6e4 1.6px, transparent 1.6px),
                linear-gradient(to right, rgba(15, 23, 42, 0.03) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(15, 23, 42, 0.03) 1px, transparent 1px);
            background-size: 28px 28px, 56px 56px, 56px 56px;
            color: var(--ink);
            font-family: "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        .verify-card {
            width: 100%;
            max-width: 390px;
            background: var(--surface);
            border: 2.5px solid var(--ink);
            border-radius: 16px;
            padding: 26px 24px;
            box-shadow: 6px 6px 0px var(--ink);
        }

        .brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 18px;
        }

        .logo {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: var(--orange);
            color: var(--ink);
            border: 2px solid var(--ink);
            box-shadow: 2px 2px 0px var(--ink);
            display: grid;
            place-items: center;
            font-weight: 900;
            font-size: 13px;
            transform: rotate(-4deg);
        }

        .brand-text {
            font-size: 15px;
            font-weight: 900;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            color: var(--ink);
        }

        .status-badge {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 12.5px;
            font-weight: 900;
            text-transform: uppercase;
            border: 2px solid var(--ink);
            box-shadow: 3px 3px 0px var(--ink);
            margin-bottom: 18px;
        }

        .status-lunas {
            background: var(--lime);
            color: var(--ink);
        }

        .status-aktif {
            background: var(--orange);
            color: var(--ink);
        }

        .status-invalid {
            background: var(--rose);
            color: #ffffff;
        }

        .plate-box {
            text-align: center;
            padding: 14px;
            background: #f0fdfa;
            border: 2px dashed var(--ink);
            border-radius: 12px;
            margin-bottom: 18px;
        }

        .plate-box small {
            display: block;
            font-size: 11px;
            font-weight: 800;
            color: var(--muted);
            margin-bottom: 4px;
            letter-spacing: 0.6px;
        }

        .plate-box strong {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 25px;
            font-weight: 900;
            letter-spacing: 1.5px;
            color: var(--ink);
        }

        .rows {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding-bottom: 16px;
            border-bottom: 2px dashed #94a3b8;
        }

        .row {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            gap: 12px;
        }

        .row span {
            color: var(--muted);
            font-weight: 600;
        }

        .row strong {
            color: var(--ink);
            font-weight: 800;
            text-align: right;
            text-transform: capitalize;
        }

        .total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            padding: 13px 16px;
            background: var(--primary);
            color: #ffffff;
            border: 2px solid var(--ink);
            border-radius: 12px;
            box-shadow: 3px 3px 0px var(--ink);
        }

        .total span {
            font-size: 12.5px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .total strong {
            font-size: 20px;
            font-weight: 900;
        }

        .btn-back {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 40px;
            margin-top: 14px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
            color: var(--ink);
            background: #ffffff;
            border: 2px solid var(--ink);
            border-radius: 10px;
            box-shadow: 2px 2px 0px var(--ink);
        }

        .btn-back:hover {
            background: #f0fdfa;
        }

        .foot {
            margin-top: 14px;
            text-align: center;
            font-size: 11px;
            font-weight: 600;
            color: var(--muted);
            line-height: 1.5;
        }
    </style>
</head>

<body>
    <div class="verify-card">
        <div class="brand">
            <div class="logo">GP</div>
            <div class="brand-text">Grand Parking &bull; E-Struk</div>
        </div>

        <?php if ($data): ?>
            <div class="status-badge <?= $is_keluar ? 'status-lunas' : 'status-aktif'; ?>">
                <?= $is_keluar ? '&#10003; TIKET VALID &amp; LUNAS' : '&#9679; KENDARAAN SEDANG PARKIR'; ?>
            </div>

            <div class="plate-box">
                <small><?= htmlspecialchars($kode_tiket); ?></small>
                <strong><?= htmlspecialchars($data['plat_nomor']); ?></strong>
            </div>

            <div class="rows">
                <div class="row">
                    <span>Jenis / Warna</span>
                    <strong><?= htmlspecialchars($data['jenis_kendaraan']); ?> &bull; <?= htmlspecialchars($data['warna']); ?></strong>
                </div>
                <div class="row">
                    <span>Pemilik</span>
                    <strong><?= htmlspecialchars($data['pemilik']); ?></strong>
                </div>
                <div class="row">
                    <span>Area Parkir</span>
                    <strong><?= htmlspecialchars($data['nama_area']); ?></strong>
                </div>
                <div class="row">
                    <span>Waktu Masuk</span>
                    <strong><?= date('d/m/Y H:i', strtotime($data['waktu_masuk'])); ?></strong>
                </div>
                <div class="row">
                    <span>Waktu Keluar</span>
                    <strong><?= $data['waktu_keluar'] ? date('d/m/Y H:i', strtotime($data['waktu_keluar'])) : '-'; ?></strong>
                </div>
                <div class="row">
                    <span>Durasi</span>
                    <strong><?= $is_keluar ? (int)$data['durasi_jam'] . ' Jam' : 'Berjalan'; ?></strong>
                </div>
                <div class="row">
                    <span>Petugas</span>
                    <strong><?= htmlspecialchars($data['nama_petugas']); ?></strong>
                </div>
            </div>

            <div class="total">
                <span><?= $is_keluar ? 'Total Biaya' : 'Tarif / Jam'; ?></span>
                <strong>
                    <?= $is_keluar
                        ? 'Rp ' . number_format($data['biaya_total'], 0, ',', '.')
                        : 'Rp ' . number_format($data['tarif_per_jam'], 0, ',', '.'); ?>
                </strong>
            </div>

            <a href="cek_parkir.php?plat=<?= urlencode($data['plat_nomor']); ?>" class="btn-back">
                Cek Status dengan Plat Nomor
            </a>

            <div class="foot">
                Diverifikasi otomatis dari sistem Grand Parking.<br>
                <?= date('d/m/Y H:i'); ?> WIB
            </div>
        <?php else: ?>
            <div class="status-badge status-invalid">
                &#10005; TIKET TIDAK DITEMUKAN
            </div>
            <p class="foot">
                Kode tiket tidak terdaftar di sistem atau link tidak valid.
            </p>
            <a href="cek_parkir.php" class="btn-back">Kembali ke Cek Parkir</a>
        <?php endif; ?>
    </div>
</body>

</html>