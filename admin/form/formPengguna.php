<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin'));
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'koneksi.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'activity_log.php';

$token = csrfToken('user_csrf');
$id = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (isset($_POST['id_user']) ? (int) $_POST['id_user'] : 0)
    : (isset($_GET['id']) ? (int) $_GET['id'] : 0);
$user = array('nama_lengkap' => '', 'username' => '', 'role' => 'petugas', 'status_aktif' => 1);
$errorMessage = '';

if ($id < 1) {
    http_response_code(400);
    exit('ID pengguna tidak valid.');
}

$lookup = mysqli_prepare($koneksi, 'SELECT nama_lengkap, username, role, status_aktif FROM tb_user WHERE id_user = ?');
if ($lookup === false) {
    throw new RuntimeException(mysqli_error($koneksi));
}
mysqli_stmt_bind_param($lookup, 'i', $id);
if (!mysqli_stmt_execute($lookup)) {
    $error = mysqli_stmt_error($lookup);
    mysqli_stmt_close($lookup);
    throw new RuntimeException($error);
}
$result = mysqli_stmt_get_result($lookup);
$savedUser = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($lookup);
if (!$savedUser) {
    http_response_code(404);
    exit('Pengguna tidak ditemukan.');
}
$user = $savedUser;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken('user_csrf', isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '')) {
        $errorMessage = 'Formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        $user['nama_lengkap'] = trim(isset($_POST['nama_lengkap']) ? (string) $_POST['nama_lengkap'] : '');
        $user['username'] = trim(isset($_POST['username']) ? (string) $_POST['username'] : '');
        $user['role'] = isset($_POST['role']) ? (string) $_POST['role'] : '';
        $user['status_aktif'] = isset($_POST['status_aktif']) ? (int) $_POST['status_aktif'] : -1;
        $newPassword = isset($_POST['password']) ? (string) $_POST['password'] : '';
        $selfEdit = $id === (int) $_SESSION['user']['id'];

        if ($user['nama_lengkap'] === '' || strlen($user['nama_lengkap']) > 200
            || $user['username'] === '' || strlen($user['username']) > 200
            || !in_array($user['role'], array('admin', 'petugas', 'owner'), true)
            || !in_array($user['status_aktif'], array(0, 1), true)) {
            $errorMessage = 'Lengkapi nama, username, role, dan status dengan nilai yang valid.';
        } elseif ($selfEdit && ($user['role'] !== $savedUser['role'] || $user['status_aktif'] !== (int) $savedUser['status_aktif'])) {
            $errorMessage = 'Role dan status akun yang sedang digunakan tidak dapat diubah.';
        } else {
            $transactionStarted = false;
            try {
                if (!mysqli_begin_transaction($koneksi)) {
                    throw new RuntimeException('Perubahan pengguna tidak dapat dimulai.');
                }
                $transactionStarted = true;

                $lock = mysqli_prepare($koneksi, 'SELECT role, status_aktif FROM tb_user WHERE id_user = ? FOR UPDATE');
                if ($lock === false) {
                    throw new RuntimeException(mysqli_error($koneksi));
                }
                mysqli_stmt_bind_param($lock, 'i', $id);
                if (!mysqli_stmt_execute($lock)) {
                    throw new RuntimeException(mysqli_stmt_error($lock));
                }
                $lockResult = mysqli_stmt_get_result($lock);
                $currentUser = $lockResult ? mysqli_fetch_assoc($lockResult) : null;
                mysqli_stmt_close($lock);
                if (!$currentUser) {
                    throw new RuntimeException('Pengguna tidak ditemukan.');
                }

                $duplicate = mysqli_prepare($koneksi, 'SELECT id_user FROM tb_user WHERE username = ? AND id_user <> ? LIMIT 1');
                if ($duplicate === false) {
                    throw new RuntimeException(mysqli_error($koneksi));
                }
                mysqli_stmt_bind_param($duplicate, 'si', $user['username'], $id);
                if (!mysqli_stmt_execute($duplicate)) {
                    throw new RuntimeException(mysqli_stmt_error($duplicate));
                }
                $duplicateResult = mysqli_stmt_get_result($duplicate);
                $usernameExists = $duplicateResult && mysqli_num_rows($duplicateResult) > 0;
                mysqli_stmt_close($duplicate);
                if ($usernameExists) {
                    throw new RuntimeException('Username sudah digunakan oleh pengguna lain.');
                }

                if ($currentUser['role'] === 'admin' && (int) $currentUser['status_aktif'] === 1
                    && ($user['role'] !== 'admin' || $user['status_aktif'] !== 1)) {
                    $admins = mysqli_query($koneksi, "SELECT id_user FROM tb_user WHERE role = 'admin' AND status_aktif = 1 FOR UPDATE");
                    if ($admins === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    $activeAdminCount = mysqli_num_rows($admins);
                    mysqli_free_result($admins);
                    if ($activeAdminCount <= 1) {
                        throw new RuntimeException('Admin aktif terakhir tidak dapat dinonaktifkan atau diubah rolenya.');
                    }
                }

                if ($newPassword !== '') {
                    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $update = mysqli_prepare(
                        $koneksi,
                        'UPDATE tb_user SET nama_lengkap = ?, username = ?, role = ?, status_aktif = ?, password = ? WHERE id_user = ?'
                    );
                    if ($update === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($update, 'sssisi', $user['nama_lengkap'], $user['username'], $user['role'], $user['status_aktif'], $passwordHash, $id);
                } else {
                    $update = mysqli_prepare(
                        $koneksi,
                        'UPDATE tb_user SET nama_lengkap = ?, username = ?, role = ?, status_aktif = ? WHERE id_user = ?'
                    );
                    if ($update === false) {
                        throw new RuntimeException(mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($update, 'sssii', $user['nama_lengkap'], $user['username'], $user['role'], $user['status_aktif'], $id);
                }
                if (!mysqli_stmt_execute($update)) {
                    throw new RuntimeException(mysqli_stmt_error($update));
                }
                mysqli_stmt_close($update);

                writeActivityLogMysqli($koneksi, (int) $_SESSION['user']['id'], 'Ubah pengguna: ' . $user['username']);
                if (!mysqli_commit($koneksi)) {
                    throw new RuntimeException(mysqli_error($koneksi));
                }
                $transactionStarted = false;
                header('Location: ../table/tablePengguna.php?saved=updated');
                exit;
            } catch (Exception $exception) {
                if ($transactionStarted) {
                    mysqli_rollback($koneksi);
                }
                $errorMessage = 'Pengguna gagal diperbarui: ' . $exception->getMessage();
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
    <title>Ubah Pengguna</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 15px Arial, sans-serif; }
        main { max-width: 620px; margin: 24px auto; padding: 24px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        h1 { margin-top: 0; }
        label { display: block; margin: 16px 0 6px; font-weight: 700; }
        input, select, button { width: 100%; padding: 11px; border: 2px solid #171717; font: inherit; }
        button { margin-top: 18px; background: #ffcf40; box-shadow: 3px 3px 0 #171717; font-weight: 800; cursor: pointer; }
        a { color: #171717; font-weight: 700; }
        .hint { margin-bottom: 0; font-size: 13px; }
        .error { padding: 12px; border: 2px solid #171717; background: #ffb6a2; font-weight: 700; }
    </style>
    <link rel="stylesheet" href="../../app.css">
</head>
<body>
    <main>
        <h1>Ubah Pengguna</h1>
        <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_user" value="<?= $id ?>">
            <label for="nama_lengkap">Nama lengkap</label>
            <input id="nama_lengkap" name="nama_lengkap" type="text" maxlength="50" value="<?= htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?>" required>
            <label for="username">Username</label>
            <input id="username" name="username" type="text" maxlength="50" value="<?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?>" required>
            <label for="role">Role</label>
            <select id="role" name="role" <?= $id === (int) $_SESSION['user']['id'] ? 'disabled' : '' ?>>
                <?php foreach (array('admin', 'petugas', 'owner') as $role): ?>
                    <option value="<?= $role ?>" <?= $user['role'] === $role ? 'selected' : '' ?>><?= ucfirst($role) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($id === (int) $_SESSION['user']['id']): ?>
                <input type="hidden" name="role" value="<?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>
            <label for="status_aktif">Status</label>
            <select id="status_aktif" name="status_aktif" <?= $id === (int) $_SESSION['user']['id'] ? 'disabled' : '' ?>>
                <option value="1" <?= (int) $user['status_aktif'] === 1 ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= (int) $user['status_aktif'] === 0 ? 'selected' : '' ?>>Nonaktif</option>
            </select>
            <?php if ($id === (int) $_SESSION['user']['id']): ?>
                <input type="hidden" name="status_aktif" value="<?= (int) $user['status_aktif'] ?>">
            <?php endif; ?>
            <label for="password">Password baru (opsional)</label>
            <input id="password" name="password" type="password" autocomplete="new-password">
            <p class="hint">Kosongkan jika password tidak ingin diubah.</p>
            <button type="submit">Simpan Perubahan</button>
        </form>
        <p><a href="../table/tablePengguna.php">Kembali ke data pengguna</a></p>
    </main>
</body>
</html>
