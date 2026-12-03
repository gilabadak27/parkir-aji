<?php
session_start();
require_once __DIR__ . DIRECTORY_SEPARATOR . 'koneksi.php';

$errorMessage = '';
$roles = array(
    'admin' => 'Admin',
    'petugas' => 'Petugas',
    'owner' => 'Owner',
);

if (!isset($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout') {
    $logoutToken = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if ($logoutToken !== '' && hash_equals($_SESSION['login_csrf'], $logoutToken)) {
        unset($_SESSION['user'], $_SESSION['login_csrf']);
        session_regenerate_id(true);
        header('Location: form_login.php');
        exit;
    }
    $errorMessage = 'Sesi logout tidak valid. Muat ulang halaman lalu coba kembali.';
}

if (isset($_SESSION['user'])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: index.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!isset($_POST['action']) || $_POST['action'] !== 'logout')) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if ($token === '' || !hash_equals($_SESSION['login_csrf'], $token)) {
        $errorMessage = 'Formulir kedaluwarsa. Muat ulang halaman lalu coba kembali.';
    } else {
        $username = isset($_POST['username']) ? trim((string) $_POST['username']) : '';
        $password = isset($_POST['password']) ? (string) $_POST['password'] : '';
        $role = isset($_POST['role']) ? (string) $_POST['role'] : '';

        if (!isset($roles[$role]) || $username === '' || $password === '') {
            $errorMessage = 'Isi username, kata sandi, dan pilih peran.';
        } else {
            $query = mysqli_prepare(
                $koneksi,
                'SELECT id_user, nama_lengkap, username, password, role, status_aktif
                 FROM tb_user WHERE username = ? AND role = ? LIMIT 1'
            );
            if ($query === false) {
                $errorMessage = 'Login gagal: ' . mysqli_error($koneksi);
            } else {
                mysqli_stmt_bind_param($query, 'ss', $username, $role);
                mysqli_stmt_execute($query);
                $result = mysqli_stmt_get_result($query);
                $user = $result ? mysqli_fetch_assoc($result) : null;
                mysqli_stmt_close($query);

                $validPassword = false;
                if ($user && (int) $user['status_aktif'] > 0) {
                    $storedPassword = (string) $user['password'];
                    $passwordInfo = password_get_info($storedPassword);
                    if ($passwordInfo['algo'] !== null && $passwordInfo['algo'] !== 0) {
                        $validPassword = password_verify($password, $storedPassword);
                    } else {
                        $validPassword = hash_equals($storedPassword, $password);
                    }
                }

                if ($validPassword) {
                    if ($passwordInfo['algo'] === null || $passwordInfo['algo'] === 0) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $update = mysqli_prepare($koneksi, 'UPDATE tb_user SET password = ? WHERE id_user = ?');
                        if ($update === false) {
                            $errorMessage = 'Password berhasil diperiksa tetapi tidak dapat diamankan: ' . mysqli_error($koneksi);
                        } else {
                            $userId = (int) $user['id_user'];
                            mysqli_stmt_bind_param($update, 'si', $newHash, $userId);
                            if (!mysqli_stmt_execute($update)) {
                                $errorMessage = 'Password tidak dapat diperbarui: ' . mysqli_stmt_error($update);
                            }
                            mysqli_stmt_close($update);
                        }
                    }

                    if ($errorMessage === '') {
                        session_regenerate_id(true);
                        $_SESSION['user'] = array(
                            'id' => (int) $user['id_user'],
                            'name' => $user['nama_lengkap'],
                            'username' => $user['username'],
                            'role' => $user['role'],
                        );
                        header('Location: index.php');
                        exit;
                    }
                } else {
                    $errorMessage = 'Username, kata sandi, atau peran tidak sesuai.';
                }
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
    <title>Login Parkir Minimarket</title>
    <link rel="stylesheet" href="form_login.css">
</head>
<body>
    <main class="login">
        <h1>Parkir Minimarket</h1>
        <p>Masuk sesuai peran yang terdaftar.</p>
        <?php if ($errorMessage !== ''): ?>
            <p class="error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form method="post" action="form_login.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="login">
            <label for="username">Username</label>
            <input id="username" name="username" type="text" autocomplete="username" required>
            <label for="password">Kata sandi</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <label for="role">Peran</label>
            <select id="role" name="role" required>
                <?php foreach ($roles as $value => $label): ?>
                    <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Masuk</button>
        </form>
    </main>
</body>
</html>
