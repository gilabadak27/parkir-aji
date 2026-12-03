<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'access_control.php';
requireRoles(array('admin', 'owner'));
header('Location: ' . APP_BASE_URL . '/owner/table/tableLaporanTransaksi.php');
exit;
