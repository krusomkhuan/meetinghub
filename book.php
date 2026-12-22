<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$id = (int) query_param('id');
$f = ['room_id' => (int) query_param('room'), 'title' => '', 'date' => parse_date(query_param('date')) ? query_param('date') : date('Y-m-d'),
      'start' => '09:00', 'end' => '10:00', 'attendees' => '', 'note' => ''];
if ($id) {
    $b = find_booking($id);
    if (!$b || !can_edit($b, $user)) {
        abort(403, 'รายการนี้แก้ไขไม่ได้');
    }
    $f = ['room_id' => $b['room_id'], 'title' => $b['title'], 'date' => substr($b['start_at'], 0, 10), 'start' => substr($b['start_at'], 11, 5),
          'end' => substr($b['end_at'], 11, 5), 'attendees' => $b['attendees'], 'note' => $b['note']];
}
$error = null;
if (is_post()) {
    csrf_check();
    $f = ['room_id' => (int) input('room_id'), 'title' => input('title', 200), 'date' => input('date'), 'start' => input('start'),
          'end' => input('end'), 'attendees' => (int) input('attendees'), 'note' => input('note', 1000)];
    [$saved, $error] = save_booking($user, $f, $id);
    if ($saved) {
        flash($id ? 'บันทึกการแก้ไขแล้ว' : ($user['role'] === 'admin' ? 'จองห้องเรียบร้อย' : 'ส่งคำขอจองแล้ว รอผู้ดูแลอนุมัติ'));
        redirect('booking.php?id=' . $saved);
    }
}
$rooms = q('SELECT * FROM rooms WHERE is_active = 1 ORDER BY name')->fetchAll();
$options = function (array $slots, string $selected): void {
    foreach ($slots as $s) {
        echo '<option' . ($s === $selected ? ' selected' : '') . '>' . $s . '</option>';
    }
};
$slots = time_slots();
page_head($id ? 'แก้ไขการจอง' : 'จองห้องประชุม', 'book');
?>
<div class="narrow">
<div class="head"><h1><?= $id ? 'แก้ไขการจอง' : 'จองห้องประชุม' ?></h1></div>
<?php error_box($error) ?>
<form class="panel" method="post"><?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-12"><label class="form-label" for="title">หัวข้อการประชุม</label><input class="form-control" id="title" name="title" maxlength="200" value="<?= e($f['title']) ?>" required></div>
    <div class="col-sm-8"><label class="form-label" for="room_id">ห้องประชุม</label>
      <select class="form-select" id="room_id" name="room_id" required><option value="">เลือกห้อง</option>
      <?php foreach ($rooms as $r): ?><option value="<?= $r['id'] ?>"<?= (int) $r['id'] === (int) $f['room_id'] ? ' selected' : '' ?>><?= e($r['name']) ?> (<?= $r['capacity'] ?> คน)</option><?php endforeach ?></select></div>
    <div class="col-sm-4"><label class="form-label" for="attendees">ผู้เข้าประชุม (คน)</label><input class="form-control" type="number" id="attendees" name="attendees" min="1" max="9999" value="<?= e($f['attendees'] ?: '') ?>" required></div>
    <div class="col-sm-4"><label class="form-label" for="date">วันที่</label><input class="form-control" type="date" id="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($f['date']) ?>" required></div>
    <div class="col-6 col-sm-4"><label class="form-label" for="start">เวลาเริ่ม</label><select class="form-select" id="start" name="start"><?php $options(array_slice($slots, 0, -1), $f['start']) ?></select></div>
    <div class="col-6 col-sm-4"><label class="form-label" for="end">เวลาสิ้นสุด</label><select class="form-select" id="end" name="end"><?php $options(array_slice($slots, 1), $f['end']) ?></select></div>
    <div class="col-12"><label class="form-label" for="note">สิ่งที่ต้องการเพิ่ม (ไม่บังคับ)</label><textarea class="form-control" id="note" name="note" rows="3" maxlength="1000" placeholder="เช่น จัดโต๊ะตัวยู ไมโครโฟน 2 ตัว"><?= e($f['note']) ?></textarea></div>
    <div class="col-12"><button class="btn btn-primary"><?= $id ? 'บันทึกการแก้ไข' : ($user['role'] === 'admin' ? 'จองห้อง' : 'ส่งคำขอจอง') ?></button> <a class="btn btn-link" href="<?= $id ? 'booking.php?id=' . $id : './' ?>">กลับ</a></div>
  </div>
</form>
</div>
<?php page_foot();
