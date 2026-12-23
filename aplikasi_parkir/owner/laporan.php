<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */
cekAkses('owner');

// Parameter filter & preset periode (hari / minggu / bulan / tahun)
$periode_preset = strtolower(trim((string)($_GET['periode'] ?? '')));
if (!in_array($periode_preset, ['hari', 'minggu', 'bulan', 'tahun'], true)) {
    $periode_preset = '';
}

$today = date('Y-m-d');
$default_awal  = date('Y-m-01');
$default_akhir = $today;

if ($periode_preset === 'hari') {
    $default_awal  = $today;
    $default_akhir = $today;
} elseif ($periode_preset === 'minggu') {
    // Senin minggu berjalan s/d hari ini
    $default_awal  = date('Y-m-d', strtotime('monday this week'));
    $default_akhir = $today;
} elseif ($periode_preset === 'bulan') {
    $default_awal  = date('Y-m-01');
    $default_akhir = $today;
} elseif ($periode_preset === 'tahun') {
    $default_awal  = date('Y-01-01');
    $default_akhir = $today;
}

$tgl_awal    = trim((string)($_GET['tgl_awal'] ?? $default_awal));
$tgl_akhir   = trim((string)($_GET['tgl_akhir'] ?? $default_akhir));
$id_area     = (int)($_GET['id_area'] ?? 0);
$status      = strtolower(trim((string)($_GET['status'] ?? 'keluar')));
$kategori    = strtolower(trim((string)($_GET['kategori'] ?? 'semua')));
$export      = strtolower(trim((string)($_GET['export'] ?? '')));
$is_pdf_view = (isset($_GET['view']) && $_GET['view'] === 'pdf');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_awal)) {
    $tgl_awal = $default_awal;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_akhir)) {
    $tgl_akhir = $default_akhir;
}
if ($tgl_awal > $tgl_akhir) {
    [$tgl_awal, $tgl_akhir] = [$tgl_akhir, $tgl_awal];
}
if (!in_array($status, ['semua', 'masuk', 'keluar'], true)) {
    $status = 'keluar';
}
if (!in_array($kategori, ['semua', 'tunai', 'qris', 'ewallet', 'bank'], true)) {
    $kategori = 'semua';
}

$label_periode_map = [
    'hari'   => '1 Hari (Hari Ini)',
    'minggu' => 'Minggu Ini',
    'bulan'  => 'Bulan Ini',
    'tahun'  => 'Tahun Ini',
];
$periode_label = $label_periode_map[$periode_preset] ?? 'Kustom';

// Deteksi kolom opsional di tb_transaksi
$has_metode_col = false;
$has_detail_col = false;
$q_cols = mysqli_query($koneksi, "SHOW COLUMNS FROM tb_transaksi");
if ($q_cols) {
    while ($col = mysqli_fetch_assoc($q_cols)) {
        if ($col['Field'] === 'metode_bayar') $has_metode_col = true;
        if ($col['Field'] === 'detail_bayar') $has_detail_col = true;
    }
}

function klasifikasiMetodeLaporan(string $raw): string
{
    $m = str_replace(['-', ' ', '/'], '_', strtolower(trim($raw)));
    if ($m === '' || $m === 'tunai' || $m === 'cash') return 'tunai';
    if ($m === 'qris') return 'qris';
    if (str_starts_with($m, 'ewallet') || in_array($m, ['dana', 'ovo', 'gopay', 'shopeepay', 'linkaja'], true)) {
        return 'ewallet';
    }
    if (str_starts_with($m, 'bank') || str_starts_with($m, 'debit') || in_array($m, ['transfer', 'bca', 'bri', 'mandiri', 'bni', 'bsi'], true)) {
        return 'bank';
    }
    return 'tunai';
}

function labelMetodeLaporan(string $raw): string
{
    $m = str_replace(['-', ' ', '/'], '_', strtolower(trim($raw)));
    $map = [
        'tunai'             => 'Tunai',
        'qris'              => 'QRIS',
        'ewallet'           => 'E-Wallet',
        'ewallet_dana'      => 'E-Wallet - DANA',
        'ewallet_ovo'       => 'E-Wallet - OVO',
        'ewallet_gopay'     => 'E-Wallet - GoPay',
        'ewallet_shopeepay' => 'E-Wallet - ShopeePay',
        'ewallet_linkaja'   => 'E-Wallet - LinkAja',
        'bank_bca'          => 'Bank - BCA',
        'bank_bri'          => 'Bank - BRI',
        'bank_mandiri'      => 'Bank - Mandiri',
        'bank_bni'          => 'Bank - BNI',
        'bank_bsi'          => 'Bank - BSI',
        'debit'             => 'Debit',
        'transfer'          => 'Transfer Bank',
    ];
    return $map[$m] ?? ($m !== '' ? strtoupper(str_replace('_', ' ', $m)) : 'Tunai');
}

function sanitizeSpreadsheetCell(string $val): string
{
    $trimmed = ltrim($val);
    if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $val;
    }
    return $val;
}

// Daftar area untuk dropdown & label ekspor
$area_options = [];
$q_areas = mysqli_query($koneksi, "SELECT id_area, nama_area FROM tb_area_parkir ORDER BY nama_area ASC");
if ($q_areas) {
    while ($ar = mysqli_fetch_assoc($q_areas)) {
        $area_options[] = $ar;
    }
}

$area_label = 'Semua Area';
if ($id_area > 0) {
    foreach ($area_options as $ar) {
        if ((int)$ar['id_area'] === $id_area) {
            $area_label = (string)$ar['nama_area'];
            break;
        }
    }
}

// Query transaksi terfilter
$select_metode = $has_metode_col ? "COALESCE(NULLIF(TRIM(t.metode_bayar), ''), 'tunai') AS metode_bayar" : "'tunai' AS metode_bayar";
$select_detail = $has_detail_col ? "COALESCE(t.detail_bayar, '') AS detail_bayar" : "'' AS detail_bayar";

$sql = "
    SELECT t.id_parkir, t.nomor_slot, t.waktu_masuk, t.waktu_keluar, t.durasi_jam,
           t.biaya_total, t.status, {$select_metode}, {$select_detail},
           k.plat_nomor, k.jenis_kendaraan, k.pemilik,
           a.nama_area
    FROM tb_transaksi t
    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
    JOIN tb_area_parkir a ON t.id_area = a.id_area
    WHERE DATE(COALESCE(t.waktu_keluar, t.waktu_masuk)) BETWEEN ? AND ?
