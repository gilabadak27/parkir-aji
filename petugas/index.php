<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('petugas'));
$token = csrfToken('login_csrf');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Petugas</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f7f3e8; color: #171717; font: 16px Arial, sans-serif; }
        main { max-width: 760px; margin: 35px auto; padding: 28px; border: 3px solid #171717; background: #fffdf6; box-shadow: 7px 7px 0 #171717; }
        header { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        h1 { margin-top: 0; }
        .links { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 24px; }
        .links a, button { padding: 12px; border: 2px solid #171717; background: #7de2c2; box-shadow: 3px 3px 0 #171717; color: #171717; font-weight: 800; text-decoration: none; }
        button { background: #ffb6a2; cursor: pointer; }
        form { margin: 0; }
    </style>
    <link rel="stylesheet" href="../app.css">
</head>
<body>
    <main>
        <header>
            <div><h1>Dashboard Petugas</h1><p>Halo, <?= htmlspecialchars($_SESSION['user']['name'], ENT_QUOTES, 'UTF-8') ?>.</p></div>
            <form method="post" action="../form_login.php">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit">Keluar</button>
            </form>
        </header>
        <nav class="links" aria-label="Fitur petugas">
            <a href="form/formTransaksi.php">Catat Kendaraan Masuk</a>
            <a href="table/tableTransaksi.php">Data Transaksi Parkir</a>
        </nav>
    </main>
</body>
</html>
