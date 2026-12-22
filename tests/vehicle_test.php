<?php
// ทดสอบกฎการจองรถ การทำงานพร้อมกัน migration และการสำรองข้อมูล
require __DIR__ . '/lib.php';
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/schema.php';
require __DIR__ . '/../includes/backup.php';

/* migration กับฐานข้อมูลรุ่นเดิมที่มีข้อมูลห้องอยู่แล้ว */
foreach (array_filter(array_map('trim', explode(';', (string) shell_exec('git -C ' . escapeshellarg(dirname(__DIR__)) . ' show 237ed1b:database/schema.sql')))) as $sql) { db()->exec($sql); }
$names = [1 => 'ผู้ขอ', 2 => 'ผู้ขอสอง', 3 => 'หัวหน้ายานพาหนะ', 4 => 'พัสดุ', 5 => 'รองฯ', 6 => 'ผอ.', 7 => 'คนขับหนึ่ง', 8 => 'คนขับสอง', 9 => 'ผู้ดูแล'];
foreach ($names as $id => $n) { q("INSERT INTO users (id, username, password_hash, full_name, role, status) VALUES (?, ?, 'x', ?, ?, 'active')", [$id, "u$id", $n, $id === 9 ? 'admin' : 'staff']); }
q("INSERT INTO rooms (name, capacity) VALUES ('ห้อง', 10)");
q("INSERT INTO bookings (room_id, user_id, title, attendees, start_at, end_at) VALUES (1, 1, 'เดิม', 5, '2026-01-05 09:00', '2026-01-05 10:00')");
q("INSERT INTO notifications (user_id, message) VALUES (1, 'เดิม')");
$snap = fn() => [q('SHOW CREATE TABLE bookings')->fetch(), q('SHOW CREATE TABLE rooms')->fetch(), q('SELECT * FROM bookings')->fetchAll(), q('SELECT * FROM users')->fetchAll()];
$old = $snap();
$changes = schema_update();
check('migration เพิ่ม 6 ตารางและ 1 คอลัมน์', count($changes) === 7, implode(', ', $changes));
check('migration ไม่แตะข้อมูลและโครงสร้างเดิม', $snap() === $old);
check('แจ้งเตือนเดิมเป็นของห้อง', q('SELECT module FROM notifications')->fetchColumn() === 'room');
check('migration รันซ้ำได้', schema_update() === []);

require __DIR__ . '/vehicle_fixture.php';