";
$params = [$tgl_awal, $tgl_akhir];
$types  = 'ss';

if ($id_area > 0) {
    $sql .= " AND t.id_area = ?";
    $params[] = $id_area;
    $types .= 'i';
}

if ($status !== 'semua') {
    $sql .= " AND t.status = ?";
    $params[] = $status;
    $types .= 's';
}

$sql .= " ORDER BY t.id_parkir DESC";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$rekap_kategori = [
    'tunai'   => ['label' => 'Tunai', 'total' => 0, 'jml' => 0, 'color' => '#1f8a70'],
    'qris'    => ['label' => 'QRIS', 'total' => 0, 'jml' => 0, 'color' => '#d95d1a'],
    'ewallet' => ['label' => 'E-Wallet', 'total' => 0, 'jml' => 0, 'color' => '#f2c94c'],
    'bank'    => ['label' => 'Bank & Debit', 'total' => 0, 'jml' => 0, 'color' => '#6d28d9'],
];

$rows = [];
$rows_by_area = [];
$rekap_area = [];
$total_pendapatan = 0;
$total_lunas = 0;
$total_aktif = 0;

while ($r = mysqli_fetch_assoc($res)) {
    $grp = klasifikasiMetodeLaporan((string)$r['metode_bayar']);
    if ($kategori !== 'semua' && $grp !== $kategori) {
        continue;
    }

    $r['kategori_metode'] = $grp;
    $r['label_metode']    = labelMetodeLaporan((string)$r['metode_bayar']);
    $rows[] = $r;

    $area_name = (string)$r['nama_area'];
    $rows_by_area[$area_name][] = $r;
    if (!isset($rekap_area[$area_name])) {
        $rekap_area[$area_name] = ['jml_baris' => 0, 'lunas' => 0, 'total' => 0];
    }
    $rekap_area[$area_name]['jml_baris']++;

    if ($r['status'] === 'keluar') {
        $biaya = (int)$r['biaya_total'];
        $total_pendapatan += $biaya;
        $total_lunas++;
        $rekap_kategori[$grp]['total'] += $biaya;
        $rekap_kategori[$grp]['jml']++;
        $rekap_area[$area_name]['lunas']++;
        $rekap_area[$area_name]['total'] += $biaya;
    } else {
        $total_aktif++;
    }
}

$max_kat_total = 0;
foreach ($rekap_kategori as $info) {
    if ($info['total'] > $max_kat_total) {
        $max_kat_total = (int)$info['total'];
    }
}

$nama_pencetak  = (string)($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'Owner');
$tgl_cetak_fmt  = date('d/m/Y H:i') . ' WIB';
$suffix_periode = $periode_preset !== '' ? '-' . $periode_preset : '';

