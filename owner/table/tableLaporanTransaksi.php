<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin', 'owner'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'parking_database.php';
date_default_timezone_set('Asia/Jakarta');

$summary = array();
$transactions = array();
$errorMessage = '';
$fromDate = isset($_GET['from']) ? $_GET['from'] : date('Y-m-01');
$toDate = isset($_GET['to']) ? $_GET['to'] : date('Y-m-d');
$dateIsValid = function ($value) {
    if (!is_string($value)) {
        return false;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};
$periodIsValid = $dateIsValid($fromDate) && $dateIsValid($toDate) && $fromDate <= $toDate;
if (!$periodIsValid) {
    $errorMessage = 'Pilih rentang tanggal yang valid. Tanggal awal tidak boleh melewati tanggal akhir.';
}
$fromDate = is_string($fromDate) ? $fromDate : '';
$toDate = is_string($toDate) ? $toDate : '';
$dashboardHref = APP_BASE_URL . ($_SESSION['user']['role'] === 'admin' ? '/admin/index.php' : '/owner/index.php');
$tables = array(
    'Area Parkir' => 'tb_area_parkir',
    'Kendaraan' => 'tb_kendaraan',
    'Tarif' => 'tb_tarif',
    'Pengguna' => 'tb_user',
);
foreach ($tables as $label => $table) {
    $result = mysqli_query($koneksi, 'SELECT COUNT(*) AS total FROM `' . $table . '`');
    if ($result === false) {
        $errorMessage = 'Data laporan tidak dapat dibaca: ' . mysqli_error($koneksi);
        break;
    }
    $summary[$label] = (int) mysqli_fetch_assoc($result)['total'];
    mysqli_free_result($result);
}
try {
    $db = parkingDatabase();
    if ($periodIsValid) {
        $startTime = strtotime($fromDate . ' 00:00:00');
        $endTime = strtotime($toDate . ' 00:00:00') + 86400;
        $query = $db->prepare(
            'SELECT p.ticket, p.plate, p.vehicle_type, a.nama_area AS area_name,
                    p.entered_at, p.exited_at, p.duration_minutes, p.fee
             FROM parking_records p
             LEFT JOIN tb_area_parkir a ON a.id_area = p.area_id
             WHERE p.entered_at >= ? AND p.entered_at < ?
             ORDER BY p.entered_at DESC'
        );
        $query->execute(array($startTime, $endTime));
        $transactions = $query->fetchAll();

        $completedTransactions = 0;
        $periodIncome = 0;
        foreach ($transactions as $transaction) {
            if ($transaction['exited_at'] !== null) {
                $completedTransactions++;
                $periodIncome += (int) $transaction['fee'];
            }
        }
        $summary['Transaksi dalam periode'] = count($transactions);
        $summary['Kendaraan sudah keluar'] = $completedTransactions;
        $summary['Pendapatan dari kendaraan masuk periode'] = $periodIncome;
    }
} catch (Exception $exception) {
    if ($errorMessage === '') {
        $errorMessage = $exception->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Transaksi Parkir Minimarket</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 760px; margin: 24px auto; padding: 22px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        table { width: 100%; margin-top: 20px; border-collapse: collapse; }
        th, td { padding: 11px; border: 2px solid #171717; text-align: left; }
        th { background: #c9adff; }
        a { color: #171717; font-weight: 700; }
        .error { padding: 12px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
    </style>
    <link rel="stylesheet" href="../../app.css">
    <style>
        .print-period { display: none; }
        @media print {
            @page { size: A4 landscape; margin: 10mm; }
            html, body { margin: 0; padding: 0; background: #fff; color: #000; }
            body { font: 9pt Arial, sans-serif; }
            body > main {
                width: 100%;
                max-width: none;
                margin: 0;
                padding: 0;
                border: 0;
                background: #fff;
                box-shadow: none;
            }
            .screen-only, .filter-form { display: none !important; }
            .print-period { display: block; margin: 4px 0 10px; }
            h1 { margin: 0 0 4px; font-size: 17pt; }
            h2 { margin: 12px 0 4px; font-size: 12pt; }
            table { margin-top: 8px; }
            th, td {
                padding: 4px 5px;
                border: 1px solid #171717;
                background: #fff !important;
                color: #000 !important;
                font-size: 8pt;
            }
            thead { display: table-header-group; }
            tr { break-inside: avoid; page-break-inside: avoid; }
            .table-wrap { overflow: visible; margin-top: 6px; }
            .table-wrap table { table-layout: fixed; }
            .table-wrap th:nth-child(9), .table-wrap td:nth-child(9) { display: none; }
            .table-wrap td { overflow-wrap: anywhere; }
        }
    </style>
</head>
<body>
    <main>
        <h1>Laporan Transaksi Parkir</h1>
        <p class="screen-only"><a href="<?= htmlspecialchars($dashboardHref, ENT_QUOTES, 'UTF-8') ?>">Kembali ke Dashboard</a></p>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if ($periodIsValid && isset($summary['Pendapatan dari kendaraan masuk periode'])): ?>
            <p class="screen-only"><button type="button" onclick="window.print()">Cetak Laporan Transaksi</button></p>
        <?php endif; ?>
        <form class="filter-form" method="get">
            <label for="from">Tanggal masuk dari</label>
            <input id="from" name="from" type="date" value="<?= htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8') ?>" required>
            <label for="to">Tanggal masuk sampai</label>
            <input id="to" name="to" type="date" value="<?= htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8') ?>" required>
            <button type="submit">Tampilkan</button>
        </form>
        <?php if ($periodIsValid): ?>
            <p class="print-period">Periode tanggal masuk: <?= date('d/m/Y', strtotime($fromDate)) ?> sampai <?= date('d/m/Y', strtotime($toDate)) ?><br>Dicetak: <?= date('d/m/Y H:i') ?></p>
        <?php endif; ?>
        <table class="report-summary">
            <thead><tr><th>Ringkasan</th><th>Jumlah</th></tr></thead>
            <tbody>
                <?php foreach ($summary as $label => $value): ?>
                    <tr><td><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></td><td><?= strpos($label, 'Pendapatan ') === 0 ? 'Rp' . number_format($value, 0, ',', '.') : number_format($value) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <h2>Daftar transaksi</h2>
        <div class="table-wrap">
            <table class="transaction-table">
                <thead><tr><th>Tiket</th><th>Nomor Polisi</th><th>Jenis</th><th>Area</th><th>Masuk</th><th>Keluar</th><th>Durasi</th><th>Biaya</th><th>Cetak Nota</th></tr></thead>
                <tbody>
                    <?php if (!$transactions): ?>
                        <tr><td colspan="9">Tidak ada transaksi pada rentang tanggal ini.</td></tr>
                    <?php else: foreach ($transactions as $transaction): ?>
                        <tr>
                            <td><?= htmlspecialchars($transaction['ticket'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($transaction['plate'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(ucfirst($transaction['vehicle_type']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($transaction['area_name'] === null ? 'Belum ditentukan' : $transaction['area_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= date('d/m/Y H:i', (int) $transaction['entered_at']) ?></td>
                            <td><?= $transaction['exited_at'] === null ? 'Masih parkir' : date('d/m/Y H:i', (int) $transaction['exited_at']) ?></td>
                            <td><?= $transaction['duration_minutes'] === null ? '—' : (int) $transaction['duration_minutes'] . ' menit' ?></td>
                            <td><?= $transaction['fee'] === null ? '—' : 'Rp' . number_format((int) $transaction['fee'], 0, ',', '.') ?></td>
                            <td>
                                <?php if ($transaction['exited_at'] !== null): ?>
                                    <a href="../../petugas/notaTransaksi.php?ticket=<?= urlencode($transaction['ticket']) ?>">Cetak</a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
