<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin', 'petugas', 'owner'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'parking_database.php';
date_default_timezone_set('Asia/Jakarta');

$ticket = isset($_GET['ticket']) ? trim((string) $_GET['ticket']) : '';
$record = null;
$errorMessage = '';
$backHref = $_SESSION['user']['role'] === 'petugas'
    ? 'table/tableTransaksi.php'
    : ($_SESSION['user']['role'] === 'admin'
        ? '../admin/index.php'
        : '../owner/table/tableLaporanTransaksi.php');

if ($ticket === '') {
    $errorMessage = 'Nomor tiket tidak ditemukan.';
} else {
    try {
        $db = parkingDatabase();
        $statement = $db->prepare(
            'SELECT p.ticket, p.plate, p.vehicle_type, p.rate,
                    a.nama_area AS area_name, p.entered_at, p.exited_at,
                    p.duration_minutes, p.fee
             FROM parking_records p
             LEFT JOIN tb_area_parkir a ON a.id_area = p.area_id
             WHERE p.ticket = ?
             LIMIT 1'
        );
        $statement->execute(array($ticket));
        $record = $statement->fetch();
        if (!$record) {
            $errorMessage = 'Data transaksi tidak ditemukan.';
        }
    } catch (Exception $exception) {
        $errorMessage = $exception->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota Parkir <?= htmlspecialchars($ticket, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f7f3e8; color: #171717; font: 14px Arial, sans-serif; }
        .toolbar { max-width: 420px; margin: 20px auto 10px; text-align: right; }
        .toolbar button, .toolbar a {
            display: inline-block; margin-left: 6px; padding: 9px 12px;
            border: 2px solid #171717; background: #fff; box-shadow: 3px 3px #171717;
            color: #171717; font-weight: 700; text-decoration: none; cursor: pointer;
        }
        .nota { width: 420px; margin: 16px auto; padding: 20px; border: 2px solid #171717; background: #fff; }
        .judul { margin-bottom: 14px; border-bottom: 2px dashed #171717; text-align: center; }
        .judul h1 { margin: 0 0 4px; font-size: 20px; }
        .judul p { margin: 0 0 12px; }
        .data { width: 100%; border-collapse: collapse; }
        .data td { padding: 5px 0; vertical-align: top; }
        .data td:first-child { width: 42%; }
        .total { margin-top: 12px; padding-top: 10px; border-top: 2px dashed #171717; font-size: 16px; font-weight: 800; }
        .footer { margin-top: 16px; text-align: center; }
        .error { max-width: 420px; margin: 20px auto; padding: 12px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
        @media print {
            @page { size: 80mm 120mm; margin: 3mm; }
            html, body { width: 100%; margin: 0; padding: 0; background: #fff; }
            body { font: 10pt/1.3 Arial, sans-serif; }
            .toolbar { display: none !important; }
            .nota {
                width: 100%;
                margin: 0;
                padding: 0;
                border: 0;
                background: #fff;
                break-inside: avoid;
                page-break-inside: avoid;
            }
            .judul { margin-bottom: 8px; }
            .judul h1 { font-size: 14pt; }
            .judul p { margin-bottom: 8px; font-size: 9pt; }
            .data { table-layout: fixed; font-size: 9pt; }
            .data td { padding: 2px 0; overflow-wrap: anywhere; }
            .data td:first-child { width: 38%; }
            .total { margin-top: 8px; padding-top: 7px; font-size: 11pt; }
            .footer { margin-top: 10px; font-size: 9pt; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>">Kembali</a>
        <?php if ($record): ?><button type="button" onclick="window.print()">Cetak Nota</button><?php endif; ?>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <p class="error"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
    <?php else: ?>
        <article class="nota">
            <header class="judul">
                <h1>PARKIR MINIMARKET</h1>
                <p>NOTA PEMBAYARAN PARKIR</p>
            </header>
            <table class="data">
                <tr><td>No. Tiket</td><td>: <?= htmlspecialchars($record['ticket'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                <tr><td>No. Polisi</td><td>: <?= htmlspecialchars($record['plate'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                <tr><td>Jenis Kendaraan</td><td>: <?= htmlspecialchars(ucfirst($record['vehicle_type']), ENT_QUOTES, 'UTF-8') ?></td></tr>
                <tr><td>Area Parkir</td><td>: <?= htmlspecialchars($record['area_name'] === null ? '-' : $record['area_name'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                <tr><td>Waktu Masuk</td><td>: <?= date('d/m/Y H:i', (int) $record['entered_at']) ?></td></tr>
                <tr><td>Waktu Keluar</td><td>: <?= $record['exited_at'] === null ? 'Masih parkir' : date('d/m/Y H:i', (int) $record['exited_at']) ?></td></tr>
                <tr><td>Durasi</td><td>: <?= $record['duration_minutes'] === null ? '-' : (int) $record['duration_minutes'] . ' menit' ?></td></tr>
                <tr><td>Tarif</td><td>: Rp<?= number_format((int) $record['rate'], 0, ',', '.') ?>/jam</td></tr>
            </table>
            <div class="total">Total Bayar: Rp<?= number_format((int) $record['fee'], 0, ',', '.') ?></div>
            <footer class="footer">Terima kasih<br>Dicetak: <?= date('d/m/Y H:i') ?></footer>
        </article>
    <?php endif; ?>
</body>
</html>
