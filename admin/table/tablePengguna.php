<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'activity_log.php';

$token = csrfToken('user_csrf');
$users = array();
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!verifyCsrfToken('user_csrf', $postedToken)) {
        $errorMessage = 'Sesi tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (!isset($_POST['action']) || $_POST['action'] !== 'delete') {
        $errorMessage = 'Aksi pengguna tidak dikenali.';
    } else {
        $id = isset($_POST['id_user']) ? (int) $_POST['id_user'] : 0;
        $transactionStarted = false;
        try {
            if ($id < 1) {
                throw new RuntimeException('Pengguna tidak valid.');
            }
            if ($id === (int) $_SESSION['user']['id']) {
                throw new RuntimeException('Akun yang sedang digunakan tidak dapat dihapus.');
            }
            if (!mysqli_begin_transaction($koneksi)) {
                throw new RuntimeException('Penghapusan pengguna tidak dapat dimulai.');
            }
            $transactionStarted = true;

            $lookup = mysqli_prepare($koneksi, 'SELECT nama_lengkap, role, status_aktif FROM tb_user WHERE id_user = ? FOR UPDATE');
            if ($lookup === false) {
                throw new RuntimeException(mysqli_error($koneksi));
            }
            mysqli_stmt_bind_param($lookup, 'i', $id);
            if (!mysqli_stmt_execute($lookup)) {
                throw new RuntimeException(mysqli_stmt_error($lookup));
            }
            $lookupResult = mysqli_stmt_get_result($lookup);
            $user = $lookupResult ? mysqli_fetch_assoc($lookupResult) : null;
            mysqli_stmt_close($lookup);
            if (!$user) {
                throw new RuntimeException('Pengguna tidak ditemukan.');
            }

            if ($user['role'] === 'admin' && (int) $user['status_aktif'] === 1) {
                $admins = mysqli_prepare($koneksi, "SELECT id_user FROM tb_user WHERE role = 'admin' AND status_aktif = 1 FOR UPDATE");
                if ($admins === false) {
                    throw new RuntimeException(mysqli_error($koneksi));
                }
                if (!mysqli_stmt_execute($admins)) {
                    throw new RuntimeException(mysqli_stmt_error($admins));
                }
                $adminResult = mysqli_stmt_get_result($admins);
                $activeAdminCount = $adminResult ? mysqli_num_rows($adminResult) : 0;
                mysqli_stmt_close($admins);
                if ($activeAdminCount <= 1) {
                    throw new RuntimeException('Admin aktif terakhir tidak dapat dihapus.');
                }
            }

            $delete = mysqli_prepare($koneksi, 'DELETE FROM tb_user WHERE id_user = ?');
            if ($delete === false) {
                throw new RuntimeException(mysqli_error($koneksi));
            }
            mysqli_stmt_bind_param($delete, 'i', $id);
            if (!mysqli_stmt_execute($delete)) {
                throw new RuntimeException(mysqli_stmt_error($delete));
            }
            mysqli_stmt_close($delete);

            writeActivityLogMysqli($koneksi, (int) $_SESSION['user']['id'], 'Hapus pengguna: ' . $user['nama_lengkap']);
            if (!mysqli_commit($koneksi)) {
                throw new RuntimeException(mysqli_error($koneksi));
            }
            $transactionStarted = false;
            header('Location: tablePengguna.php?saved=deleted');
            exit;
        } catch (Exception $exception) {
            if ($transactionStarted) {
                mysqli_rollback($koneksi);
            }
            $errorMessage = 'Pengguna gagal dihapus: ' . $exception->getMessage();
        }
    }
}

$result = mysqli_query(
    $koneksi,
    'SELECT id_user, nama_lengkap, username, role, status_aktif
     FROM tb_user
     ORDER BY id_user'
);

if ($result === false) {
    $errorMessage = 'Data pengguna tidak dapat dibaca: ' . mysqli_error($koneksi);
} else {
    $users = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Pengguna</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 900px; margin: 24px auto; padding: 22px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        .toolbar { display: flex; justify-content: space-between; gap: 12px; align-items: center; }
        .toolbar h1 { margin-top: 0; }
        a { color: #171717; font-weight: 700; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; border: 2px solid #171717; text-align: left; }
        th { background: #ffb36b; }
        .actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .actions a, .actions button { padding: 6px 9px; border: 2px solid #171717; background: #ffcf40; color: #171717; font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; }
        .actions button { background: #ffb6a2; }
        .actions form { margin: 0; }
        .error { padding: 11px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
        .notice { padding: 11px; border: 2px solid #171717; background: #7de2c2; font-weight: 700; }
        @media (max-width: 600px) {
            body { padding: 14px; }
            main { padding: 16px; }
            .toolbar { align-items: flex-start; flex-direction: column; }
        }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <div class="toolbar">
            <div>
                <h1>Data Pengguna</h1>
                <a href="../index.php">Kembali ke Dashboard Admin</a>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if (isset($_GET['saved']) && in_array($_GET['saved'], array('deleted', 'updated'), true)): ?>
            <p class="notice" role="status"><?= $_GET['saved'] === 'deleted' ? 'Pengguna berhasil dihapus.' : 'Data pengguna berhasil diperbarui.' ?></p>
        <?php endif; ?>
        <?php if ($errorMessage === ''): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>ID</th><th>Nama Lengkap</th><th>Username</th><th>Role</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (!$users): ?>
                            <tr><td colspan="6">Belum ada data pengguna.</td></tr>
                        <?php else: foreach ($users as $user): ?>
                            <tr>
                                <td><?= (int) $user['id_user'] ?></td>
                                <td><?= htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(ucfirst($user['role']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= (int) $user['status_aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></td>
                                <td>
                                    <div class="actions">
                                        <a href="../form/formPengguna.php?id=<?= (int) $user['id_user'] ?>">Ubah</a>
                                        <?php if ((int) $user['id_user'] !== (int) $_SESSION['user']['id']): ?>
                                            <form method="post" onsubmit="return confirm('Hapus pengguna ini?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id_user" value="<?= (int) $user['id_user'] ?>">
                                                <button type="submit">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
