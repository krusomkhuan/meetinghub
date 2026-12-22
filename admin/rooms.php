<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
$id = (int) query_param('id');
$room = ['name' => '', 'location' => '', 'capacity' => '', 'equipment' => '', 'is_active' => 1];
if ($id && !($room = q('SELECT * FROM rooms WHERE id = ?', [$id])->fetch())) {
    abort(404, 'ไม่พบห้องประชุมนี้');
}
$error = null;
if (is_post()) {
    csrf_check();
    $old = $room;
    $room = ['name' => input('name', 150), 'location' => input('location', 150), 'capacity' => (int) input('capacity'),
             'equipment' => input('equipment'), 'is_active' => input('is_active') === '1' ? 1 : 0];
    if ($room['name'] === '' || $room['capacity'] < 1 || $room['capacity'] > 9999) {
        $error = 'กรุณากรอกชื่อห้องและความจุ (1–9999 คน)';
    } else {
        $id ? q('UPDATE rooms SET name=?, location=?, capacity=?, equipment=?, is_active=? WHERE id=?', [...array_values($room), $id])
            : q('INSERT INTO rooms (name, location, capacity, equipment, is_active) VALUES (?,?,?,?,?)', array_values($room));
        audit($id ? 'room_update' : 'room_create', $room['name'] . ($id ? ' (' . audit_changes(['name' => 'ชื่อ', 'location' => 'ที่ตั้ง', 'capacity' => 'ความจุ', 'equipment' => 'อุปกรณ์', 'is_active' => 'เปิดให้จอง'], $old, $room) . ')' : ''));
        flash('บันทึกห้องประชุมแล้ว');
        redirect('admin/rooms.php');
    }
}
$rows = q("SELECT r.*, (SELECT COUNT(*) FROM bookings b WHERE b.room_id=r.id AND b.status IN ('pending','approved') AND b.start_at > NOW()) AS upcoming FROM rooms r ORDER BY r.is_active DESC, r.name")->fetchAll();
page_head('ห้องประชุม', 'rooms', true);
?>
<div class="head"><h1>ห้องประชุม</h1></div>
<div class="panel flush"><table class="table align-middle"><thead><tr><th>ห้อง</th><th>ความจุ</th><th>อุปกรณ์</th><th>การจองที่จะถึง</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?><div class="sub"><?= e($r['location']) ?></div></td><td><?= $r['capacity'] ?> คน</td><td><?= e($r['equipment']) ?></td><td><?= $r['upcoming'] ?></td>
  <td><span class="status status-<?= $r['is_active'] ? 'approved' : 'cancelled' ?>"><?= $r['is_active'] ? 'เปิดให้จอง' : 'ปิด' ?></span></td><td><a class="btn btn-sm btn-outline-secondary" href="?id=<?= $r['id'] ?>#form">แก้ไข</a></td></tr><?php endforeach ?>
</tbody></table></div>
<form class="panel" id="form" method="post"><?= csrf_field() ?><h2><?= $id ? 'แก้ไขห้อง' : 'เพิ่มห้อง' ?></h2><?php error_box($error) ?>
<div class="row g-3">
  <div class="col-md-5"><label class="form-label" for="name">ชื่อห้อง</label><input class="form-control" id="name" name="name" value="<?= e($room['name']) ?>" required></div>
  <div class="col-md-4"><label class="form-label" for="location">อาคารหรือที่ตั้ง</label><input class="form-control" id="location" name="location" value="<?= e($room['location']) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="capacity">ความจุ (คน)</label><input class="form-control" type="number" min="1" max="9999" id="capacity" name="capacity" value="<?= e($room['capacity']) ?>" required></div>
  <div class="col-12"><label class="form-label" for="equipment">อุปกรณ์</label><input class="form-control" id="equipment" name="equipment" maxlength="500" value="<?= e($room['equipment']) ?>"></div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"<?= $room['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="is_active">เปิดให้จอง</label></div>
    <div class="sub">เมื่อปิดห้อง ห้องจะหายจากปฏิทินและจองเพิ่มไม่ได้ แต่การจองเดิมยังอยู่</div></div>
  <div class="col-12"><button class="btn btn-primary">บันทึกห้อง</button><?php if ($id): ?> <a class="btn btn-link" href="rooms.php">ยกเลิกการแก้ไข</a><?php endif ?></div>
</div></form>
<?php page_foot();
