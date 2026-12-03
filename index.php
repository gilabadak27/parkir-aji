<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'access_control.php';

if (!isset($_SESSION['user'])) {
    header('Location: form_login.php');
    exit;
}

$destinations = array(
    'admin' => 'admin/index.php',
    'petugas' => 'petugas/index.php',
    'owner' => 'owner/index.php',
);
$role = $_SESSION['user']['role'];
if (!isset($destinations[$role])) {
    http_response_code(403);
    exit('Peran pengguna tidak dikenali.');
}
header('Location: ' . APP_BASE_URL . '/' . $destinations[$role]);
exit;
