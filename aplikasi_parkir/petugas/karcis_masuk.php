<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
cekAkses('petugas');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare($koneksi, "
    SELECT t.*, k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik, a.nama_area, tr.tarif_per_jam
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    JOIN tb_tarif tr ON t.id_tarif = tr.id_tarif
    WHERE t.id_parkir = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$data) {
    header("Location: index.php");
    exit;
}

$kode_tiket = "PKR-" . str_pad((int)$data['id_parkir'], 6, '0', STR_PAD_LEFT);
$slot_tampil = !empty($data['nomor_slot']) ? $data['nomor_slot'] : 'AUTO';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['catat_cetak_karcis'])) {
    $ok = csrf_verify() && catatLog(
        $koneksi,
        (int)($_SESSION['id_user'] ?? 0),
        "Petugas mencetak karcis masuk {$kode_tiket} ({$data['plat_nomor']})"
    );
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['success' => $ok]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karcis Masuk <?= htmlspecialchars($kode_tiket); ?> — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .ticket-card {
            max-width: 400px;
            margin: 0 auto;
            background: #ffffff;
            border: 3.5px solid #0f172a;
            border-radius: 16px;
            padding: 22px;
            box-shadow: 9px 9px 0px #0f172a;
        }

        .ticket-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 14px;
            border-bottom: 3px dashed #0f172a;
        }

        .ticket-stamp {
            background: #a3e635;
            color: #0f172a;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            padding: 4px 10px;
            border: 2px solid #0f172a;
            border-radius: 7px;
            box-shadow: 2.5px 2.5px 0px #0f172a;
            transform: rotate(-3deg);
        }

        .ticket-plat-box {
            margin: 16px 0;
            text-align: center;
            background: #fef08a;
            border: 3px solid #0f172a;
            border-radius: 12px;
            padding: 12px;
            box-shadow: 4px 4px 0px #0f172a;
        }

        .ticket-plat-lbl {
            font-size: 10.5px;
            font-weight: 900;
            text-transform: uppercase;
            color: #334155;
        }

        .ticket-plat-val {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 26px;
            font-weight: 900;
            letter-spacing: 1px;
            margin-top: 2px;
        }

        .ticket-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            font-size: 13px;
            padding: 6px 0;
            border-bottom: 1.5px dotted #cbd5e1;
        }

        .ticket-row:last-of-type {
            border-bottom: 0;
        }

        .ticket-note {
            margin-top: 14px;
            padding: 10px 12px;
            background: #ecfeff;
            border: 2px solid #0f172a;
            border-radius: 9px;
            font-size: 11.5px;
            font-weight: 700;
            color: #0f172a;
        }

        .ticket-actions {
            display: flex;
            gap: 10px;
            margin-top: 18px;
        }

        @media print {
            body {
                background: #ffffff !important;
                background-image: none !important;
            }

            .container {
                padding: 0 !important;
            }

            .ticket-card {
                box-shadow: none !important;
                border-width: 2px !important;
            }

            .ticket-actions {
                display: none !important;
            }
        }
    </style>
</head>

<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="ticket-card">
            <div class="ticket-top">
                <div>
                    <div style="font-size:19px;font-weight:900;text-transform:uppercase;">Grand Parking</div>
                    <div style="font-family:'JetBrains Mono',monospace;font-size:12px;font-weight:800;color:#475569;">
                        <?= htmlspecialchars($kode_tiket); ?>
                    </div>
                </div>
                <span class="ticket-stamp">Tiket Masuk</span>
            </div>

            <div class="ticket-plat-box">
                <div class="ticket-plat-lbl">Plat Nomor Kendaraan</div>
                <div class="ticket-plat-val"><?= htmlspecialchars($data['plat_nomor']); ?></div>
            </div>

            <div class="ticket-row"><span>Jenis / Warna</span><strong><?= htmlspecialchars(ucfirst($data['jenis_kendaraan'])); ?> &bull; <?= htmlspecialchars($data['warna']); ?></strong></div>
            <div class="ticket-row"><span>Pemilik</span><strong><?= htmlspecialchars($data['pemilik']); ?></strong></div>
            <div class="ticket-row"><span>Area Parkir</span><strong><?= htmlspecialchars($data['nama_area']); ?></strong></div>
            <div class="ticket-row"><span>Nomor Slot</span><strong style="font-family:'JetBrains Mono',monospace;"><?= htmlspecialchars($slot_tampil); ?></strong></div>
            <div class="ticket-row"><span>Waktu Masuk</span><strong style="font-family:'JetBrains Mono',monospace;"><?= date('d/m/Y H:i', strtotime($data['waktu_masuk'])); ?></strong></div>
            <div class="ticket-row"><span>Tarif Dasar</span><strong>Rp <?= number_format((int)$data['tarif_per_jam'], 0, ',', '.'); ?> / jam</strong></div>

            <div class="ticket-note">
                Simpan karcis ini hingga proses keluar. Grace period 5  menit pertama bebas biaya.
            </div>

            <div class="ticket-actions">
                <button type="button" class="btn btn-primary" style="flex:1;" onclick="catatDanCetakKarcis()">Cetak Karcis</button>
                <a href="index.php" class="btn btn-secondary">Denah</a>
            </div>
        </div>
    </div>
<script>
    async function catatDanCetakKarcis() {
        try {
            const response = await fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    catat_cetak_karcis: '1',
                    csrf_token: '<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>'
                })
            });
            const hasil = await response.json();
            if (hasil.success) {
                window.print();
            } else {
                alert('Aktivitas cetak gagal dicatat. Karcis tidak dicetak.');
            }
        } catch (error) {
            alert('Gagal mencatat aktivitas cetak. Periksa koneksi lalu coba lagi.');
        }
    }
</script>
</body>

</html>