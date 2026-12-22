<?php
// ทดสอบ CarHub ผ่านหน้าเว็บ: พอร์ทัล ล็อกอิน สิทธิ์แต่ละบทบาท และขั้นตอนครบวงจร
require __DIR__ . '/lib.php';
start_server();
$pw = bin2hex(random_bytes(8));
$db = new PDO('mysql:host=127.0.0.1;dbname=' . TEST_DB . ';charset=utf8mb4', $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$val = fn(string $sql) => (string) $db->query($sql)->fetchColumn();
$has = fn(Client $cl, string $t) => str_contains($cl->body, $t);

/* พอร์ทัลและติดตั้ง */
$adm = new Client;
$adm->post('install.php', ['full_name' => 'Admin', 'username' => 'adm@example.test', 'password' => $pw, 'password2' => $pw]);
$adm->get('portal.php'); check('พอร์ทัลเปิดได้โดยไม่ล็อกอิน มีทั้งสองระบบ', $adm->code === 200 && $has($adm, 'PT Meeting Hub') && $has($adm, 'CarHub'));
$adm->get('vehicle/'); check('CarHub ต้องล็อกอิน', $adm->to === 'login.php');
$adm->get('login.php'); check('หน้าล็อกอินเป็นธีม CarHub', $has($adm, 'app-vehicle') && $has($adm, '<h1 class="mb-1">CarHub') && $has($adm, 'carhub/1.svg'));
$adm->post('login.php', ['username' => 'adm@example.test', 'password' => $pw]);
check('ผู้ดูแลล็อกอินจาก CarHub กลับ CarHub', $adm->to === 'vehicle/', $adm->to);
$adm->get(''); check('หน้าห้องกลับเป็นธีมห้อง ใช้บัญชีเดียวกัน', $adm->code === 200 && $has($adm, 'app-room') && $has($adm, 'จองห้อง') && !$has($adm, 'ปฏิทินรถ'));
$adm->get('vehicle/'); check('เมนูรถไม่มีเมนูห้อง', $has($adm, 'ปฏิทินรถ') && !$has($adm, 'ปฏิทินห้อง<'));
foreach (['', 'requests.php?status=all', 'reports.php', 'logs.php'] as $p) { $adm->get("admin/vehicle/$p"); check("ผู้ดูแลเปิดหลังบ้านรถ $p", $adm->code === 200 && $has($adm, 'app-vehicle'), (string) $adm->code); }
foreach (['trips.php', 'vehicles.php', 'drivers.php'] as $p) { $adm->get("admin/vehicle/$p"); check("ผู้ดูแลที่ไม่มีสิทธิ์รถจัดการ $p ไม่ได้", $adm->code === 403); }

/* ผู้ใช้แต่ละบทบาท ผู้ดูแลกำหนดผ่านหน้าผู้ใช้ */
$roles = ['req' => [], 'req2' => [], 'head' => ['vehicle_head'], 'supply' => ['vehicle_supply'], 'deputy' => ['vehicle_deputy'], 'director' => ['vehicle_director']];
$u = $ids = [];
foreach ($roles as $name => $permissions) {
    $adm->post('admin/users.php', ['full_name' => "ชื่อ $name", 'username' => $name, 'password' => $pw, 'role' => 'staff', 'status' => 'active', 'department' => 'งานทดสอบ', 'phone' => '0800000000', 'permissions' => $permissions]);
    $ids[$name] = $val("SELECT id FROM users WHERE username = '$name'");
    check("เพิ่ม $name", $ids[$name] !== '', substr(strip_tags($adm->body), 0, 200));
    $u[$name] = new Client;
    $u[$name]->get('login.php?app=vehicle');
    $u[$name]->post('login.php', ['username' => $name, 'password' => $pw]);
    check("$name ล็อกอินเข้า CarHub", $u[$name]->to === 'vehicle/', $u[$name]->to);
}
check('กำหนดสิทธิ์และบันทึก log', $val('SELECT COUNT(*) FROM user_permissions') === '4' && $val("SELECT COUNT(*) FROM audit_logs WHERE action = 'permission_update'") === '4');
check('ให้สิทธิ์แล้ว role เดิมไม่เปลี่ยน', $val("SELECT COUNT(*) FROM users WHERE role = 'staff'") === '6');
$u['req']->post('admin/users.php?id=' . $ids['req'], ['permissions' => ['vehicle_head']], 'vehicle/my.php'); check('ให้สิทธิ์ตัวเองไม่ได้', $u['req']->code === 403 && $val('SELECT COUNT(*) FROM user_permissions') === '4');

/* สิทธิ์เข้าหน้าหลังบ้าน */
$allow = ['index.php' => ['head', 'supply', 'deputy', 'director'], 'requests.php?status=all' => ['head', 'supply', 'deputy', 'director'], 'reports.php' => ['head', 'supply', 'deputy', 'director'], 'reports.php?export=csv' => ['head', 'supply', 'deputy', 'director'],
          'trips.php' => ['head', 'supply'], 'vehicles.php' => ['head', 'supply'], 'drivers.php' => ['head', 'supply'], 'logs.php' => ['head', 'supply']];
foreach ($allow as $page => $who) { foreach ($roles as $name => $_) { $u[$name]->get("admin/vehicle/$page"); $want = in_array($name, $who, true) ? 200 : 403; check("$name เปิด $page ได้ $want", $u[$name]->code === $want, (string) $u[$name]->code); } }
foreach (['head', 'director'] as $name) { foreach (['admin/', 'admin/bookings.php', 'admin/users.php', 'admin/backups.php'] as $page) { $u[$name]->get($page); check("$name เข้า $page ไม่ได้", $u[$name]->code === 403); } }

/* รถและพนักงานขับ */
$car = fn(Client $cl, array $x, string $id = '') => $cl->post('admin/vehicle/vehicles.php' . $id, $x + ['name' => 'รถตู้', 'plate' => 'นข 1', 'type' => 'รถตู้', 'seats' => 12, 'odometer' => 1000, 'odometer_was' => 0, 'status' => 'available', 'note' => '']);
$car($u['supply'], []); $car($u['head'], ['name' => 'กระบะ', 'plate' => 'บล 2', 'seats' => 4]);
check('เพิ่มรถ', $val('SELECT COUNT(*) FROM vehicles') === '2');
$car($u['supply'], []); check('ทะเบียนซ้ำไม่ได้', $has($u['supply'], 'ทะเบียนนี้มีในระบบแล้ว') && $val('SELECT COUNT(*) FROM vehicles') === '2');
$drv = fn(string $who, array $x, string $id = '') => $u[$who]->post('admin/vehicle/drivers.php' . $id, $x + ['name' => 'สมชาย ขับดี', 'phone' => '0811111111', 'license_no' => 'LIC-SECRET', 'license_expires' => '', 'is_active' => 1], 'vehicle/my.php');
$drv('supply', []); $drv('head', ['name' => 'สมหญิง', 'phone' => '']);
check('เพิ่มพนักงานขับโดยไม่ต้องมีบัญชี', $val('SELECT COUNT(*) FROM drivers') === '2' && $val('SELECT COUNT(*) FROM users') === '7');
$drv('supply', []); check('เพิ่มซ้ำไม่ได้', $has($u['supply'], 'มีชื่อและเบอร์โทรนี้แล้ว') && $val('SELECT COUNT(*) FROM drivers') === '2');
$drv('supply', ['name' => '']); check('ต้องมีชื่อ', $has($u['supply'], 'กรุณากรอกชื่อ'));
$drv('deputy', ['name' => 'แอบเพิ่ม']); check('รองฯ เพิ่มคนขับไม่ได้', $u['deputy']->code === 403 && $val('SELECT COUNT(*) FROM drivers') === '2');
$drv('supply', ['phone' => '0822222222'], '?id=1'); check('แก้ไขพนักงานขับ', $val('SELECT phone FROM drivers WHERE id = 1') === '0822222222');
check('log ไม่เก็บเลขใบขับขี่', $val("SELECT COUNT(*) FROM audit_logs WHERE detail LIKE '%LIC-SECRET%'") === '0' && $val("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'driver%'") === '3');

/* ครบวงจร */
$d = fn(int $n) => date('Y-m-d', strtotime("+$n days"));
$ask = function (string $who, array $x = []) use ($u, $d) { $u[$who]->post('vehicle/request.php', $x + ['destination' => 'ร้อยเอ็ด <b>x</b>', 'mission' => 'ภารกิจลับเฉพาะ', 'passengers' => 4, 'order_no' => '12/2570', 'note' => '', 'vehicle_id' => '', 'start_date' => $d(1), 'start_time' => '05:00', 'end_date' => $d(3), 'end_time' => '21:00']); return $u[$who]->to; };
check('ขอใช้รถข้ามวันโดยเว้นคันว่าง', $ask('req') === 'vehicle/view.php?id=1', $u['req']->to);
$st = fn(int $id = 1) => $val("SELECT status FROM vehicle_bookings WHERE id = $id");
$act = fn(string $who, array $x, int $id = 1) => $u[$who]->post("vehicle/view.php?id=$id", $x, 'vehicle/my.php');
foreach (['req', 'req2', 'deputy', 'director'] as $n) { $act($n, ['action' => 'assign', 'vehicle_id' => 1, 'driver_id' => 1]); }
check('ผู้ไม่มีสิทธิ์จัดรถไม่ได้', $st() === 'pending_assign');
$u['req2']->get('vehicle/view.php?id=1'); check('ผู้อื่นไม่เห็นภารกิจและเบอร์โทร', $u['req2']->code === 200 && !$has($u['req2'], 'ภารกิจลับเฉพาะ') && !$has($u['req2'], '0800000000'));
check('ข้อความผู้ใช้ถูก escape', !$has($u['req2'], '<b>x</b>'));
$u['supply']->get('vehicle/view.php?id=1'); check('งานพัสดุเห็นแบบฟอร์มจัดรถ', $has($u['supply'], 'จัดรถและส่งต่อ') && $has($u['supply'], 'ภารกิจลับเฉพาะ'));
$act('supply', ['action' => 'assign', 'vehicle_id' => 1, 'driver_id' => '']); check('ไม่ระบุคนขับส่งต่อไม่ได้', $st() === 'pending_assign');
$act('supply', ['action' => 'assign', 'vehicle_id' => 1, 'driver_id' => 1]); check('งานพัสดุจัดรถ', $st() === 'pending_deputy');
$adm->post('vehicle/view.php?id=1', ['action' => 'approve'], 'vehicle/my.php'); check('ผู้ดูแลที่ไม่มีสิทธิ์อนุมัติแทนไม่ได้', $st() === 'pending_deputy');
$act('head', ['action' => 'assign', 'vehicle_id' => 2, 'driver_id' => 1, 'note' => 'สลับคัน']); check('หัวหน้ายานพาหนะเปลี่ยนรถ', $st() === 'pending_deputy' && $val('SELECT vehicle_id FROM vehicle_bookings WHERE id=1') === '2');
foreach (['req', 'head', 'supply', 'director'] as $n) { $act($n, ['action' => 'approve']); } check('ขั้นรองฯ เฉพาะรองฯ', $st() === 'pending_deputy');
$act('deputy', ['action' => 'approve']); check('รองฯ เห็นชอบ', $st() === 'pending_director');
$act('deputy', ['action' => 'approve']); check('รองฯ อนุมัติแทน ผอ. ไม่ได้', $st() === 'pending_director');
$act('director', ['action' => 'approve']); check('ผอ. อนุมัติ', $st() === 'approved');
check('แจ้งงานพัสดุพร้อมชื่อและเบอร์คนขับ', $val("SELECT COUNT(*) FROM notifications WHERE user_id = {$ids['supply']} AND message LIKE '%แจ้งคนขับ สมชาย ขับดี โทร 0822222222%'") === '1');
$u['req']->get('vehicle/view.php?id=1'); check('ผู้ขอเห็นชื่อและเบอร์คนขับ', $has($u['req'], 'สมชาย ขับดี โทร 0822222222'));
$u['req2']->get('vehicle/?date=' . $d(2)); check('ปฏิทินแสดงวันกลางของการเดินทางข้ามวัน', $has($u['req2'], '→ ทั้งวัน →'));
$ask('req2', ['vehicle_id' => 2, 'start_date' => $d(2), 'end_date' => $d(2), 'start_time' => '08:00', 'end_time' => '10:00']); check('ขอคันที่ไม่ว่างไม่ได้', $has($u['req2'], 'มีการใช้งานแล้ว') && $has($u['req2'], 'ภารกิจลับเฉพาะ'));
$u['req']->post('vehicle/request.php?id=1', ['destination' => 'แก้'], 'vehicle/my.php'); check('แก้คำขอหลังจัดรถไม่ได้', $u['req']->code === 403);
$car($u['supply'], ['name' => 'กระบะ', 'plate' => 'บล 2', 'seats' => 4, 'odometer_was' => 1000, 'status' => 'repair'], '?id=2');
$u['supply']->get('admin/vehicle/vehicles.php?id=2'); check('ส่งซ่อมแล้วเตือนรายการที่ค้าง', $has($u['supply'], 'กรุณาเปลี่ยนรถให้รายการเหล่านั้น') && $has($u['supply'], 'รายการที่จัดรถคันนี้ไว้'));
$act('head', ['action' => 'assign', 'vehicle_id' => 1, 'driver_id' => 1, 'note' => 'รถเสีย']); check('เปลี่ยนรถหลังอนุมัติ', $st() === 'approved' && $val('SELECT vehicle_id FROM vehicle_bookings WHERE id=1') === '1');
check('แจ้งผู้ขอ รองฯ ผอ. เมื่อเปลี่ยนรถ', $val("SELECT COUNT(DISTINCT user_id) FROM notifications WHERE message LIKE 'เปลี่ยนรถ%' AND user_id IN ({$ids['req']},{$ids['deputy']},{$ids['director']})") === '3');
/* เดินทาง */
$db->exec("UPDATE vehicle_bookings SET start_at = NOW() - INTERVAL 1 HOUR WHERE id = 1");
$go = ['action' => 'depart', 'odometer' => 1000, 'date' => date('Y-m-d'), 'time' => date('H:i')];
foreach (['req', 'deputy', 'director'] as $n) { $act($n, $go); } check('เฉพาะผู้ดูแลรถบันทึกออกได้', $st() === 'approved');
$act('supply', ['odometer' => 'abc'] + $go); check('เลขไมล์ต้องเป็นตัวเลข', $st() === 'approved');
$act('supply', $go); check('บันทึกออก', $st() === 'in_use');
$u['supply']->get('admin/vehicle/trips.php'); check('หน้าบันทึกการเดินทาง', $has($u['supply'], 'ปิดงาน'));
$act('head', ['action' => 'return', 'odometer' => 1234, 'date' => date('Y-m-d'), 'time' => date('H:i'), 'note' => '=1+1']); check('ปิดงานและอัปเดตเลขไมล์', $st() === 'completed' && $val('SELECT odometer FROM vehicles WHERE id=1') === '1234');
$car($u['supply'], ['odometer_was' => 1000, 'note' => 'แก้'], '?id=1'); check('แก้รถจากหน้าที่เปิดค้างไม่ทับเลขไมล์ใหม่', $val('SELECT odometer FROM vehicles WHERE id=1') === '1234');
/* รายงาน */
$db->exec("UPDATE vehicle_trips SET left_at = NOW() - INTERVAL 90 MINUTE");
$m = $val('SELECT DATE(left_at) FROM vehicle_trips');
$prev = date('Y-m-d', strtotime("$m -1 day"));
$u['director']->get("admin/vehicle/reports.php?from=$prev&to=$prev"); check('รายงานวันอื่นไม่นับเที่ยวนี้', !$has($u['director'], '<b>234</b>กิโลเมตร'));
$u['director']->get("admin/vehicle/reports.php?from=$m&to=$m"); check('รายงานวันนั้น: 1 เที่ยว 234 กม.', $has($u['director'], '<b>1</b>เที่ยวที่ปิดงานแล้ว') && $has($u['director'], '<b>234</b>กิโลเมตร') && $has($u['director'], '<b>4</b>ผู้เดินทางรวม'));
$csv = $u['director']->get("admin/vehicle/reports.php?from=$m&to=$m&export=csv"); $lines = array_map(fn($l) => str_getcsv($l, ',', '"', ''), explode("\n", trim(substr($csv, 3))));
check('CSV มี BOM ข้อมูลครบ และกันสูตร', str_starts_with($csv, "\xEF\xBB\xBF") && count($lines) === 2 && count($lines[0]) === count($lines[1]) && $lines[1][16] === '234' && $lines[1][18] === "'=1+1", json_encode($lines, JSON_UNESCAPED_UNICODE));
$u['director']->get('admin/vehicle/reports.php?from=xx&to=2020-13-45&vehicle=999'); check('ตัวกรองผิดรูปแบบไม่พัง', $u['director']->code === 200);
/* ไม่อนุมัติ ยกเลิก แจ้งเตือน */
$ask('req2', ['start_date' => $d(10), 'end_date' => $d(10)]); $act('supply', ['action' => 'reject', 'note' => ''], 2); check('ไม่อนุมัติต้องมีเหตุผล', $st(2) === 'pending_assign');
$act('supply', ['action' => 'reject', 'note' => 'รถไม่พอ'], 2); check('งานพัสดุไม่อนุมัติ', $st(2) === 'rejected');
$ask('req2', ['start_date' => $d(11), 'end_date' => $d(11)]); $act('req', ['action' => 'cancel'], 3); check('ยกเลิกของคนอื่นไม่ได้', $st(3) === 'pending_assign'); $act('req2', ['action' => 'cancel'], 3); check('ยกเลิกของตัวเอง', $st(3) === 'cancelled');
$u['req2']->post('book.php', ['room_id' => 1, 'date' => $d(3), 'start' => '09:00', 'end' => '10:00', 'attendees' => 2, 'title' => 'ห้อง'], 'book.php'); $adm->post('admin/bookings.php', ['id' => 1, 'action' => 'approved']);
$u['req2']->get('notifications.php'); check('แจ้งเตือนมีป้ายห้องและรถ', $has($u['req2'], 'module-vehicle">รถ<') && $has($u['req2'], 'module-room">ห้อง<'));
$adm->get('admin/logs.php'); check('log แสดงชื่อเหตุการณ์รถ', $adm->code === 200 && $has($adm, 'รถกลับและปิดงาน'));
$u['req']->get('vehicle/view.php?id=999'); check('ไม่พบคำขอ', $u['req']->code === 404);
$u['req']->get('vehicle/'); $u['req']->post('logout.php', [], 'vehicle/my.php'); check('ออกจากระบบ', $u['req']->to === 'login.php');
$u['req']->get('login.php'); check('ออกจาก CarHub แล้วหน้าล็อกอินยังเป็น CarHub', $has($u['req'], 'app-vehicle'));
$u['req']->get('login.php?app=room'); check('สลับหน้าล็อกอินเป็นห้อง', $has($u['req'], 'app-room'));
/* log และสำรองข้อมูลใน CarHub */
$u['head']->get('admin/vehicle/logs.php'); check('log รถมีเฉพาะเหตุการณ์รถ และไม่แสดง IP ให้ผู้ไม่ใช่ผู้ดูแล', $has($u['head'], '<td class="text-nowrap">รถกลับและปิดงาน') && !$has($u['head'], '<td class="text-nowrap">เข้าสู่ระบบ') && !$has($u['head'], '<th>IP</th>') && !$has($u['head'], '127.0.0.1'));
$u['head']->get('admin/vehicle/logs.php?action=login'); check('ขอดู log ล็อกอินผ่าน CarHub ไม่ได้', !$has($u['head'], '<td class="text-nowrap">เข้าสู่ระบบ'));
$u['head']->get('admin/vehicle/logs.php?q=127.0.0'); check('ผู้ไม่ใช่ผู้ดูแลค้นด้วย IP ไม่ได้', $has($u['head'], 'ไม่พบบันทึก'));
$u['head']->get('admin/logs.php'); check('log ทั้งระบบเฉพาะผู้ดูแล', $u['head']->code === 403);
$adm->get('admin/vehicle/logs.php?q=' . urlencode('ร้อยเอ็ด')); check('ค้นหา log รถ', $has($adm, 'รถออกเดินทาง') && $has($adm, '<th>IP</th>'));
// ชุดทดสอบอื่นสร้างไฟล์สำรองพร้อมกันได้ จึงอ้างไฟล์จาก log ของฐานข้อมูลชุดนี้
$made = fn() => $val("SELECT COUNT(*) FROM audit_logs WHERE action = 'backup_create'");
$u['head']->post('admin/backups.php', ['action' => 'create'], 'vehicle/my.php'); check('หัวหน้ายานพาหนะสำรองข้อมูลไม่ได้', $u['head']->code === 403 && $made() === '0');
$adm->post('admin/backups.php', ['action' => 'create']); check('สำรองข้อมูล', $adm->to === 'admin/backups.php', $adm->to);
$file = $val("SELECT detail FROM audit_logs WHERE action = 'backup_create'"); check('ได้ไฟล์สำรองหนึ่งไฟล์', $made() === '1' && is_file(__DIR__ . '/../backups/' . $file));
 $sqlText = $adm->post('admin/backups.php', ['action' => 'download', 'file' => $file]);
foreach (['rooms', 'bookings', 'vehicles', 'drivers', 'vehicle_bookings', 'vehicle_approvals', 'vehicle_trips', 'user_permissions'] as $t) { check("ไฟล์สำรองมีข้อมูล $t", str_contains($sqlText, "INSERT INTO `$t`")); }
$adm->get('admin/backups.php'); check('ไฟล์เดียวกันเห็นจากระบบห้อง', $has($adm, $file) && $has($adm, 'app-room'));
$adm->post('admin/backups.php', ['action' => 'delete', 'file' => $file]); clearstatcache(); $adm->get('portal.php'); check('ผู้ดูแลเห็นปุ่มสำรองในหน้าเลือกระบบ', $has($adm, 'สำรองข้อมูลทั้ง 2 ระบบ')); $u['head']->get('portal.php'); check('คนอื่นไม่เห็นปุ่มสำรอง', !$has($u['head'], 'สำรองข้อมูล'));
// สำรองแล้วดาวน์โหลดทันที: ไม่มีไฟล์ค้างบนเซิร์ฟเวอร์ และนำเข้าแล้วข้อมูลตรงกัน
$direct = fn() => $val("SELECT COUNT(*) FROM audit_logs WHERE action = 'backup_direct'");
$u['head']->post('admin/backups.php', ['action' => 'direct'], 'vehicle/my.php'); check('คนที่ไม่ใช่ผู้ดูแลดาวน์โหลดข้อมูลสำรองไม่ได้', $u['head']->code === 403 && !$has($u['head'], 'INSERT INTO') && $direct() === '0');
$sums = function (string $db) use ($root) { $o = []; foreach (['users', 'rooms', 'bookings', 'vehicles', 'drivers', 'vehicle_bookings', 'vehicle_approvals', 'vehicle_trips', 'user_permissions', 'notifications'] as $t) { $o[$t] = $root->query("CHECKSUM TABLE $db.$t")->fetch(PDO::FETCH_NUM)[1]; } return $o; };
$sqlText = $adm->post('admin/backups.php', ['action' => 'direct']);
check('ดาวน์โหลดได้ไฟล์ครบถึงท้าย', $adm->code === 200 && strpos($sqlText, '-- ') === 0 && substr($sqlText, -17) === "-- end of backup\n", substr($sqlText, -60));
$name = (string) $val("SELECT detail FROM audit_logs WHERE action = 'backup_direct'");
check('มี log และไม่เก็บไฟล์บนเซิร์ฟเวอร์', $direct() === '1' && $name !== '' && !glob(__DIR__ . '/../backups/' . $name . '*'));
$root->exec('DROP DATABASE IF EXISTS ' . TEST_DB . '_restore'); $root->exec('CREATE DATABASE ' . TEST_DB . '_restore CHARACTER SET utf8mb4');
$rdb = new PDO('mysql:host=' . $c['db_host'] . ';dbname=' . TEST_DB . '_restore;charset=utf8mb4', $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true]);
$st = $rdb->query($sqlText); while ($st->nextRowset()) { } unset($st);
check('กู้คืนไฟล์ที่ดาวน์โหลดแล้วข้อมูลตรงกัน', $sums(TEST_DB) === $sums(TEST_DB . '_restore')); unset($rdb);
$root->exec('DROP DATABASE ' . TEST_DB . '_restore');
$adm->get('admin/vehicle/'); check('CarHub ไม่มีเมนูสำรองซ้ำ', !$has($adm, 'backups.php'));
check('ลบไฟล์ทดสอบ', !is_file(__DIR__ . '/../backups/' . $file));

/* ถอนสิทธิ์มีผลทันที */
$adm->post('admin/users.php?id=' . $ids['supply'], ['full_name' => 'ชื่อ supply', 'username' => 'supply', 'password' => '', 'role' => 'staff', 'status' => 'active', 'department' => '', 'phone' => '']);
$u['supply']->get('admin/vehicle/'); check('ถอนสิทธิ์มีผลทันที', $u['supply']->code === 403);
/* CSRF */
$ch = $val('SELECT COUNT(*) FROM vehicle_bookings'); $u['req2']->post('vehicle/request.php', ['destination' => 'x'], 'assets/app.js'); check('ไม่มี CSRF ถูกปฏิเสธ', $u['req2']->code === 403 && $val('SELECT COUNT(*) FROM vehicle_bookings') === $ch);
finish();
