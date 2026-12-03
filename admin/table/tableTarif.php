<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'activity_log.php';

$token = csrfToken('tarif_csrf');
$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken('tarif_csrf', isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '')) {
        $errorMessage = 'Sesi tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        $id = isset($_POST['id_tarif']) ? (int) $_POST['id_tarif'] : 0;
        $transactionStarted = false;
        try {
            if (!mysqli_begin_transaction($koneksi)) {
                throw new RuntimeException('Penghapusan tarif tidak dapat dimulai.');
            }
            $transactionStarted = true;
            $lookup = mysqli_prepare($koneksi, 'SELECT jenis_kendaraan FROM tb_tarif WHERE id_tarif = ?');
            mysqli_stmt_bind_param($lookup, 'i', $id);
            mysqli_stmt_execute($lookup);
            $lookupResult = mysqli_stmt_get_result($lookup);
            $tarif = $lookupResult ? mysqli_fetch_assoc($lookupResult) : null;
            mysqli_stmt_close($lookup);
            if (!$tarif) {
                throw new RuntimeException('Tarif tidak ditemukan.');
            }
            $statement = mysqli_prepare($koneksi, 'DELETE FROM tb_tarif WHERE id_tarif = ?');
            mysqli_stmt_bind_param($statement, 'i', $id);
            if (!mysqli_stmt_execute($statement)) {
                throw new RuntimeException(mysqli_stmt_error($statement));
            }
            mysqli_stmt_close($statement);
            writeActivityLogMysqli($koneksi, (int) $_SESSION['user']['id'], 'Hapus tarif kendaraan: ' . $tarif['jenis_kendaraan']);
            if (!mysqli_commit($koneksi)) {
                throw new RuntimeException(mysqli_error($koneksi));
            }
            $transactionStarted = false;
            header('Location: tableTarif.php?saved=deleted');
            exit;
        } catch (Exception $exception) {
            if ($transactionStarted) {
                mysqli_rollback($koneksi);
            }
            $errorMessage = 'Tarif gagal dihapus: ' . $exception->getMessage();
        }
    }
}

$result = mysqli_query($koneksi, 'SELECT id_tarif, jenis_kendaraan, tarif_per_jam FROM tb_tarif ORDER BY id_tarif');
if ($result === false) {
    $errorMessage = 'Data tarif tidak dapat dibaca: ' . mysqli_error($koneksi);
    $tariffs = array();
} else {
    $tariffs = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Tarif Kendaraan</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 800px; margin: 24px auto; padding: 22px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        .toolbar { display: flex; justify-content: space-between; gap: 12px; align-items: center; }
        a, button { color: #171717; font-weight: 700; }
        .add { padding: 10px 12px; border: 2px solid #171717; background: #ffcf40; box-shadow: 3px 3px 0 #171717; text-decoration: none; }
        .table-wrap { overflow-x: auto; margin-top: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; border: 2px solid #171717; text-align: left; }
        th { background: #ffaad0; }
        form { display: inline; }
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
            <div><h1>Data Tarif Kendaraan</h1><a href="../index.php">Dashboard Admin</a></div>
            <a class="add" href="../form/formTarif.php">Tambah Tarif</a>
        </div>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if (isset($_GET['saved'])): ?><p class="notice" role="status"><?= $_GET['saved'] === 'deleted' ? 'Tarif dihapus.' : 'Tarif berhasil disimpan.' ?></p><?php endif; ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>ID</th><th>Jenis Kendaraan</th><th>Tarif Per Jam</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php if (!$tariffs): ?>
                        <tr><td colspan="4">Belum ada data tarif.</td></tr>
                    <?php else: foreach ($tariffs as $tarif): ?>
                        <tr>
                            <td><?= (int) $tarif['id_tarif'] ?></td>
                            <td><?= htmlspecialchars(ucfirst($tarif['jenis_kendaraan']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>Rp<?= number_format((int) $tarif['tarif_per_jam'], 0, ',', '.') ?></td>
                            <td>
                                <a href="../form/formTarif.php?id=<?= (int) $tarif['id_tarif'] ?>">Ubah</a>
                                <form method="post" onsubmit="return confirm('Hapus tarif ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="id_tarif" value="<?= (int) $tarif['id_tarif'] ?>">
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
