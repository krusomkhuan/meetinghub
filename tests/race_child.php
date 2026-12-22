<?php
// ถูกเรียกจาก vehicle_test.php: รอถึงเวลาเดียวกันแล้วทำงานพร้อมกัน
require_once __DIR__ . '/../includes/polyfill.php';
if (PHP_SAPI !== 'cli' || !str_starts_with((string) getenv('MH_TEST_DB'), 'meetinghub_dev_test_')) { exit(1); }
require __DIR__ . '/../includes/bootstrap.php';
[, $at, $action, $uid, $id, $vehicle, $driver] = $argv;
$user = q('SELECT * FROM users WHERE id = ?', [$uid])->fetch();
usleep(max(0, (int) (((float) $at - microtime(true)) * 1e6)));
[$ok, $error] = $action === 'assign' ? assign_vehicle($user, (int) $id, (int) $vehicle, (int) $driver) : decide_vehicle($user, (int) $id, true);
echo $error === null ? "OK:$ok" : "ERR:$error";
