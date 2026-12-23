<?php
require_once 'config/koneksi.php';

/** @var mysqli $koneksi */

$plat_cari = '';
$hasil     = null;
$sudah_cari = false;

if (isset($_GET['plat'])) {
    $plat_cari  = strtoupper(trim(preg_replace('/\s+/', ' ', $_GET['plat'])));
    $sudah_cari = true;

    if ($plat_cari !== '') {
        $stmt = mysqli_prepare($koneksi, "
            SELECT t.id_parkir, t.waktu_masuk, t.waktu_keluar, t.durasi_jam, t.biaya_total, t.status,
                   k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik,
                   a.nama_area,
                   tr.tarif_per_jam
            FROM tb_transaksi t
            JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
            JOIN tb_area_parkir a ON t.id_area = a.id_area
            JOIN tb_tarif tr ON t.id_tarif = tr.id_tarif
            WHERE UPPER(k.plat_nomor) = ?
            ORDER BY FIELD(t.status, 'masuk', 'keluar'), t.waktu_masuk DESC
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "s", $plat_cari);
        mysqli_stmt_execute($stmt);
        $hasil = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Status &amp; Lokasi Parkir — Grand Parking</title>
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
            --primary-hover: #0f766e;
            --orange: #fb923c;
            --lime: #a3e635;
            --rose: #f43f5e;
            --ink: #0f172a;
            --muted: #475569;
        }

        body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 28px 16px;
            background-color: var(--bg);
            background-image:
                radial-gradient(#99f6e4 1.6px, transparent 1.6px),
                linear-gradient(to right, rgba(15, 23, 42, 0.03) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(15, 23, 42, 0.03) 1px, transparent 1px);
            background-size: 28px 28px, 56px 56px, 56px 56px;
            color: var(--ink);
            font-family: "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        .wrap {
            width: 100%;
            max-width: 520px;
        }

        .brand-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: var(--orange);
            color: var(--ink);
            border: 2px solid var(--ink);
            box-shadow: 3px 3px 0px var(--ink);
            display: grid;
            place-items: center;
            font-weight: 900;
            font-size: 14px;
            transform: rotate(-4deg);
        }

        .brand-text strong {
            display: block;
            font-size: 16px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -0.3px;
        }

        .brand-text span {
            font-size: 11.5px;
            font-weight: 700;
            color: var(--muted);
        }

        .btn-back {
            text-decoration: none;
            font-size: 12.5px;
            font-weight: 800;
            color: var(--ink);
            background: #ffffff;
            border: 2px solid var(--ink);
            box-shadow: 2px 2px 0px var(--ink);
            padding: 7px 13px;
            border-radius: 9px;
        }

        .btn-back:hover {
            background: var(--orange);
        }

        .card {
            background: var(--surface);
            border: 2.5px solid var(--ink);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 6px 6px 0px var(--ink);
            margin-bottom: 18px;
        }

        .card h1 {
            font-size: 20px;
            font-weight: 900;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .card p.sub {
            font-size: 13px;
            font-weight: 600;
            color: var(--muted);
            margin-bottom: 18px;
        }

        .search-form {
            display: flex;
            gap: 10px;
        }

        @media (max-width: 460px) {
            .search-form {
                flex-direction: column;
            }
        }

        .input-plat {
            flex: 1;
            height: 46px;
            padding: 0 14px;
            font-size: 15px;
            font-weight: 800;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: 2px solid var(--ink);
            border-radius: 10px;
            background: #ffffff;
            outline: none;
        }

        .input-plat:focus {
            background: #f0fdfa;
            box-shadow: 3px 3px 0px var(--primary);
        }

        .btn-cari {
            height: 46px;
            padding: 0 20px;
            font-size: 13.5px;
            font-weight: 800;
            color: #ffffff;
            background: var(--primary);
            border: 2px solid var(--ink);
            border-radius: 10px;
            box-shadow: 3px 3px 0px var(--ink);
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-cari:hover {
            background: var(--primary-hover);
        }

        .btn-cari:active {
            transform: translate(2px, 2px);
            box-shadow: 1px 1px 0px var(--ink);
        }

        .status-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 11px 14px;
            border-radius: 10px;
            border: 2px solid var(--ink);
            font-size: 13px;
            font-weight: 900;
            text-transform: uppercase;
            margin-bottom: 16px;
        }

        .status-parkir {
            background: var(--lime);
            color: var(--ink);
        }

        .status-selesai {
            background: #ccfbf1;
            color: #0f766e;
        }

        .status-kosong {
            background: #ffe4e6;
            color: #be123c;
            justify-content: center;
        }

        .plate-display {
            text-align: center;
            padding: 16px;
            background: #f8fafc;
            border: 2px dashed var(--ink);
            border-radius: 12px;
            margin-bottom: 16px;
        }

        .plate-display small {
            display: block;
            font-size: 11px;
            font-weight: 800;
            color: var(--muted);
            margin-bottom: 4px;
            letter-spacing: 0.6px;
        }

        .plate-display strong {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 26px;
            font-weight: 900;
            letter-spacing: 2px;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 16px;
        }

        @media (max-width: 440px) {
            .detail-grid {
                grid-template-columns: 1fr;
            }
        }

        .detail-item {
            background: #f8fafc;
            border: 2px solid var(--ink);
            border-radius: 10px;
            padding: 10px 12px;
        }

        .detail-item small {
            display: block;
            font-size: 10.5px;
            font-weight: 800;
            color: var(--muted);
            text-transform: uppercase;
            margin-bottom: 3px;
        }

        .detail-item strong {
            font-size: 13.5px;
            font-weight: 800;
            color: var(--ink);
        }

        .biaya-box {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 16px;
            background: var(--primary);
            color: #ffffff;
            border: 2px solid var(--ink);
            border-radius: 12px;
            box-shadow: 3px 3px 0px var(--ink);
            margin-bottom: 14px;
        }

        .biaya-box span {
            font-size: 12.5px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .biaya-box strong {
            font-size: 20px;
            font-weight: 900;
        }

        .btn-struk {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 42px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
            color: var(--ink);
            background: var(--orange);
            border: 2px solid var(--ink);
            border-radius: 10px;
            box-shadow: 3px 3px 0px var(--ink);
        }

        .btn-struk:hover {
            background: #fdba74;
        }
    </style>
</head>

<body>
    <div class="wrap">
        <div class="brand-top">
            <div class="brand">
                <div class="logo">GP</div>
                <div class="brand-text">
                    <strong>Grand Parking</strong>
                    <span>Cek Lokasi &amp; Durasi</span>
                </div>
            </div>
            <a href="index.php" class="btn-back">Login Staff</a>
        </div>

        <div class="card">
            <h1>Cek Parkir Kendaraan</h1>
            <p class="sub">Masukkan plat nomor untuk melihat lokasi zona, waktu masuk, dan estimasi biaya parkir.</p>

            <form method="GET" action="cek_parkir.php" class="search-form">
                <input type="text" name="plat" class="input-plat" placeholder="Contoh: D 1234 ABC"
                    value="<?= htmlspecialchars($plat_cari); ?>" required autofocus maxlength="15">
                <button type="submit" class="btn-cari">Cek Sekarang</button>
            </form>
        </div>

        <?php if ($sudah_cari && $plat_cari !== ''): ?>
            <div class="card">
                <?php if ($hasil):
                    $kode_tiket = "PKR-" . str_pad($hasil['id_parkir'], 6, '0', STR_PAD_LEFT);
                    $is_aktif   = ($hasil['status'] === 'masuk');
                ?>
                    <div class="status-banner <?= $is_aktif ? 'status-parkir' : 'status-selesai'; ?>">
                        <span><?= $is_aktif ? '● Sedang Parkir' : '✓ Sudah Keluar / Selesai'; ?></span>
                        <span><?= htmlspecialchars($kode_tiket); ?></span>
                    </div>

                    <div class="plate-display">
                        <small><?= htmlspecialchars(strtoupper($hasil['jenis_kendaraan'] . ' • ' . $hasil['warna'])); ?></small>
                        <strong><?= htmlspecialchars($hasil['plat_nomor']); ?></strong>
                    </div>

                    <div class="detail-grid">
                        <div class="detail-item">
                            <small>Lokasi Parkir</small>
                            <strong><?= htmlspecialchars($hasil['nama_area']); ?></strong>
                        </div>
                        <div class="detail-item">
                            <small>Pemilik</small>
                            <strong><?= htmlspecialchars($hasil['pemilik']); ?></strong>
                        </div>
                        <div class="detail-item">
                            <small>Waktu Masuk</small>
                            <strong><?= date('d/m/Y H:i', strtotime($hasil['waktu_masuk'])); ?></strong>
                        </div>
                        <div class="detail-item">
                            <small><?= $is_aktif ? 'Lama Parkir (Live)' : 'Waktu Keluar'; ?></small>
                            <?php if ($is_aktif): ?>
                                <strong id="durasi_live"
                                    data-masuk="<?= date('c', strtotime($hasil['waktu_masuk'])); ?>"
                                    data-tarif="<?= (int)$hasil['tarif_per_jam']; ?>">Menghitung...</strong>
                            <?php else: ?>
                                <strong><?= date('d/m/Y H:i', strtotime($hasil['waktu_keluar'])); ?> (<?= (int)$hasil['durasi_jam']; ?> Jam)</strong>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="biaya-box">
                        <span><?= $is_aktif ? 'Estimasi Biaya Sekarang' : 'Total Biaya Lunas'; ?></span>
                        <strong id="biaya_live">
                            <?= $is_aktif ? 'Rp ...' : 'Rp ' . number_format($hasil['biaya_total'], 0, ',', '.'); ?>
                        </strong>
                    </div>

                    <a href="verifikasi.php?id=<?= $hasil['id_parkir']; ?>" class="btn-struk">
                        Lihat E-Struk / Verifikasi QR
                    </a>
                <?php else: ?>
                    <div class="status-banner status-kosong">
                        &#10005; Plat nomor "<?= htmlspecialchars($plat_cari); ?>" tidak ditemukan
                    </div>
                    <p style="text-align: center; font-size: 13px; font-weight: 600; color: #475569;">
                        Pastikan penulisan spasi dan huruf plat nomor sudah sesuai (contoh: <strong>D 1234 ABC</strong>).
                    </p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        const elDurasi = document.getElementById('durasi_live');
        const elBiaya = document.getElementById('biaya_live');

        function updateLiveCek() {
            if (!elDurasi || !elBiaya) return;
            const masuk = new Date(elDurasi.dataset.masuk);
            const tarif = parseInt(elDurasi.dataset.tarif, 10) || 0;
            const now = new Date();
            const detik = Math.max(0, Math.floor((now - masuk) / 1000));

            const j = Math.floor(detik / 3600);
            const m = Math.floor((detik % 3600) / 60);

            const jamTagihan = detik <= 900 ? 0 : Math.ceil(detik / 3600);
            const total = jamTagihan * tarif;

            elDurasi.textContent = j + ' jam ' + m + ' mnt (' + jamTagihan + ' jam tagihan)';
            elBiaya.textContent = total === 0 ? 'Rp 0 (Gratis < 15 mnt)' : 'Rp ' + total.toLocaleString('id-ID');
        }

        if (elDurasi) {
            updateLiveCek();
            setInterval(updateLiveCek, 15000);
        }
    </script>
</body>

</html>