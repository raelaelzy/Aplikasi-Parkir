<?php
// Prosedur untuk mencatat aktivitas ke tb_log_aktivitas
function catatLog($koneksi, $id_user, $aktivitas)
{
    if (!($koneksi instanceof mysqli)) {
        return false;
    }

    $id_user   = (int)$id_user;
    $aktivitas = trim((string)$aktivitas);
    if ($id_user <= 0 || $aktivitas === '') {
        return false;
    }

    $waktu = date('Y-m-d H:i:s');
    $stmt  = mysqli_prepare(
        $koneksi,
        "INSERT INTO tb_log_aktivitas (id_user, aktivitas, waktu_aktivitas) VALUES (?, ?, ?)"
    );
    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, "iss", $id_user, $aktivitas, $waktu);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

// Helper untuk membersihkan sesi & cookie sesi secara penuh
function hancurkanSesiTotal()
{
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

// Pengecekan timeout sesi tidak aktif (default 1800 detik = 30 menit)
function cekTimeoutSesi($timeout_detik = 1800)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
        return;
    }

    $batas = max(60, (int)$timeout_detik);
    $sekarang = time();
    $aktivitas_terakhir = (int)($_SESSION['last_activity'] ?? 0);

    if ($aktivitas_terakhir > 0 && ($sekarang - $aktivitas_terakhir) > $batas) {
        hancurkanSesiTotal();
        header("Location: ../index.php?pesan=timeout");
        exit;
    }

    $_SESSION['last_activity'] = $sekarang;
}

// Prosedur untuk mengecek hak akses (Role) di setiap halaman
function cekAkses($role_diizinkan, $timeout_detik = 1800)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $role_valid = ['admin', 'petugas', 'owner'];

    if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
        header("Location: ../index.php?pesan=belum_login");
        exit;
    }

    cekTimeoutSesi($timeout_detik);

    $role_sesi = strtolower(trim((string)($_SESSION['role'] ?? '')));
    if (!in_array($role_sesi, $role_valid, true)) {
        hancurkanSesiTotal();
        header("Location: ../index.php?pesan=akses_ditolak");
        exit;
    }

    $role_target = strtolower(trim((string)$role_diizinkan));
    if ($role_sesi !== $role_target) {
        header("Location: ../" . $role_sesi . "/index.php");
        exit;
    }
}

// Helper CSRF untuk form aksi POST (admin, petugas, owner)
function csrf_token()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_aksi'])) {
        $_SESSION['csrf_aksi'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_aksi'];
}

function csrf_field()
{
    $token = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

function csrf_verify()
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return true;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $posted = (string)($_POST['csrf_token'] ?? '');
    $stored = (string)($_SESSION['csrf_aksi'] ?? '');
    return ($stored !== '' && $posted !== '' && hash_equals($stored, $posted));
}