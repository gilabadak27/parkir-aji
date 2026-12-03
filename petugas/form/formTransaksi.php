<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin', 'petugas'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'parking_database.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'activity_log.php';
date_default_timezone_set('Asia/Jakarta');

$token = csrfToken('parking_csrf');
$rates = array();
$areas = array();
$errorMessage = '';
$db = null;

try {
    $db = parkingDatabase();
    $tariffs = $db->query('SELECT jenis_kendaraan, tarif_per_jam FROM tb_tarif ORDER BY id_tarif')->fetchAll();
    foreach ($tariffs as $tariff) {
        $type = strtolower((string) $tariff['jenis_kendaraan']);
        $rates[$type] = (int) $tariff['tarif_per_jam'];
    }
    $areas = $db->query(
        'SELECT a.id_area, a.nama_area, a.kapasitas, COUNT(p.id) AS terisi
         FROM tb_area_parkir a
         LEFT JOIN parking_records p ON p.area_id = a.id_area AND p.exited_at IS NULL
         GROUP BY a.id_area, a.nama_area, a.kapasitas
         ORDER BY a.id_area'
    )->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken('parking_csrf', isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '')) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.');
        }

        $action = isset($_POST['action']) ? (string) $_POST['action'] : '';
        if ($action === 'entry') {
            $type = isset($_POST['vehicle_type']) ? (string) $_POST['vehicle_type'] : '';
            $plate = isset($_POST['plate']) ? strtoupper(trim((string) $_POST['plate'])) : '';
            if (!isset($rates[$type])) {
                throw new RuntimeException('Pilih jenis kendaraan yang memiliki tarif.');
            }
            if (!preg_match('/^[A-Z0-9][A-Z0-9 -]{1,11}$/', $plate)) {
                throw new RuntimeException('Nomor polisi harus terdiri dari 2–12 karakter huruf, angka, spasi, atau tanda hubung.');
            }
            $areaId = isset($_POST['area_id']) ? (int) $_POST['area_id'] : 0;
            if ($areaId < 1) {
                throw new RuntimeException('Pilih area parkir yang masih tersedia.');
            }

            $db->beginTransaction();
            try {
                $check = $db->prepare('SELECT id FROM parking_records WHERE plate = ? AND exited_at IS NULL LIMIT 1 FOR UPDATE');
                $check->execute(array($plate));
                if ($check->fetch()) {
                    throw new RuntimeException('Kendaraan tersebut masih tercatat di area parkir.');
                }
                $areaQuery = $db->prepare('SELECT kapasitas FROM tb_area_parkir WHERE id_area = ? FOR UPDATE');
                $areaQuery->execute(array($areaId));
                $area = $areaQuery->fetch();
                if (!$area) {
                    throw new RuntimeException('Area parkir tidak ditemukan.');
                }
                $occupiedQuery = $db->prepare('SELECT COUNT(*) FROM parking_records WHERE area_id = ? AND exited_at IS NULL');
                $occupiedQuery->execute(array($areaId));
                if ((int) $occupiedQuery->fetchColumn() >= (int) $area['kapasitas']) {
                    throw new RuntimeException('Area parkir tersebut sudah penuh. Pilih area lain.');
                }
                $ticket = 'PKR-' . date('ymdHis') . '-' . strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 4));
                $insert = $db->prepare('INSERT INTO parking_records (ticket, plate, vehicle_type, area_id, entered_at, rate) VALUES (?, ?, ?, ?, ?, ?)');
                $insert->execute(array($ticket, $plate, $type, $areaId, time(), $rates[$type]));
                writeActivityLogPdo($db, (int) $_SESSION['user']['id'], 'Kendaraan masuk: ' . $plate . ' (' . $ticket . ')');
                $db->commit();
            } catch (Exception $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $exception;
            }
            header('Location: ' . APP_BASE_URL . '/petugas/table/tableTransaksi.php?saved=entry');
            exit;
        }

        if ($action === 'exit') {
            $ticket = isset($_POST['ticket']) ? trim((string) $_POST['ticket']) : '';
            $db->beginTransaction();
            try {
                $find = $db->prepare('SELECT entered_at, rate FROM parking_records WHERE ticket = ? AND exited_at IS NULL FOR UPDATE');
                $find->execute(array($ticket));
                $record = $find->fetch();
                if (!$record) {
                    throw new RuntimeException('Tiket tidak ditemukan atau kendaraan sudah keluar.');
                }
                $now = time();
                $durationMinutes = max(1, (int) ceil(($now - (int) $record['entered_at']) / 60));
                $chargedHours = max(1, (int) ceil($durationMinutes / 60));
                $update = $db->prepare('UPDATE parking_records SET exited_at = ?, duration_minutes = ?, fee = ? WHERE ticket = ? AND exited_at IS NULL');
                $update->execute(array($now, $durationMinutes, $chargedHours * (int) $record['rate'], $ticket));
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Kendaraan sudah diproses keluar.');
                }
                writeActivityLogPdo($db, (int) $_SESSION['user']['id'], 'Kendaraan keluar: ' . $ticket);
                $db->commit();
            } catch (Exception $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $exception;
            }
            header('Location: ' . APP_BASE_URL . '/petugas/table/tableTransaksi.php?saved=exit');
            exit;
        }
        throw new RuntimeException('Aksi parkir tidak dikenali.');
    }
} catch (Exception $exception) {
    $errorMessage = $exception->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Form Transaksi Parkir</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 620px; margin: 24px auto; padding: 24px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        h1 { margin-top: 0; }
        label { display: block; margin: 16px 0 6px; font-weight: 700; }
        input, select, button { width: 100%; padding: 11px; border: 2px solid #171717; font: inherit; }
        button { margin-top: 18px; background: #7de2c2; box-shadow: 3px 3px 0 #171717; font-weight: 800; cursor: pointer; }
        a { color: #171717; font-weight: 700; }
        .error { padding: 12px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <h1>Kendaraan Masuk</h1>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if (!$rates): ?>
            <p>Tarif kendaraan belum tersedia. Hubungi admin untuk menambahkan tarif.</p>
        <?php elseif (!$areas): ?>
            <p>Area parkir belum tersedia. Hubungi admin untuk menambahkan area.</p>
        <?php else: ?>
            <?php
            $hasAvailableArea = false;
            foreach ($areas as $area) {
                if ((int) $area['terisi'] < (int) $area['kapasitas']) {
                    $hasAvailableArea = true;
                    break;
                }
            }
            ?>
            <?php if (!$hasAvailableArea): ?><p>Semua area parkir sedang penuh.</p><?php endif; ?>
            <?php if ($hasAvailableArea): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="entry">
                <label for="plate">Nomor polisi</label>
                <input id="plate" name="plate" maxlength="12" placeholder="Contoh: B 1234 ABC" required>
                <label for="vehicle_type">Jenis kendaraan</label>
                <select id="vehicle_type" name="vehicle_type" required>
                    <?php foreach ($rates as $type => $rate): ?>
                        <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($type), ENT_QUOTES, 'UTF-8') ?> — Rp<?= number_format($rate, 0, ',', '.') ?>/jam</option>
                    <?php endforeach; ?>
                </select>
                <label for="area_id">Area parkir</label>
                <select id="area_id" name="area_id" required>
                    <option value="">Pilih area parkir</option>
                    <?php foreach ($areas as $area): ?>
                        <?php $remaining = (int) $area['kapasitas'] - (int) $area['terisi']; ?>
                        <?php if ($remaining > 0): ?>
                            <option value="<?= (int) $area['id_area'] ?>"><?= htmlspecialchars($area['nama_area'], ENT_QUOTES, 'UTF-8') ?> — sisa <?= $remaining ?> dari <?= (int) $area['kapasitas'] ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Simpan Kendaraan Masuk</button>
            </form>
            <?php endif; ?>
        <?php endif; ?>
        <p><a href="../table/tableTransaksi.php">Lihat data dan proses kendaraan keluar</a></p>
        <p><a href="<?= htmlspecialchars(APP_BASE_URL, ENT_QUOTES, 'UTF-8') ?>/index.php">Kembali ke Dashboard</a></p>
    </main>
</body>
</html>
