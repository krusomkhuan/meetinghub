<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$id = (int) query_param('id');
$b = find_vehicle_booking($id);
if (!$b) {
    abort(404, 'ไม่พบคำขอนี้');
}
if (is_post()) {
    csrf_check();
    $success = 'บันทึกแล้ว';
    switch (input('action')) {
        case 'assign':
            [, $error] = assign_vehicle($user, $id, (int) input('vehicle_id'), (int) input('driver_id'), input('note'));
            $success = $b['status'] === 'pending_assign' ? 'จัดรถแล้ว ส่งต่อให้รองผู้อำนวยการ' : 'เปลี่ยนรถหรือคนขับแล้ว และแจ้งผู้เกี่ยวข้องแล้ว';
            break;
        case 'approve':
        case 'reject':
            [$new, $error] = decide_vehicle($user, $id, input('action') === 'approve', input('note'));
            if ($new === 'pending_assign') {
                flash('รถหรือคนขับใช้ไม่ได้แล้ว ระบบส่งคำขอกลับไปจัดรถใหม่', 'warning');
                redirect('vehicle/view.php?id=' . $id);
            }
            $success = 'บันทึกผลแล้ว: ' . (VEHICLE_BOOKING_STATUS[$new] ?? '');
            break;
        case 'cancel':
            [, $error] = cancel_vehicle_booking($user, $id);
            $success = 'ยกเลิกคำขอแล้ว';
            break;
        case 'depart':
        case 'return':
            $odometer = input('odometer');
            $at = parse_datetime(input('date'), input('time'));
            if (!preg_match('/^\d{1,7}$/D', $odometer)) {
                $error = 'กรุณากรอกเลขไมล์เป็นตัวเลขไม่เกิน 7 หลัก';
            } elseif (input('action') === 'depart') {
                [, $error] = start_trip($user, $id, (int) $odometer, $at);
                $success = 'บันทึกออกเดินทางแล้ว';
            } else {
                [, $error] = finish_trip($user, $id, (int) $odometer, $at, input('note'));
                $success = 'ปิดงานแล้ว';
            }
            break;
        default:
            abort(403, 'ไม่มีสิทธิ์ดำเนินการนี้');
    }
    $error ? flash($error, 'danger') : flash($success);
    redirect('vehicle/view.php?id=' . $id);
}
$isOwner = (int) $b['user_id'] === (int) $user['id'];
$isStaff = has_permission($user, ...VEHICLE_STAFF);
$full = $isOwner || (int) $b['driver_user_id'] === (int) $user['id'] || has_permission($user, ...VEHICLE_BACKOFFICE);
$upcoming = $b['start_at'] > date('Y-m-d H:i:s');
$first = $b['status'] === 'pending_assign';
$canAssign = $isStaff && ($first ? $upcoming : in_array($b['status'], ['pending_deputy', 'pending_director', 'approved'], true) && $b['end_at'] > date('Y-m-d H:i:s'));
$canDecide = isset(VEHICLE_STEPS[$b['status']]) && $upcoming && !$isOwner && has_permission($user, VEHICLE_STEPS[$b['status']][1]);
$canTrip = in_array($b['status'], ['approved', 'in_use'], true) && can_record_trip($b, $user);
$trip = q('SELECT * FROM vehicle_trips WHERE booking_id = ?', [$id])->fetch();
$steps = q('SELECT a.*, u.full_name, v.name AS vehicle_name, v.plate, du.full_name AS driver_name FROM vehicle_approvals a JOIN users u ON u.id = a.user_id
            LEFT JOIN vehicles v ON v.id = a.vehicle_id LEFT JOIN drivers d ON d.id = a.driver_id LEFT JOIN users du ON du.id = d.user_id WHERE a.booking_id = ? ORDER BY a.id', [$id])->fetchAll();
page_head('คำขอใช้รถ #' . $id);
?>
<div class="narrow">
<div class="head"><div><h1><?= e($b['destination']) ?></h1><p>คำขอเลขที่ <?= $id ?></p></div><?= vehicle_badge($b['status']) ?></div>
<div class="panel"><dl class="info">
  <dt>วันและเวลา</dt><dd><?= datetime_range($b) ?></dd>
  <dt>ผู้ขอ</dt><dd><?= e($b['full_name']) ?><?= $b['department'] !== '' ? ' (' . e($b['department']) . ')' : '' ?></dd>
  <dt>รถ</dt><dd><?= $b['vehicle_id'] ? e($b['vehicle_name'] . ' ' . $b['plate']) : 'ยังไม่ได้จัดรถ' ?></dd>
  <?php if ($b['driver_id']): ?><dt>พนักงานขับ</dt><dd><?= e($b['driver_name']) ?><?= $full && $b['driver_phone'] !== '' ? ' โทร ' . e($b['driver_phone']) : '' ?></dd><?php endif ?>
  <?php if ($full): ?>
    <?php if ($b['preferred_vehicle_id'] && $b['preferred_vehicle_id'] !== $b['vehicle_id']): ?><dt>รถที่ผู้ขอระบุ</dt><dd><?= e($b['preferred_name'] . ' ' . $b['preferred_plate']) ?></dd><?php endif ?>
    <dt>ภารกิจ</dt><dd><?= nl2br(e($b['mission'])) ?></dd>
    <dt>ผู้เดินทาง</dt><dd><?= $b['passengers'] ?> คน</dd>
    <?php if ($b['order_no'] !== ''): ?><dt>เลขที่คำสั่ง</dt><dd><?= e($b['order_no']) ?></dd><?php endif ?>
    <?php if ($b['phone'] !== ''): ?><dt>เบอร์โทรผู้ขอ</dt><dd><?= e($b['phone']) ?></dd><?php endif ?>
    <?php if ($b['note'] !== ''): ?><dt>หมายเหตุ</dt><dd><?= nl2br(e($b['note'])) ?></dd><?php endif ?>
  <?php endif ?>
  <?php if ($trip && $full): ?>
    <dt>ออกเดินทาง</dt><dd><?= thai_date($trip['left_at']) ?> <?= substr($trip['left_at'], 11, 5) ?> น. เลขไมล์ <?= number_format($trip['odometer_out']) ?></dd>
    <?php if ($trip['returned_at']): ?><dt>กลับถึง</dt><dd><?= thai_date($trip['returned_at']) ?> <?= substr($trip['returned_at'], 11, 5) ?> น. เลขไมล์ <?= number_format($trip['odometer_in']) ?> (<?= number_format($trip['odometer_in'] - $trip['odometer_out']) ?> กม.)</dd><?php endif ?>
    <?php if ($trip['note'] !== ''): ?><dt>บันทึกคนขับ</dt><dd><?= e($trip['note']) ?></dd><?php endif ?>
  <?php endif ?>
</dl></div>
<?php if ($canDecide): ?>
<form class="panel" method="post" id="decide"><?= csrf_field() ?>
  <h2>พิจารณาขั้น<?= VEHICLE_STEP_LABEL[VEHICLE_STEPS[$b['status']][0]] ?></h2>
  <label class="form-label" for="decide_note">หมายเหตุ (ต้องระบุถ้าไม่อนุมัติ)</label><input class="form-control mb-3" id="decide_note" name="note" maxlength="500">
  <button class="btn btn-success" name="action" value="approve"><?= $b['status'] === 'pending_deputy' ? 'เห็นชอบ' : 'อนุมัติ' ?></button>
  <button class="btn btn-outline-danger" name="action" value="reject">ไม่อนุมัติ</button>
</form>
<?php endif ?>
<?php if ($canTrip): $out = $b['status'] === 'approved'; ?>
<form class="panel" method="post" id="trip"><?= csrf_field() ?>
  <h2><?= $out ? 'บันทึกออกเดินทาง' : 'บันทึกกลับและปิดงาน' ?></h2>
  <div class="row g-3">
    <div class="col-sm-4"><label class="form-label" for="odometer">เลขไมล์</label><input class="form-control" type="number" id="odometer" name="odometer" max="9999999" min="<?= $min = $out ? (int) q('SELECT odometer FROM vehicles WHERE id = ?', [$b['vehicle_id']])->fetchColumn() : (int) $trip['odometer_out'] ?>" required><div class="sub"><?= $out ? 'ครั้งล่าสุด' : 'ตอนออก' ?> <?= number_format($min) ?></div></div>
    <div class="col-7 col-sm-4"><label class="form-label" for="date">วันที่</label><input class="form-control" type="date" id="date" name="date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
    <div class="col-5 col-sm-4"><label class="form-label" for="time">เวลา</label><input class="form-control" type="time" id="time" name="time" value="<?= date('H:i') ?>" required></div>
    <?php if (!$out): ?><div class="col-12"><label class="form-label" for="trip_note">หมายเหตุ เช่น อาการของรถ (ไม่บังคับ)</label><input class="form-control" id="trip_note" name="note" maxlength="500"></div><?php endif ?>
    <div class="col-12"><button class="btn btn-primary" name="action" value="<?= $out ? 'depart' : 'return' ?>"><?= $out ? 'บันทึกออกเดินทาง' : 'ปิดงาน' ?></button></div>
  </div>
</form>
<?php endif ?>
<?php if ($canAssign):
    $busy = fn(string $column) => q("SELECT DISTINCT $column FROM vehicle_bookings WHERE $column IS NOT NULL AND id <> ? AND status IN " . VEHICLE_HOLD_SQL . ' AND start_at < ? AND end_at > ?', [$id, $b['end_at'], $b['start_at']])->fetchAll(PDO::FETCH_COLUMN);
    $busyVehicles = $busy('vehicle_id');
    $busyDrivers = $busy('driver_id');
    $vehicles = q("SELECT * FROM vehicles WHERE status <> 'retired' ORDER BY name, plate")->fetchAll();
    $drivers = q('SELECT d.*, u.full_name FROM drivers d JOIN users u ON u.id = d.user_id WHERE ' . DRIVER_READY_SQL . ' ORDER BY u.full_name')->fetchAll();
    $selected = (int) ($b['vehicle_id'] ?? $b['preferred_vehicle_id']);
    $option = function (int $value, string $label, ?string $problem, int $current): void {
        echo '<option value="' . $value . '"' . ($problem ? ' disabled' : ($value === $current ? ' selected' : '')) . '>' . e($label . ($problem ? ' — ' . $problem : '')) . '</option>';
    }; ?>
<form class="panel" method="post" id="assign"<?= $first ? '' : ' data-confirm="เปลี่ยนรถหรือคนขับของคำขอนี้ใช่ไหม ระบบจะแจ้งผู้เกี่ยวข้อง"' ?>><?= csrf_field() ?>
  <h2><?= $first ? 'จัดรถและพนักงานขับ' : 'เปลี่ยนรถหรือพนักงานขับ' ?></h2>
  <div class="row g-3">
    <div class="col-sm-6"><label class="form-label" for="vehicle_id">รถ</label><select class="form-select" id="vehicle_id" name="vehicle_id" required><option value="">เลือกรถ</option>
      <?php foreach ($vehicles as $v) { $option((int) $v['id'], $v['name'] . ' ' . $v['plate'] . ' (' . $v['seats'] . ' ที่นั่ง)', match (true) {
          $v['status'] !== 'available' => VEHICLE_STATUS[$v['status']], $v['seats'] < $b['passengers'] => 'ที่นั่งไม่พอ', in_array($v['id'], $busyVehicles) => 'ไม่ว่าง', default => null }, $selected); } ?></select></div>
    <div class="col-sm-6"><label class="form-label" for="driver_id">พนักงานขับ</label><select class="form-select" id="driver_id" name="driver_id" required><option value="">เลือกพนักงานขับ</option>
      <?php foreach ($drivers as $d) { $option((int) $d['id'], $d['full_name'], match (true) {
          $d['license_expires'] !== null && $d['license_expires'] < substr($b['end_at'], 0, 10) => 'ใบขับขี่หมดอายุ', in_array($d['id'], $busyDrivers) => 'ไม่ว่าง', default => null }, (int) $b['driver_id']); } ?></select></div>
    <div class="col-12"><label class="form-label" for="assign_note"><?= $first ? 'หมายเหตุ (ต้องระบุถ้าไม่อนุมัติ)' : 'เหตุผลที่เปลี่ยน' ?></label><input class="form-control" id="assign_note" name="note" maxlength="500"<?= $first ? '' : ' required' ?>></div>
    <div class="col-12"><button class="btn btn-primary" name="action" value="assign"><?= $first ? 'จัดรถและส่งต่อ' : 'บันทึกการเปลี่ยน' ?></button>
    <?php if ($first && !$isOwner): ?><button class="btn btn-outline-danger" name="action" value="reject" formnovalidate>ไม่อนุมัติ</button><?php endif ?></div>
  </div>
</form>
<?php endif ?>
<?php if ($full && $steps): ?>
<div class="panel"><h2>ลำดับการพิจารณา</h2><ul class="steps"><?php foreach ($steps as $s): ?>
  <li class="<?= ['approved' => 'ok', 'rejected' => 'bad', 'returned' => 'bad'][$s['decision']] ?? '' ?>"><strong><?= VEHICLE_STEP_LABEL[$s['step']] ?></strong> <?= $s['step'] === 'change' ? '' : VEHICLE_DECISION_LABEL[$s['decision']] ?>
    <?php if (in_array($s['step'], ['assign', 'change'], true) && $s['vehicle_id']): ?><div><?= e($s['vehicle_name'] . ' ' . $s['plate']) ?> คนขับ <?= e($s['driver_name']) ?></div><?php endif ?>
    <?php if ($s['note'] !== ''): ?><div><?= e($s['note']) ?></div><?php endif ?>
    <div class="sub"><?= e($s['full_name']) ?> <?= thai_date($s['created_at']) ?> <?= substr($s['created_at'], 11, 5) ?> น.</div></li><?php endforeach ?></ul></div>
<?php endif ?>
<div class="d-flex flex-wrap gap-2">
  <?php if ($isOwner && $first): ?><a class="btn btn-primary" href="request.php?id=<?= $id ?>">แก้ไข</a><?php endif ?>
  <?php if (can_cancel_vehicle($b, $user)): ?><form method="post" data-confirm="ยกเลิกคำขอใช้รถนี้ใช่ไหม"><?= csrf_field() ?><button class="btn btn-outline-danger" name="action" value="cancel">ยกเลิกคำขอ</button></form><?php endif ?>
  <a class="btn btn-link" href="./?date=<?= substr($b['start_at'], 0, 10) ?>">ดูปฏิทินสัปดาห์นั้น</a>
</div>
</div>
<?php page_foot();
