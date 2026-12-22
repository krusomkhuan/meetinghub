<?php
require __DIR__ . '/../includes/bootstrap.php';
$admin = require_admin();
if (is_post()) {
    csrf_check();
    $b = find_booking((int) input('id'));
    if ($b && input('action') === 'approved') {
        decide_booking($b, $admin, 'approved', '') ? flash('อนุมัติ “' . $b['title'] . '” แล้ว') : flash('รายการนี้มีการเปลี่ยนสถานะไปแล้ว', 'warning');
    }
    redirect('admin/bookings.php');
}
$status = isset(BOOKING_STATUS[query_param('status')]) || query_param('status') === 'all' ? query_param('status') : 'pending';
$page = max(1, (int) query_param('page'));
$where = $status === 'all' ? '' : 'WHERE b.status = ?';
// คำขอที่รออนุมัติเรียงจากวันที่ใกล้ที่สุด รายการอื่นเรียงจากล่าสุด
$rows = q("SELECT b.*, r.name AS room_name, u.full_name, u.department FROM bookings b JOIN rooms r ON r.id=b.room_id JOIN users u ON u.id=b.user_id
           $where ORDER BY b.start_at " . ($status === 'pending' ? 'ASC' : 'DESC') . ' LIMIT 51 OFFSET ' . (($page - 1) * 50), $status === 'all' ? [] : [$status])->fetchAll();
$hasMore = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
page_head('คำขอจอง', 'bookings', true);
?>
<div class="head"><h1>คำขอจอง</h1></div>
<ul class="nav nav-pills mb-3"><?php foreach (BOOKING_STATUS + ['all' => 'ทั้งหมด'] as $k => $label): ?><li class="nav-item"><a class="nav-link<?= $k === $status ? ' active' : '' ?>" href="?status=<?= $k ?>"><?= $label ?></a></li><?php endforeach ?></ul>
<div class="panel flush"><?php if (!$rows): ?><div class="empty"><i class="bi bi-inbox"></i><p>ไม่มีรายการ</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>วันและเวลา</th><th>หัวข้อ</th><th>ห้อง</th><th>ผู้จอง</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr>
  <td class="text-nowrap"><?= thai_date($b['start_at']) ?><div class="sub"><?= time_range($b) ?> น.</div></td>
  <td><a href="../booking.php?id=<?= $b['id'] ?>"><?= e($b['title']) ?></a><div class="sub"><?= $b['attendees'] ?> คน</div></td>
  <td><?= e($b['room_name']) ?></td><td><?= e($b['full_name']) ?><div class="sub"><?= e($b['department']) ?></div></td><td><?= status_badge($b['status']) ?></td>
  <td class="text-nowrap text-end"><?php if ($b['status'] === 'pending'): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-sm btn-success" name="action" value="approved">อนุมัติ</button></form>
    <a class="btn btn-sm btn-outline-danger" href="../booking.php?id=<?= $b['id'] ?>#decision_note">ไม่อนุมัติ</a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table><?php endif ?></div>
<?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?status=<?= $status ?>&amp;page=<?= $page - 1 ?>">ก่อนหน้า</a><?php endif ?>
<?php if ($hasMore): ?><a class="btn btn-outline-secondary" href="?status=<?= $status ?>&amp;page=<?= $page + 1 ?>">ถัดไป</a><?php endif ?>
<?php page_foot();
