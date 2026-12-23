<?php
// Memulai sesi, memuat koneksi DB, dan membatasi akses hanya untuk role petugas.
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
cekAkses('petugas');

// Mengambil parameter filter pencarian & metode bayar dari query string.
$cari   = trim((string)($_GET['cari'] ?? ''));
$metode = strtolower(trim((string)($_GET['metode'] ?? 'semua')));

// Kamus kode metode bayar beserta kelompok kategorinya untuk rekap dan filter.
$metode_options = [
    'tunai'             => ['label' => 'Tunai', 'group' => 'tunai'],
    'qris'              => ['label' => 'QRIS', 'group' => 'qris'],
    'ewallet_dana'      => ['label' => 'E-Wallet • DANA', 'group' => 'ewallet'],
    'ewallet_ovo'       => ['label' => 'E-Wallet • OVO', 'group' => 'ewallet'],
    'ewallet_gopay'     => ['label' => 'E-Wallet • GoPay', 'group' => 'ewallet'],
    'ewallet_shopeepay' => ['label' => 'E-Wallet • ShopeePay', 'group' => 'ewallet'],
    'ewallet_linkaja'   => ['label' => 'E-Wallet • LinkAja', 'group' => 'ewallet'],
    'bank_bca'          => ['label' => 'Bank / Debit • BCA', 'group' => 'bank'],
    'bank_bri'          => ['label' => 'Bank / Debit • BRI', 'group' => 'bank'],
    'bank_mandiri'      => ['label' => 'Bank / Debit • Mandiri', 'group' => 'bank'],
    'bank_bni'          => ['label' => 'Bank / Debit • BNI', 'group' => 'bank'],
    'bank_bsi'          => ['label' => 'Bank / Debit • BSI', 'group' => 'bank'],
];

// Menyeragamkan variasi penulisan metode (spasi/dash/alias provider) ke kode kanonik.
function normalisasiKodeMetode(string $raw): string
{
    $m = strtolower(trim($raw));
    $m = str_replace(['-', ' ', '/'], '_', $m);
    $aliases = [
        'ewallet'    => 'ewallet_dana',
        'dana'       => 'ewallet_dana',
        'ovo'        => 'ewallet_ovo',
        'gopay'      => 'ewallet_gopay',
        'shopeepay'  => 'ewallet_shopeepay',
        'linkaja'    => 'ewallet_linkaja',
        'debit'      => 'bank_bca',
        'transfer'   => 'bank_bca',
        'bca'        => 'bank_bca',
        'bri'        => 'bank_bri',
        'mandiri'    => 'bank_mandiri',
        'bni'        => 'bank_bni',
        'bsi'        => 'bank_bsi',
    ];
    return $aliases[$m] ?? $m;
}

// Memetakan kode metode bayar ke salah satu dari 4 kategori utama: tunai, qris, ewallet, bank.
function kategoriMetode(string $kode, array $options): string
{
    $norm = normalisasiKodeMetode($kode);
    if (isset($options[$norm])) {
        return $options[$norm]['group'];
    }
    if (str_starts_with($norm, 'ewallet')) {
        return 'ewallet';
    }
    if (str_starts_with($norm, 'bank') || str_starts_with($norm, 'debit')) {
        return 'bank';
    }
    if ($norm === 'qris') {
        return 'qris';
    }
    return 'tunai';
}

// Whitelist nilai filter ?metode= agar input tidak valid jatuh ke 'semua'.
$allowed_filter = array_merge(['semua', 'tunai', 'qris', 'ewallet', 'bank'], array_keys($metode_options));
if (!in_array($metode, $allowed_filter, true)) {
    $metode = 'semua';
}

$pesan_info = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'sudah_lunas') {
    $pesan_info = 'Transaksi tersebut sudah lunas / keluar.';
}

// Menyiapkan penampung rekap transaksi lunas hari ini per kategori pembayaran.
$rekap_metode = [
    'tunai'   => ['jml' => 0, 'total' => 0],
    'qris'    => ['jml' => 0, 'total' => 0],
    'ewallet' => ['jml' => 0, 'total' => 0],
    'bank'    => ['jml' => 0, 'total' => 0],
];

