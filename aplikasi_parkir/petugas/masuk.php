<?php
// Memulai sesi, memuat koneksi DB, dan membatasi akses hanya untuk role petugas.
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

cekAkses('petugas');

$pesan_error = '';

// Mengambil area & slot awal dari query string saat petugas klik slot kosong di denah.
$area_terpilih = isset($_GET['area']) ? (int)$_GET['area'] : 0;
$slot_terpilih = isset($_GET['slot']) ? strtoupper(trim($_GET['slot'])) : '';

// Mengambil daftar area parkir & tarif untuk dropdown form dan pencocokan tarif otomatis.
$q_area = mysqli_query($koneksi, "SELECT * FROM tb_area_parkir ORDER BY id_area ASC");
$area_list = [];
while ($a = mysqli_fetch_assoc($q_area)) {
    $area_list[] = $a;
}

$q_tarif = mysqli_query($koneksi, "SELECT * FROM tb_tarif ORDER BY id_tarif ASC");
$tarif_list = [];
while ($t = mysqli_fetch_assoc($q_tarif)) {
    $tarif_list[] = $t;
}

// Menentukan batasan jenis kendaraan berdasarkan nama area (VIP/umum dibebaskan).
function deteksiJenisArea($nama_area)
{
    $nama = strtolower($nama_area);

    // Area VIP bebas untuk Motor, Mobil, maupun Lainnya
    if (strpos($nama, 'vip') !== false) {
        return '';
    }

    if (strpos($nama, 'motor') !== false) {
        return 'motor';
    }
    if (strpos($nama, 'mobil') !== false) {
        return 'mobil';
    }
    if (strpos($nama, 'lain') !== false || strpos($nama, 'truck') !== false || strpos($nama, 'bus') !== false) {
        return 'lainnya';
    }
    return ''; // Area umum / bebas
}

// Mengecek apakah area yang dikunci dari URL punya aturan jenis kendaraan tertentu.
$jenis_area_terkunci = '';
if ($area_terpilih > 0) {
    foreach ($area_list as $ar) {
        if ((int)$ar['id_area'] === $area_terpilih) {
            $jenis_area_terkunci = deteksiJenisArea($ar['nama_area']);
            break;
        }
    }
}

