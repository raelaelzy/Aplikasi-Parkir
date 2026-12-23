<?php
// Memastikan sesi aktif sebelum membaca role & token CSRF logout.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$allowed_roles_nav = ['admin', 'petugas', 'owner'];
$role_nav = strtolower(trim((string)($_SESSION['role'] ?? '')));
$nama_nav = (string)($_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Pengguna'));
$current_script = basename((string)($_SERVER['PHP_SELF'] ?? ''));

// Mendeteksi apakah halaman sedang berada di subfolder role (admin/, petugas/, owner/).
$path_norm = str_replace('\\', '/', (string)($_SERVER['PHP_SELF'] ?? ''));
$in_subdir = (
    strpos($path_norm, '/admin/') !== false ||
    strpos($path_norm, '/petugas/') !== false ||
    strpos($path_norm, '/owner/') !== false
);
$base_prefix = $in_subdir ? '../' : '';

// Fallback role mengikuti folder aktif jika session kosong/tidak valid agar menu tidak nyasar.
if (!in_array($role_nav, $allowed_roles_nav, true)) {
    if (strpos($path_norm, '/admin/') !== false) {
        $role_nav = 'admin';
    } elseif (strpos($path_norm, '/owner/') !== false) {
        $role_nav = 'owner';
    } else {
        $role_nav = 'petugas';
    }
}

if (empty($_SESSION['csrf_logout'])) {
    $_SESSION['csrf_logout'] = bin2hex(random_bytes(16));
}
$csrf_logout = $_SESSION['csrf_logout'];

// Daftar menu dipisah ketat per role; $role_nav menentukan tab mana yang muncul.
$menus_by_role = [
    'admin' => [
        ['label' => 'Dashboard', 'href' => $base_prefix . 'admin/index.php', 'file' => 'index.php'],
        ['label' => 'Area Parkir', 'href' => $base_prefix . 'admin/area.php', 'file' => 'area.php'],
        ['label' => 'Tarif', 'href' => $base_prefix . 'admin/tarif.php', 'file' => 'tarif.php'],
        ['label' => 'Pengguna', 'href' => $base_prefix . 'admin/user.php', 'file' => 'user.php'],
        ['label' => 'Log Aktivitas', 'href' => $base_prefix . 'admin/log.php', 'file' => 'log.php'],
    ],
    'petugas' => [
        ['label' => 'Dashboard', 'href' => $base_prefix . 'petugas/index.php', 'file' => 'index.php'],
        ['label' => 'Kendaraan Masuk', 'href' => $base_prefix . 'petugas/masuk.php', 'file' => 'masuk.php'],
        ['label' => 'Pembayaran', 'href' => $base_prefix . 'petugas/pembayaran.php', 'file' => 'pembayaran.php'],
        ['label' => 'Riwayat', 'href' => $base_prefix . 'petugas/riwayat.php', 'file' => 'riwayat.php'],
    ],
    'owner' => [
        ['label' => 'Ringkasan', 'href' => $base_prefix . 'owner/index.php', 'file' => 'index.php'],
        ['label' => 'Laporan', 'href' => $base_prefix . 'owner/laporan.php', 'file' => 'laporan.php'],
    ],
];

$menus = $menus_by_role[$role_nav];
?>
<style>
    .gp-navbar {
        position: sticky;
        top: 0;
        z-index: 50;
        width: 100%;
        background: var(--gp-glass-strong, rgba(255, 253, 250, 0.92));
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border-bottom: 3px solid var(--gp-ink, #1c1310);
        box-shadow: 0 4px 0 rgba(28, 19, 16, 0.14);
    }

    .gp-navbar-inner {
        max-width: 1220px;
        margin: 0 auto;
        padding: 10px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
    }

    .gp-brand {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        text-decoration: none;
        color: var(--gp-ink, #1c1310);
        font-weight: 900;
        font-size: 16px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        flex-shrink: 0;
    }

    .gp-brand-box {
        display: inline-grid;
        place-items: center;
        width: 36px;
        height: 36px;
        border-radius: 9px;
        background: var(--gp-primary, #ea580c);
        color: #ffffff;
        border: 2px solid var(--gp-ink, #1c1310);
        box-shadow: 2.5px 2.5px 0 var(--gp-ink, #1c1310);
        font-family: "JetBrains Mono", ui-monospace, monospace;
        font-size: 13px;
        font-weight: 900;
    }

    .gp-nav-links {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }

    .gp-nav-link {
        display: inline-flex;
        align-items: center;
        height: 34px;
        padding: 0 12px;
        border-radius: 9px;
        text-decoration: none;
        font-size: 12px;
        font-weight: 800;
        text-transform: uppercase;
        color: var(--gp-ink, #1c1310);
        border: 2px solid transparent;
        white-space: nowrap;
        transition: background-color 0.12s ease, border-color 0.12s ease;
    }

    .gp-nav-link:hover {
        background: rgba(254, 215, 170, 0.55);
        border-color: var(--gp-ink, #1c1310);
    }

    .gp-nav-link.active {
        background: var(--gp-primary, #ea580c);
        color: #ffffff;
        border-color: var(--gp-ink, #1c1310);
        box-shadow: 2.5px 2.5px 0 var(--gp-ink, #1c1310);
    }

    .gp-nav-right {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        flex-shrink: 0;
    }

    .gp-user-chip {
        display: inline-flex;
        align-items: center;
        height: 32px;
        padding: 0 11px;
        border-radius: 999px;
        border: 2px solid var(--gp-ink, #1c1310);
        background: rgba(254, 240, 138, 0.92);
        color: var(--gp-ink, #1c1310);
        font-size: 11.5px;
        font-weight: 800;
        white-space: nowrap;
    }

    .gp-logout-btn {
        display: inline-flex;
        align-items: center;
        height: 32px;
        padding: 0 12px;
        border-radius: 9px;
        font-family: inherit;
        cursor: pointer;
        font-size: 11.5px;
        font-weight: 900;
        text-transform: uppercase;
        border: 2px solid var(--gp-ink, #1c1310);
        background: rgba(225, 29, 72, 0.16);
        color: #9f1239;
        box-shadow: 2px 2px 0 var(--gp-ink, #1c1310);
        white-space: nowrap;
    }

    .gp-logout-btn:hover {
        background: #e11d48;
        color: #ffffff;
    }

    .gp-theme-switcher {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 8px;
        background: var(--gp-glass-strong, rgba(255, 253, 250, 0.92));
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        border: 2px solid var(--gp-ink, #1c1310);
        border-radius: 999px;
        box-shadow: 2.5px 2.5px 0 var(--gp-ink, #1c1310);
    }

    .gp-theme-btn {
        width: 22px;
        height: 22px;
        border-radius: 50%;
        border: 2px solid var(--gp-ink, #1c1310);
        cursor: pointer;
        padding: 0;
        transition: transform 0.12s ease, box-shadow 0.12s ease;
    }

    .gp-theme-btn:hover {
        transform: scale(1.12);
    }

    .gp-theme-btn.active {
        box-shadow: 0 0 0 2px #ffffff, 0 0 0 3.5px var(--gp-ink, #1c1310);
        transform: scale(1.06);
    }

    .gp-theme-btn[data-gp-theme="cobalt"] {
        background: linear-gradient(135deg, #ea580c, #f59e0b);
    }

    .gp-theme-btn[data-gp-theme="sunset"] {
        background: linear-gradient(135deg, #7c3aed, #ec4899);
    }

    .gp-theme-btn[data-gp-theme="mint"] {
        background: linear-gradient(135deg, #0f766e, #65a30d);
    }

    /* Modal Konfirmasi Logout */
    .gp-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 120;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 18px;
        background: rgba(28, 19, 16, 0.52);
        backdrop-filter: blur(6px);
    }

    .gp-modal-backdrop.open {
        display: flex;
    }

    .gp-modal-card {
        width: 100%;
        max-width: 400px;
        background: var(--gp-glass-strong, #fffdfa);
        border: 3px solid var(--gp-ink, #1c1310);
        border-radius: 18px;
        padding: 22px 24px;
        box-shadow: 8px 8px 0 var(--gp-ink, #1c1310);
        color: var(--gp-ink, #1c1310);
    }

    .gp-modal-title {
        font-size: 18px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    .gp-modal-desc {
        margin-top: 8px;
        font-size: 13.5px;
        font-weight: 600;
        color: #57534e;
        line-height: 1.5;
    }

    .gp-modal-actions {
        margin-top: 20px;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        flex-wrap: wrap;
    }

    @media print {

        .gp-navbar,
        .gp-theme-switcher,
        .gp-modal-backdrop {
            display: none !important;
        }
    }
</style>

<header class="gp-navbar">
    <div class="gp-navbar-inner">
        <a class="gp-brand" href="<?= htmlspecialchars($base_prefix . $role_nav . '/index.php'); ?>">
            <span class="gp-brand-box">GP</span>
            <span>Grand Parking</span>
        </a>

        <nav class="gp-nav-links" aria-label="Navigasi utama">
            <?php foreach ($menus as $item):
                $is_active = ($current_script === $item['file']);
            ?>
                <a class="gp-nav-link <?= $is_active ? 'active' : ''; ?>" href="<?= htmlspecialchars($item['href']); ?>">
                    <?= htmlspecialchars($item['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="gp-nav-right">
            <div class="gp-theme-switcher" role="group" aria-label="Pilih tema">
                <button type="button" class="gp-theme-btn active" data-gp-theme="cobalt" title="Terracotta Amber" onclick="gpSetTheme('cobalt')" aria-pressed="true"></button>
                <button type="button" class="gp-theme-btn" data-gp-theme="sunset" title="Violet Studio" onclick="gpSetTheme('sunset')" aria-pressed="false"></button>
                <button type="button" class="gp-theme-btn" data-gp-theme="mint" title="Forest Teal" onclick="gpSetTheme('mint')" aria-pressed="false"></button>
            </div>

            <span class="gp-user-chip">
                <?= htmlspecialchars($nama_nav); ?> &middot; <?= htmlspecialchars(strtoupper($role_nav)); ?>
            </span>

            <button type="button" class="gp-logout-btn" onclick="gpOpenLogoutModal()">Keluar</button>
        </div>
    </div>
</header>

<div id="gpLogoutModal" class="gp-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="gpLogoutTitle">
    <div class="gp-modal-card">
        <div id="gpLogoutTitle" class="gp-modal-title">Konfirmasi Keluar</div>
        <p class="gp-modal-desc">
            Yakin ingin keluar dari sesi <strong><?= htmlspecialchars($nama_nav); ?></strong>? Anda perlu masuk kembali untuk mengakses dashboard.
        </p>
        <form action="<?= htmlspecialchars($base_prefix . 'auth/logout.php'); ?>" method="POST" class="gp-modal-actions">
            <input type="hidden" name="csrf_logout" value="<?= htmlspecialchars($csrf_logout); ?>">
            <button type="button" class="btn btn-secondary btn-sm" onclick="gpCloseLogoutModal()">Batal</button>
            <button type="submit" class="gp-logout-btn" style="height:32px;">Ya, Keluar</button>
        </form>
    </div>
</div>

<script>
    function gpOpenLogoutModal() {
        const modal = document.getElementById('gpLogoutModal');
        if (modal) modal.classList.add('open');
    }

    function gpCloseLogoutModal() {
        const modal = document.getElementById('gpLogoutModal');
        if (modal) modal.classList.remove('open');
    }

    document.addEventListener('click', function(e) {
        const modal = document.getElementById('gpLogoutModal');
        if (modal && e.target === modal) {
            gpCloseLogoutModal();
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') gpCloseLogoutModal();
    });
</script>
<script src="<?= htmlspecialchars($base_prefix . 'assets/js/theme.js'); ?>"></script>