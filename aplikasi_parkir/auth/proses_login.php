<?php
// Memulai sesi dan memuat koneksi DB + fungsi keamanan/log.
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli $koneksi */

$allowed_roles = ['admin', 'petugas', 'owner'];

// Hanya redirect otomatis saat bukan POST agar submit login akun baru tetap diproses.
if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' &&
    isset($_SESSION['login']) && $_SESSION['login'] === true
) {
    $role_sesi = strtolower(trim((string)($_SESSION['role'] ?? '')));
    if (in_array($role_sesi, $allowed_roles, true)) {
        header("Location: ../" . $role_sesi . "/index.php");
        exit;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['btn_login'])) {
    // Validasi token CSRF menggunakan perbandingan waktu konstan.
    $posted_csrf = (string)($_POST['csrf_login'] ?? '');
    $stored_csrf = (string)($_SESSION['csrf_login'] ?? '');
    if ($stored_csrf === '' || $posted_csrf === '' || !hash_equals($stored_csrf, $posted_csrf)) {
        header("Location: ../index.php?pesan=csrf");
        exit;
    }
    unset($_SESSION['csrf_login']);

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || trim($password) === '') {
        header("Location: ../index.php?pesan=gagal");
        exit;
    }

    // Ambil user berdasarkan username saja agar bisa bedakan password salah vs akun tidak ada.
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT id_user, nama_lengkap, username, password, role, status_aktif FROM tb_user WHERE username = ? LIMIT 1"
    );
    if (!$stmt) {
        error_log('LOGIN_PREPARE_ERR: ' . mysqli_error($koneksi));
        header("Location: ../index.php?pesan=gagal");
        exit;
    }

    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $data = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$data) {
        header("Location: ../index.php?pesan=gagal");
        exit;
    }

    // Kompatibel dengan bcrypt/argon2 sekaligus hash MD5 legacy di tb_user.
    $db_pass = (string)($data['password'] ?? '');
    $password_valid = false;
    if (
        str_starts_with($db_pass, '$2y$') ||
        str_starts_with($db_pass, '$2a$') ||
        str_starts_with($db_pass, '$argon2')
    ) {
        $password_valid = password_verify($password, $db_pass);
    } else {
        $password_valid = hash_equals(strtolower($db_pass), md5($password));
    }

    if (!$password_valid) {
        header("Location: ../index.php?pesan=gagal");
        exit;
    }

    if ((int)$data['status_aktif'] !== 1) {
        header("Location: ../index.php?pesan=nonaktif");
        exit;
    }

    $role_db = strtolower(trim((string)$data['role']));
    if (!in_array($role_db, $allowed_roles, true)) {
        header("Location: ../index.php?pesan=akses_ditolak");
        exit;
    }

    // Regenerasi ID sesi setelah login sukses + catat aktivitas awal untuk timeout 5 menit.
    session_regenerate_id(true);
    $_SESSION['login']         = true;
    $_SESSION['id_user']       = (int)$data['id_user'];
    $_SESSION['nama_lengkap']  = (string)$data['nama_lengkap'];
    $_SESSION['username']      = (string)$data['username'];
    $_SESSION['role']          = $role_db;
    $_SESSION['last_activity'] = time();

    catatLog($koneksi, (int)$data['id_user'], "Login ke dalam sistem sebagai " . $role_db);

    header("Location: ../" . $role_db . "/index.php");
    exit;
}

header("Location: ../index.php");
exit;