// Memproses submit form kendaraan masuk (validasi, cek duplikasi, auto-assign slot, simpan transaksi).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plat_nomor      = strtoupper(trim(preg_replace('/\s+/', ' ', $_POST['plat_nomor'] ?? '')));
    $jenis_kendaraan = strtolower(trim($_POST['jenis_kendaraan'] ?? 'motor'));
    $warna           = trim($_POST['warna'] ?? '');
    $pemilik         = trim($_POST['pemilik'] ?? '');
    $id_area         = (int)($_POST['id_area'] ?? 0);
    $nomor_slot      = strtoupper(trim($_POST['nomor_slot'] ?? ''));
    $id_user         = (int)$_SESSION['id_user'];

    // Mencocokkan id_tarif dengan jenis kendaraan; fallback ke tarif pertama jika tidak ada yang cocok.
    $id_tarif = 0;
    foreach ($tarif_list as $tr) {
        if (strtolower($tr['jenis_kendaraan']) === $jenis_kendaraan) {
            $id_tarif = (int)$tr['id_tarif'];
            break;
        }
    }
    if ($id_tarif === 0 && count($tarif_list) > 0) {
        $id_tarif = (int)$tarif_list[0]['id_tarif'];
    }

    if ($plat_nomor === '' || $warna === '' || $pemilik === '' || $id_area <= 0) {
        $pesan_error = 'Semua data wajib diisi lengkap.';
    } else {
        // Mengambil kapasitas & keterisian area terkini untuk validasi aturan dan kuota.
        $stmt_area = mysqli_prepare($koneksi, "SELECT nama_area, kapasitas, terisi FROM tb_area_parkir WHERE id_area = ?");
        mysqli_stmt_bind_param($stmt_area, "i", $id_area);
        mysqli_stmt_execute($stmt_area);
        $data_area = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_area));

        if (!$data_area) {
            $pesan_error = 'Area parkir tidak valid.';
        } else {
            // Memastikan jenis kendaraan sesuai peruntukan area dan slot masih tersedia.
            $jenis_wajib_area = deteksiJenisArea($data_area['nama_area']);
            if ($jenis_wajib_area !== '' && $jenis_kendaraan !== $jenis_wajib_area) {
                $pesan_error = "<strong>" . htmlspecialchars($data_area['nama_area']) . "</strong> khusus untuk <strong>" . strtoupper($jenis_wajib_area) . "</strong>. Tidak bisa memasukkan <strong>" . strtoupper(htmlspecialchars($jenis_kendaraan)) . "</strong> di area ini.";
            } elseif ((int)$data_area['terisi'] >= (int)$data_area['kapasitas']) {
                $pesan_error = 'Area parkir yang dipilih sudah penuh.';
            } else {
                // Mencegah input ganda jika plat nomor masih berstatus 'masuk'.
                $stmt_aktif = mysqli_prepare($koneksi, "
                    SELECT t.id_parkir
                    FROM tb_transaksi t
                    JOIN tb_kendaraan k ON t.id_kendaraan = k.id_kendaraan
                    WHERE UPPER(k.plat_nomor) = ? AND t.status = 'masuk'
                    LIMIT 1
                ");
                mysqli_stmt_bind_param($stmt_aktif, "s", $plat_nomor);
                mysqli_stmt_execute($stmt_aktif);
                $cek_aktif = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_aktif));

                if ($cek_aktif) {
                    $pesan_error = "Kendaraan dengan plat <strong>" . htmlspecialchars($plat_nomor) . "</strong> masih tercatat sedang parkir.";
                } else {
                    // Auto-assign slot kosong pertama jika nomor_slot dikosongkan.
                    if ($nomor_slot === '') {
                        $kode_area = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $data_area['nama_area']), 4, 1));
                        if (empty($kode_area)) {
                            $kode_area = "P" . $id_area;
                        }

                        $terpakai = [];
                        $stmt_terpakai = mysqli_prepare($koneksi, "
                            SELECT nomor_slot FROM tb_transaksi
                            WHERE id_area = ? AND status = 'masuk' AND nomor_slot IS NOT NULL AND nomor_slot != ''
                        ");
                        mysqli_stmt_bind_param($stmt_terpakai, "i", $id_area);
                        mysqli_stmt_execute($stmt_terpakai);
                        $res_terpakai = mysqli_stmt_get_result($stmt_terpakai);
                        while ($rt = mysqli_fetch_assoc($res_terpakai)) {
                            $terpakai[strtoupper(trim($rt['nomor_slot']))] = true;
                        }

                        $kapasitas = (int)$data_area['kapasitas'];
                        for ($i = 1; $i <= $kapasitas; $i++) {
                            $calon_slot = $kode_area . "-" . str_pad($i, 2, "0", STR_PAD_LEFT);
                            if (!isset($terpakai[$calon_slot])) {
                                $nomor_slot = $calon_slot;
                                break;
                            }
                        }
                    }

                    // Mengecek bentrok slot sebelum menyimpan transaksi baru.
                    $slot_dipakai = false;
                    if ($nomor_slot !== '') {
                        $stmt_slot = mysqli_prepare($koneksi, "
                            SELECT id_parkir FROM tb_transaksi
                            WHERE id_area = ? AND UPPER(nomor_slot) = ? AND status = 'masuk'
                            LIMIT 1
                        ");
                        mysqli_stmt_bind_param($stmt_slot, "is", $id_area, $nomor_slot);
                        mysqli_stmt_execute($stmt_slot);
                        $cek_slot = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_slot));
                        if ($cek_slot) {
                            $slot_dipakai = true;
                        }
                    }

                    if ($slot_dipakai) {
                        $pesan_error = "Slot <strong>" . htmlspecialchars($nomor_slot) . "</strong> sudah terisi kendaraan lain. Pilih slot kosong lainnya.";
                    } else {
                        // Upsert data master kendaraan: update jika plat sudah ada, insert jika baru.
                        $stmt_k = mysqli_prepare($koneksi, "SELECT id_kendaraan FROM tb_kendaraan WHERE UPPER(plat_nomor) = ? LIMIT 1");
                        mysqli_stmt_bind_param($stmt_k, "s", $plat_nomor);
                        mysqli_stmt_execute($stmt_k);
                        $data_k = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_k));

                        if ($data_k) {
                            $id_kendaraan = (int)$data_k['id_kendaraan'];
                            $stmt_uk = mysqli_prepare($koneksi, "UPDATE tb_kendaraan SET jenis_kendaraan = ?, warna = ?, pemilik = ? WHERE id_kendaraan = ?");
                            mysqli_stmt_bind_param($stmt_uk, "sssi", $jenis_kendaraan, $warna, $pemilik, $id_kendaraan);
                            mysqli_stmt_execute($stmt_uk);
                        } else {
                            $stmt_ik = mysqli_prepare($koneksi, "INSERT INTO tb_kendaraan (plat_nomor, jenis_kendaraan, warna, pemilik, id_user) VALUES (?, ?, ?, ?, ?)");
                            mysqli_stmt_bind_param($stmt_ik, "ssssi", $plat_nomor, $jenis_kendaraan, $warna, $pemilik, $id_user);
                            mysqli_stmt_execute($stmt_ik);
                            $id_kendaraan = mysqli_insert_id($koneksi);
                        }

                        // Menyimpan transaksi masuk lalu menaikkan counter terisi pada area parkir.
                        $slot_db = ($nomor_slot !== '') ? $nomor_slot : null;
                        $waktu_masuk = date('Y-m-d H:i:s');

                        $stmt_ins = mysqli_prepare($koneksi, "
                            INSERT INTO tb_transaksi (id_kendaraan, waktu_masuk, id_tarif, id_user, id_area, nomor_slot, status)
                            VALUES (?, ?, ?, ?, ?, ?, 'masuk')
                        ");
                        mysqli_stmt_bind_param($stmt_ins, "isiiis", $id_kendaraan, $waktu_masuk, $id_tarif, $id_user, $id_area, $slot_db);

                        if (mysqli_stmt_execute($stmt_ins)) {
                            $id_parkir_baru = (int)mysqli_insert_id($koneksi);
                            $stmt_up = mysqli_prepare($koneksi, "UPDATE tb_area_parkir SET terisi = terisi + 1 WHERE id_area = ?");
                            mysqli_stmt_bind_param($stmt_up, "i", $id_area);
                            mysqli_stmt_execute($stmt_up);

                            $kode_tiket_log = 'PKR-' . str_pad($id_parkir_baru, 6, '0', STR_PAD_LEFT);
                            catatLog($koneksi, $id_user, "Petugas mencatat kendaraan masuk {$kode_tiket_log}: {$plat_nomor}, area {$data_area['nama_area']}, slot " . ($nomor_slot !== '' ? $nomor_slot : 'AUTO'));

                            header("Location: index.php?pesan=sukses_masuk");
                            exit;
                        } else {
                            $pesan_error = 'Gagal menyimpan transaksi masuk: ' . mysqli_error($koneksi);
                        }
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Kendaraan Masuk — Grand Parking</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .form-wrap {
            max-width: 620px;
            margin: 0 auto;
        }

        .slot-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: #ecfccb;
            border: 2.5px solid #0f172a;
            border-radius: 10px;
            box-shadow: 3px 3px 0px #0f172a;
            margin-bottom: 18px;
            font-size: 13px;
            font-weight: 800;
        }

        .slot-banner strong {
            font-family: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 15px;
            background: #fde047;
            border: 2px solid #0f172a;
            padding: 2px 10px;
            border-radius: 6px;
        }

        .form-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .info-rule {
            font-size: 11.5px;
            font-weight: 700;
            color: #0f766e;
            margin-top: 4px;
        }

        @media (max-width: 560px) {
            .form-grid-2 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="form-wrap">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
                <div>
                    <h1 style="font-size: 22px; font-weight: 900; text-transform: uppercase;">Input Kendaraan Masuk</h1>
                    <p style="font-size: 13px; font-weight: 600; color: #475569;">Kosongkan nomor slot agar sistem otomatis memilih slot kosong pertama sesuai area.</p>
                </div>
                <a href="index.php" class="btn btn-secondary">&larr; Kembali</a>
            </div>

            <?php if ($pesan_error !== ''): ?>
                <div class="alert alert-danger"><?= $pesan_error; ?></div>
            <?php endif; ?>

            <div class="card">
                <?php if ($slot_terpilih !== ''): ?>
                    <div class="slot-banner">
                        <span>Slot Dipilih dari Denah (Terkunci):</span>
                        <strong><?= htmlspecialchars($slot_terpilih); ?></strong>
                    </div>
                <?php endif; ?>

                <form method="POST" action="masuk.php">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="plat_nomor">Plat Nomor</label>
                            <input type="text" id="plat_nomor" name="plat_nomor" class="form-control"
                                placeholder="Contoh: D 1234 ABC" required autofocus maxlength="15"
                                style="text-transform: uppercase; font-family: ui-monospace, monospace; font-weight: 800;"
                                value="<?= htmlspecialchars($_POST['plat_nomor'] ?? ''); ?>">
                        </div>

                        <div class="form-group">
                            <label for="jenis_kendaraan">Jenis Kendaraan</label>
                            <?php if ($jenis_area_terkunci !== ''): ?>
                                <input type="hidden" name="jenis_kendaraan" id="jenis_hidden" value="<?= htmlspecialchars($jenis_area_terkunci); ?>">
                            <?php endif; ?>
                            <select id="jenis_kendaraan" <?= $jenis_area_terkunci !== '' ? 'disabled' : 'name="jenis_kendaraan"'; ?> class="form-control" required
                                style="<?= $jenis_area_terkunci !== '' ? 'background:#e2e8f0; cursor:not-allowed; opacity:0.9;' : ''; ?>">
                                <option value="motor" <?= (($_POST['jenis_kendaraan'] ?? $jenis_area_terkunci) === 'motor') ? 'selected' : ''; ?>>Motor</option>
                                <option value="mobil" <?= (($_POST['jenis_kendaraan'] ?? $jenis_area_terkunci) === 'mobil') ? 'selected' : ''; ?>>Mobil</option>
                                <option value="lainnya" <?= (($_POST['jenis_kendaraan'] ?? $jenis_area_terkunci) === 'lainnya') ? 'selected' : ''; ?>>Lainnya</option>
                            </select>
                            <div id="infoJenisArea" class="info-rule">
                                <?= $jenis_area_terkunci !== '' ? 'Otomatis terkunci ke ' . strtoupper($jenis_area_terkunci) . ' sesuai area.' : ''; ?>
                            </div>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="warna">Warna Kendaraan</label>
                            <input type="text" id="warna" name="warna" class="form-control"
                                placeholder="Contoh: Hitam" required
                                value="<?= htmlspecialchars($_POST['warna'] ?? ''); ?>">
                        </div>

                        <div class="form-group">
                            <label for="pemilik">Nama Pemilik</label>
                            <input type="text" id="pemilik" name="pemilik" class="form-control"
                                placeholder="Contoh: Budi Santoso" required
                                value="<?= htmlspecialchars($_POST['pemilik'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="id_area">Area Parkir <?= $area_terpilih > 0 ? '<span style="color:#0d9488;">(Terkunci)</span>' : ''; ?></label>
                            <?php if ($area_terpilih > 0): ?>
                                <input type="hidden" name="id_area" value="<?= $area_terpilih; ?>">
                            <?php endif; ?>
                            <select id="id_area" <?= $area_terpilih > 0 ? 'disabled' : 'name="id_area"'; ?> class="form-control" required
                                onchange="syncJenisDenganArea()"
                                style="<?= $area_terpilih > 0 ? 'background:#e2e8f0; cursor:not-allowed; opacity:0.9;' : ''; ?>">
                                <option value="">-- Pilih Area --</option>
                                <?php foreach ($area_list as $ar):
                                    $sisa = max(0, (int)$ar['kapasitas'] - (int)$ar['terisi']);
                                    $selected = ((int)($_POST['id_area'] ?? $area_terpilih) === (int)$ar['id_area']) ? 'selected' : '';
                                    $jenis_ar = deteksiJenisArea($ar['nama_area']);
                                ?>
                                    <option value="<?= $ar['id_area']; ?>" data-jenis="<?= htmlspecialchars($jenis_ar); ?>" <?= $selected; ?> <?= $sisa === 0 ? 'disabled' : ''; ?>>
                                        <?= htmlspecialchars($ar['nama_area']); ?> (Sisa: <?= $sisa; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="nomor_slot">Nomor Slot Parkir <?= $slot_terpilih !== '' ? '<span style="color:#0d9488;">(Terkunci)</span>' : ''; ?></label>
                            <input type="text" id="nomor_slot" name="nomor_slot" class="form-control"
                                placeholder="Otomatis jika dikosongkan" maxlength="10"
                                <?= $slot_terpilih !== '' ? 'readonly' : ''; ?>
                                style="text-transform: uppercase; font-family: ui-monospace, monospace; font-weight: 800; <?= $slot_terpilih !== '' ? 'background:#e2e8f0; cursor:not-allowed;' : ''; ?>"
                                value="<?= htmlspecialchars($_POST['nomor_slot'] ?? $slot_terpilih); ?>">
                        </div>
                    </div>

                    <div style="display: flex; gap: 10px; margin-top: 8px;">
                        <button type="submit" class="btn btn-primary" style="flex: 1;">Simpan Kendaraan Masuk</button>
                        <a href="index.php" class="btn btn-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Menyelaraskan dropdown jenis kendaraan dengan batasan area (kecuali saat area terkunci dari URL).
        function syncJenisDenganArea() {
            const selArea = document.getElementById('id_area');
            const selJenis = document.getElementById('jenis_kendaraan');
            const infoEl = document.getElementById('infoJenisArea');

            if (!selArea || selArea.disabled) return;

            const opt = selArea.options[selArea.selectedIndex];
            const jenisWajib = opt ? (opt.dataset.jenis || '') : '';

            for (let i = 0; i < selJenis.options.length; i++) {
                selJenis.options[i].disabled = false;
            }

            if (jenisWajib !== '') {
                selJenis.value = jenisWajib;
                for (let i = 0; i < selJenis.options.length; i++) {
                    if (selJenis.options[i].value !== jenisWajib) {
                        selJenis.options[i].disabled = true;
                    }
                }
                if (infoEl) {
                    infoEl.textContent = 'Area ini khusus ' + jenisWajib.toUpperCase() + '.';
                }
            } else {
                if (infoEl) {
                    infoEl.textContent = '';
                }
            }
        }

        syncJenisDenganArea();
    </script>

</body>

</html>