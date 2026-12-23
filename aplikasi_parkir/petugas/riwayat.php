<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
cekAkses('petugas');

function riwayatBindParams(mysqli_stmt $stmt, string $types, array &$params): void
{
    if ($types === '') {
        return;
    }

    $values = [$types];
    foreach ($params as $key => $value) {
        $values[] = &$params[$key];
    }
    call_user_func_array('mysqli_stmt_bind_param', array_merge([$stmt], $values));
}

function tanggalValid(string $tanggal): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $bagian)) {
        return false;
    }
    return checkdate((int)$bagian[2], (int)$bagian[3], (int)$bagian[1]);
}

function labelMetodeRiwayat(string $metode): string
{
    $normal = strtolower(trim($metode));
    $normal = str_replace(['-', ' ', '/'], '_', $normal);
    $labels = [
        'tunai' => 'Tunai',
        'qris' => 'QRIS',
        'ewallet' => 'E-Wallet',
        'ewallet_dana' => 'E-Wallet · DANA',
        'ewallet_ovo' => 'E-Wallet · OVO',
        'ewallet_gopay' => 'E-Wallet · GoPay',
        'ewallet_shopeepay' => 'E-Wallet · ShopeePay',
        'ewallet_linkaja' => 'E-Wallet · LinkAja',
        'bank_bca' => 'Bank · BCA',
        'bank_bri' => 'Bank · BRI',
        'bank_mandiri' => 'Bank · Mandiri',
        'bank_bni' => 'Bank · BNI',
        'bank_bsi' => 'Bank · BSI',
        'debit' => 'Debit',
        'transfer' => 'Transfer Bank',
    ];
    return $labels[$normal] ?? ($normal !== '' ? ucfirst(str_replace('_', ' ', $normal)) : 'Tunai');
}

$cari = trim((string)($_GET['cari'] ?? ''));
$dari = trim((string)($_GET['dari'] ?? ''));
$sampai = trim((string)($_GET['sampai'] ?? ''));
if (!tanggalValid($dari)) $dari = '';
if (!tanggalValid($sampai)) $sampai = '';

$conditions = ["t.status = 'keluar'"];
$params = [];
$types = '';
if ($cari !== '') {
    $conditions[] = '(k.plat_nomor LIKE ? OR k.pemilik LIKE ? OR CAST(t.id_parkir AS CHAR) LIKE ?)';
    $like = '%' . $cari . '%';
    array_push($params, $like, $like, $like);
    $types .= 'sss';
}
if ($dari !== '') {
    $conditions[] = 'DATE(t.waktu_keluar) >= ?';
    $params[] = $dari;
    $types .= 's';
}
if ($sampai !== '') {
    $conditions[] = 'DATE(t.waktu_keluar) <= ?';
    $params[] = $sampai;
    $types .= 's';
}
$where = implode(' AND ', $conditions);

$has_metode = false;
$check_metode = mysqli_query($koneksi, "SHOW COLUMNS FROM tb_transaksi LIKE 'metode_bayar'");
if ($check_metode && mysqli_num_rows($check_metode) > 0) {
    $has_metode = true;
}
$select_metode = $has_metode ? "COALESCE(NULLIF(TRIM(t.metode_bayar), ''), 'tunai') AS metode_bayar" : "'tunai' AS metode_bayar";

$stmt_stats = mysqli_prepare($koneksi, "
    SELECT COUNT(*) AS jumlah, COALESCE(SUM(t.biaya_total), 0) AS pendapatan
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    WHERE {$where}
");
riwayatBindParams($stmt_stats, $types, $params);
mysqli_stmt_execute($stmt_stats);
$stats = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_stats)) ?: ['jumlah' => 0, 'pendapatan' => 0];
mysqli_stmt_close($stmt_stats);

