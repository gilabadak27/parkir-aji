<?php
function parkingDatabase()
{
    $host = getenv('PARKING_DB_HOST');
    $host = $host === false || $host === '' ? 'localhost' : $host;
    $port = getenv('PARKING_DB_PORT');
    $port = $port === false || $port === '' ? '3306' : $port;
    $database = getenv('PARKING_DB_NAME');
    $database = $database === false || $database === '' ? 'aplikasi_parkir' : $database;
    $username = getenv('PARKING_DB_USER');
    $username = $username === false || $username === '' ? 'root' : $username;
    $password = getenv('PARKING_DB_PASSWORD');
    $password = $password === false ? '' : $password;

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $database)) {
        throw new RuntimeException('Nama database tidak valid.');
    }

    $options = array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    );
    $db = new PDO(
        'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $database . ';charset=utf8mb4',
        $username,
        $password,
        $options
    );
    $db->exec(
        'CREATE TABLE IF NOT EXISTS parking_records (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket VARCHAR(40) NOT NULL,
            plate VARCHAR(12) NOT NULL,
            vehicle_type VARCHAR(10) NOT NULL,
            area_id INT UNSIGNED NULL,
            entered_at BIGINT UNSIGNED NOT NULL,
            exited_at BIGINT UNSIGNED NULL,
            duration_minutes INT UNSIGNED NULL,
            fee INT UNSIGNED NULL,
            rate INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY unique_ticket (ticket),
            KEY active_plate (plate, exited_at),
            KEY active_area (area_id, exited_at),
            KEY entered_time (entered_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $areaColumn = $db->query("SHOW COLUMNS FROM parking_records LIKE 'area_id'")->fetch();
    if (!$areaColumn) {
        $db->exec('ALTER TABLE parking_records ADD COLUMN area_id INT UNSIGNED NULL, ADD KEY active_area (area_id, exited_at)');
    }

    return $db;
}
