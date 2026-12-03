<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin', 'petugas'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'parking_database.php';
date_default_timezone_set('Asia/Jakarta');

$token = csrfToken('parking_csrf');
$errorMessage = '';
$records = array();
$active = array();
$history = array();
$receiptHistory = array();
$todayEntries = 0;
$todayIncome = 0;
$receiptFrom = isset($_GET['from']) ? (string) $_GET['from'] : date('Y-m-d');
$receiptTo = isset($_GET['to']) ? (string) $_GET['to'] : date('Y-m-d');
$dateIsValid = function ($value) {
    if (!is_string($value)) {
        return false;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};
$receiptPeriodIsValid = $dateIsValid($receiptFrom) && $dateIsValid($receiptTo) && $receiptFrom <= $receiptTo;
$receiptFilterError = $receiptPeriodIsValid ? '' : 'Pilih rentang tanggal masuk yang valid.';
try {
    $db = parkingDatabase();
    $records = $db->query(
        'SELECT p.ticket, p.plate, p.vehicle_type, a.nama_area AS area_name,
                p.entered_at, p.exited_at, p.duration_minutes, p.fee
         FROM parking_records p
         LEFT JOIN tb_area_parkir a ON a.id_area = p.area_id
         ORDER BY p.id DESC'
    )->fetchAll();
} catch (Exception $exception) {
    $errorMessage = $exception->getMessage();
}
foreach ($records as $record) {
    if (date('Y-m-d', (int) $record['entered_at']) === date('Y-m-d')) {
        $todayEntries++;
    }
    if ($record['exited_at'] === null) {
        $active[] = $record;
    } else {
        $history[] = $record;
        if (date('Y-m-d', (int) $record['exited_at']) === date('Y-m-d')) {
            $todayIncome += (int) $record['fee'];
        }
    }
}
if ($receiptPeriodIsValid) {
    foreach ($history as $record) {
        $entryDate = date('Y-m-d', (int) $record['entered_at']);
        if ($entryDate >= $receiptFrom && $entryDate <= $receiptTo) {
            $receiptHistory[] = $record;
        }
    }
}
$history = array_slice($receiptHistory, 0, 10);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Transaksi Parkir</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 14px Arial, sans-serif; }
        main { max-width: 1100px; margin: 20px auto; }
        header, .panel, .card { padding: 16px; border: 3px solid #171717; background: #fffdf6; box-shadow: 5px 5px 0 #171717; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 14px; }
        h1, h2 { margin-top: 0; }
        .cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin: 18px 0; }
        .card { background: #7de2c2; font-weight: 800; }
        .card:nth-child(2) { background: #ffcf40; }
        .card:nth-child(3) { background: #c9adff; }
        .panel { margin-bottom: 18px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; white-space: nowrap; }
        th, td { padding: 9px; border: 2px solid #171717; text-align: left; }
        th { background: #9bd6ff; }
        button, .add { padding: 8px 10px; border: 2px solid #171717; background: #ffb6a2; color: #171717; font-weight: 700; cursor: pointer; }
        .add { background: #7de2c2; text-decoration: none; }
        form { margin: 0; }
        .error, .notice { padding: 12px; border: 2px solid #171717; font-weight: 700; }
        .error { background: #ffb6a2; }
        .notice { background: #7de2c2; }
        .receipt-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-bottom: 14px; }
        .receipt-filter label { display: flex; flex-direction: column; gap: 5px; font-weight: 700; }
        .receipt-filter input { padding: 8px; border: 2px solid #171717; font: inherit; }
        .receipt-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
        .receipt-form label { display: flex; flex-direction: column; gap: 5px; font-weight: 700; }
        .receipt-form select { min-width: 220px; padding: 8px; border: 2px solid #171717; font: inherit; }
        .receipt-form button { min-height: 38px; }
        @media (max-width: 650px) { body { padding: 14px; } .cards { grid-template-columns: 1fr; } header { align-items: flex-start; flex-direction: column; } }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <header>
            <div><h1>Data Transaksi Parkir</h1><a href="../../index.php">Kembali ke Dashboard</a></div>
            <a class="add" href="../form/formTransaksi.php">Catat Kendaraan Masuk</a>
        </header>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if (isset($_GET['saved'])): ?><p class="notice" role="status"><?= $_GET['saved'] === 'entry' ? 'Kendaraan berhasil dicatat masuk.' : 'Kendaraan berhasil keluar.' ?></p><?php endif; ?>
        <section class="cards" aria-label="Ringkasan transaksi">
            <div class="card">Sedang parkir: <?= count($active) ?></div>
            <div class="card">Masuk hari ini: <?= $todayEntries ?></div>
            <div class="card">Pendapatan hari ini: Rp<?= number_format($todayIncome, 0, ',', '.') ?></div>
        </section>
        <section class="panel">
            <h2>Cetak Nota</h2>
            <form class="receipt-filter" method="get">
                <label for="receipt-from">Tanggal masuk dari
                    <input id="receipt-from" name="from" type="date" value="<?= htmlspecialchars($receiptFrom, ENT_QUOTES, 'UTF-8') ?>" required>
                </label>
                <label for="receipt-to">Tanggal masuk sampai
                    <input id="receipt-to" name="to" type="date" value="<?= htmlspecialchars($receiptTo, ENT_QUOTES, 'UTF-8') ?>" required>
                </label>
                <button type="submit">Tampilkan</button>
            </form>
            <?php if ($receiptFilterError !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($receiptFilterError, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
            <form class="receipt-form" method="get" action="../notaTransaksi.php">
                <label for="receipt-ticket">Pilih transaksi selesai
                    <select id="receipt-ticket" name="ticket" required <?= $receiptHistory ? '' : 'disabled' ?>>
                        <option value="">Pilih tiket</option>
                        <?php foreach ($receiptHistory as $record): ?>
                            <option
                                value="<?= htmlspecialchars($record['ticket'], ENT_QUOTES, 'UTF-8') ?>"
                            >
                                <?= htmlspecialchars($record['ticket'] . ' - ' . $record['plate'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" <?= $receiptHistory ? '' : 'disabled' ?>>Cetak Nota</button>
            </form>
            <?php if ($receiptPeriodIsValid && !$receiptHistory): ?><p>Tidak ada transaksi selesai pada rentang tanggal masuk ini.</p><?php endif; ?>
        </section>
        <section class="panel">
            <h2>Sedang Parkir</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tiket</th><th>Nomor Polisi</th><th>Jenis</th><th>Area</th><th>Masuk</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php if (!$active): ?><tr><td colspan="6">Belum ada kendaraan yang sedang parkir.</td></tr>
                        <?php else: foreach ($active as $record): ?>
                            <tr>
                                <td><?= htmlspecialchars($record['ticket'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($record['plate'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(ucfirst($record['vehicle_type']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($record['area_name'] === null ? 'Belum ditentukan' : $record['area_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= date('d/m/Y H:i', (int) $record['entered_at']) ?></td>
                                <td>
                                    <form method="post" action="../form/formTransaksi.php" onsubmit="return confirm('Proses kendaraan keluar?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="exit">
                                        <input type="hidden" name="ticket" value="<?= htmlspecialchars($record['ticket'], ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit">Proses Keluar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel">
            <h2>Riwayat Transaksi Sesuai Rentang Tanggal Masuk</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tiket</th><th>Nomor Polisi</th><th>Jenis</th><th>Area</th><th>Masuk</th><th>Keluar</th><th>Durasi</th><th>Biaya</th></tr></thead>
                    <tbody>
                        <?php if (!$history): ?><tr><td colspan="8">Tidak ada transaksi keluar pada rentang tanggal masuk ini.</td></tr>
                        <?php else: foreach ($history as $record): ?>
                            <tr>
                                <td><?= htmlspecialchars($record['ticket'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($record['plate'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(ucfirst($record['vehicle_type']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($record['area_name'] === null ? 'Belum ditentukan' : $record['area_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= date('d/m/Y H:i', (int) $record['entered_at']) ?></td>
                                <td><?= date('d/m/Y H:i', (int) $record['exited_at']) ?></td>
                                <td><?= (int) $record['duration_minutes'] ?> menit</td>
                                <td>Rp<?= number_format((int) $record['fee'], 0, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