$per_halaman = 15;
$halaman = max(1, (int)($_GET['hal'] ?? 1));
$total_data = (int)$stats['jumlah'];
$total_halaman = max(1, (int)ceil($total_data / $per_halaman));
$halaman = min($halaman, $total_halaman);
$offset = ($halaman - 1) * $per_halaman;

$sql = "
    SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, t.waktu_keluar,
           t.durasi_jam, t.biaya_total, {$select_metode},
           k.plat_nomor, k.jenis_kendaraan, k.pemilik, a.nama_area
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    WHERE {$where}
    ORDER BY t.waktu_keluar DESC, t.id_parkir DESC
    LIMIT ? OFFSET ?
";
$params_data = $params;
$params_data[] = $per_halaman;
$params_data[] = $offset;
$types_data = $types . 'ii';
$stmt_data = mysqli_prepare($koneksi, $sql);
riwayatBindParams($stmt_data, $types_data, $params_data);
mysqli_stmt_execute($stmt_data);
$result = mysqli_stmt_get_result($stmt_data);

$query_pagination = ['cari' => $cari, 'dari' => $dari, 'sampai' => $sampai];
$query_pagination = array_filter($query_pagination, static fn($value) => $value !== '');
function urlRiwayat(int $halaman, array $filters): string
{
    $filters['hal'] = $halaman;
    return 'riwayat.php?' . http_build_query($filters);
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pembayaran — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .page-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .page-head h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -0.4px;
        }

        .page-head p {
            margin-top: 4px;
            color: #475569;
            font-size: 13px;
            font-weight: 600;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }

        .summary-card {
            padding: 14px 17px;
            border: 2.5px solid #0b1324;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.74);
            box-shadow: 4px 4px 0 #0b1324;
        }

        .summary-label {
            color: #334155;
            font-size: 10.5px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .summary-value {
            margin-top: 4px;
            color: #0b1324;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 21px;
            font-weight: 900;
        }

        .filter-row {
            display: flex;
            align-items: end;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .filter-field {
            display: grid;
            gap: 5px;
            min-width: 150px;
        }

        .filter-field label {
            color: #334155;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .filter-field.search-field {
            flex: 1 1 220px;
        }

        .plat-badge {
            display: inline-block;
            padding: 2px 9px;
            border: 2px solid #0b1324;
            border-radius: 6px;
            background: rgba(190, 242, 100, 0.92);
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        .ticket-code {
            color: #334155;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        .payment-method {
            display: inline-block;
            padding: 3px 8px;
            border: 1.5px solid #0b1324;
            border-radius: 999px;
            background: #cffafe;
            color: #155e75;
            font-size: 11px;
            font-weight: 900;
            white-space: nowrap;
        }

        .pagination-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding-top: 16px;
        }

        .pagination-info {
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }

        .pagination-actions {
            display: flex;
            gap: 8px;
        }

        @media (max-width: 640px) {
            .summary-grid { grid-template-columns: 1fr; }
            .filter-field { flex: 1 1 100%; }
        }
    </style>
</head>

<body>
    <?php include '../includes/navbar.php'; ?>
    <div class="container">
        <div class="page-head">
            <div>
                <h1>Riwayat Pembayaran</h1>
                <p>Daftar transaksi parkir yang sudah lunas, lengkap dengan metode dan struk.</p>
            </div>
            <a href="pembayaran.php" class="btn btn-secondary">Pembayaran Aktif &rarr;</a>
        </div>

        <div class="summary-grid">
            <div class="summary-card">
                <div class="summary-label">Transaksi Lunas</div>
                <div class="summary-value"><?= number_format($total_data, 0, ',', '.'); ?> transaksi</div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Pembayaran</div>
                <div class="summary-value">Rp <?= number_format((int)$stats['pendapatan'], 0, ',', '.'); ?></div>
            </div>
        </div>

        <div class="card">
            <form method="GET" class="filter-row">
                <div class="filter-field search-field">
                    <label for="cari">Cari tiket / plat / pemilik</label>
                    <input id="cari" type="search" name="cari" class="form-control" placeholder="Contoh: PKR-000012 atau B 1234 XYZ" value="<?= htmlspecialchars($cari, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="filter-field">
                    <label for="dari">Tanggal dari</label>
                    <input id="dari" type="date" name="dari" class="form-control" value="<?= htmlspecialchars($dari, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="filter-field">
                    <label for="sampai">Sampai</label>
                    <input id="sampai" type="date" name="sampai" class="form-control" value="<?= htmlspecialchars($sampai, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <button type="submit" class="btn btn-primary">Terapkan</button>
                <?php if ($cari !== '' || $dari !== '' || $sampai !== ''): ?>
                    <a href="riwayat.php" class="btn btn-secondary">Reset</a>
                <?php endif; ?>
            </form>

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Tiket</th>
                            <th>Kendaraan</th>
                            <th>Area &amp; Slot</th>
                            <th>Waktu Masuk</th>
                            <th>Waktu Bayar</th>
                            <th>Durasi</th>
                            <th>Metode</th>
                            <th>Total</th>
                            <th>Struk</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <tr>
                                    <td><span class="ticket-code">PKR-<?= str_pad((int)$row['id_parkir'], 6, '0', STR_PAD_LEFT); ?></span></td>
                                    <td>
                                        <span class="plat-badge"><?= htmlspecialchars((string)$row['plat_nomor'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <div style="margin-top:4px;font-size:11px;font-weight:700;color:#475569;text-transform:capitalize;">
                                            <?= htmlspecialchars((string)$row['jenis_kendaraan'], ENT_QUOTES, 'UTF-8'); ?><?= trim((string)$row['pemilik']) !== '' ? ' · ' . htmlspecialchars((string)$row['pemilik'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                        </div>
                                    </td>
                                    <td style="font-weight:700;">
                                        <?= htmlspecialchars((string)$row['nama_area'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?= !empty($row['nomor_slot']) ? '<div style="font-size:11px;color:#64748b;">Slot ' . htmlspecialchars((string)$row['nomor_slot'], ENT_QUOTES, 'UTF-8') . '</div>' : ''; ?>
                                    </td>
                                    <td style="white-space:nowrap;color:#475569;font-weight:600;"><?= $row['waktu_masuk'] ? date('d/m/Y H:i', strtotime((string)$row['waktu_masuk'])) : '-'; ?></td>
                                    <td style="white-space:nowrap;color:#475569;font-weight:600;"><?= $row['waktu_keluar'] ? date('d/m/Y H:i', strtotime((string)$row['waktu_keluar'])) : '-'; ?></td>
                                    <td style="white-space:nowrap;font-weight:800;"><?= (int)$row['durasi_jam']; ?> jam</td>
                                    <td><span class="payment-method"><?= htmlspecialchars(labelMetodeRiwayat((string)$row['metode_bayar']), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td style="white-space:nowrap;font-family:'JetBrains Mono',monospace;font-weight:900;color:#0d9488;">Rp <?= number_format((int)$row['biaya_total'], 0, ',', '.'); ?></td>
                                    <td><a href="struk.php?id=<?= (int)$row['id_parkir']; ?>" class="btn btn-sm btn-secondary">Lihat</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" style="text-align:center;color:#64748b;padding:28px;">Belum ada riwayat pembayaran yang cocok dengan filter.</td>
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
                        <a href="<?= htmlspecialchars(urlRiwayat(max(1, $halaman - 1), $query_pagination), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-secondary <?= $halaman <= 1 ? 'page-btn-disabled' : ''; ?>">&larr; Sebelumnya</a>
                        <a href="<?= htmlspecialchars(urlRiwayat(min($total_halaman, $halaman + 1), $query_pagination), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-primary <?= $halaman >= $total_halaman ? 'page-btn-disabled' : ''; ?>">Berikutnya &rarr;</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>

</html>
