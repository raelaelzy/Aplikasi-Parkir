<?php
session_start();

$allowed_roles = ['admin', 'petugas', 'owner'];
$pesan_q = strtolower(trim((string)($_GET['pesan'] ?? '')));

if (
    $pesan_q === '' &&
    isset($_SESSION['login']) && $_SESSION['login'] === true
) {
    $role_sesi = strtolower(trim((string)($_SESSION['role'] ?? '')));
    if (in_array($role_sesi, $allowed_roles, true)) {
        header("Location: " . $role_sesi . "/index.php");
        exit;
    }
}

if (empty($_SESSION['csrf_login'])) {
    $_SESSION['csrf_login'] = bin2hex(random_bytes(16));
}
$csrf_login = $_SESSION['csrf_login'];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — Grand Parking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@700;800&family=Plus+Jakarta+Sans:wght@600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/login.css">
</head>

<body class="login-page gp-login-glass">
    <div class="bg-decor" aria-hidden="true">
        <div class="stripe-corner stripe-top"></div>
        <div class="stripe-corner stripe-bottom"></div>
        <div class="deco-lane deco-lane-1"></div>
        <div class="deco-lane deco-lane-2"></div>
        <div class="deco-ring ring-lg"></div>
        <div class="deco-ring ring-sm"></div>
        <span class="deco-cross cross-1">+</span>
        <span class="deco-cross cross-2">+</span>
        <span class="deco-cross cross-3">+</span>

        <span class="sticker st-p">P</span>
        <span class="sticker st-open">OPEN 24H</span>
        <span class="sticker st-qr">SCAN QR</span>
        <span class="sticker st-vip">&#11088; VIP ZONE</span>
        <span class="sticker st-safe">AMAN &amp; TERDATA</span>

        <div class="geo-shape geo-circle"></div>
        <div class="geo-shape geo-square"></div>
    </div>

    <main class="login-shell">
        <section class="hero-side">
            <div class="hero-content">
                <div class="brand-logo">
                    <span class="logo-box">GP</span>
                    <strong>Grand Parking</strong>
                </div>

                <div class="hero-badges">
                    <span class="chip chip-lime">&#9679; Live Slot</span>
                    <span class="chip chip-yellow">QRIS &amp; Struk</span>
                    <span class="chip chip-orange">Multi-Role</span>
                </div>

                <div class="hero-caption">
                    <h1>Sistem manajemen parkir yang tertata &amp; cepat dipantau.</h1>
                    <p>Kelola kendaraan masuk-keluar, denah slot interaktif, tarif otomatis, hingga laporan transaksi dalam satu portal.</p>
                </div>

                <div class="hero-preview-row">
                    <div class="mini-card mc-motor">
                        <span class="mini-label">Area A</span>
                        <strong>&#127949; Motor</strong>
                    </div>
                    <div class="mini-card mc-mobil">
                        <span class="mini-label">Area B</span>
                        <strong>&#128663; Mobil</strong>
                    </div>
                    <div class="mini-card mc-vip">
                        <span class="mini-label">Zone</span>
                        <strong>&#11088; VIP</strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="form-side">
            <div class="form-card">
                <div class="form-head">
                    <span class="role-pill">Admin &middot; Petugas &middot; Owner</span>
                    <h2>Masuk</h2>
                    <p class="subtitle">Gunakan akun resmi Anda untuk melanjutkan ke dashboard.</p>
                </div>

                <?php if ($pesan_q !== ''): ?>
                    <?php $is_success = ($pesan_q === "logout"); ?>
                    <div class="alert <?= $is_success ? 'alert-success' : 'alert-danger'; ?>">
                        <?php
                        if ($pesan_q === "gagal") echo "&#10005; Username atau password salah.";
                        elseif ($pesan_q === "nonaktif") echo "&#10005; Akun Anda dinonaktifkan.";
                        elseif ($pesan_q === "belum_login") echo "&#9888; Silakan masuk terlebih dahulu.";
                        elseif ($pesan_q === "akses_ditolak") echo "&#10005; Akses ditolak.";
                        elseif ($pesan_q === "csrf") echo "&#10005; Sesi formulir kedaluwarsa. Silakan coba lagi.";
                        elseif ($pesan_q === "timeout") echo "&#9888; Sesi berakhir karena tidak aktif selama 5 menit. Silakan masuk kembali.";
                        elseif ($pesan_q === "logout") echo "&#10003; Anda telah keluar dari sistem.";
                        ?>
                    </div>
                <?php endif; ?>

                <form action="auth/proses_login.php" method="POST">
                    <input type="hidden" name="csrf_login" value="<?= htmlspecialchars($csrf_login); ?>">

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" class="form-control"
                            placeholder="Masukkan username" required autofocus autocomplete="username">
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-wrap">
                            <input type="password" id="password" name="password" class="form-control"
                                placeholder="Masukkan password" required autocomplete="current-password">
                            <button type="button" class="toggle-pass" onclick="togglePassword()" aria-label="Tampilkan password">
                                <svg id="eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg id="eye-closed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:none">
                                    <path d="M3 3l18 18M10.6 10.6a2 2 0 1 0 2.8 2.8M9.9 4.2A9 9 0 0 1 12 4c7 0 11 8 11 8a18 18 0 0 1-2.2 3.2M6.2 6.2A18 18 0 0 0 1 12s4 8 11 8a10 10 0 0 0 4-.8"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" name="btn_login" class="btn-submit">Login &rarr;</button>
                </form>

                <p class="copyright">&copy; <?= date('Y'); ?> Grand Parking &middot; Sistem Manajemen Parkir</p>
            </div>
        </section>
    </main>

    <div class="gp-theme-switcher gp-theme-float" role="group" aria-label="Pilih tema latar belakang">
        <button type="button" class="gp-theme-btn active" data-gp-theme="cobalt" title="Terracotta Amber Glass" onclick="gpSetTheme('cobalt')" aria-pressed="true"></button>
        <button type="button" class="gp-theme-btn" data-gp-theme="sunset" title="Violet Studio Glass" onclick="gpSetTheme('sunset')" aria-pressed="false"></button>
        <button type="button" class="gp-theme-btn" data-gp-theme="mint" title="Forest Teal Glass" onclick="gpSetTheme('mint')" aria-pressed="false"></button>
    </div>

    <script>
        function togglePassword() {
            const input = document.getElementById('password');
            const open = document.getElementById('eye-open');
            const closed = document.getElementById('eye-closed');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            open.style.display = show ? 'none' : 'block';
            closed.style.display = show ? 'block' : 'none';
        }
    </script>
    <script src="assets/js/theme.js"></script>
</body>

</html>