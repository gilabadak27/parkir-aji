<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'activity_log.php';

$token = csrfToken('tarif_csrf');
$errorMessage = '';
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$tarif = array('jenis_kendaraan' => 'motor', 'tarif_per_jam' => '');

if ($id > 0) {
    $statement = mysqli_prepare($koneksi, 'SELECT jenis_kendaraan, tarif_per_jam FROM tb_tarif WHERE id_tarif = ?');
    mysqli_stmt_bind_param($statement, 'i', $id);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);
    $savedTarif = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($statement);
    if (!$savedTarif) {
        http_response_code(404);
        exit('Tarif tidak ditemukan.');
    }
    $tarif = $savedTarif;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken('tarif_csrf', isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '')) {
        $errorMessage = 'Formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        $tarif['jenis_kendaraan'] = isset($_POST['jenis_kendaraan']) ? (string) $_POST['jenis_kendaraan'] : '';
        $tarif['tarif_per_jam'] = isset($_POST['tarif_per_jam']) ? (int) $_POST['tarif_per_jam'] : 0;
        if (!in_array($tarif['jenis_kendaraan'], array('motor', 'mobil', 'lainnya'), true) || $tarif['tarif_per_jam'] < 1) {
            $errorMessage = 'Pilih jenis kendaraan dan masukkan tarif yang lebih besar dari nol.';
        } else {
            $statement = null;
            $transactionStarted = false;
            try {
                if (!mysqli_begin_transaction($koneksi)) {
                    throw new RuntimeException('Penyimpanan tarif tidak dapat dimulai.');
                }
                $transactionStarted = true;
                if ($id > 0) {
                    $statement = mysqli_prepare($koneksi, 'UPDATE tb_tarif SET jenis_kendaraan = ?, tarif_per_jam = ? WHERE id_tarif = ?');
                    if ($statement === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($statement, 'sii', $tarif['jenis_kendaraan'], $tarif['tarif_per_jam'], $id);
                    $logMessage = 'Ubah tarif kendaraan: ' . $tarif['jenis_kendaraan'];
                } else {
                    $result = mysqli_query($koneksi, 'SELECT COALESCE(MAX(id_tarif), 0) + 1 AS next_id FROM tb_tarif');
                    if ($result === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    $nextId = (int) mysqli_fetch_assoc($result)['next_id'];
                    mysqli_free_result($result);
                    $statement = mysqli_prepare($koneksi, 'INSERT INTO tb_tarif (id_tarif, jenis_kendaraan, tarif_per_jam) VALUES (?, ?, ?)');
                    if ($statement === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($statement, 'isi', $nextId, $tarif['jenis_kendaraan'], $tarif['tarif_per_jam']);
                    $logMessage = 'Tambah tarif kendaraan: ' . $tarif['jenis_kendaraan'];
                }
                if (!mysqli_stmt_execute($statement)) {
                    throw new RuntimeException(mysqli_stmt_error($statement));
                }
                mysqli_stmt_close($statement);
                $statement = null;
                writeActivityLogMysqli($koneksi, (int) $_SESSION['user']['id'], $logMessage);
                if (!mysqli_commit($koneksi)) {
                    throw new RuntimeException(mysqli_error($koneksi));
                }
                $transactionStarted = false;
                header('Location: ../table/tableTarif.php?saved=1');
                exit;
            } catch (Exception $exception) {
                if ($statement !== null) {
                    mysqli_stmt_close($statement);
                }
                if ($transactionStarted) {
                    mysqli_rollback($koneksi);
                }
                $errorMessage = 'Tarif gagal disimpan: ' . $exception->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $id > 0 ? 'Ubah' : 'Tambah' ?> Tarif</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 620px; margin: 24px auto; padding: 24px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        h1 { margin-top: 0; }
        label { display: block; margin: 16px 0 6px; font-weight: 700; }
        input, select, button { width: 100%; padding: 11px; border: 2px solid #171717; font: inherit; }
        button { margin-top: 18px; background: #ffcf40; box-shadow: 3px 3px 0 #171717; font-weight: 800; cursor: pointer; }
        a { color: #171717; font-weight: 700; }
        .error { padding: 12px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <h1><?= $id > 0 ? 'Ubah' : 'Tambah' ?> Tarif Kendaraan</h1>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <label for="jenis_kendaraan">Jenis kendaraan</label>
            <select id="jenis_kendaraan" name="jenis_kendaraan" required>
                <?php foreach (array('motor', 'mobil', 'lainnya') as $type): ?>
                    <option value="<?= $type ?>" <?= $tarif['jenis_kendaraan'] === $type ? 'selected' : '' ?>><?= ucfirst($type) ?></option>
                <?php endforeach; ?>
            </select>
            <label for="tarif_per_jam">Tarif per jam (Rp)</label>
            <input id="tarif_per_jam" name="tarif_per_jam" type="number" min="1" value="<?= htmlspecialchars((string) $tarif['tarif_per_jam'], ENT_QUOTES, 'UTF-8') ?>" required>
            <button type="submit">Simpan Tarif</button>
        </form>
        <p><a href="../table/tableTarif.php">Kembali ke data tarif</a></p>
    </main>
</body>
</html>
