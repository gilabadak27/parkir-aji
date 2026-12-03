<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';

$errorMessage = '';
$result = mysqli_query(
    $koneksi,
    'SELECT l.id_log, l.aktivitas, l.waktu_aktivitas, u.nama_lengkap, u.username
     FROM tb_log_aktivitas l
     LEFT JOIN tb_user u ON u.id_user = l.id_user
     ORDER BY l.id_log DESC'
);
if ($result === false) {
    $errorMessage = 'Log aktivitas tidak dapat dibaca: ' . mysqli_error($koneksi);
    $logs = array();
} else {
    $logs = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log Aktivitas</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 1000px; margin: 24px auto; padding: 22px; border: 3px solid #171717; background: #fffdf6; box-shadow: 6px 6px #171717; }
        h1 { margin-top: 0; }
        a { color: #171717; font-weight: 700; }
        .table-wrap { overflow-x: auto; margin-top: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; border: 2px solid #171717; text-align: left; }
        th { background: #d7e0e8; }
        .error { padding: 12px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <h1>Log Aktivitas</h1>
        <p><a href="../index.php">Kembali ke Dashboard Admin</a></p>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>ID</th><th>Nama Pengguna</th><th>Username</th><th>Aktivitas</th><th>Tanggal</th></tr></thead>
                <tbody>
                    <?php if (!$logs): ?>
                        <tr><td colspan="5">Belum ada aktivitas tercatat.</td></tr>
                    <?php else: foreach ($logs as $log): ?>
                        <tr>
                            <td><?= (int) $log['id_log'] ?></td>
                            <td><?= htmlspecialchars($log['nama_lengkap'] === null ? 'Pengguna dihapus' : $log['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($log['username'] === null ? '—' : $log['username'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($log['aktivitas'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($log['waktu_aktivitas'], ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
