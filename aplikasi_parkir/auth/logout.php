<?php
session_start();
require_once '../config/koneksi.php';
require_once '../config/fungsi.php';

/** @var mysqli|null $koneksi */

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $posted = (string)($_POST['csrf_logout'] ?? '');
    $stored = (string)($_SESSION['csrf_logout'] ?? '');
    if ($stored !== '' && $posted !== '' && hash_equals($stored, $posted)) {
        if (!empty($_SESSION['id_user']) && isset($koneksi) && ($koneksi instanceof mysqli)) {
            catatLog($koneksi, (int)$_SESSION['id_user'], "Logout dari sistem");
        }
    }
}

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

session_destroy();

header("Location: ../index.php?pesan=logout");
exit;