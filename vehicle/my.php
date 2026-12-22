<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$rows = q(VEHICLE_BOOKING_SELECT . 'WHERE b.user_id = ? ORDER BY b.start_at DESC LIMIT 200', [$user['id']])->fetchAll();
$open = fn($b) => $b['status'] === 'in_use' || ($b['end_at'] > date('Y-m-d H:i:s') && !in_array($b['status'], ['completed', 'rejected', 'cancelled'], true));
$groups = ['กำลังดำเนินการ' => array_reverse(array_filter($rows, $open)), 'ที่ผ่านมา' => array_filter($rows, fn($b) => !$open($b))];
page_head('คำขอของฉัน', 'my');
?>
<div class="head"><h1>คำขอของฉัน</h1><a class="btn btn-primary" href="request.php">ขอใช้รถ</a></div>
<?php if (!$rows): ?><div class="panel empty"><i class="bi bi-car-front"></i><p>คุณยังไม่มีคำขอใช้รถ</p></div><?php endif ?>
<?php foreach ($groups as $name => $list): if (!$list) { continue; } ?>
<h2><?= $name ?></h2>
<div class="panel flush"><table class="table align-middle">
  <thead><tr><th>วันและเวลา</th><th>สถานที่</th><th>รถ</th><th>สถานะ</th></tr></thead><tbody>
  <?php foreach ($list as $b): ?><tr><td><?= datetime_range($b) ?></td><td><a href="view.php?id=<?= $b['id'] ?>"><?= e($b['destination']) ?></a></td>
    <td><?= $b['vehicle_id'] ? e($b['vehicle_name'] . ' ' . $b['plate']) . '<div class="sub">' . e($b['driver_name']) . '</div>' : '–' ?></td><td><?= vehicle_badge($b['status']) ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endforeach; page_foot();
