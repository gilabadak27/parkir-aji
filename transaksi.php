<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin', 'petugas'));
header('Location: ' . APP_BASE_URL . '/petugas/table/tableTransaksi.php');
exit;
