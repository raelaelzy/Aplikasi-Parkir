<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
cekAkses('petugas');

$id_parkir = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id_parkir <= 0) {
    header('Location: pembayaran.php');
    exit;
}

$has_metode = false;
$chk_metode = mysqli_query($koneksi, "SHOW COLUMNS FROM tb_transaksi LIKE 'metode_bayar'");
if ($chk_metode && mysqli_num_rows($chk_metode) > 0) {
    $has_metode = true;
}

$has_detail = false;
$chk_detail = mysqli_query($koneksi, "SHOW COLUMNS FROM tb_transaksi LIKE 'detail_bayar'");
if ($chk_detail && mysqli_num_rows($chk_detail) > 0) {
    $has_detail = true;
}

$select_metode = $has_metode ? 't.metode_bayar' : "'tunai' AS metode_bayar";
$select_detail = $has_detail ? 't.detail_bayar' : 'NULL AS detail_bayar';

$stmt = mysqli_prepare($koneksi, "
    SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, t.waktu_keluar,
           t.durasi_jam, t.biaya_total, {$select_metode}, {$select_detail}, t.status,
           k.plat_nomor, k.jenis_kendaraan, k.pemilik,
           a.nama_area, tr.tarif_per_jam
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    JOIN tb_tarif tr ON t.id_tarif = tr.id_tarif
    WHERE t.id_parkir = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, 'i', $id_parkir);
mysqli_stmt_execute($stmt);
$trx = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$trx) {
    header('Location: pembayaran.php');
    exit;
}

$raw_metode  = strtolower(trim((string)($trx['metode_bayar'] ?? '')));
$norm_metode = str_replace(['-', ' ', '/'], '_', $raw_metode);

$label_metode_map = [
    'tunai'             => 'Tunai',
    'qris'              => 'QRIS',
    'debit'             => 'Debit',
    'transfer'          => 'Transfer Bank',
    'ewallet'           => 'E-Wallet',
    'ewallet_dana'      => 'E-Wallet • DANA',
    'ewallet_ovo'       => 'E-Wallet • OVO',
    'ewallet_gopay'     => 'E-Wallet • GoPay',
    'ewallet_shopeepay' => 'E-Wallet • ShopeePay',
    'ewallet_linkaja'   => 'E-Wallet • LinkAja',
    'bank_bca'          => 'Bank • BCA',
    'bank_bri'          => 'Bank • BRI',
    'bank_mandiri'      => 'Bank • Mandiri',
    'bank_bni'          => 'Bank • BNI',
    'bank_bsi'          => 'Bank • BSI',
];

$kode_tiket = "PKR-" . str_pad((int)$trx['id_parkir'], 6, '0', STR_PAD_LEFT);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['catat_cetak_struk'])) {
    $ok = csrf_verify() && catatLog(
        $koneksi,
        (int)($_SESSION['id_user'] ?? 0),
        "Petugas mencetak struk pembayaran {$kode_tiket} ({$trx['plat_nomor']})"
    );
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['success' => $ok]);
    exit;
}

$label_metode = $label_metode_map[$norm_metode] ?? ($raw_metode !== '' ? strtoupper(str_replace('_', ' ', $raw_metode)) : 'Belum Dipilih');

$pill_class = 'tunai';
if ($norm_metode === 'qris') {
    $pill_class = 'qris';
} elseif (str_starts_with($norm_metode, 'ewallet')) {
    $pill_class = 'ewallet';
} elseif (str_starts_with($norm_metode, 'bank') || $norm_metode === 'debit' || $norm_metode === 'transfer') {
    $pill_class = 'bank';
}

