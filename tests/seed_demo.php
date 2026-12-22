<?php
// สร้างข้อมูลตัวอย่างในฐานข้อมูลพัฒนา: php tests/seed_demo.php (ใช้ได้กับ meetinghub_dev ที่ยังว่างเท่านั้น)
if (PHP_SAPI !== 'cli') { exit; }
$c = require __DIR__ . '/../config/config.php';
if ($c['db_name'] !== 'meetinghub_dev' || $c['base_url'] !== '/meetinghub-dev') { exit("หยุด: ไม่ใช่สำเนาพัฒนา\n"); }
(new PDO('mysql:host=' . $c['db_host'], $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]))->exec('CREATE DATABASE IF NOT EXISTS meetinghub_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/schema.php';
schema_update();
if (q('SELECT 1 FROM users')->fetch()) { exit("มีข้อมูลอยู่แล้ว ไม่ทำอะไร\n"); }
$password = bin2hex(random_bytes(5));
$people = ['admin' => ['ผู้ดูแล ตัวอย่าง', []], 'teacher' => ['ครู ตัวอย่าง', []], 'head' => ['หัวหน้ายานพาหนะ ตัวอย่าง', ['vehicle_head']], 'supply' => ['งานพัสดุ ตัวอย่าง', ['vehicle_supply']],
    'deputy' => ['รองผู้อำนวยการ ตัวอย่าง', ['vehicle_deputy']], 'director' => ['ผู้อำนวยการ ตัวอย่าง', ['vehicle_director']], 'driver1' => ['คนขับหนึ่ง ตัวอย่าง', ['vehicle_driver']], 'driver2' => ['คนขับสอง ตัวอย่าง', ['vehicle_driver']]];
$u = [];
foreach ($people as $name => [$full, $permissions]) {
    q("INSERT INTO users (username, password_hash, full_name, department, role, status) VALUES (?, ?, ?, 'ข้อมูลตัวอย่าง', ?, 'active')", [$name, password_hash($password, PASSWORD_DEFAULT), $full, $name === 'admin' ? 'admin' : 'staff']);
    $u[$name] = q('SELECT * FROM users WHERE username = ?', [$name])->fetch();
    foreach ($permissions as $p) { q('INSERT INTO user_permissions (user_id, permission) VALUES (?, ?)', [$u[$name]['id'], $p]); }
}
q("INSERT INTO rooms (name, location, capacity) VALUES ('ห้องประชุมตัวอย่าง', 'อาคาร 1', 40)");
q("INSERT INTO vehicles (name, plate, type, seats, odometer, status) VALUES ('รถตู้ คันที่ 1', 'ตัวอย่าง 1', 'รถตู้', 12, 45210, 'available'), ('รถกระบะ', 'ตัวอย่าง 2', 'กระบะ 4 ประตู', 4, 81200, 'available'), ('รถบัส', 'ตัวอย่าง 3', 'รถบัส', 40, 120000, 'repair')");
foreach (['driver1', 'driver2'] as $d) { q('INSERT INTO drivers (user_id) VALUES (?)', [$u[$d]['id']]); }
$make = function (int $from, int $to, string $place, int $people, int $vehicle, int $driver, int $stage) use ($u) {
    [$id, $error] = save_vehicle_request($u['teacher'], ['destination' => $place, 'mission' => 'ภารกิจตัวอย่าง', 'passengers' => $people, 'order_no' => '', 'note' => '', 'vehicle_id' => 0,
        'start_date' => date('Y-m-d', strtotime("+$from days")), 'start_time' => '07:00', 'end_date' => date('Y-m-d', strtotime("+$to days")), 'end_time' => '17:30']);
    if ($error) { exit("$error\n"); }
    if ($stage > 0) { assign_vehicle($u['supply'], $id, $vehicle, $driver); }
    if ($stage > 1) { decide_vehicle($u['deputy'], $id, true); }
    if ($stage > 2) { decide_vehicle($u['director'], $id, true); }
    return $id;
};
$make(1, 3, 'ขอนแก่น', 8, 1, 1, 3); $make(1, 1, 'ร้อยเอ็ด', 3, 2, 2, 2); $make(2, 2, 'โพนทอง', 2, 2, 2, 1); $make(4, 5, 'กรุงเทพมหานคร', 10, 1, 1, 0);
$id = $make(6, 6, 'มหาสารคาม', 4, 2, 2, 3);
q('UPDATE vehicle_bookings SET start_at = NOW() - INTERVAL 5 HOUR, end_at = NOW() - INTERVAL 1 HOUR WHERE id = ?', [$id]);
start_trip($u['driver2'], $id, 81200, date('Y-m-d H:i:s', time() - 5 * 3600));
finish_trip($u['driver2'], $id, 81344, date('Y-m-d H:i:s', time() - 3600));
file_put_contents(__DIR__ . '/../config/demo-accounts.txt', "บัญชีตัวอย่างของ meetinghub-dev เท่านั้น (รหัสผ่านเดียวกันทุกบัญชี)\nรหัสผ่าน: $password\n\n" . implode("\n", array_map(fn($n) => "$n  {$people[$n][0]}", array_keys($people))) . "\n");
echo "สร้างแล้ว ดูบัญชีที่ config/demo-accounts.txt\n";
