<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_parkir";

$koneksi = mysqli_connect($host, $user, $pass, $db);

if (!$koneksi) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Set timezone agar waktu_masuk, waktu_keluar, dan waktu_aktivitas akurat
date_default_timezone_set('Asia/Jakarta');