$detail_bayar = trim((string)($trx['detail_bayar'] ?? ''));
$kode_tiket   = 'PKR-' . str_pad((int)$trx['id_parkir'], 6, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Parkir <?= htmlspecialchars($kode_tiket); ?> — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .struk-wrap {
            max-width: 460px;
            margin: 0 auto;
        }

        .struk-card {
            background: rgba(255, 255, 255, 0.84);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 3px solid #0b1324;
            border-radius: 18px;
            padding: 24px 22px;
            box-shadow: 8px 8px 0px #0b1324;
        }

        .struk-head {
            text-align: center;
            padding-bottom: 14px;
            border-bottom: 2px dashed rgba(11, 19, 36, 0.35);
            margin-bottom: 14px;
        }

        .struk-brand {
            font-size: 20px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -0.3px;
        }

        .struk-kode {
            display: inline-block;
            margin-top: 6px;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 12px;
            font-weight: 900;
            background: #cffafe;
            border: 2px solid #0b1324;
            border-radius: 7px;
            padding: 2px 10px;
        }

        .struk-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 7px 0;
            font-size: 13px;
            border-bottom: 1px dashed rgba(11, 19, 36, 0.16);
        }

        .struk-row span {
            color: #475569;
            font-weight: 700;
        }

        .struk-row strong {
            color: #0b1324;
            font-weight: 900;
            text-align: right;
        }

        .struk-row.no-border {
            border-bottom: 0;
            padding-bottom: 2px;
        }

        .struk-detail-sub {
            margin: 2px 0 10px;
            padding: 8px 12px;
            border-radius: 10px;
            border: 1.5px solid rgba(11, 19, 36, 0.35);
            background: rgba(241, 245, 249, 0.85);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            font-size: 12px;
        }

        .struk-detail-sub span {
            color: #475569;
            font-weight: 700;
        }

        .struk-detail-sub code {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-weight: 800;
            color: #0b1324;
            word-break: break-all;
            text-align: right;
        }

        .metode-pill {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 999px;
            border: 2px solid #0b1324;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            background: #bef264;
            color: #0b1324;
        }

        .metode-pill.qris {
            background: #cffafe;
        }

        .metode-pill.ewallet {
            background: #fef08a;
        }

        .metode-pill.bank {
            background: #dbeafe;
        }

        .struk-total {
            margin-top: 14px;
            padding: 14px 16px;
            border: 2.5px solid #0b1324;
            border-radius: 12px;
            background: rgba(219, 234, 254, 0.85);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .struk-total strong {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 22px;
            font-weight: 900;
        }

        .struk-actions {
            display: flex;
            gap: 10px;
            margin-top: 18px;
            flex-wrap: wrap;
        }

        @media print {
            body {
                background: #ffffff !important;
                background-image: none !important;
            }

            body::before {
                display: none !important;
            }

            .struk-actions {
                display: none !important;
            }

            .struk-card {
                box-shadow: none !important;
                border: 2px solid #000000 !important;
                background: #ffffff !important;
            }

            .struk-detail-sub {
                background: #f8fafc !important;
            }
        }
    </style>
</head>

<body>
    <?php include '../includes/navbar.php'; ?>
    <div class="container">
        <div class="struk-wrap">
            <div class="struk-card">
                <div class="struk-head">
                    <div class="struk-brand">Grand Parking</div>
                    <p style="font-size:12px;font-weight:700;color:#475569;margin-top:2px;">Struk Pembayaran Parkir Resmi</p>
                    <span class="struk-kode"><?= htmlspecialchars($kode_tiket); ?></span>
                </div>

                <div class="struk-row"><span>Plat Nomor</span><strong style="font-family:'JetBrains Mono',monospace;"><?= htmlspecialchars((string)$trx['plat_nomor']); ?></strong></div>
                <div class="struk-row"><span>Jenis Kendaraan</span><strong style="text-transform:uppercase;"><?= htmlspecialchars((string)$trx['jenis_kendaraan']); ?></strong></div>
                <div class="struk-row"><span>Pemilik</span><strong><?= htmlspecialchars((string)$trx['pemilik']); ?></strong></div>
                <div class="struk-row"><span>Area &amp; Slot</span><strong><?= htmlspecialchars((string)$trx['nama_area']); ?> (<?= htmlspecialchars((string)($trx['nomor_slot'] ?: 'AUTO')); ?>)</strong></div>
                <div class="struk-row"><span>Waktu Masuk</span><strong><?= date('d/m/Y H:i', strtotime((string)$trx['waktu_masuk'])); ?></strong></div>
                <div class="struk-row"><span>Waktu Keluar</span><strong><?= !empty($trx['waktu_keluar']) ? date('d/m/Y H:i', strtotime((string)$trx['waktu_keluar'])) : '-'; ?></strong></div>
                <div class="struk-row"><span>Durasi</span><strong><?= (int)$trx['durasi_jam']; ?> jam</strong></div>
                <div class="struk-row"><span>Tarif / Jam</span><strong>Rp <?= number_format((int)$trx['tarif_per_jam'], 0, ',', '.'); ?></strong></div>

                <div class="struk-row <?= $detail_bayar !== '' ? 'no-border' : ''; ?>">
                    <span>Metode Bayar</span>
                    <span class="metode-pill <?= htmlspecialchars($pill_class); ?>"><?= htmlspecialchars($label_metode); ?></span>
                </div>

                <?php if ($detail_bayar !== ''): ?>
                    <div class="struk-detail-sub">
                        <span>No. HP / Rek / RRN</span>
                        <code><?= htmlspecialchars($detail_bayar); ?></code>
                    </div>
                <?php endif; ?>

                <div class="struk-total">
                    <span style="font-size:12px;font-weight:900;text-transform:uppercase;">Total Bayar</span>
                    <strong>Rp <?= number_format((int)$trx['biaya_total'], 0, ',', '.'); ?></strong>
                </div>

                <div class="struk-actions">
                    <button type="button" class="btn btn-primary" style="flex:1;" onclick="catatDanCetakStruk()">Cetak Struk</button>
                    <a href="pembayaran.php" class="btn btn-secondary">Daftar Bayar</a>
                    <a href="index.php" class="btn btn-secondary">Denah</a>
                </div>
            </div>
        </div>
    </div>
    <script>
        async function catatDanCetakStruk() {
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        catat_cetak_struk: '1',
                        csrf_token: '<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>'
                    })
                });
                const hasil = await response.json();
                if (hasil.success) {
                    window.print();
                } else {
                    alert('Aktivitas cetak gagal dicatat. Struk tidak dicetak.');
                }
            } catch (error) {
                alert('Gagal mencatat aktivitas cetak. Periksa koneksi lalu coba lagi.');
            }
        }
    </script>
</body>

</html>