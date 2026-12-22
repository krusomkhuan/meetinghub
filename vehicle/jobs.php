<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_permission('vehicle_driver');
$rows = q(VEHICLE_BOOKING_SELECT . "WHERE d.user_id = ? AND b.status IN ('approved','in_use','completed') ORDER BY b.start_at DESC LIMIT 200", [$user['id']])->fetchAll();
$groups = ['งานที่ต้องทำ' => array_reverse(array_filter($rows, fn($b) => $b['status'] !== 'completed')), 'ปิดงานแล้ว' => array_filter($rows, fn($b) => $b['status'] === 'completed')];
page_head('งานขับของฉัน', 'jobs');
?>
<div class="head"><h1>งานขับของฉัน</h1></div>
<?php if (!$rows): ?><div class="panel empty"><i class="bi bi-signpost-split"></i><p>ยังไม่มีงานขับที่อนุมัติแล้ว</p></div><?php endif ?>
<?php foreach ($groups as $name => $list): if (!$list) { continue; } ?>
<h2><?= $name ?></h2>
<div class="panel flush"><table class="table align-middle">
  <thead><tr><th>วันและเวลา</th><th>สถานที่</th><th>รถ</th><th>สถานะ</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $b): ?><tr><td><?= datetime_range($b) ?></td><td><a href="view.php?id=<?= $b['id'] ?>"><?= e($b['destination']) ?></a><div class="sub"><?= e($b['full_name']) ?> <?= $b['passengers'] ?> คน</div></td>
    <td><?= e($b['vehicle_name'] . ' ' . $b['plate']) ?></td><td><?= vehicle_badge($b['status']) ?></td>
    <td class="text-end"><?php if ($b['status'] !== 'completed'): ?><a class="btn btn-sm btn-primary text-nowrap" href="view.php?id=<?= $b['id'] ?>#trip"><?= $b['status'] === 'approved' ? 'บันทึกออก' : 'ปิดงาน' ?></a><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endforeach; page_foot();
