<?php
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_vehicle_admin();
$tabs = ['todo' => 'รอฉันดำเนินการ'] + VEHICLE_BOOKING_STATUS + ['all' => 'ทั้งหมด'];
$status = isset($tabs[query_param('status')]) ? query_param('status') : 'todo';
$page = max(1, (int) query_param('page'));
[$where, $params] = ['b.status = ?', [$status]];
if ($status === 'todo') {
    [$where, $params] = [vehicle_todo_sql($user), []];
} elseif ($status === 'all') {
    [$where, $params] = ['1', []];
}
$ascending = in_array($status, ['todo', 'pending_assign', 'pending_deputy', 'pending_director', 'approved'], true);
$rows = q(VEHICLE_BOOKING_SELECT . "WHERE $where ORDER BY b.start_at " . ($ascending ? 'ASC' : 'DESC') . ', b.id LIMIT 51 OFFSET ' . (($page - 1) * 50), $params)->fetchAll();
$hasMore = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
page_head('คำขอใช้รถ', 'requests', true);
?>
<div class="head"><h1>คำขอใช้รถ</h1></div>
<ul class="nav nav-pills mb-3"><?php foreach ($tabs as $k => $label): ?><li class="nav-item"><a class="nav-link<?= $k === $status ? ' active' : '' ?>" href="?status=<?= $k ?>"><?= $label ?></a></li><?php endforeach ?></ul>
<div class="panel flush"><?php if (!$rows): ?><div class="empty"><i class="bi bi-inbox"></i><p>ไม่มีรายการ</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>วันและเวลา</th><th>สถานที่</th><th>ผู้ขอ</th><th>รถ</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr>
  <td><?= datetime_range($b) ?></td><td><?= e($b['destination']) ?><div class="sub"><?= $b['passengers'] ?> คน</div></td><td><?= e($b['full_name']) ?><div class="sub"><?= e($b['department']) ?></div></td>
  <td><?php if ($b['vehicle_id']): ?><?= e($b['vehicle_name'] . ' ' . $b['plate']) ?><div class="sub"><?= e($b['driver_name']) ?></div><?php elseif ($b['preferred_vehicle_id']): ?><span class="sub">อยากได้ <?= e($b['preferred_name'] . ' ' . $b['preferred_plate']) ?></span><?php else: ?>–<?php endif ?></td>
  <td><?= vehicle_badge($b['status']) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary text-nowrap" href="../../vehicle/view.php?id=<?= $b['id'] ?>">เปิดดู</a></td></tr>
<?php endforeach ?></tbody></table><?php endif ?></div>
<?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?status=<?= $status ?>&amp;page=<?= $page - 1 ?>">ก่อนหน้า</a><?php endif ?>
<?php if ($hasMore): ?><a class="btn btn-outline-secondary" href="?status=<?= $status ?>&amp;page=<?= $page + 1 ?>">ถัดไป</a><?php endif ?>
<?php page_foot();
