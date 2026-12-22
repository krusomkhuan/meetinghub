<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_permission(...VEHICLE_STAFF);
$open = q(VEHICLE_BOOKING_SELECT . "WHERE b.status = 'in_use' OR (b.status = 'approved' AND b.start_at < CURDATE() + INTERVAL 8 DAY) ORDER BY b.status = 'in_use' DESC, b.start_at LIMIT 200")->fetchAll();
$done = q(str_replace('SELECT b.*,', 'SELECT b.*, t.odometer_out, t.odometer_in, t.left_at, t.returned_at, t.note AS trip_note,', VEHICLE_BOOKING_SELECT) . "JOIN vehicle_trips t ON t.booking_id = b.id WHERE b.status = 'completed' ORDER BY t.returned_at DESC LIMIT 50")->fetchAll();
$now = date('Y-m-d H:i:s');
page_head('บันทึกการเดินทาง', 'trips', true);
?>
<div class="head"><h1>บันทึกการเดินทาง</h1></div>
<h2>รอออกเดินทางและยังไม่กลับ</h2>
<div class="panel flush"><?php if (!$open): ?><div class="empty"><p class="mb-0">ไม่มีรายการใน 7 วันข้างหน้า</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>วันและเวลา</th><th>สถานที่</th><th>รถและคนขับ</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($open as $b): $late = $b['end_at'] < $now; ?><tr><td><?= datetime_range($b) ?><?php if ($late): ?><div class="text-danger small"><?= $b['status'] === 'in_use' ? 'เลยเวลากลับแล้ว ยังไม่ปิดงาน' : 'เลยเวลาแล้ว ไม่ได้บันทึกออก' ?></div><?php endif ?></td><td><?= e($b['destination']) ?></td>
  <td><?= e($b['vehicle_name'] . ' ' . $b['plate']) ?><div class="sub"><?= e($b['driver_name']) ?></div></td><td><?= vehicle_badge($b['status']) ?></td>
  <td class="text-end"><a class="btn btn-sm btn-primary text-nowrap" href="../../vehicle/view.php?id=<?= $b['id'] ?>#trip"><?= $b['status'] === 'approved' ? 'บันทึกออก' : 'ปิดงาน' ?></a></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<h2>ปิดงานล่าสุด</h2>
<div class="panel flush"><?php if (!$done): ?><div class="empty"><p class="mb-0">ยังไม่มีรายการที่ปิดงาน</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>ออก – กลับจริง</th><th>สถานที่</th><th>รถและคนขับ</th><th class="text-end">เลขไมล์</th><th class="text-end">กม.</th></tr></thead><tbody>
<?php foreach ($done as $b): ?><tr><td><?= datetime_range(['start_at' => $b['left_at'], 'end_at' => $b['returned_at']]) ?></td><td><a href="../../vehicle/view.php?id=<?= $b['id'] ?>"><?= e($b['destination']) ?></a><div class="sub"><?= e($b['trip_note']) ?></div></td>
  <td><?= e($b['vehicle_name'] . ' ' . $b['plate']) ?><div class="sub"><?= e($b['driver_name']) ?></div></td><td class="text-end text-nowrap"><?= number_format($b['odometer_out']) ?> – <?= number_format($b['odometer_in']) ?></td><td class="text-end"><?= number_format($b['odometer_in'] - $b['odometer_out']) ?></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<?php page_foot();
