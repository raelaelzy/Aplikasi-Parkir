<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

cekAkses('admin');

$pesan_sukses = '';
$pesan_error  = '';

// TAMBAH USER BARU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_user'])) {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = strtolower(trim($_POST['username'] ?? ''));
    $password     = $_POST['password'] ?? '';
    $role         = strtolower(trim($_POST['role'] ?? 'petugas'));
    $status_aktif = isset($_POST['status_aktif']) ? 1 : 0;

    if (!in_array($role, ['admin', 'petugas', 'owner'], true)) {
        $role = 'petugas';
    }

    if ($nama_lengkap === '' || $username === '' || strlen($password) < 4) {
        $pesan_error = 'Nama lengkap, username, dan password (minimal 4 karakter) wajib diisi.';
    } else {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT id_user FROM tb_user WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_cek, "s", $username);
        mysqli_stmt_execute($stmt_cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek))) {
            $pesan_error = 'Username <strong>' . htmlspecialchars($username) . '</strong> sudah digunakan.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($koneksi, "INSERT INTO tb_user (nama_lengkap, username, password, role, status_aktif) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "ssssi", $nama_lengkap, $username, $hash, $role, $status_aktif);
            if (mysqli_stmt_execute($stmt)) {
                catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin membuat akun '{$username}' dengan role {$role} (" . ($status_aktif ? 'aktif' : 'nonaktif') . ')');
                $pesan_sukses = 'Akun <strong>' . htmlspecialchars($username) . '</strong> berhasil dibuat.';
            } else {
                $pesan_error = 'Gagal membuat akun: ' . mysqli_error($koneksi);
            }
        }
    }
}

// UPDATE USER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_user'])) {
    $id_user      = (int)($_POST['id_user'] ?? 0);
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = strtolower(trim($_POST['username'] ?? ''));
    $password     = $_POST['password'] ?? '';
    $role         = strtolower(trim($_POST['role'] ?? 'petugas'));
    $status_aktif = isset($_POST['status_aktif']) ? 1 : 0;

    if (!in_array($role, ['admin', 'petugas', 'owner'], true)) {
        $role = 'petugas';
    }

    if ($id_user <= 0 || $nama_lengkap === '' || $username === '') {
        $pesan_error = 'Data edit akun tidak valid.';
    } else {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT id_user FROM tb_user WHERE username = ? AND id_user != ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_cek, "si", $username, $id_user);
        mysqli_stmt_execute($stmt_cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek))) {
            $pesan_error = 'Username <strong>' . htmlspecialchars($username) . '</strong> sudah dipakai akun lain.';
        } else {
            if ($password !== '') {
                if (strlen($password) < 4) {
                    $pesan_error = 'Password baru minimal 4 karakter.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = mysqli_prepare($koneksi, "UPDATE tb_user SET nama_lengkap = ?, username = ?, password = ?, role = ?, status_aktif = ? WHERE id_user = ?");
                    mysqli_stmt_bind_param($stmt, "ssssii", $nama_lengkap, $username, $hash, $role, $status_aktif, $id_user);
                }
            } else {
                $stmt = mysqli_prepare($koneksi, "UPDATE tb_user SET nama_lengkap = ?, username = ?, role = ?, status_aktif = ? WHERE id_user = ?");
                mysqli_stmt_bind_param($stmt, "sssii", $nama_lengkap, $username, $role, $status_aktif, $id_user);
            }

            if ($pesan_error === '' && isset($stmt) && mysqli_stmt_execute($stmt)) {
                catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin memperbarui akun '{$username}' (ID {$id_user}), role {$role}, status " . ($status_aktif ? 'aktif' : 'nonaktif') . ($password !== '' ? ', termasuk mengganti password' : ''));
                header("Location: user.php?pesan=sukses_edit");
                exit;
            } elseif ($pesan_error === '') {
                $pesan_error = 'Gagal memperbarui akun: ' . mysqli_error($koneksi);
            }
        }
    }
}

