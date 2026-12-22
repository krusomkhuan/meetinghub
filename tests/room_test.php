<?php
// ทดสอบระบบจองห้องเดิมผ่านหน้าเว็บ ผลต้องเหมือนเดิมหลังเพิ่มโมดูลรถ
require __DIR__ . '/lib.php';
start_server();
$pw = bin2hex(random_bytes(8));
$D = date('Y-m-d', strtotime('+3 days'));
$db = new PDO('mysql:host=127.0.0.1;dbname=' . TEST_DB . ';charset=utf8mb4', $c['db_user'], $c['db_pass']);
$val = fn(string $sql) => (string) $db->query($sql)->fetchColumn();
$adm = new Client; $ann = new Client; $bob = new Client; $anon = new Client;
$adm->post('install.php', ['full_name' => 'Admin', 'username' => 'adm@example.test', 'password' => $pw, 'password2' => $pw]);
check('ติดตั้ง', $adm->to === 'login.php', $adm->to);
$adm->post('login.php', ['username' => 'adm@example.test', 'password' => $pw]);
check('ผู้ดูแลล็อกอินไปหลังบ้านห้อง', $adm->to === 'admin/', $adm->to);
foreach (['ann' => $ann, 'bob' => $bob] as $n => $cl) {
    $cl->post('register.php', ['full_name' => $n, 'username' => $n, 'password' => $pw, 'password2' => $pw]);
    $cl->post('login.php', ['username' => $n, 'password' => $pw]);
    check("$n รอเปิดใช้", $cl->code === 200 && str_contains($cl->body, 'รอผู้ดูแลเปิดใช้งาน'));
    $adm->post('admin/users.php', ['action' => 'activate', 'user_id' => $val("SELECT id FROM users WHERE username='$n'")]);
    $cl->post('login.php', ['username' => $n, 'password' => $pw]);
    check("$n ล็อกอินไปปฏิทินห้อง", $cl->to === '', $cl->to);
}
$anon->get('book.php?room=1'); $anon->post('login.php', ['username' => 'bob', 'password' => $pw]);
check('ล็อกอินแล้วกลับหน้าที่ขอ', $anon->to === 'book.php?room=1', $anon->to);
$book = function (Client $cl, array $x) use ($D) { $cl->post('book.php', $x + ['room_id' => 1, 'date' => $D, 'start' => '09:00', 'end' => '11:00', 'attendees' => 5, 'title' => 'ประชุม']); return $cl->to; };
check('จองห้อง', $book($ann, []) === 'booking.php?id=1', $ann->to);
check('กันเวลาซ้อน', $book($bob, ['start' => '10:00', 'end' => '12:00']) === '' && str_contains($bob->body, 'มีการจองเวลา'));
check('เวลาติดกันจองได้', $book($bob, ['start' => '11:00', 'end' => '12:00']) === 'booking.php?id=2');
check('นอกเวลาเปิดไม่ได้', $book($bob, ['start' => '05:00', 'end' => '06:00']) === '');
check('เกินความจุไม่ได้', $book($bob, ['room_id' => 3, 'attendees' => 500]) === '');
check('ย้อนหลังไม่ได้', $book($bob, ['date' => date('Y-m-d', strtotime('-1 day'))]) === '');
$ann->post('book.php?id=1', ['room_id' => 1, 'date' => $D, 'start' => '09:30', 'end' => '11:00', 'attendees' => 6, 'title' => 'แก้ไขแล้ว']);
check('แก้ไขคำขอ', $val('SELECT title FROM bookings WHERE id=1') === 'แก้ไขแล้ว');
$bob->post('booking.php?id=1', ['action' => 'cancel'], 'book.php'); check('ยกเลิกของคนอื่นไม่ได้', $val('SELECT status FROM bookings WHERE id=1') === 'pending');
$bob->post('booking.php?id=2', ['action' => 'approved'], 'book.php'); check('บุคลากรอนุมัติไม่ได้', $bob->code === 403);
$adm->post('admin/bookings.php', ['id' => 1, 'action' => 'approved']); check('อนุมัติ', $val('SELECT status FROM bookings WHERE id=1') === 'approved');
$adm->post('booking.php?id=2', ['action' => 'rejected', 'decision_note' => '']); check('ไม่อนุมัติต้องมีเหตุผล', $val('SELECT status FROM bookings WHERE id=2') === 'pending');
$adm->post('booking.php?id=2', ['action' => 'rejected', 'decision_note' => 'ปิดปรับปรุง']); check('ไม่อนุมัติ', $val('SELECT status FROM bookings WHERE id=2') === 'rejected');
$ann->post('booking.php?id=1', ['action' => 'cancel']); check('ยกเลิกของตัวเอง', $val('SELECT status FROM bookings WHERE id=1') === 'cancelled');
$book($adm, []); check('ผู้ดูแลจองห้องอนุมัติทันที', $val('SELECT status FROM bookings WHERE id=3') === 'approved');
check('แจ้งเตือนครบ', $val('SELECT COUNT(*) FROM notifications') === '7', $val('SELECT COUNT(*) FROM notifications'));
foreach (['', '?view=day', 'my.php', 'notifications.php', 'profile.php', 'book.php'] as $p) { $ann->get($p); check("หน้า $p", $ann->code === 200); }
foreach (['', 'bookings.php?status=all', 'reports.php', 'reports.php?export=csv', 'rooms.php', 'users.php', 'users.php?id=2', 'logs.php', 'backups.php'] as $p) {
    $adm->get("admin/$p"); check("หลังบ้าน $p", $adm->code === 200, (string) $adm->code);
    $ann->get("admin/$p"); check("บุคลากรเข้า admin/$p ไม่ได้", $ann->code === 403);
}
$ann->post('logout.php', [], 'my.php'); $ann->get('my.php'); check('ออกจากระบบ', $ann->to === 'login.php');
finish();