// Export Excel (.xls) formal polos (hitam-putih, kop tengah + logo GP, dipecah per area)
if ($export === 'xls') {
    catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Owner mengunduh laporan Excel periode {$tgl_awal} s/d {$tgl_akhir}");
    $filename = "laporan-grand-parking{$suffix_periode}-{$tgl_awal}-sd-{$tgl_akhir}.xls";
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";
    echo "<html><head><meta charset='UTF-8'><style>
        body { font-family: Arial, sans-serif; font-size: 10pt; color: #000000; background: #ffffff; }
        .kop { border-bottom: 2px solid #000000; padding-bottom: 8px; margin-bottom: 10px; text-align: center; }
        .sys-name { font-size: 14pt; font-weight: bold; }
        .doc-title { font-size: 10.5pt; color: #222222; margin-top: 2px; }
        .meta-tbl { border-collapse: collapse; width: 100%; margin-bottom: 10px; }
        .meta-tbl td { border: none; padding: 2px 6px 2px 0; font-size: 9.5pt; }
        .sec-title { font-size: 10pt; font-weight: bold; margin: 12px 0 4px 0; }
        .tbl-grid { border-collapse: collapse; width: 100%; margin-bottom: 12px; }
        .tbl-grid th, .tbl-grid td { border: 1px solid #000000; padding: 4px 6px; }
        .tbl-grid th { background: #efefef; font-weight: bold; text-align: left; }
        .tbl-ledger { border-collapse: collapse; width: 100%; margin-bottom: 12px; border-top: 2px solid #000000; border-bottom: 2px solid #000000; }
        .tbl-ledger th { border-bottom: 1.5px solid #000000; background: #fafafa; padding: 4px 6px; text-align: left; }
        .tbl-ledger td { border-bottom: 1px dotted #666666; padding: 4px 6px; }
        .tbl-area { border-collapse: collapse; width: 100%; margin-bottom: 12px; border: 1px solid #000000; }
        .tbl-area th { background: #f7f7f7; border-bottom: 1.5px solid #000000; border-right: 1px dashed #666666; padding: 4px 6px; text-align: left; }
        .tbl-area td { border-bottom: 1px solid #cccccc; border-right: 1px dashed #999999; padding: 4px 6px; }
        .num { text-align: right; mso-number-format: '#,##0'; }
        .total-row td { font-weight: bold; border-top: 2px solid #000000; border-bottom: 2px solid #000000; }
        .ttd-tbl { width: 100%; margin-top: 22px; border-collapse: collapse; }
        .ttd-tbl td { border: none; text-align: center; padding: 4px 10px; font-size: 9.5pt; }
    </style></head><body>";

    echo "<div class='kop'>
        <table style='margin:0 auto;border-collapse:collapse;'><tr>
            <td style='border:2px solid #000000;padding:6px 12px;font-weight:bold;font-size:14pt;vertical-align:middle;'>GP</td>
            <td style='border:none;padding-left:10px;text-align:left;vertical-align:middle;'>
                <div class='sys-name'>GRAND PARKING</div>
                <div class='doc-title'>LAPORAN RESMI PENDAPATAN &amp; TRANSAKSI PARKIR</div>
            </td>
        </tr></table>
    </div>";

    echo "<table class='meta-tbl'>
        <tr><td><strong>Periode</strong>: " . htmlspecialchars($tgl_awal) . " s/d " . htmlspecialchars($tgl_akhir) . " (" . htmlspecialchars($periode_label) . ")</td>
            <td><strong>Dicetak</strong>: " . htmlspecialchars($tgl_cetak_fmt) . "</td></tr>
        <tr><td><strong>Area Parkir</strong>: " . htmlspecialchars($area_label) . "</td>
            <td><strong>Status / Metode</strong>: " . htmlspecialchars(strtoupper($status)) . " / " . htmlspecialchars(strtoupper($kategori)) . "</td></tr>
        <tr><td colspan='2'><strong>Ringkasan</strong>: Lunas {$total_lunas} transaksi | Aktif {$total_aktif} transaksi | Total Baris " . count($rows) . "</td></tr>
    </table>";

    echo "<div class='sec-title'>A. Rekap Metode Pembayaran (Lunas)</div>";
    echo "<table class='tbl-grid'><thead><tr><th>Metode Pembayaran</th><th>Jumlah Lunas</th><th>Total Pendapatan (Rp)</th><th>Kontribusi (%)</th></tr></thead><tbody>";
    foreach ($rekap_kategori as $info) {
        $share = $total_pendapatan > 0 ? number_format(($info['total'] / $total_pendapatan) * 100, 1, ',', '.') : '0,0';
        echo "<tr>
            <td>" . htmlspecialchars(sanitizeSpreadsheetCell($info['label'])) . "</td>
            <td class='num'>" . (int)$info['jml'] . "</td>
            <td class='num'>" . (int)$info['total'] . "</td>
            <td class='num'>" . $share . "%</td>
        </tr>";
    }
    echo "<tr class='total-row'><td>Total Lunas</td><td class='num'>{$total_lunas}</td><td class='num'>{$total_pendapatan}</td><td class='num'>100,0%</td></tr>";
    echo "</tbody></table>";

    echo "<div class='sec-title'>B. Rekap Pendapatan per Area</div>";
    echo "<table class='tbl-ledger'><thead><tr><th>Area Parkir</th><th>Baris</th><th>Lunas</th><th>Total (Rp)</th></tr></thead><tbody>";
    foreach ($rekap_area as $nama_a => $info_a) {
        echo "<tr>
            <td>" . htmlspecialchars(sanitizeSpreadsheetCell($nama_a)) . "</td>
            <td class='num'>" . (int)$info_a['jml_baris'] . "</td>
            <td class='num'>" . (int)$info_a['lunas'] . "</td>
            <td class='num'>" . (int)$info_a['total'] . "</td>
        </tr>";
    }
    echo "<tr class='total-row'><td>Total Semua Area</td><td class='num'>" . count($rows) . "</td><td class='num'>{$total_lunas}</td><td class='num'>{$total_pendapatan}</td></tr>";
    echo "</tbody></table>";

    $sec_code = 'C';
    foreach ($rows_by_area as $nama_a => $area_rows) {
        $sub_area = 0;
        foreach ($area_rows as $ar_row) {
            if ($ar_row['status'] === 'keluar') $sub_area += (int)$ar_row['biaya_total'];
        }
        echo "<div class='sec-title'>{$sec_code}. Rincian Tiket &amp; Transaksi - " . htmlspecialchars($nama_a) . "</div>";
        $sec_code++;
        echo "<table class='tbl-area'><thead><tr>
            <th>No</th><th>Tiket</th><th>Plat Nomor</th><th>Jenis</th><th>Slot</th>
            <th>Waktu Masuk</th><th>Waktu Keluar</th><th>Durasi (Jam)</th>
            <th>Metode</th><th>Detail Bayar</th><th>Status</th><th>Biaya (Rp)</th>
        </tr></thead><tbody>";
        $no = 1;
        foreach ($area_rows as $r) {
            $kode = 'PKR-' . str_pad((int)$r['id_parkir'], 6, '0', STR_PAD_LEFT);
            $detail_fmt = trim((string)($r['detail_bayar'] ?? ''));
            echo "<tr>
                <td class='num'>" . $no++ . "</td>
                <td>" . htmlspecialchars($kode) . "</td>
                <td>" . htmlspecialchars(sanitizeSpreadsheetCell(strtoupper((string)$r['plat_nomor']))) . "</td>
                <td>" . htmlspecialchars(sanitizeSpreadsheetCell(ucfirst((string)$r['jenis_kendaraan']))) . "</td>
                <td>" . htmlspecialchars(sanitizeSpreadsheetCell((string)($r['nomor_slot'] ?? '-'))) . "</td>
                <td>" . htmlspecialchars((string)$r['waktu_masuk']) . "</td>
                <td>" . htmlspecialchars((string)($r['waktu_keluar'] ?? '-')) . "</td>
                <td class='num'>" . (int)($r['durasi_jam'] ?? 0) . "</td>
                <td>" . htmlspecialchars(sanitizeSpreadsheetCell((string)$r['label_metode'])) . "</td>
                <td>" . htmlspecialchars(sanitizeSpreadsheetCell($detail_fmt !== '' ? $detail_fmt : '-')) . "</td>
                <td>" . ($r['status'] === 'keluar' ? 'Lunas' : 'Masuk') . "</td>
                <td class='num'>" . (int)$r['biaya_total'] . "</td>
            </tr>";
        }
        echo "<tr class='total-row'><td colspan='11' style='text-align:right;'>Subtotal " . htmlspecialchars($nama_a) . " (Lunas)</td><td class='num'>{$sub_area}</td></tr>";
        echo "</tbody></table>";
    }

    echo "<table class='tbl-grid'><tbody><tr class='total-row'>
        <td>GRAND TOTAL PENDAPATAN (LUNAS)</td>
        <td class='num'>{$total_pendapatan}</td>
    </tr></tbody></table>";

    echo "<table class='ttd-tbl'><tr>
        <td style='width:65%;'></td>
        <td style='width:35%;'>
            Disahkan oleh,<br><strong>Owner Grand Parking</strong><br><br><br><br>
            <u>" . htmlspecialchars($nama_pencetak) . "</u>
        </td>
    </tr></table></body></html>";
    exit;
}

// Export CSV formal
if ($export === 'csv') {
    catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Owner mengunduh laporan CSV periode {$tgl_awal} s/d {$tgl_akhir}");
    $filename = "laporan-grand-parking{$suffix_periode}-{$tgl_awal}-sd-{$tgl_akhir}.csv";
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    $fmt_rupiah_csv = static fn(int $n): string => number_format($n, 0, ',', '.');

    fputcsv($out, ['GRAND PARKING - LAPORAN RESMI PENDAPATAN & TRANSAKSI'], ';');
    fputcsv($out, ['Periode', $tgl_awal . ' s/d ' . $tgl_akhir . ' (' . $periode_label . ')'], ';');
    fputcsv($out, ['Area Parkir', sanitizeSpreadsheetCell($area_label)], ';');
    fputcsv($out, ['Status', strtoupper($status)], ';');
    fputcsv($out, ['Kategori Metode', strtoupper($kategori)], ';');
    fputcsv($out, ['Dicetak Oleh', sanitizeSpreadsheetCell($nama_pencetak)], ';');
    fputcsv($out, ['Tanggal Cetak', $tgl_cetak_fmt], ';');
    fputcsv($out, [], ';');

    fputcsv($out, ['A. RINGKASAN METODE PEMBAYARAN (LUNAS)'], ';');
    fputcsv($out, ['Metode', 'Jumlah Lunas', 'Total (Rp)', 'Kontribusi (%)'], ';');
    foreach ($rekap_kategori as $info) {
        $share = $total_pendapatan > 0
            ? number_format(($info['total'] / $total_pendapatan) * 100, 1, ',', '.') . '%'
            : '0,0%';
        fputcsv($out, [
            sanitizeSpreadsheetCell((string)$info['label']),
            (int)$info['jml'],
            $fmt_rupiah_csv((int)$info['total']),
            $share,
        ], ';');
    }
    fputcsv($out, ['Total Lunas', $total_lunas, $fmt_rupiah_csv((int)$total_pendapatan), '100,0%'], ';');
    fputcsv($out, [], ';');

    fputcsv($out, ['B. RINGKASAN PENDAPATAN PER AREA'], ';');
    fputcsv($out, ['Area', 'Baris', 'Lunas', 'Total (Rp)'], ';');
    foreach ($rekap_area as $nama_a => $info_a) {
        fputcsv($out, [
            sanitizeSpreadsheetCell($nama_a),
            (int)$info_a['jml_baris'],
            (int)$info_a['lunas'],
            $fmt_rupiah_csv((int)$info_a['total']),
        ], ';');
    }
    fputcsv($out, [], ';');

    $sec_code = 'C';
    foreach ($rows_by_area as $nama_a => $area_rows) {
        $sub_area = 0;
        fputcsv($out, ["{$sec_code}. RINCIAN TIKET - {$nama_a}"], ';');
        $sec_code++;
        fputcsv($out, [
            'No',
            'Tiket',
            'Plat Nomor',
            'Jenis',
            'Area',
            'Slot',
            'Waktu Masuk',
            'Waktu Keluar',
            'Durasi (Jam)',
            'Metode',
            'Detail Bayar',
            'Status',
            'Biaya (Rp)',
        ], ';');

        $no = 1;
        foreach ($area_rows as $r) {
            $kode = 'PKR-' . str_pad((int)$r['id_parkir'], 6, '0', STR_PAD_LEFT);
            $masuk_fmt  = date('Y-m-d H:i', strtotime((string)$r['waktu_masuk']));
            $keluar_fmt = !empty($r['waktu_keluar']) ? date('Y-m-d H:i', strtotime((string)$r['waktu_keluar'])) : '-';
            $detail_fmt = trim((string)($r['detail_bayar'] ?? ''));
            if ($r['status'] === 'keluar') $sub_area += (int)$r['biaya_total'];

            fputcsv($out, [
                $no++,
                $kode,
                sanitizeSpreadsheetCell(strtoupper((string)$r['plat_nomor'])),
                sanitizeSpreadsheetCell(ucfirst((string)$r['jenis_kendaraan'])),
                sanitizeSpreadsheetCell((string)$r['nama_area']),
                sanitizeSpreadsheetCell((string)($r['nomor_slot'] ?? '-')),
                $masuk_fmt,
                $keluar_fmt,
                (int)($r['durasi_jam'] ?? 0),
                sanitizeSpreadsheetCell((string)$r['label_metode']),
                sanitizeSpreadsheetCell($detail_fmt !== '' ? $detail_fmt : '-'),
                $r['status'] === 'keluar' ? 'Lunas' : 'Masuk',
                $fmt_rupiah_csv((int)$r['biaya_total']),
            ], ';');
        }
        fputcsv($out, ['', '', '', '', '', '', '', '', '', '', '', "Subtotal {$nama_a}", $fmt_rupiah_csv($sub_area)], ';');
        fputcsv($out, [], ';');
    }

    fputcsv($out, ['', '', '', '', '', '', '', '', '', '', '', 'GRAND TOTAL PENDAPATAN (LUNAS)', $fmt_rupiah_csv((int)$total_pendapatan)], ';');

    fclose($out);
    exit;
}

if ($is_pdf_view) {
    catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Owner membuka tampilan cetak laporan periode {$tgl_awal} s/d {$tgl_akhir}");
}

$base_params = [
    'periode'   => $periode_preset,
    'tgl_awal'  => $tgl_awal,
    'tgl_akhir' => $tgl_akhir,
    'id_area'   => $id_area,
    'status'    => $status,
    'kategori'  => $kategori,
];
$export_xls_query = http_build_query($base_params + ['export' => 'xls']);
$export_csv_query = http_build_query($base_params + ['export' => 'csv']);
$pdf_view_query   = http_build_query($base_params + ['view' => 'pdf']);

$preset_base = [
    'id_area'  => $id_area,
    'status'   => $status,
    'kategori' => $kategori,
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Pendapatan Owner - Grand Parking</title>
    <?php if (!$is_pdf_view): ?>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
    <?php endif; ?>
    <style>
        <?php if (!$is_pdf_view): ?>.page-head {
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

        .brand-kop {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .brand-logo-box {
            display: inline-grid;
            place-items: center;
            width: 50px;
            height: 50px;
            background: #fef08a;
            color: var(--gp-ink, #181412);
            font-family: "JetBrains Mono", monospace;
            font-size: 20px;
            font-weight: 900;
            border: 2.5px solid var(--gp-ink, #181412);
            border-radius: 12px;
            box-shadow: 3px 3px 0px var(--gp-ink, #181412);
            flex-shrink: 0;
        }

        .page-head h1 {
            font-size: 22px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -0.4px;
        }

        .preset-bar {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .preset-label {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--gp-muted, #5c524a);
            margin-right: 4px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 12px;
            align-items: end;
        }

        @media (max-width: 960px) {
            .filter-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 520px) {
            .filter-grid {
                grid-template-columns: 1fr;
            }
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin: 20px 0;
        }

        @media (max-width: 900px) {
            .kpi-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .kpi-card {
            border: 2.5px solid var(--gp-ink, #181412);
            border-radius: 14px;
            padding: 15px 17px;
            background: var(--gp-surface, #ffffff);
            box-shadow: 5px 5px 0px var(--gp-ink, #181412);
        }

        .kpi-lbl {
            font-size: 10.5px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--gp-muted, #5c524a);
        }

        .kpi-val {
            font-family: "JetBrains Mono", monospace;
            font-size: 21px;
            font-weight: 900;
            color: var(--gp-ink, #181412);
            margin-top: 4px;
        }

        .method-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }

        @media (max-width: 900px) {
            .method-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .method-card {
            border: 2.5px solid var(--gp-ink, #181412);
            border-radius: 12px;
            padding: 13px 15px;
            box-shadow: 4px 4px 0px var(--gp-ink, #181412);
        }

        .method-card.tunai {
            background: #d8f3e8;
        }

        .method-card.qris {
            background: #fde8d7;
        }

        .method-card.ewallet {
            background: #fef08a;
        }

        .method-card.bank {
            background: #ede6fa;
        }

        .bar-row {
            display: grid;
            grid-template-columns: 124px minmax(0, 1fr) 155px;
            gap: 12px;
            align-items: center;
            margin-bottom: 10px;
        }

        .bar-row:last-child {
            margin-bottom: 0;
        }

        @media (max-width: 640px) {
            .bar-row {
                grid-template-columns: 1fr;
                gap: 4px;
            }
        }

        .bar-track {
            height: 22px;
            background: #e7e5e4;
            border: 2px solid var(--gp-ink, #181412);
            border-radius: 7px;
            overflow: hidden;
        }

        .bar-fill {
            height: 100%;
            border-right: 2px solid var(--gp-ink, #181412);
        }

        .plat-badge {
            display: inline-block;
            font-family: "JetBrains Mono", monospace;
            font-weight: 800;
            background: #fef08a;
            border: 2px solid var(--gp-ink, #181412);
            padding: 2px 8px;
            border-radius: 6px;
            font-size: 12px;
        }

        .pdf-formal-sheet {
            display: none;
        }

        <?php else: ?>* {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 16px;
            background: #ffffff;
            color: #000000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            line-height: 1.35;
        }

        .pdf-formal-sheet {
            width: 100%;
            max-width: 1120px;
            margin: 0 auto;
        }

        <?php endif; ?>

        /* Kop formal rata tengah + logo GP */
        .pdf-kop {
            border-bottom: 2px solid #000000;
            padding-bottom: 10px;
            margin-bottom: 12px;
            text-align: center;
        }

        .pdf-kop-inner {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            text-align: left;
        }

        .pdf-logo-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            border: 2px solid #000000;
            background: #ffffff;
            color: #000000;
            font-family: "Courier New", Courier, monospace;
            font-size: 15pt;
            font-weight: 900;
            letter-spacing: 0.5px;
            flex-shrink: 0;
        }

        .pdf-sys-name {
            font-size: 15pt;
            font-weight: bold;
            letter-spacing: 0.8px;
            margin: 0;
            line-height: 1.15;
        }

        .pdf-doc-title {
            font-size: 9.5pt;
            color: #222222;
            margin: 3px 0 0 0;
            letter-spacing: 0.4px;
        }

        .pdf-meta-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 8.5pt;
        }

        .pdf-meta-tbl td {
            padding: 2px 8px 2px 0;
            border: none;
        }

        .pdf-section-title {
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 14px 0 5px 0;
        }

        .pdf-data-tbl {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 10px;
            font-size: 8pt;
        }

        .pdf-data-tbl thead {
            display: table-header-group;
        }

        .pdf-data-tbl tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .pdf-data-tbl th,
        .pdf-data-tbl td {
            padding: 4px 5px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: anywhere;
        }

        .pdf-data-tbl .center {
            text-align: center;
        }

        .pdf-data-tbl .num {
            text-align: right;
            white-space: nowrap;
        }

        /* 1. Tabel Metode: grid kotak tegas */
        .tbl-grid {
            border: 1.5px solid #000000;
        }

        .tbl-grid th {
            background: #e8e8e8;
            border: 1px solid #000000;
            font-weight: bold;
            text-align: left;
        }

        .tbl-grid td {
            border: 1px solid #000000;
        }

        .tbl-grid .total-row td {
            background: #f3f3f3;
            font-weight: bold;
            border-top: 2px solid #000000;
        }

        /* 2. Tabel Rekap Area: gaya buku kas (atas-bawah tebal, baris dotted) */
        .tbl-ledger {
            border-top: 2px solid #000000;
            border-bottom: 2px solid #000000;
        }

        .tbl-ledger th {
            background: #ffffff;
            border-bottom: 1.5px solid #000000;
            font-weight: bold;
            text-align: left;
        }

        .tbl-ledger td {
            border-bottom: 1px dotted #555555;
        }

        .tbl-ledger .total-row td {
            font-weight: bold;
            border-top: 1.5px solid #000000;
            border-bottom: 2px solid #000000;
        }

        /* 3. Tabel Rincian per Area: striped & dashed vertikal */
        .tbl-area {
            border: 1px solid #000000;
        }

        .tbl-area th {
            background: #f7f7f7;
            border-bottom: 1.5px solid #000000;
            border-right: 1px dashed #666666;
            font-weight: bold;
            text-align: left;
        }

        .tbl-area td {
            border-bottom: 1px solid #cccccc;
            border-right: 1px dashed #999999;
        }

        .tbl-area tbody tr:nth-child(even) td {
            background: #fcfcfc;
        }

        .tbl-area .total-row td {
            background: #f2f2f2;
            font-weight: bold;
            border-top: 1.5px solid #000000;
            border-bottom: 1.5px solid #000000;
        }

        /* 4. Grand Total: double border */
        .tbl-grand {
            border-top: 2px solid #000000;
            border-bottom: 3px double #000000;
            margin-top: 12px;
        }

        .tbl-grand td {
            padding: 6px 8px;
            font-weight: bold;
            background: #f7f7f7;
        }

        .pdf-ttd-tbl {
            width: 100%;
            margin-top: 24px;
            border-collapse: collapse;
            font-size: 8.5pt;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .pdf-ttd-tbl td {
            border: none;
            text-align: center;
            padding: 2px 8px;
        }

        @page {
            size: A4 landscape;
            margin: 10mm;
        }

        @media print {
            body {
                padding: 0 !important;
                background: #ffffff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .no-print,
            .screen-only {
                display: none !important;
            }

            .pdf-formal-sheet {
                display: block !important;
                max-width: none !important;
            }
        }
    </style>
</head>

<body<?= $is_pdf_view ? ' onload="setTimeout(() => window.print(), 250)"' : ''; ?>>
    <?php if (!$is_pdf_view): ?>
        <?php include '../includes/navbar.php'; ?>
        <div class="container screen-only">
            <div class="page-head">
                <div class="brand-kop">
                    <span class="brand-logo-box" aria-hidden="true">GP</span>
                    <div>
                        <div style="font-size:10.5px;font-weight:900;letter-spacing:0.8px;text-transform:uppercase;color:#fef08a;">
                            Grand Parking &bull; Dokumen Resmi Owner
                        </div>
                        <h1>Laporan Pendapatan Parkir</h1>
                        <p style="font-size:13px;font-weight:700;color:#fff7ed;margin-top:3px;">
                            Periode <strong><?= htmlspecialchars($tgl_awal); ?></strong> s/d <strong><?= htmlspecialchars($tgl_akhir); ?></strong>
                            (<?= htmlspecialchars($periode_label); ?>) &bull; Area: <strong><?= htmlspecialchars($area_label); ?></strong>
                            &bull; Dicetak <?= htmlspecialchars($tgl_cetak_fmt); ?>
                        </p>
                    </div>
                </div>
                <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="index.php" class="btn btn-secondary">&larr; Ringkasan</a>
                    <a href="?<?= htmlspecialchars($pdf_view_query); ?>" target="_blank" class="btn btn-danger">Export PDF</a>
                    <a href="?<?= htmlspecialchars($export_xls_query); ?>" class="btn btn-primary">&#8681; Excel (.xls)</a>
                    <a href="?<?= htmlspecialchars($export_csv_query); ?>" class="btn btn-secondary">&#8681; CSV</a>
                </div>
            </div>

            <div class="card no-print">
                <div class="preset-bar">
                    <span class="preset-label">Periode Cepat:</span>
                    <?php
                    $presets = [
                        'hari'   => '1 Hari',
                        'minggu' => 'Minggu Ini',
                        'bulan'  => 'Bulan Ini',
                        'tahun'  => 'Tahun Ini',
                    ];
                    foreach ($presets as $key_p => $lbl_p):
                        $q_p = http_build_query($preset_base + ['periode' => $key_p]);
                        $is_active_p = ($periode_preset === $key_p);
                    ?>
                        <a href="?<?= htmlspecialchars($q_p); ?>" class="btn btn-sm <?= $is_active_p ? 'btn-primary' : 'btn-secondary'; ?>">
                            <?= htmlspecialchars($lbl_p); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <form method="GET" class="filter-grid">
                    <input type="hidden" name="periode" value="<?= htmlspecialchars($periode_preset); ?>">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="tgl_awal">Tanggal Awal</label>
                        <input type="date" id="tgl_awal" name="tgl_awal" class="form-control" value="<?= htmlspecialchars($tgl_awal); ?>">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="tgl_akhir">Tanggal Akhir</label>
                        <input type="date" id="tgl_akhir" name="tgl_akhir" class="form-control" value="<?= htmlspecialchars($tgl_akhir); ?>">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="id_area">Area Parkir</label>
                        <select id="id_area" name="id_area" class="form-control">
                            <option value="0">Semua Area</option>
                            <?php foreach ($area_options as $ar): ?>
                                <option value="<?= (int)$ar['id_area']; ?>" <?= $id_area === (int)$ar['id_area'] ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars((string)$ar['nama_area']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="status">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="keluar" <?= $status === 'keluar' ? 'selected' : ''; ?>>Lunas / Keluar</option>
                            <option value="masuk" <?= $status === 'masuk' ? 'selected' : ''; ?>>Masuk / Aktif</option>
                            <option value="semua" <?= $status === 'semua' ? 'selected' : ''; ?>>Semua Status</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="kategori">Metode Bayar</label>
                        <div style="display:flex;gap:6px;">
                            <select id="kategori" name="kategori" class="form-control">
                                <option value="semua" <?= $kategori === 'semua' ? 'selected' : ''; ?>>Semua</option>
                                <option value="tunai" <?= $kategori === 'tunai' ? 'selected' : ''; ?>>Tunai</option>
                                <option value="qris" <?= $kategori === 'qris' ? 'selected' : ''; ?>>QRIS</option>
                                <option value="ewallet" <?= $kategori === 'ewallet' ? 'selected' : ''; ?>>E-Wallet</option>
                                <option value="bank" <?= $kategori === 'bank' ? 'selected' : ''; ?>>Bank &amp; Debit</option>
                            </select>
                            <button type="submit" class="btn btn-primary">Terapkan</button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-lbl">Pendapatan Lunas</div>
                    <div class="kpi-val">Rp <?= number_format($total_pendapatan, 0, ',', '.'); ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-lbl">Transaksi Lunas</div>
                    <div class="kpi-val"><?= $total_lunas; ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-lbl">Transaksi Aktif</div>
                    <div class="kpi-val"><?= $total_aktif; ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-lbl">Total Baris Laporan</div>
                    <div class="kpi-val"><?= count($rows); ?></div>
                </div>
            </div>

            <div class="card" style="margin-bottom:20px;">
                <div class="card-title">Breakdown &amp; Grafik Metode Pembayaran (Periode Terfilter)</div>
                <div class="method-grid">
                    <?php foreach ($rekap_kategori as $key => $info):
                        $share = $total_pendapatan > 0 ? round(($info['total'] / $total_pendapatan) * 100, 1) : 0;
                    ?>
                        <div class="method-card <?= htmlspecialchars($key); ?>">
                            <div style="display:flex;justify-content:space-between;font-size:11px;font-weight:900;text-transform:uppercase;">
                                <span><?= htmlspecialchars($info['label']); ?></span>
                                <span style="font-family:'JetBrains Mono',monospace;"><?= number_format($share, 1); ?>%</span>
                            </div>
                            <div style="font-family:'JetBrains Mono',monospace;font-size:19px;font-weight:900;margin-top:4px;">
                                Rp <?= number_format($info['total'], 0, ',', '.'); ?>
                            </div>
                            <div style="font-size:11.5px;font-weight:700;color:#334155;"><?= (int)$info['jml']; ?> transaksi</div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php foreach ($rekap_kategori as $key => $info):
                    $pct = $max_kat_total > 0 ? round(($info['total'] / $max_kat_total) * 100, 1) : 0;
                ?>
                    <div class="bar-row">
                        <div style="font-size:12px;font-weight:900;text-transform:uppercase;"><?= htmlspecialchars($info['label']); ?></div>
                        <div class="bar-track">
                            <div class="bar-fill" style="width:<?= $pct; ?>%;background:<?= htmlspecialchars($info['color']); ?>;"></div>
                        </div>
                        <div style="font-family:'JetBrains Mono',monospace;font-size:12px;font-weight:800;text-align:right;">
                            Rp <?= number_format($info['total'], 0, ',', '.'); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="card">
                <div class="card-title">Rincian Transaksi</div>
                <div class="table-responsive">
                    <table class="table-grid">
                        <thead>
                            <tr>
                                <th>Tiket</th>
                                <th>Plat Nomor</th>
                                <th>Area &amp; Slot</th>
                                <th>Masuk</th>
                                <th>Keluar</th>
                                <th>Metode</th>
                                <th>Status</th>
                                <th>Biaya</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $r):
                                    $kode = 'PKR-' . str_pad((int)$r['id_parkir'], 6, '0', STR_PAD_LEFT);
                                    $is_keluar = ($r['status'] === 'keluar');
                                ?>
                                    <tr>
                                        <td style="font-family:'JetBrains Mono',monospace;font-weight:800;"><?= htmlspecialchars($kode); ?></td>
                                        <td><span class="plat-badge"><?= htmlspecialchars((string)$r['plat_nomor']); ?></span></td>
                                        <td style="font-weight:700;">
                                            <?= htmlspecialchars((string)$r['nama_area']); ?>
                                            <?= !empty($r['nomor_slot']) ? '(' . htmlspecialchars((string)$r['nomor_slot']) . ')' : ''; ?>
                                        </td>
                                        <td style="white-space:nowrap;"><?= date('d/m/Y H:i', strtotime((string)$r['waktu_masuk'])); ?></td>
                                        <td style="white-space:nowrap;">
                                            <?= !empty($r['waktu_keluar']) ? date('d/m/Y H:i', strtotime((string)$r['waktu_keluar'])) : '-'; ?>
                                        </td>
                                        <td style="font-weight:800;">
                                            <?= htmlspecialchars((string)$r['label_metode']); ?>
                                            <?php if (!empty($r['detail_bayar'])): ?>
                                                <div style="font-size:11px;color:#475569;font-weight:600;"><?= htmlspecialchars((string)$r['detail_bayar']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge" style="background:<?= $is_keluar ? '#ede6fa' : '#fef08a'; ?>;text-transform:uppercase;">
                                                <?= $is_keluar ? 'Lunas' : 'Masuk'; ?>
                                            </span>
                                        </td>
                                        <td style="font-family:'JetBrains Mono',monospace;font-weight:900;white-space:nowrap;">
                                            Rp <?= number_format((int)$r['biaya_total'], 0, ',', '.'); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" style="text-align:center;color:#64748b;padding:26px;">Tidak ada data transaksi pada filter yang dipilih.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Lembar PDF Formal (Kop Tengah + Logo GP, Dipecah per Tabel dengan Border Berbeda) -->
    <div class="pdf-formal-sheet">
        <div class="pdf-kop">
            <div class="pdf-kop-inner">
                <span class="pdf-logo-box" aria-hidden="true">GP</span>
                <div>
                    <div class="pdf-sys-name">GRAND PARKING</div>
                    <div class="pdf-doc-title">LAPORAN RESMI PENDAPATAN &amp; TRANSAKSI PARKIR</div>
                </div>
            </div>
        </div>

        <table class="pdf-meta-tbl">
            <colgroup>
                <col style="width:60%;">
                <col style="width:40%;">
            </colgroup>
            <tr>
                <td><strong>Periode</strong> : <?= htmlspecialchars($tgl_awal); ?> s/d <?= htmlspecialchars($tgl_akhir); ?> (<?= htmlspecialchars($periode_label); ?>)</td>
                <td><strong>Dicetak</strong> : <?= htmlspecialchars($tgl_cetak_fmt); ?></td>
            </tr>
            <tr>
                <td><strong>Area Parkir</strong> : <?= htmlspecialchars($area_label); ?></td>
                <td><strong>Status / Metode</strong> : <?= htmlspecialchars(strtoupper($status)); ?> / <?= htmlspecialchars(strtoupper($kategori)); ?></td>
            </tr>
            <tr>
                <td colspan="2"><strong>Ringkasan</strong> : Lunas <?= $total_lunas; ?> transaksi | Aktif <?= $total_aktif; ?> transaksi | Total Baris <?= count($rows); ?></td>
            </tr>
        </table>

        <div class="pdf-section-title">A. Rekap Metode Pembayaran (Lunas)</div>
        <table class="pdf-data-tbl tbl-grid">
            <colgroup>
                <col style="width:40%;">
                <col style="width:18%;">
                <col style="width:24%;">
                <col style="width:18%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Metode Pembayaran</th>
                    <th class="num">Jumlah Lunas</th>
                    <th class="num">Total Pendapatan (Rp)</th>
                    <th class="num">Kontribusi (%)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rekap_kategori as $info):
                    $share = $total_pendapatan > 0 ? number_format(($info['total'] / $total_pendapatan) * 100, 1, ',', '.') : '0,0';
                ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$info['label']); ?></td>
                        <td class="num"><?= (int)$info['jml']; ?></td>
                        <td class="num"><?= number_format((int)$info['total'], 0, ',', '.'); ?></td>
                        <td class="num"><?= $share; ?>%</td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td>Total Lunas</td>
                    <td class="num"><?= $total_lunas; ?></td>
                    <td class="num"><?= number_format($total_pendapatan, 0, ',', '.'); ?></td>
                    <td class="num">100,0%</td>
                </tr>
            </tbody>
        </table>

        <div class="pdf-section-title">B. Rekap Pendapatan per Area</div>
        <table class="pdf-data-tbl tbl-ledger">
            <colgroup>
                <col style="width:52%;">
                <col style="width:14%;">
                <col style="width:14%;">
                <col style="width:20%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Area Parkir</th>
                    <th class="center">Baris</th>
                    <th class="center">Lunas</th>
                    <th class="num">Total (Rp)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rekap_area) > 0): ?>
                    <?php foreach ($rekap_area as $nama_a => $info_a): ?>
                        <tr>
                            <td><?= htmlspecialchars($nama_a); ?></td>
                            <td class="center"><?= (int)$info_a['jml_baris']; ?></td>
                            <td class="center"><?= (int)$info_a['lunas']; ?></td>
                            <td class="num"><?= number_format((int)$info_a['total'], 0, ',', '.'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="center">Tidak ada data area.</td>
                    </tr>
                <?php endif; ?>
                <tr class="total-row">
                    <td>Total Semua Area</td>
                    <td class="center"><?= count($rows); ?></td>
                    <td class="center"><?= $total_lunas; ?></td>
                    <td class="num"><?= number_format($total_pendapatan, 0, ',', '.'); ?></td>
                </tr>
            </tbody>
        </table>

        <?php if (count($rows_by_area) > 0): ?>
            <?php $sec = 'C';
            foreach ($rows_by_area as $nama_a => $area_rows):
                $sub_area = 0;
                foreach ($area_rows as $ar_row) {
                    if ($ar_row['status'] === 'keluar') $sub_area += (int)$ar_row['biaya_total'];
                }
            ?>
                <div class="pdf-section-title"><?= $sec++; ?>. Rincian Tiket &amp; Transaksi - <?= htmlspecialchars($nama_a); ?></div>
                <table class="pdf-data-tbl tbl-area">
                    <colgroup>
                        <col style="width:4%;">
                        <col style="width:10%;">
                        <col style="width:9%;">
                        <col style="width:6.5%;">
                        <col style="width:6%;">
                        <col style="width:11%;">
                        <col style="width:11%;">
                        <col style="width:6%;">
                        <col style="width:11.5%;">
                        <col style="width:12%;">
                        <col style="width:7%;">
                        <col style="width:10%;">
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="center">No</th>
                            <th>Tiket</th>
                            <th>Plat</th>
                            <th>Jenis</th>
                            <th class="center">Slot</th>
                            <th>Masuk</th>
                            <th>Keluar</th>
                            <th class="center">Jam</th>
                            <th>Metode</th>
                            <th>Detail Bayar</th>
                            <th class="center">Status</th>
                            <th class="num">Biaya (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1;
                        foreach ($area_rows as $r):
                            $kode = 'PKR-' . str_pad((int)$r['id_parkir'], 6, '0', STR_PAD_LEFT);
                            $detail_fmt = trim((string)($r['detail_bayar'] ?? ''));
                            $masuk_fmt  = date('d/m/y H:i', strtotime((string)$r['waktu_masuk']));
                            $keluar_fmt = !empty($r['waktu_keluar']) ? date('d/m/y H:i', strtotime((string)$r['waktu_keluar'])) : '-';
                        ?>
                            <tr>
                                <td class="center"><?= $no++; ?></td>
                                <td><?= htmlspecialchars($kode); ?></td>
                                <td><?= htmlspecialchars(strtoupper((string)$r['plat_nomor'])); ?></td>
                                <td><?= htmlspecialchars(ucfirst((string)$r['jenis_kendaraan'])); ?></td>
                                <td class="center"><?= htmlspecialchars((string)($r['nomor_slot'] ?? '-')); ?></td>
                                <td><?= htmlspecialchars($masuk_fmt); ?></td>
                                <td><?= htmlspecialchars($keluar_fmt); ?></td>
                                <td class="center"><?= (int)($r['durasi_jam'] ?? 0); ?></td>
                                <td><?= htmlspecialchars((string)$r['label_metode']); ?></td>
                                <td><?= htmlspecialchars($detail_fmt !== '' ? $detail_fmt : '-'); ?></td>
                                <td class="center"><?= $r['status'] === 'keluar' ? 'Lunas' : 'Masuk'; ?></td>
                                <td class="num"><?= number_format((int)$r['biaya_total'], 0, ',', '.'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="11" style="text-align:right;">Subtotal <?= htmlspecialchars($nama_a); ?> (Lunas)</td>
                            <td class="num"><?= number_format($sub_area, 0, ',', '.'); ?></td>
                        </tr>
                    </tbody>
                </table>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="pdf-section-title">C. Rincian Tiket &amp; Transaksi</div>
            <table class="pdf-data-tbl tbl-area">
                <tbody>
                    <tr>
                        <td class="center">Tidak ada data transaksi pada filter yang dipilih.</td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>

        <table class="pdf-data-tbl tbl-grand">
            <colgroup>
                <col style="width:78%;">
                <col style="width:22%;">
            </colgroup>
            <tbody>
                <tr>
                    <td style="text-align:right;">GRAND TOTAL PENDAPATAN (LUNAS)</td>
                    <td class="num">Rp <?= number_format($total_pendapatan, 0, ',', '.'); ?></td>
                </tr>
            </tbody>
        </table>

        <table class="pdf-ttd-tbl">
            <colgroup>
                <col style="width:68%;">
                <col style="width:32%;">
            </colgroup>
            <tr>
                <td></td>
                <td>
                    Disahkan oleh,<br>
                    <strong>Owner Grand Parking</strong><br><br><br><br>
                    <u><?= htmlspecialchars($nama_pencetak); ?></u>
                </td>
            </tr>
        </table>
    </div>
    </body>

</html>