// TOGGLE STATUS AKTIF / NONAKTIF
if (isset($_GET['toggle'])) {
    $id_toggle = (int)$_GET['toggle'];
    if ($id_toggle === (int)($_SESSION['id_user'] ?? 0)) {
        $pesan_error = 'Tidak bisa menonaktifkan akun yang sedang Anda gunakan.';
    } elseif ($id_toggle > 0) {
        $stmt_target = mysqli_prepare($koneksi, "SELECT username, status_aktif FROM tb_user WHERE id_user = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_target, "i", $id_toggle);
        mysqli_stmt_execute($stmt_target);
        $target_user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_target));
        $stmt_t = mysqli_prepare($koneksi, "UPDATE tb_user SET status_aktif = IF(status_aktif = 1, 0, 1) WHERE id_user = ?");
        mysqli_stmt_bind_param($stmt_t, "i", $id_toggle);
        if (mysqli_stmt_execute($stmt_t) && mysqli_stmt_affected_rows($stmt_t) > 0 && $target_user) {
            $status_baru = ((int)$target_user['status_aktif'] === 1) ? 'nonaktif' : 'aktif';
            catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin mengubah status akun '{$target_user['username']}' menjadi {$status_baru}");
            header("Location: user.php?pesan=sukses_status");
            exit;
        }
        $pesan_error = 'Akun tidak ditemukan atau status gagal diubah.';
    }
}

// HAPUS USER
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    if ($id_hapus === (int)($_SESSION['id_user'] ?? 0)) {
        $pesan_error = 'Tidak bisa menghapus akun yang sedang aktif login.';
    } elseif ($id_hapus > 0) {
        $stmt_target = mysqli_prepare($koneksi, "SELECT username FROM tb_user WHERE id_user = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_target, "i", $id_hapus);
        mysqli_stmt_execute($stmt_target);
        $target_user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_target));
        $stmt_del = mysqli_prepare($koneksi, "DELETE FROM tb_user WHERE id_user = ?");
        mysqli_stmt_bind_param($stmt_del, "i", $id_hapus);
        if (mysqli_stmt_execute($stmt_del)) {
            if ($target_user) {
                catatLog($koneksi, (int)($_SESSION['id_user'] ?? 0), "Admin menghapus akun '{$target_user['username']}' (ID {$id_hapus})");
            }
            header("Location: user.php?pesan=sukses_hapus");
            exit;
        } else {
            $pesan_error = 'Gagal menghapus akun (akun mungkin tercatat pada riwayat transaksi).';
        }
    }
}

if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'sukses_edit')   $pesan_sukses = 'Data akun berhasil diperbarui.';
    if ($_GET['pesan'] === 'sukses_status') $pesan_sukses = 'Status aktif akun berhasil diubah.';
    if ($_GET['pesan'] === 'sukses_hapus')  $pesan_sukses = 'Akun berhasil dihapus.';
}

// DATA UNTUK MODE EDIT
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int)$_GET['edit'];
    $stmt_e = mysqli_prepare($koneksi, "SELECT id_user, nama_lengkap, username, role, status_aktif FROM tb_user WHERE id_user = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_e, "i", $id_edit);
    mysqli_stmt_execute($stmt_e);
    $data_edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_e));
}

// AMBIL DAFTAR USER & HITUNG ROLE
$q_user     = mysqli_query($koneksi, "SELECT id_user, nama_lengkap, username, role, status_aktif FROM tb_user ORDER BY id_user ASC");
$user_list  = [];
$cnt_admin  = 0;
$cnt_petugas = 0;
$cnt_owner  = 0;
while ($u = mysqli_fetch_assoc($q_user)) {
    $user_list[] = $u;
    $r = strtolower($u['role']);
    if ($r === 'admin')   $cnt_admin++;
    elseif ($r === 'owner') $cnt_owner++;
    else                    $cnt_petugas++;
}

