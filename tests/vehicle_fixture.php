<?php
// ผู้ใช้ รถ คนขับ และตัวช่วยที่ใช้ร่วมกันในชุดทดสอบรถ
if (PHP_SAPI !== 'cli') { exit; }
$names = [1 => 'ผู้ขอ', 2 => 'ผู้ขอสอง', 3 => 'หัวหน้ายานพาหนะ', 4 => 'พัสดุ', 5 => 'รองฯ', 6 => 'ผอ.', 7 => 'คนขับหนึ่ง', 8 => 'คนขับสอง', 9 => 'ผู้ดูแล'];
foreach ($names as $id => $n) { q("INSERT IGNORE INTO users (id, username, password_hash, full_name, role, status) VALUES (?, ?, 'x', ?, ?, 'active')", [$id, "u$id", $n, $id === 9 ? 'admin' : 'staff']); }
foreach ([[3, 'vehicle_head'], [4, 'vehicle_supply'], [5, 'vehicle_deputy'], [6, 'vehicle_director'], [6, 'vehicle_deputy'], [7, 'vehicle_driver'], [8, 'vehicle_driver']] as $p) { q('INSERT INTO user_permissions (user_id, permission) VALUES (?, ?)', $p); }
q("INSERT INTO vehicles (id, name, plate, seats, odometer, status) VALUES (1,'รถตู้','กข 1',12,1000,'available'),(2,'กระบะ','กข 2',4,500,'available'),(3,'บัส','กข 3',40,0,'repair')");
q("INSERT INTO drivers (id, user_id, license_expires) VALUES (1,7,NULL),(2,8,NULL)");
$u = []; foreach (q('SELECT * FROM users')->fetchAll() as $r) { $u[$r['id']] = $r; }
$day = fn(int $n) => date('Y-m-d', strtotime("+$n days"));
$ask = fn(int $who, int $d1, string $t1, int $d2, string $t2, array $x = []) => save_vehicle_request($u[$who], $x + ['destination' => 'ร้อยเอ็ด', 'mission' => 'อบรม', 'passengers' => 4, 'order_no' => '', 'note' => '', 'vehicle_id' => 0,
    'start_date' => $day($d1), 'start_time' => $t1, 'end_date' => $day($d2), 'end_time' => $t2]);
$status = fn(int $id) => q('SELECT status FROM vehicle_bookings WHERE id = ?', [$id])->fetchColumn();
$err = fn(array $r, string $has) => $r[1] !== null && str_contains($r[1], $has);

