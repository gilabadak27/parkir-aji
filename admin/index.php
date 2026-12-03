<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';

$dashboardItems = array(
    array('table' => 'tb_area_parkir', 'label' => 'Area Parkir', 'icon' => '🅿', 'color' => 'teal', 'link' => 'table/tableAreaParkir.php'),

    array('table' => 'tb_log_aktivitas', 'label' => 'Log Aktivitas', 'icon' => '▤', 'color' => 'gray', 'link' => 'table/tableLogAktivitas.php'),
    array('table' => 'tb_tarif', 'label' => 'Tarif Parkir', 'icon' => '💵', 'color' => 'pink', 'link' => 'table/tableTarif.php'),
    array('table' => 'parking_records', 'label' => 'Transaksi Parkir', 'icon' => '🧾', 'color' => 'blue', 'link' => '../petugas/table/tableTransaksi.php'),
    array('table' => 'tb_user', 'label' => 'Pengguna', 'icon' => '👤', 'color' => 'orange', 'link' => 'table/tablePengguna.php'),
);
$dashboardError = '';

foreach ($dashboardItems as $index => $item) {
    $result = mysqli_query($koneksi, 'SELECT COUNT(*) AS total FROM `' . $item['table'] . '`');
    if ($result === false) {
        $dashboardError = 'Gagal membaca tabel ' . $item['table'] . ': ' . mysqli_error($koneksi);
        break;
    }

    $row = mysqli_fetch_assoc($result);
    $dashboardItems[$index]['count'] = (int) $row['total'];
    mysqli_free_result($result);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Parkir Minimarket</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        .sidebar { position: fixed; inset: 0 auto 0 0; width: 230px; background: #fffdf6; border-right: 3px solid #171717; }
        .profile { display: flex; align-items: center; gap: 12px; padding: 14px; background: #ffcf40; border-bottom: 3px solid #171717; }
        .avatar { display: grid; width: 42px; height: 42px; place-items: center; border: 2px solid #171717; background: #fff; font-size: 20px; font-weight: 900; }
        .profile strong, .profile small { display: block; overflow-wrap: anywhere; }
        .profile small { margin-top: 4px; }
        .nav { padding: 12px; }
        .nav a { display: block; margin-bottom: 9px; padding: 11px; border: 2px solid #171717; background: #fff; box-shadow: 3px 3px #171717; color: inherit; font-weight: 700; text-decoration: none; }
        .nav a:hover, .nav a.active { background: #7de2c2; }
        .nav-icon { display: inline-block; width: 28px; }
        .main { min-height: 100vh; margin-left: 230px; }
        .topbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 22px; background: #fffdf6; border-bottom: 3px solid #171717; }
        .topbar strong { display: block; font-size: 18px; }
        .topbar small { display: block; margin-top: 4px; }
        .logout { width: auto; margin: 0; }
        .logout button, .tile { border: 2px solid #171717; box-shadow: 4px 4px #171717; color: #171717; }
        .logout button { padding: 9px 12px; background: #ffb6a2; font-weight: 700; cursor: pointer; }
        button:focus-visible, a:focus-visible { outline: 3px dashed #171717; outline-offset: 3px; }
        .content { padding: 26px; }
        .content h1 { margin: 0 0 8px; font-size: 30px; }
        .welcome { margin: 0 0 20px; }
        .divider { height: 2px; margin-bottom: 20px; background: #171717; }
        .tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .tile { min-height: 130px; overflow: hidden; background: #7de2c2; }
        .tile-body { min-height: 98px; padding: 14px 10px; text-align: center; }
        .tile-icon { display: block; margin-bottom: 7px; font-size: 27px; }
        .tile-title { font-weight: 800; }
        .tile-link { display: block; color: inherit; text-decoration: none; }
        .tile-link:hover { transform: translate(2px, 2px); box-shadow: 2px 2px #171717; }
        .tile-footer { padding: 6px 9px; border-top: 2px solid #171717; background: rgba(255,255,255,.35); font-size: 12px; font-weight: 700; }
        .arrow { display: inline-block; width: 20px; height: 20px; margin-right: 6px; border: 2px solid #171717; background: #fff; text-align: center; }
        .teal { background: #7de2c2; }
        .purple { background: #c9adff; }
        .gray { background: #d7e0e8; }
        .pink { background: #ffaad0; }
        .blue { background: #9bd6ff; }
        .orange { background: #ffb36b; }
        .error { padding: 12px; border: 2px solid #171717; background: #ffb6a2; box-shadow: 4px 4px #171717; font-weight: 700; }
        @media (max-width: 850px) { .sidebar { width: 200px; } .main { margin-left: 200px; } .tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .sidebar { position: static; width: auto; border-right: 0; border-bottom: 3px solid #171717; } .nav { display: flex; gap: 8px; overflow-x: auto; } .nav a { flex: 0 0 auto; margin: 0; } .main { margin-left: 0; } .tiles { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="../app.css">
</head>
<body>
    <aside class="sidebar">
        <div class="profile">
            <div class="avatar" aria-hidden="true">P</div>
            <div>
                <strong><?= htmlspecialchars($_SESSION['user']['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                <small><?= htmlspecialchars(ucfirst($_SESSION['user']['role']), ENT_QUOTES, 'UTF-8') ?></small>
            </div>
        </div>
        <nav class="nav" aria-label="Menu utama">
            <a class="active" href="index.php"><span class="nav-icon">▦</span>Dashboard</a>
            <a href="../petugas/table/tableTransaksi.php"><span class="nav-icon">🚘</span>Transaksi Parkir</a>
            <a href="table/tableAreaParkir.php"><span class="nav-icon">🅿</span>Area Parkir</a>
            <a href="table/tableTarif.php"><span class="nav-icon">💵</span>Tarif Kendaraan</a>
            <a href="table/tableLogAktivitas.php"><span class="nav-icon">▤</span>Log Aktivitas</a>
        </nav>
    </aside>

    <div class="main">
        <header class="topbar">
            <div><strong>Dashboard</strong><small>Database aplikasi_parkir</small></div>
            <form class="logout" method="post" action="../form_login.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="logout">
                <button type="submit">Keluar</button>
            </form>
        </header>
        <main class="content">
            <h1>Parkir minimarket</h1>
            <p class="welcome">Selamat datang, <?= htmlspecialchars($_SESSION['user']['name'], ENT_QUOTES, 'UTF-8') ?>.</p>
            <div class="divider"></div>

            <?php if ($dashboardError !== ''): ?>
                <p class="error" role="alert"><?= htmlspecialchars($dashboardError, ENT_QUOTES, 'UTF-8') ?></p>
            <?php else: ?>
                <section class="tiles" aria-label="Jumlah data database">
                    <?php foreach ($dashboardItems as $item): ?>
                        <?php if (isset($item['link'])): ?>
                            <a class="tile tile-link <?= htmlspecialchars($item['color'], ENT_QUOTES, 'UTF-8') ?>" href="<?= htmlspecialchars($item['link'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php else: ?>
                            <div class="tile <?= htmlspecialchars($item['color'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php endif; ?>
                            <div class="tile-body">
                                <span class="tile-icon" aria-hidden="true"><?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="tile-title"><?= number_format($item['count']) ?> <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="tile-footer">
                                <?php if (isset($item['link'])): ?><span class="arrow" aria-hidden="true">›</span>Buka menu
                                <?php else: ?>Tabel <?= htmlspecialchars($item['table'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                            </div>
                        <?php if (isset($item['link'])): ?>
                            </a>
                        <?php else: ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