function renderRoleBadge($role)
{
    $r = strtolower(trim($role));
    if ($r === 'admin') {
        return '<span class="role-badge rb-admin">Admin</span>';
    }
    if ($r === 'owner') {
        return '<span class="role-badge rb-owner">Owner</span>';
    }
    return '<span class="role-badge rb-petugas">Petugas</span>';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengguna — Grand Parking</title>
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 24px;
        }

        @media (max-width: 900px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }

        .stat-card {
            border: 3px solid #0f172a;
            border-radius: 12px;
            padding: 16px 18px;
            box-shadow: 5px 5px 0px #0f172a;
            transition: transform 0.14s ease, box-shadow 0.14s ease;
        }

        .stat-card:hover {
            transform: translate(-2px, -2px);
            box-shadow: 7px 7px 0px #0f172a;
        }

        .sc-yellow {
            background: #fef08a;
        }

        .sc-teal {
            background: #ccfbf1;
        }

        .sc-lime {
            background: #ecfccb;
        }

        .sc-orange {
            background: #ffedd5;
        }

        .stat-label {
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            color: #334155;
            letter-spacing: 0.4px;
        }

        .stat-val {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 26px;
            font-weight: 900;
            color: #0f172a;
            margin-top: 4px;
        }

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

        .role-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            border: 2px solid #0f172a;
            box-shadow: 1.5px 1.5px 0px #0f172a;
        }

        .rb-admin {
            background: #fde047;
            color: #0f172a;
        }

        .rb-petugas {
            background: #ccfbf1;
            color: #0f766e;
        }

        .rb-owner {
            background: #ffedd5;
            color: #c2410c;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            border: 1.5px solid #0f172a;
        }

        .sp-aktif {
            background: #a3e635;
            color: #0f172a;
        }

        .sp-nonaktif {
            background: #ffe4e6;
            color: #be123c;
        }

        .username-code {
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 12px;
            font-weight: 800;
            background: #f1f5f9;
            border: 1.5px solid #0f172a;
            padding: 2px 7px;
            border-radius: 6px;
        }

        .check-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px;
            background: #f8fafc;
            border: 2px solid #0f172a;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
        }

        .check-wrap input {
            width: 18px;
            height: 18px;
            accent-color: #0d9488;
            cursor: pointer;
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
                <h1>Kelola Pengguna</h1>
                <p>Atur akun Admin, Petugas, dan Owner beserta status aktif sistem Grand Parking.</p>
            </div>
            <a href="index.php" class="btn btn-secondary">&larr; Dashboard &amp; Denah</a>
        </div>

        <?php if ($pesan_sukses !== ''): ?>
            <div class="alert alert-success">&#10003; <?= $pesan_sukses; ?></div>
        <?php endif; ?>

        <?php if ($pesan_error !== ''): ?>
            <div class="alert alert-danger">&#10005; <?= $pesan_error; ?></div>
        <?php endif; ?>

        <!-- STATISTIK ROLE -->
        <div class="stats-grid">
            <div class="stat-card sc-yellow">
                <div class="stat-label">Total Akun</div>
                <div class="stat-val"><?= count($user_list); ?></div>
            </div>
            <div class="stat-card sc-teal">
                <div class="stat-label">Petugas</div>
                <div class="stat-val"><?= $cnt_petugas; ?></div>
            </div>
            <div class="stat-card sc-lime">
                <div class="stat-label">Admin</div>
                <div class="stat-val"><?= $cnt_admin; ?></div>
            </div>
            <div class="stat-card sc-orange">
                <div class="stat-label">Owner</div>
                <div class="stat-val"><?= $cnt_owner; ?></div>
            </div>
        </div>

        <div class="layout-split">
            <!-- FORM TAMBAH / EDIT -->
            <div class="card">
                <div class="card-title">
                    <?= $data_edit ? 'Edit Akun <span class="edit-badge">Mode Edit</span>' : '+ Tambah Akun Baru'; ?>
                </div>

                <form method="POST" action="user.php">
                    <?php if ($data_edit): ?>
                        <input type="hidden" name="id_user" value="<?= (int)$data_edit['id_user']; ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="nama_lengkap">Nama Lengkap</label>
                        <input type="text" id="nama_lengkap" name="nama_lengkap" class="form-control"
                            placeholder="Contoh: Raka Pratama" required
                            value="<?= htmlspecialchars($data_edit['nama_lengkap'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" class="form-control"
                            placeholder="Contoh: petugas02" required
                            style="font-family: 'JetBrains Mono', ui-monospace, monospace; font-weight: 800;"
                            value="<?= htmlspecialchars($data_edit['username'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="password"><?= $data_edit ? 'Password Baru (Opsional)' : 'Password'; ?></label>
                        <input type="password" id="password" name="password" class="form-control"
                            placeholder="<?= $data_edit ? 'Kosongkan jika tidak diubah' : 'Minimal 4 karakter'; ?>"
                            <?= $data_edit ? '' : 'required'; ?>>
                    </div>

                    <div class="form-group">
                        <label for="role">Role Akses</label>
                        <select id="role" name="role" class="form-control" required>
                            <option value="petugas" <?= (strtolower($data_edit['role'] ?? 'petugas') === 'petugas') ? 'selected' : ''; ?>>Petugas</option>
                            <option value="admin" <?= (strtolower($data_edit['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                            <option value="owner" <?= (strtolower($data_edit['role'] ?? '') === 'owner') ? 'selected' : ''; ?>>Owner</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="check-wrap">
                            <input type="checkbox" name="status_aktif" value="1"
                                <?= (!isset($data_edit) || (int)$data_edit['status_aktif'] === 1) ? 'checked' : ''; ?>>
                            <span>Akun Aktif (Diizinkan Login)</span>
                        </label>
                    </div>

                    <div style="display: flex; gap: 8px; margin-top: 14px;">
                        <?php if ($data_edit): ?>
                            <button type="submit" name="edit_user" class="btn btn-primary" style="flex: 1;">Simpan Perubahan</button>
                            <a href="user.php" class="btn btn-secondary">Batal</a>
                        <?php else: ?>
                            <button type="submit" name="tambah_user" class="btn btn-primary" style="width: 100%;">+ Simpan Akun</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- TABEL USER -->
            <div class="card">
                <div class="card-title">Daftar Pengguna Sistem</div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama &amp; Username</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($user_list) > 0): ?>
                                <?php foreach ($user_list as $i => $u):
                                    $is_aktif = ((int)$u['status_aktif'] === 1);
                                    $is_self  = ((int)$u['id_user'] === (int)($_SESSION['id_user'] ?? 0));
                                ?>
                                    <tr>
                                        <td style="font-weight: 800; color: #475569;"><?= $i + 1; ?></td>
                                        <td>
                                            <div style="font-weight: 800; color: #0f172a;"><?= htmlspecialchars($u['nama_lengkap']); ?></div>
                                            <div style="margin-top: 3px;">
                                                <span class="username-code">@<?= htmlspecialchars($u['username']); ?></span>
                                                <?php if ($is_self): ?>
                                                    <span style="font-size: 10.5px; font-weight: 900; color: #0d9488; margin-left: 4px;">(Anda)</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td><?= renderRoleBadge($u['role']); ?></td>
                                        <td>
                                            <span class="status-pill <?= $is_aktif ? 'sp-aktif' : 'sp-nonaktif'; ?>">
                                                <?= $is_aktif ? '● Aktif' : '✕ Nonaktif'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="aksi-group">
                                                <a href="user.php?edit=<?= (int)$u['id_user']; ?>" class="btn btn-sm btn-secondary">Edit</a>
                                                <?php if (!$is_self): ?>
                                                    <a href="user.php?toggle=<?= (int)$u['id_user']; ?>" class="btn btn-sm btn-secondary">
                                                        <?= $is_aktif ? 'Nonaktifkan' : 'Aktifkan'; ?>
                                                    </a>
                                                    <a href="user.php?hapus=<?= (int)$u['id_user']; ?>" class="btn btn-sm btn-danger"
                                                        onclick="return confirm('Hapus akun @<?= htmlspecialchars(addslashes($u['username'])); ?>?')">
                                                        Hapus
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; color: #475569; font-weight: 600; padding: 32px;">
                                        Belum ada data pengguna.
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