/* ยื่นคำขอ */
[$a] = $ask(1, 5, '04:00', 7, '22:30');
check('ข้ามวันและนอกเวลาเปิดห้องได้ เว้นคันว่างได้', $a > 0 && $status($a) === 'pending_assign');
check('ย้อนหลังไม่ได้', $err($ask(1, -1, '08:00', 0, '08:00'), 'ผ่านมาแล้ว'));
check('กลับก่อนออกไม่ได้', $err($ask(1, 5, '08:00', 4, '08:00'), 'หลังเวลาออก'));
check('รถส่งซ่อมจองไม่ได้', $err($ask(1, 5, '08:00', 5, '10:00', ['vehicle_id' => 3]), 'ส่งซ่อม'));
check('คนเกินที่นั่งของคันที่เลือก', $err($ask(1, 5, '08:00', 5, '10:00', ['vehicle_id' => 2, 'passengers' => 5]), 'นั่งได้ 4'));
check('คนเกินรถทุกคันที่พร้อมใช้', $err($ask(1, 5, '08:00', 5, '10:00', ['passengers' => 13]), 'ไม่มีรถ'));
check('เวลาผิดรูปแบบ', $err($ask(1, 5, '25:00', 6, '10:00'), 'ให้ถูกต้อง'));
/* จัดรถ */
check('ผู้ขอจัดรถเองไม่ได้', $err(assign_vehicle($u[1], $a, 1, 1), 'เฉพาะหัวหน้า'));
check('ผู้ดูแลระบบจัดรถไม่ได้โดยอัตโนมัติ', $err(assign_vehicle($u[9], $a, 1, 1), 'เฉพาะหัวหน้า'));
check('จัดรถส่งซ่อมไม่ได้', $err(assign_vehicle($u[4], $a, 3, 1), 'ส่งซ่อม'));
check('งานพัสดุจัดรถได้', assign_vehicle($u[4], $a, 1, 1)[1] === null && $status($a) === 'pending_deputy');
[$b] = $ask(2, 6, '09:00', 6, '10:00');
check('กันรถซ้อนกลางช่วงข้ามวัน', $err(assign_vehicle($u[4], $b, 1, 2), 'มีการใช้งานแล้ว'));
check('กันคนขับซ้อน แม้คนละคัน', $err(assign_vehicle($u[4], $b, 2, 1), 'มีงานขับแล้ว'));
check('เลือกคันที่ถูกกันแล้วไม่ได้', $err($ask(2, 6, '09:00', 6, '10:00', ['vehicle_id' => 1]), 'มีการใช้งานแล้ว'));
check('คนละคันคนละคนขับได้', assign_vehicle($u[3], $b, 2, 2)[1] === null);
[$c2] = $ask(2, 7, '22:30', 8, '08:00'); check('เวลาติดกันจัดได้', assign_vehicle($u[4], $c2, 1, 1)[1] === null);
check('แก้คำขอหลังจัดรถไม่ได้', $err(save_vehicle_request($u[1], ['destination' => 'x', 'mission' => 'x', 'passengers' => 1, 'order_no' => '', 'note' => '', 'vehicle_id' => 0, 'start_date' => $day(5), 'start_time' => '08:00', 'end_date' => $day(5), 'end_time' => '09:00'], $a), 'แก้ไขไม่ได้'));
check('ไม่ระบุคนขับ จัดรถไม่ได้', (function () use ($ask, $u, $err) { [$x] = $ask(1, 28, '08:00', 28, '10:00'); return $err(assign_vehicle($u[4], $x, 1, 0), 'พนักงานขับ'); })());
/* อนุมัติ */
check('ผอ. ข้ามขั้นไม่ได้เมื่อไม่มีสิทธิ์รองฯ', $err(decide_vehicle($u[3], $a, true), 'ไม่มีสิทธิ์'));
check('ผู้ดูแลระบบอนุมัติไม่ได้', $err(decide_vehicle($u[9], $a, true), 'ไม่มีสิทธิ์'));
check('รองฯ เห็นชอบ', decide_vehicle($u[5], $a, true)[0] === 'pending_director');
check('รองฯ อนุมัติขั้น ผอ. ไม่ได้', $err(decide_vehicle($u[5], $a, true), 'ไม่มีสิทธิ์'));
check('ไม่อนุมัติต้องมีเหตุผล', $err(decide_vehicle($u[6], $a, false), 'เหตุผล'));
check('ผอ. อนุมัติ', decide_vehicle($u[6], $a, true)[0] === 'approved');
check('อนุมัติซ้ำไม่ได้', $err(decide_vehicle($u[6], $a, true), 'เปลี่ยนสถานะไปแล้ว'));
[$own] = $ask(6, 20, '08:00', 20, '10:00'); assign_vehicle($u[4], $own, 1, 1); decide_vehicle($u[5], $own, true);
check('ผอ. อนุมัติคำขอตัวเองไม่ได้', $err(decide_vehicle($u[6], $own, true), 'ตัวเองไม่ได้'));
[$adm] = $ask(9, 21, '08:00', 21, '10:00'); check('ผู้ดูแลขอเองต้องผ่านขั้นปกติ', $status($adm) === 'pending_assign');
/* รถใช้ไม่ได้ระหว่างรออนุมัติ */
q("UPDATE vehicles SET status = 'repair' WHERE id = 2");
check('รถส่งซ่อมก่อนอนุมัติ ส่งกลับไปจัดใหม่', decide_vehicle($u[5], $b, true)[0] === 'pending_assign' && q('SELECT vehicle_id FROM vehicle_bookings WHERE id = ?', [$b])->fetchColumn() === null);
q("UPDATE vehicles SET status = 'available' WHERE id = 2");
/* เปลี่ยนรถหลังอนุมัติ */
check('หัวหน้ายานพาหนะเปลี่ยนรถหลังอนุมัติ สถานะคงเดิม', assign_vehicle($u[3], $a, 2, 1, 'รถเสีย')[1] === null && $status($a) === 'approved');
check('เปลี่ยนไปคันที่นั่งไม่พอไม่ได้', (function () use ($ask, $u, $err) { [$x] = $ask(1, 25, '08:00', 25, '10:00', ['passengers' => 10]); assign_vehicle($u[4], $x, 1, 1); return $err(assign_vehicle($u[3], $x, 2, 1), 'นั่งได้ 4'); })());
/* คนขับ */
[$l] = $ask(1, 30, '08:00', 31, '10:00'); q('UPDATE drivers SET license_expires = ? WHERE id = 2', [$day(30)]);
check('ใบขับขี่หมดอายุระหว่างเดินทาง', $err(assign_vehicle($u[4], $l, 1, 2), 'หมดอายุ')); q('UPDATE drivers SET license_expires = NULL');
q('UPDATE drivers SET is_active = 0 WHERE id = 2'); check('คนขับที่ปิดใช้จัดไม่ได้', $err(assign_vehicle($u[4], $l, 1, 2), 'พร้อมปฏิบัติงาน')); q('UPDATE drivers SET is_active = 1');
/* ยกเลิก */
check('คนอื่นยกเลิกไม่ได้', $err(cancel_vehicle_booking($u[2], $l), 'ยกเลิกไม่ได้'));
check('เจ้าของยกเลิกได้', cancel_vehicle_booking($u[1], $l)[1] === null && $status($l) === 'cancelled');
check('ยกเลิกแล้วคืนเวลา', (function () use ($ask, $u, $c2) { cancel_vehicle_booking($u[2], $c2); [$x] = $ask(1, 8, '00:00', 8, '07:00'); return assign_vehicle($u[4], $x, 1, 1)[1] === null; })());
/* เดินทาง */
$now = fn(string $x = 'now') => date('Y-m-d H:i:s', strtotime($x));
q('UPDATE vehicle_bookings SET start_at = ?, end_at = ? WHERE id = ?', [$now('-3 hours'), $now('+3 hours'), $a]);
check('ผู้ขอบันทึกออกไม่ได้', $err(start_trip($u[1], $a, 600, $now()), 'บันทึกออกเดินทางไม่ได้'));
check('เลขไมล์น้อยกว่าเดิมไม่ได้', $err(start_trip($u[4], $a, 499, $now()), 'น้อยกว่าครั้งล่าสุด'));
check('เวลาออกในอนาคตไม่ได้', $err(start_trip($u[4], $a, 600, $now('+1 hour')), 'เวลาปัจจุบัน'));
check('งานพัสดุบันทึกออก', start_trip($u[4], $a, 600, $now('-2 hours'))[1] === null && $status($a) === 'in_use');
check('ยกเลิกระหว่างเดินทางไม่ได้', $err(cancel_vehicle_booking($u[4], $a), 'ยกเลิกไม่ได้'));
[$n] = $ask(1, 1, '08:00', 1, '09:00', ['passengers' => 2]); assign_vehicle($u[4], $n, 2, 1); decide_vehicle($u[5], $n, true); decide_vehicle($u[6], $n, true);
check('รถยังไม่กลับ ออกงานถัดไปไม่ได้', $err(start_trip($u[4], $n, 700, $now()), 'ยังไม่กลับ'));
check('เลขไมล์กลับน้อยกว่าออกไม่ได้', $err(finish_trip($u[3], $a, 599, $now()), 'ไม่น้อยกว่า'));
check('เวลากลับก่อนออกไม่ได้', $err(finish_trip($u[3], $a, 700, $now('-5 hours')), 'หลังเวลาออก'));
check('ปิดงาน', finish_trip($u[3], $a, 750, $now())[1] === null && $status($a) === 'completed' && (int) q('SELECT odometer FROM vehicles WHERE id=2')->fetchColumn() === 750);

