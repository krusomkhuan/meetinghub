<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$id = (int) query_param('id');
$day = parse_date(query_param('date')) ? query_param('date') : date('Y-m-d', strtotime('+1 day'));
$f = ['destination' => '', 'mission' => '', 'passengers' => '', 'order_no' => '', 'note' => '', 'vehicle_id' => (int) query_param('vehicle'),
      'start_date' => $day, 'start_time' => '08:00', 'end_date' => $day, 'end_time' => '16:30'];
if ($id) {
    $b = find_vehicle_booking($id);
    if (!$b || (int) $b['user_id'] !== (int) $user['id'] || $b['status'] !== 'pending_assign') {
        abort(403, 'คำขอนี้แก้ไขไม่ได้แล้ว หากต้องการเปลี่ยน ให้ยกเลิกแล้วขอใหม่');
    }
    $f = ['destination' => $b['destination'], 'mission' => $b['mission'], 'passengers' => $b['passengers'], 'order_no' => $b['order_no'], 'note' => $b['note'], 'vehicle_id' => (int) $b['preferred_vehicle_id'],
          'start_date' => substr($b['start_at'], 0, 10), 'start_time' => substr($b['start_at'], 11, 5), 'end_date' => substr($b['end_at'], 0, 10), 'end_time' => substr($b['end_at'], 11, 5)];
}
$error = null;
if (is_post()) {
    csrf_check();
    $f = ['destination' => input('destination', 200), 'mission' => input('mission', 500), 'passengers' => min(9999, max(0, (int) input('passengers'))), 'order_no' => input('order_no', 100), 'note' => input('note', 1000),
          'vehicle_id' => (int) input('vehicle_id'), 'start_date' => input('start_date'), 'start_time' => input('start_time'), 'end_date' => input('end_date'), 'end_time' => input('end_time')];
    [$saved, $error] = save_vehicle_request($user, $f, $id);
    if ($saved) {
        flash($id ? 'บันทึกการแก้ไขแล้ว' : 'ส่งคำขอแล้ว รองานพัสดุหรือหัวหน้ายานพาหนะจัดรถ');
        redirect('vehicle/view.php?id=' . $saved);
    }
}
$vehicles = q("SELECT * FROM vehicles WHERE status = 'available' ORDER BY name, plate")->fetchAll();
$times = function (string $selected): void {
    for ($m = 0; $m < 1440; $m += 30) {
        $t = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        echo '<option' . ($t === $selected ? ' selected' : '') . '>' . $t . '</option>';
    }
};
page_head($id ? 'แก้ไขคำขอใช้รถ' : 'ขอใช้รถ', 'request');
?>
<div class="narrow">
<div class="head"><h1><?= $id ? 'แก้ไขคำขอใช้รถ' : 'ขอใช้รถ' ?></h1></div>
<?php error_box($error) ?>
<form class="panel" method="post"><?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-12"><label class="form-label" for="destination">สถานที่ไป</label><input class="form-control" id="destination" name="destination" maxlength="200" value="<?= e($f['destination']) ?>" required></div>
    <div class="col-12"><label class="form-label" for="mission">ภารกิจ</label><textarea class="form-control" id="mission" name="mission" rows="2" maxlength="500" required><?= e($f['mission']) ?></textarea></div>
    <div class="col-7 col-sm-4"><label class="form-label" for="start_date">วันที่ออก</label><input class="form-control" type="date" id="start_date" name="start_date" min="<?= date('Y-m-d') ?>" value="<?= e($f['start_date']) ?>" required></div>
    <div class="col-5 col-sm-2"><label class="form-label" for="start_time">เวลา</label><select class="form-select" id="start_time" name="start_time"><?php $times($f['start_time']) ?></select></div>
    <div class="col-7 col-sm-4"><label class="form-label" for="end_date">วันที่กลับ</label><input class="form-control" type="date" id="end_date" name="end_date" min="<?= date('Y-m-d') ?>" value="<?= e($f['end_date']) ?>" required></div>
    <div class="col-5 col-sm-2"><label class="form-label" for="end_time">เวลา</label><select class="form-select" id="end_time" name="end_time"><?php $times($f['end_time']) ?></select></div>
    <div class="col-sm-4"><label class="form-label" for="passengers">ผู้เดินทาง (คน)</label><input class="form-control" type="number" id="passengers" name="passengers" min="1" max="999" value="<?= e($f['passengers'] ?: '') ?>" required><div class="sub">ไม่นับคนขับ</div></div>
    <div class="col-sm-8"><label class="form-label" for="order_no">เลขที่คำสั่งไปราชการ (ถ้ามี)</label><input class="form-control" id="order_no" name="order_no" maxlength="100" value="<?= e($f['order_no']) ?>"></div>
    <div class="col-12"><label class="form-label" for="vehicle_id">รถที่ต้องการ (ไม่บังคับ)</label>
      <select class="form-select" id="vehicle_id" name="vehicle_id"><option value="">ให้เจ้าหน้าที่จัดให้</option>
      <?php foreach ($vehicles as $v): ?><option value="<?= $v['id'] ?>"<?= (int) $v['id'] === (int) $f['vehicle_id'] ? ' selected' : '' ?>><?= e($v['name'] . ' ' . $v['plate']) ?> (<?= $v['seats'] ?> ที่นั่ง)</option><?php endforeach ?></select>
      <div class="sub">ปล่อยว่างได้ งานพัสดุหรือหัวหน้ายานพาหนะจะเลือกรถให้ และอาจเปลี่ยนคันตามความเหมาะสม</div></div>
    <div class="col-12"><label class="form-label" for="note">หมายเหตุ (ไม่บังคับ)</label><textarea class="form-control" id="note" name="note" rows="2" maxlength="1000" placeholder="เช่น จุดนัดขึ้นรถ มีสัมภาระมาก"><?= e($f['note']) ?></textarea></div>
    <div class="col-12"><button class="btn btn-primary"><?= $id ? 'บันทึกการแก้ไข' : 'ส่งคำขอ' ?></button> <a class="btn btn-link" href="<?= $id ? 'view.php?id=' . $id : './' ?>">กลับ</a></div>
  </div>
</form>
</div>
<?php page_foot();
