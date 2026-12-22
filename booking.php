<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$b = find_booking((int) query_param('id'));
if (!$b) {
    abort(404, 'ไม่พบรายการจองนี้');
}
$isAdmin = $user['role'] === 'admin';
$isOwner = (int) $b['user_id'] === (int) $user['id'];
if (is_post()) {
    csrf_check();
    $action = input('action');
    if ($action === 'cancel') {
        cancel_booking($b, $user) ? flash('ยกเลิกการจองแล้ว') : flash('รายการนี้ยกเลิกไม่ได้', 'danger');
    } elseif ($isAdmin && in_array($action, ['approved', 'rejected'], true)) {
        if ($action === 'rejected' && input('decision_note') === '') {
            flash('กรุณาระบุเหตุผลที่ไม่อนุมัติ', 'danger');
        } else {
            decide_booking($b, $user, $action, input('decision_note')) ? flash('บันทึกผล: ' . BOOKING_STATUS[$action]) : flash('รายการนี้มีการเปลี่ยนสถานะไปแล้ว', 'warning');
        }
    } else {
        abort(403, 'ไม่มีสิทธิ์ดำเนินการนี้');
    }
    redirect('booking.php?id=' . $b['id']);
}
page_head($b['title']);
?>
<div class="narrow">
<div class="head"><h1><?= e($b['title']) ?></h1><?= status_badge($b['status']) ?></div>
<div class="panel"><dl class="info">
  <dt>ห้อง</dt><dd><?= e($b['room_name']) ?><?= $b['location'] !== '' ? ' (' . e($b['location']) . ')' : '' ?></dd>
  <dt>วันและเวลา</dt><dd><?= thai_date($b['start_at'], true) ?> เวลา <?= time_range($b) ?> น.</dd>
  <dt>ผู้จอง</dt><dd><?= e($b['full_name']) ?><?= $b['department'] !== '' ? ' (' . e($b['department']) . ')' : '' ?></dd>
  <?php if ($isAdmin || $isOwner): ?>
    <?php if ($b['phone'] !== ''): ?><dt>เบอร์โทร</dt><dd><?= e($b['phone']) ?></dd><?php endif ?>
    <dt>ผู้เข้าประชุม</dt><dd><?= $b['attendees'] ?> คน</dd>
    <?php if ($b['note'] !== ''): ?><dt>สิ่งที่ต้องการ</dt><dd><?= nl2br(e($b['note'])) ?></dd><?php endif ?>
    <?php if ($b['decider']): ?><dt>ผู้พิจารณา</dt><dd><?= e($b['decider']) ?> (<?= thai_date($b['decided_at']) ?>)</dd><?php endif ?>
    <?php if ($b['decision_note'] !== ''): ?><dt>หมายเหตุ</dt><dd><?= e($b['decision_note']) ?></dd><?php endif ?>
  <?php endif ?>
</dl></div>
<?php if ($isAdmin && $b['status'] === 'pending'): ?>
<form class="panel" method="post"><?= csrf_field() ?>
  <h2>พิจารณาคำขอ</h2>
  <label class="form-label" for="decision_note">หมายเหตุถึงผู้จอง (ต้องระบุถ้าไม่อนุมัติ)</label>
  <input class="form-control mb-3" id="decision_note" name="decision_note" maxlength="500">
  <button class="btn btn-success" name="action" value="approved">อนุมัติ</button>
  <button class="btn btn-outline-danger" name="action" value="rejected">ไม่อนุมัติ</button>
</form>
<?php endif ?>
<div class="d-flex gap-2">
  <?php if (can_edit($b, $user)): ?><a class="btn btn-primary" href="book.php?id=<?= $b['id'] ?>">แก้ไข</a><?php endif ?>
  <?php if (can_cancel($b, $user)): ?><form method="post" data-confirm="ยกเลิกการจองนี้ใช่ไหม"><?= csrf_field() ?><button class="btn btn-outline-danger" name="action" value="cancel">ยกเลิกการจอง</button></form><?php endif ?>
  <a class="btn btn-link" href="./?view=day&amp;date=<?= substr($b['start_at'], 0, 10) ?>">ดูปฏิทินวันนั้น</a>
</div>
</div>
<?php page_foot();
