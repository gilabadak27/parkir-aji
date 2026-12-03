<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('owner'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'parking_database.php';
date_default_timezone_set('Asia/Jakarta');

$token = csrfToken('login_csrf');
$reportError = '';
$monthSummary = array('total' => 0, 'completed' => 0, 'income' => 0);
try {
    $db = parkingDatabase();
    $monthStart = strtotime(date('Y-m-01'));
    $nextMonthStart = strtotime('first day of next month');
    $query = $db->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(exited_at IS NOT NULL), 0) AS completed,
                COALESCE(SUM(fee), 0) AS income
         FROM parking_records
         WHERE entered_at >= ? AND entered_at < ?'
    );
    $query->execute(array($monthStart, $nextMonthStart));
    $monthSummary = $query->fetch();
} catch (Exception $exception) {
    $reportError = $exception->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Owner</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 700px; margin: 30px auto; padding: 22px; border: 3px solid #171717; background: #fffdf6; box-shadow: 6px 6px 0 #171717; }
        header { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding-bottom: 12px; border-bottom: 3px solid #171717; }
        h1 { margin: 0 0 8px; font-size: 22px; font-weight: 900; }
        a, button { display: inline-block; padding: 9px 12px; border: 2px solid #171717; background: #7de2c2; box-shadow: 3px 3px 0 #171717; color: #171717; font: inherit; font-weight: 700; text-decoration: none; }
        a:hover, button:hover { transform: translate(2px, 2px); box-shadow: 1px 1px 0 #171717; }
        button { background: #ffb6a2; cursor: pointer; }
        form { margin: 0; }
        @media (max-width: 500px) { header { align-items: flex-start; flex-direction: column; } }
    </style>
    <link rel="stylesheet" href="../app.css">
</head>
<body>
    <main>
        <header>
            <div><h1>Dashboard Owner</h1><p>Ringkasan untuk <?= htmlspecialchars($_SESSION['user']['name'], ENT_QUOTES, 'UTF-8') ?>.</p></div>
            <form method="post" action="../form_login.php">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit">Keluar</button>
            </form>
        </header>
        <h2>Ringkasan transaksi bulan ini</h2>
        <?php if ($reportError !== ''): ?>
            <p class="error" role="alert"><?= htmlspecialchars($reportError, ENT_QUOTES, 'UTF-8') ?></p>
        <?php else: ?>
            <section class="cards" aria-label="Ringkasan transaksi bulan ini">
                <article class="card">Total kendaraan masuk: <?= number_format((int) $monthSummary['total']) ?></article>
                <article class="card">Transaksi masuk yang selesai: <?= number_format((int) $monthSummary['completed']) ?></article>
                <article class="card">Pendapatan transaksi masuk bulan ini: Rp<?= number_format((int) $monthSummary['income'], 0, ',', '.') ?></article>
            </section>
        <?php endif; ?>
        <p><a href="table/tableLaporanTransaksi.php">Lihat laporan transaksi (hanya baca)</a></p>
    </main>
</body>
</html>