/* สำรองและกู้คืน */
$sums = function () { $o = []; foreach (q("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) { $o[$t] = q("CHECKSUM TABLE `$t`")->fetch()['Checksum']; } return $o; };
$before = $sums();
$file = BACKUP_DIR . backup_create();
$sqlText = file_get_contents($file); unlink($file);
foreach (['user_permissions', 'vehicles', 'drivers', 'vehicle_bookings', 'vehicle_approvals', 'vehicle_trips', 'users', 'rooms', 'bookings', 'notifications', 'audit_logs'] as $t) { check("สำรองตาราง $t", str_contains($sqlText, "INSERT INTO `$t`") || !q("SELECT 1 FROM `$t`")->fetch()); check("มีโครงสร้าง $t", str_contains($sqlText, "CREATE TABLE `$t`")); }
$root->exec('DROP DATABASE ' . TEST_DB); $root->exec('CREATE DATABASE ' . TEST_DB);
$p = proc_open(['C:/xampp/mysql/bin/mysql.exe', '-u', $c['db_user'], '--default-character-set=utf8mb4', TEST_DB], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $io);
fwrite($io[0], $sqlText); fclose($io[0]); $e2 = stream_get_contents($io[2]); proc_close($p); db()->exec('USE ' . TEST_DB);
check('กู้คืนแล้วข้อมูลตรงทุกตาราง', $sums() === $before, $e2);
finish();
