<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'parking_database.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'activity_log.php';

parkingDatabase();
$token = csrfToken('area_csrf');
$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!verifyCsrfToken('area_csrf', $postedToken)) {
        $errorMessage = 'Sesi tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        $id = isset($_POST['id_area']) ? (int) $_POST['id_area'] : 0;
        $transactionStarted = false;
        try {
            if (!mysqli_begin_transaction($koneksi)) {
                throw new RuntimeException('Penghapusan area tidak dapat dimulai.');
            }
            $transactionStarted = true;
            $lookup = mysqli_prepare($koneksi, 'SELECT nama_area FROM tb_area_parkir WHERE id_area = ? FOR UPDATE');
            if ($lookup === false) {
                throw new RuntimeException(mysqli_error($koneksi));
            }
            mysqli_stmt_bind_param($lookup, 'i', $id);
            mysqli_stmt_execute($lookup);
            $lookupResult = mysqli_stmt_get_result($lookup);
            $area = $lookupResult ? mysqli_fetch_assoc($lookupResult) : null;
            mysqli_stmt_close($lookup);
            if (!$area) {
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
            if ($occupiedCount > 0) {
                throw new RuntimeException('Area tidak dapat dihapus karena masih digunakan oleh ' . $occupiedCount . ' kendaraan.');
            }
            $statement = mysqli_prepare($koneksi, 'DELETE FROM tb_area_parkir WHERE id_area = ?');
            if ($statement === false) {
                throw new RuntimeException(mysqli_error($koneksi));
            }
            mysqli_stmt_bind_param($statement, 'i', $id);
            if (!mysqli_stmt_execute($statement)) {
                throw new RuntimeException(mysqli_stmt_error($statement));
            }
            mysqli_stmt_close($statement);
            writeActivityLogMysqli($koneksi, (int) $_SESSION['user']['id'], 'Hapus area parkir: ' . $area['nama_area']);
            if (!mysqli_commit($koneksi)) {
                throw new RuntimeException(mysqli_error($koneksi));
            }
            $transactionStarted = false;
            header('Location: tableAreaParkir.php?saved=deleted');
            exit;
        } catch (Exception $exception) {
            if ($transactionStarted) {
                mysqli_rollback($koneksi);
            }
            $errorMessage = 'Area parkir gagal dihapus: ' . $exception->getMessage();
        }
    }
}

try {
    $result = mysqli_query(
        $koneksi,
        'SELECT a.id_area, a.nama_area, a.kapasitas, COUNT(p.id) AS terisi
         FROM tb_area_parkir a
         LEFT JOIN parking_records p ON p.area_id = a.id_area AND p.exited_at IS NULL
         GROUP BY a.id_area, a.nama_area, a.kapasitas
         ORDER BY a.id_area'
    );
    if ($result === false) {
        throw new RuntimeException(mysqli_error($koneksi));
    }
    $areas = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);
} catch (Exception $exception) {
    $errorMessage = 'Data area tidak dapat dibaca: ' . $exception->getMessage();
    $areas = array();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Area Parkir</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 900px; margin: 24px auto; padding: 22px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        .toolbar { display: flex; justify-content: space-between; gap: 12px; align-items: center; }
        a, button { color: #171717; font-weight: 700; }
        .add { padding: 10px 12px; border: 2px solid #171717; background: #ffcf40; box-shadow: 3px 3px 0 #171717; text-decoration: none; }
        .table-wrap { overflow-x: auto; margin-top: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; border: 2px solid #171717; text-align: left; }
        th { background: #7de2c2; }
        .actions { white-space: nowrap; }
        .actions form { display: inline; }
        button { padding: 6px 9px; border: 2px solid #171717; background: #ffb6a2; cursor: pointer; }
        .error, .notice { padding: 11px; border: 2px solid #171717; font-weight: 700; }
        .error { background: #ffb6a2; }
        .notice { background: #7de2c2; }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <div class="toolbar">
            <div><h1>Data Area Parkir</h1><a href="../index.php">Dashboard Admin</a></div>
            <a class="add" href="../form/formAreaParkir.php">Tambah Area</a>
        </div>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if (isset($_GET['saved'])): ?><p class="notice" role="status"><?= $_GET['saved'] === 'deleted' ? 'Area dihapus.' : 'Area berhasil disimpan.' ?></p><?php endif; ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>ID</th><th>Nama Area</th><th>Kapasitas</th><th>Terisi</th><th>Sisa</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php if (!$areas): ?>
                        <tr><td colspan="6">Belum ada data area parkir.</td></tr>
                    <?php else: foreach ($areas as $area): ?>
                        <tr>
                            <td><?= (int) $area['id_area'] ?></td>
                            <td><?= htmlspecialchars($area['nama_area'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= (int) $area['kapasitas'] ?></td>
                            <td><?= (int) $area['terisi'] ?></td>
                            <td><?= max(0, (int) $area['kapasitas'] - (int) $area['terisi']) ?></td>
                            <td class="actions">
                                <a href="../form/formAreaParkir.php?id=<?= (int) $area['id_area'] ?>">Ubah</a>
                                <form method="post" onsubmit="return confirm('Hapus area parkir ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="id_area" value="<?= (int) $area['id_area'] ?>">
                                    <button type="submit">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