// Mengagregasi pendapatan keluar hari ini lalu mengelompokkannya via kategoriMetode().
$q_rekap = mysqli_query($koneksi, "
    SELECT LOWER(COALESCE(NULLIF(TRIM(metode_bayar), ''), 'tunai')) AS metode_raw,
           COUNT(*) AS jml,
           COALESCE(SUM(biaya_total), 0) AS total
    FROM tb_transaksi
    WHERE status = 'keluar'
      AND DATE(waktu_keluar) = CURDATE()
    GROUP BY metode_raw
");
if ($q_rekap) {
    while ($rk = mysqli_fetch_assoc($q_rekap)) {
        $grp = kategoriMetode((string)$rk['metode_raw'], $metode_options);
        $rekap_metode[$grp]['jml']   += (int)$rk['jml'];
        $rekap_metode[$grp]['total'] += (int)$rk['total'];
    }
}

// Menyusun query transaksi aktif (status = 'masuk') dengan filter pencarian plat/pemilik pakai prepared statement.
$sql = "
    SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, t.metode_bayar,
           k.plat_nomor, k.jenis_kendaraan, k.pemilik, a.nama_area, tr.tarif_per_jam
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    JOIN tb_tarif tr ON t.id_tarif = tr.id_tarif
    WHERE t.status = 'masuk'
";
$params = [];
$types  = '';

if ($cari !== '') {
    $like = '%' . $cari . '%';
    $sql .= " AND (k.plat_nomor LIKE ? OR k.pemilik LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

$sql .= " ORDER BY t.waktu_masuk ASC";

// Mengeksekusi query secara dinamis sesuai ada/tidaknya parameter filter pencarian.
$stmt = mysqli_prepare($koneksi, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

// Menyaring hasil SQL di PHP berdasarkan kategori atau kode provider spesifik yang dipilih.
$rows = [];
while ($r = mysqli_fetch_assoc($res)) {
    $kode_row = normalisasiKodeMetode((string)($r['metode_bayar'] ?? 'tunai'));
    $grp_row  = kategoriMetode($kode_row, $metode_options);

    if ($metode === 'semua') {
        $rows[] = $r;
    } elseif (in_array($metode, ['tunai', 'qris', 'ewallet', 'bank'], true)) {
        if ($grp_row === $metode) {
            $rows[] = $r;
        }
    } elseif ($kode_row === $metode) {
        $rows[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Pembayaran — Grand Parking</title>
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
        }

        .method-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        @media (max-width: 860px) {
            .method-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .method-card {
            background: rgba(255, 255, 255, 0.72);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 2.5px solid #0b1324;
            border-radius: 14px;
            padding: 13px 15px;
            box-shadow: 4px 4px 0px #0b1324;
        }

        .method-lbl {
            font-size: 10.5px;
            font-weight: 900;
            text-transform: uppercase;
            color: #334155;
        }

        .method-val {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 18px;
            font-weight: 900;
            color: #0b1324;
            margin-top: 3px;
        }

        .method-sub {
            font-size: 11.5px;
            font-weight: 700;
            color: #475569;
            margin-top: 2px;
        }

        .plat-badge {
            display: inline-block;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-weight: 800;
            background: rgba(190, 242, 100, 0.92);
            border: 2px solid #0b1324;
            padding: 2px 9px;
            border-radius: 6px;
            font-size: 12px;
        }

        .search-row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
    </style>
</head>

<body>
    <?php include '../includes/navbar.php'; ?>
    <div class="container">
        <div class="page-head">
            <div>
                <h1>Pembayaran Parkir Aktif</h1>
                <p style="font-size:13px;font-weight:600;color:#475569;">Klik Bayar untuk memilih metode pembayaran (Tunai, QRIS, E-Wallet, atau Bank) dan cetak struk.</p>
            </div>
            <a href="index.php" class="btn btn-secondary">&larr; Denah Parkir</a>
        </div>

        <?php if ($pesan_info !== ''): ?>
            <div class="alert alert-success">&#10003; <?= htmlspecialchars($pesan_info); ?></div>
        <?php endif; ?>

        <!-- REKAP LUNAS HARI INI PER KATEGORI METODE -->
        <div class="method-grid">
            <div class="method-card">
                <div class="method-lbl">Tunai (Hari Ini)</div>
                <div class="method-val">Rp <?= number_format($rekap_metode['tunai']['total'], 0, ',', '.'); ?></div>
                <div class="method-sub"><?= $rekap_metode['tunai']['jml']; ?> transaksi</div>
            </div>
            <div class="method-card">
                <div class="method-lbl">QRIS (Hari Ini)</div>
                <div class="method-val">Rp <?= number_format($rekap_metode['qris']['total'], 0, ',', '.'); ?></div>
                <div class="method-sub"><?= $rekap_metode['qris']['jml']; ?> transaksi</div>
            </div>
            <div class="method-card">
                <div class="method-lbl">E-Wallet (Hari Ini)</div>
                <div class="method-val">Rp <?= number_format($rekap_metode['ewallet']['total'], 0, ',', '.'); ?></div>
                <div class="method-sub"><?= $rekap_metode['ewallet']['jml']; ?> transaksi</div>
            </div>
            <div class="method-card">
                <div class="method-lbl">Bank &amp; Debit (Hari Ini)</div>
                <div class="method-val">Rp <?= number_format($rekap_metode['bank']['total'], 0, ',', '.'); ?></div>
                <div class="method-sub"><?= $rekap_metode['bank']['jml']; ?> transaksi</div>
            </div>
        </div>

        <div class="card">
            <form method="GET" class="search-row">
                <input type="text" name="cari" class="form-control" style="max-width:300px;font-family:'JetBrains Mono',monospace;text-transform:uppercase;"
                    placeholder="Cari plat nomor / pemilik..." value="<?= htmlspecialchars($cari); ?>">
                <select name="metode" class="form-control" style="max-width:250px;">
                    <option value="semua" <?= $metode === 'semua' ? 'selected' : ''; ?>>Semua Metode</option>
                    <optgroup label="Kategori">
                        <option value="tunai" <?= $metode === 'tunai' ? 'selected' : ''; ?>>Kategori: Tunai</option>
                        <option value="qris" <?= $metode === 'qris' ? 'selected' : ''; ?>>Kategori: QRIS</option>
                        <option value="ewallet" <?= $metode === 'ewallet' ? 'selected' : ''; ?>>Kategori: Semua E-Wallet</option>
                        <option value="bank" <?= $metode === 'bank' ? 'selected' : ''; ?>>Kategori: Semua Bank / Debit</option>
                    </optgroup>
                    <optgroup label="E-Wallet">
                        <option value="ewallet_dana" <?= $metode === 'ewallet_dana' ? 'selected' : ''; ?>>DANA</option>
                        <option value="ewallet_ovo" <?= $metode === 'ewallet_ovo' ? 'selected' : ''; ?>>OVO</option>
                        <option value="ewallet_gopay" <?= $metode === 'ewallet_gopay' ? 'selected' : ''; ?>>GoPay</option>
                        <option value="ewallet_shopeepay" <?= $metode === 'ewallet_shopeepay' ? 'selected' : ''; ?>>ShopeePay</option>
                        <option value="ewallet_linkaja" <?= $metode === 'ewallet_linkaja' ? 'selected' : ''; ?>>LinkAja</option>
                    </optgroup>
                    <optgroup label="Bank &amp; Debit">
                        <option value="bank_bca" <?= $metode === 'bank_bca' ? 'selected' : ''; ?>>BCA</option>
                        <option value="bank_bri" <?= $metode === 'bank_bri' ? 'selected' : ''; ?>>BRI</option>
                        <option value="bank_mandiri" <?= $metode === 'bank_mandiri' ? 'selected' : ''; ?>>Mandiri</option>
                        <option value="bank_bni" <?= $metode === 'bank_bni' ? 'selected' : ''; ?>>BNI</option>
                        <option value="bank_bsi" <?= $metode === 'bank_bsi' ? 'selected' : ''; ?>>BSI</option>
                    </optgroup>
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
                <?php if ($cari !== '' || $metode !== 'semua'): ?>
                    <a href="pembayaran.php" class="btn btn-secondary">Reset</a>
                <?php endif; ?>
            </form>

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Tiket</th>
                            <th>Plat</th>
                            <th>Jenis</th>
                            <th>Area &amp; Slot</th>
                            <th>Masuk</th>
                            <th>Estimasi</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($rows) > 0): foreach ($rows as $row):
                                // Grace period 5 menit (300 detik) = Rp 0; setelahnya pembulatan ke atas per jam.
                                $selisih = max(0, time() - strtotime((string)$row['waktu_masuk']));
                                $jam = ($selisih <= 300) ? 0 : (int)ceil($selisih / 3600);
                                $est = $jam * (int)$row['tarif_per_jam'];
                        ?>
                                <tr>
                                    <td style="font-family:'JetBrains Mono',monospace;font-weight:800;">PKR-<?= str_pad((int)$row['id_parkir'], 6, '0', STR_PAD_LEFT); ?></td>
                                    <td><span class="plat-badge"><?= htmlspecialchars((string)$row['plat_nomor']); ?></span></td>
                                    <td style="font-weight:800;text-transform:capitalize;"><?= htmlspecialchars((string)$row['jenis_kendaraan']); ?></td>
                                    <td style="font-weight:700;"><?= htmlspecialchars((string)$row['nama_area']); ?> <?= !empty($row['nomor_slot']) ? '(' . htmlspecialchars((string)$row['nomor_slot']) . ')' : ''; ?></td>
                                    <td style="white-space:nowrap;"><?= date('d/m H:i', strtotime((string)$row['waktu_masuk'])); ?></td>
                                    <td style="font-family:'JetBrains Mono',monospace;font-weight:900;color:#2563eb;">Rp <?= number_format($est, 0, ',', '.'); ?></td>
                                    <td style="white-space:nowrap;">
                                        <a href="bayar.php?id=<?= (int)$row['id_parkir']; ?>" class="btn btn-sm btn-primary">Bayar &rarr;</a>
                                    </td>
                                </tr>
                            <?php endforeach;
                        else: ?>
                            <tr>
                                <td colspan="7" style="text-align:center;color:#64748b;padding:28px;">Tidak ada kendaraan aktif yang menunggu pembayaran.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>

</html>