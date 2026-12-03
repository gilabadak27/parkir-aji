<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'parking_database.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'activity_log.php';

parkingDatabase();
$token = csrfToken('area_csrf');
$errorMessage = '';
$area = array('nama_area' => '', 'kapasitas' => '');
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id > 0) {
    $statement = mysqli_prepare($koneksi, 'SELECT nama_area, kapasitas FROM tb_area_parkir WHERE id_area = ?');
    mysqli_stmt_bind_param($statement, 'i', $id);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);
    $savedArea = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($statement);
    if (!$savedArea) {
        http_response_code(404);
        exit('Area parkir tidak ditemukan.');
    }
    $area = $savedArea;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!verifyCsrfToken('area_csrf', $postedToken)) {
        $errorMessage = 'Formulir kedaluwarsa. Muat ulang halaman lalu coba kembali.';
    } else {
        $area['nama_area'] = trim(isset($_POST['nama_area']) ? (string) $_POST['nama_area'] : '');
        $area['kapasitas'] = isset($_POST['kapasitas']) ? (int) $_POST['kapasitas'] : 0;

        if ($area['nama_area'] === '' || $area['kapasitas'] < 1) {
            $errorMessage = 'Isi nama area dan kapasitas dengan benar.';
        } else {
            $statement = null;
            $transactionStarted = false;
            try {
                if (!mysqli_begin_transaction($koneksi)) {
                    throw new RuntimeException('Penyimpanan area parkir tidak dapat dimulai.');
                }
                $transactionStarted = true;
                if ($id > 0) {
                    $lock = mysqli_prepare($koneksi, 'SELECT id_area FROM tb_area_parkir WHERE id_area = ? FOR UPDATE');
                    if ($lock === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($lock, 'i', $id);
                    mysqli_stmt_execute($lock);
                    $lockedArea = mysqli_stmt_get_result($lock);
                    $areaExists = $lockedArea && mysqli_num_rows($lockedArea) === 1;
                    mysqli_stmt_close($lock);
                    if (!$areaExists) {
                        throw new RuntimeException('Area parkir tidak ditemukan.');
                    }
                    $occupied = mysqli_prepare($koneksi, 'SELECT COUNT(*) AS total FROM parking_records WHERE area_id = ? AND exited_at IS NULL');
                    if ($occupied === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($occupied, 'i', $id);
                    mysqli_stmt_execute($occupied);
                    $occupiedResult = mysqli_stmt_get_result($occupied);
                    $occupiedCount = $occupiedResult ? (int) mysqli_fetch_assoc($occupiedResult)['total'] : 0;
                    mysqli_stmt_close($occupied);
                    if ($area['kapasitas'] < $occupiedCount) {
                        throw new RuntimeException('Kapasitas tidak boleh lebih kecil dari jumlah kendaraan yang sedang parkir (' . $occupiedCount . ').');
                    }
                    $statement = mysqli_prepare($koneksi, 'UPDATE tb_area_parkir SET nama_area = ?, kapasitas = ? WHERE id_area = ?');
                    if ($statement === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($statement, 'sii', $area['nama_area'], $area['kapasitas'], $id);
                    $logMessage = 'Ubah area parkir: ' . $area['nama_area'];
                } else {
                    $result = mysqli_query($koneksi, 'SELECT COALESCE(MAX(id_area), 0) + 1 AS next_id FROM tb_area_parkir');
                    if ($result === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    $nextId = (int) mysqli_fetch_assoc($result)['next_id'];
                    mysqli_free_result($result);
                    $statement = mysqli_prepare($koneksi, 'INSERT INTO tb_area_parkir (id_area, nama_area, kapasitas, terisi) VALUES (?, ?, ?, 0)');
                    if ($statement === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($statement, 'isi', $nextId, $area['nama_area'], $area['kapasitas']);
                    $logMessage = 'Tambah area parkir: ' . $area['nama_area'];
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
                header('Location: ../table/tableAreaParkir.php?saved=1');
                exit;
            } catch (Exception $exception) {
                if ($statement !== null) {
                    mysqli_stmt_close($statement);
                }
                if ($transactionStarted) {
                    mysqli_rollback($koneksi);
                }
                $errorMessage = 'Area parkir gagal disimpan: ' . $exception->getMessage();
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
    <title><?= $id > 0 ? 'Ubah' : 'Tambah' ?> Area Parkir</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 620px; margin: 24px auto; padding: 24px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        h1 { margin-top: 0; }
        label { display: block; margin: 16px 0 6px; font-weight: 700; }
        input, button { width: 100%; padding: 11px; border: 2px solid #171717; font: inherit; }
        button { margin-top: 18px; background: #ffcf40; box-shadow: 3px 3px 0 #171717; font-weight: 800; cursor: pointer; }
        a { color: #171717; font-weight: 700; }
        .error { padding: 12px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <h1><?= $id > 0 ? 'Ubah' : 'Tambah' ?> Area Parkir</h1>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <label for="nama_area">Nama area</label>
            <input id="nama_area" name="nama_area" maxlength="50" value="<?= htmlspecialchars($area['nama_area'], ENT_QUOTES, 'UTF-8') ?>" required>
            <label for="kapasitas">Kapasitas</label>
            <input id="kapasitas" name="kapasitas" type="number" min="1" value="<?= (int) $area['kapasitas'] ?>" required>
            <p>Jumlah terisi dan sisa area dihitung otomatis dari kendaraan yang sedang parkir.</p>
            <button type="submit">Simpan Area</button>
        </form>
        <p><a href="../table/tableAreaParkir.php">Kembali ke data area</a></p>
    </main>
</body>
</html>
