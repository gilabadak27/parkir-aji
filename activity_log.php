<?php
date_default_timezone_set('Asia/Jakarta');

function writeActivityLogMysqli($connection, $userId, $activity)
{
    $result = mysqli_query($connection, 'SELECT id_log FROM tb_log_aktivitas ORDER BY id_log DESC LIMIT 1 FOR UPDATE');
    if ($result === false) {
        throw new RuntimeException('Log aktivitas tidak dapat dibuat: ' . mysqli_error($connection));
    }

    $lastLog = mysqli_fetch_assoc($result);
    $nextId = $lastLog ? (int) $lastLog['id_log'] + 1 : 1;
    mysqli_free_result($result);
    $statement = mysqli_prepare(
        $connection,
        'INSERT INTO tb_log_aktivitas (id_log, id_user, aktivitas, waktu_aktivitas) VALUES (?, ?, ?, ?)'
    );
    if ($statement === false) {
        throw new RuntimeException('Log aktivitas tidak dapat disiapkan: ' . mysqli_error($connection));
    }

    $date = date('Y-m-d');
    $activity = substr($activity, 0, 100);
    mysqli_stmt_bind_param($statement, 'iiss', $nextId, $userId, $activity, $date);
    if (!mysqli_stmt_execute($statement)) {
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        throw new RuntimeException('Log aktivitas gagal disimpan: ' . $error);
    }
    mysqli_stmt_close($statement);
}

function writeActivityLogPdo($connection, $userId, $activity)
{
    $lastLog = $connection->query('SELECT id_log FROM tb_log_aktivitas ORDER BY id_log DESC LIMIT 1 FOR UPDATE')->fetchColumn();
    $nextId = $lastLog === false ? 1 : (int) $lastLog + 1;
    $statement = $connection->prepare(
        'INSERT INTO tb_log_aktivitas (id_log, id_user, aktivitas, waktu_aktivitas) VALUES (?, ?, ?, ?)'
    );
    $statement->execute(array($nextId, $userId, substr($activity, 0, 100), date('Y-m-d')));
}
