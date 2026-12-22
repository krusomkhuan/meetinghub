<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_permission(...VEHICLE_STAFF);
$id = (int) query_param('id');
$v = ['name' => '', 'plate' => '', 'type' => '', 'seats' => '', 'odometer' => 0, 'status' => 'available', 'note' => ''];
if ($id && !($v = q('SELECT * FROM vehicles WHERE id = ?', [$id])->fetch())) {
    abort(404, 'ไม่พบรถคันนี้');
}
$labels = ['name' => 'ชื่อ', 'plate' => 'ทะเบียน', 'type' => 'ประเภท', 'seats' => 'ที่นั่ง', 'odometer' => 'เลขไมล์', 'status' => 'สถานะ', 'note' => 'หมายเหตุ'];
$odometerWas = $v['odometer'];
$error = null;
if (is_post()) {
    csrf_check();
    $old = $v;
    $v = ['name' => input('name', 100), 'plate' => input('plate', 50), 'type' => input('type', 50), 'seats' => (int) input('seats'),
          'odometer' => (int) input('odometer'), 'status' => input('status'), 'note' => input('note')];
    $odometerWas = (int) input('odometer_was');
    if ($v['name'] === '' || $v['plate'] === '' || $v['seats'] < 1 || $v['seats'] > 100) {
        $error = 'กรุณากรอกชื่อรถ ทะเบียน และจำนวนที่นั่ง (1–100)';
    } elseif ($v['odometer'] < 0 || $v['odometer'] > 9999999 || !isset(VEHICLE_STATUS[$v['status']])) {
        $error = 'เลขไมล์หรือสถานะไม่ถูกต้อง';
    } else {
        // ถ้าไม่ได้แก้เลขไมล์ในฟอร์ม ให้คงค่าปัจจุบันไว้ เผื่อมีการปิดงานระหว่างเปิดหน้านี้
        if ($id && $v['odometer'] === $odometerWas) {
            $v['odometer'] = (int) $old['odometer'];
        }
        try {
            $id ? q('UPDATE vehicles SET name=?, plate=?, type=?, seats=?, odometer=?, status=?, note=? WHERE id=?', [...array_values($v), $id])
                : q('INSERT INTO vehicles (name, plate, type, seats, odometer, status, note) VALUES (?,?,?,?,?,?,?)', array_values($v));
            audit($id ? 'car_update' : 'car_create', $v['name'] . ' ' . $v['plate'] . ($id ? ' (' . audit_changes($labels, $old, $v) . ')' : ''));
            flash('บันทึกรถแล้ว');
            $affected = $id && $v['status'] !== 'available' ? (int) q('SELECT COUNT(*) FROM vehicle_bookings WHERE vehicle_id = ? AND end_at > NOW() AND status IN ' . VEHICLE_HOLD_SQL, [$id])->fetchColumn() : 0;
            if ($affected) {
                flash("รถคันนี้มีรายการที่จัดไว้แล้ว $affected รายการ กรุณาเปลี่ยนรถให้รายการเหล่านั้น", 'warning');
            }
            redirect('admin/vehicle/vehicles.php' . ($affected ? '?id=' . $id : ''));
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? 0) !== 1062) {
                throw $ex;
            }
            $error = 'ทะเบียนนี้มีในระบบแล้ว';
        }
    }
}
$rows = q('SELECT v.*, (SELECT COUNT(*) FROM vehicle_bookings b WHERE b.vehicle_id = v.id AND b.end_at > NOW() AND b.status IN ' . VEHICLE_HOLD_SQL . ") AS upcoming FROM vehicles v ORDER BY v.status = 'retired', v.name, v.plate")->fetchAll();
$held = $id ? q(VEHICLE_BOOKING_SELECT . 'WHERE b.vehicle_id = ? AND b.end_at > NOW() AND b.status IN ' . VEHICLE_HOLD_SQL . ' ORDER BY b.start_at', [$id])->fetchAll() : [];
page_head('รถ', 'vehicles', true);
?>
<div class="head"><h1>รถ</h1></div>
<div class="panel flush"><?php if (!$rows): ?><div class="empty"><i class="bi bi-car-front"></i><p>ยังไม่มีรถ เพิ่มคันแรกได้ที่แบบฟอร์มด้านล่าง</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>รถ</th><th>ประเภท</th><th class="text-end">ที่นั่ง</th><th class="text-end">เลขไมล์</th><th class="text-end">รายการที่จะถึง</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?><div class="sub"><?= e($r['plate']) ?></div></td><td><?= e($r['type']) ?></td><td class="text-end"><?= $r['seats'] ?></td><td class="text-end"><?= number_format($r['odometer']) ?></td><td class="text-end"><?= $r['upcoming'] ?></td>
  <td><span class="status status-<?= ['available' => 'approved', 'repair' => 'rejected', 'retired' => 'cancelled'][$r['status']] ?>"><?= VEHICLE_STATUS[$r['status']] ?></span></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="?id=<?= $r['id'] ?>#form">แก้ไข</a></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<form class="panel" id="form" method="post"><?= csrf_field() ?><h2><?= $id ? 'แก้ไขรถ' : 'เพิ่มรถ' ?></h2><?php error_box($error) ?>
<input type="hidden" name="odometer_was" value="<?= (int) $odometerWas ?>">
<div class="row g-3">
  <div class="col-md-5"><label class="form-label" for="name">ชื่อรถ</label><input class="form-control" id="name" name="name" maxlength="100" placeholder="เช่น รถตู้ คันที่ 1" value="<?= e($v['name']) ?>" required></div>
  <div class="col-md-4"><label class="form-label" for="plate">ทะเบียน</label><input class="form-control" id="plate" name="plate" maxlength="50" value="<?= e($v['plate']) ?>" required></div>
  <div class="col-md-3"><label class="form-label" for="type">ประเภท</label><input class="form-control" id="type" name="type" maxlength="50" placeholder="เช่น รถตู้" value="<?= e($v['type']) ?>"></div>
  <div class="col-sm-4"><label class="form-label" for="seats">ที่นั่งผู้โดยสาร</label><input class="form-control" type="number" min="1" max="100" id="seats" name="seats" value="<?= e($v['seats']) ?>" required><div class="sub">ไม่รวมคนขับ</div></div>
  <div class="col-sm-4"><label class="form-label" for="odometer">เลขไมล์ล่าสุด</label><input class="form-control" type="number" min="0" max="9999999" id="odometer" name="odometer" value="<?= e($v['odometer']) ?>" required></div>
  <div class="col-sm-4"><label class="form-label" for="status">สถานะ</label><select class="form-select" id="status" name="status"><?php foreach (VEHICLE_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $k === $v['status'] ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></div>
  <div class="col-12"><label class="form-label" for="note">หมายเหตุ</label><input class="form-control" id="note" name="note" maxlength="500" value="<?= e($v['note']) ?>"></div>
  <div class="col-12"><button class="btn btn-primary">บันทึกรถ</button><?php if ($id): ?> <a class="btn btn-link" href="vehicles.php">ยกเลิกการแก้ไข</a><?php endif ?></div>
</div></form>
<?php if ($held): ?><h2>รายการที่จัดรถคันนี้ไว้</h2><div class="panel flush"><table class="table align-middle"><tbody><?php foreach ($held as $b): ?><tr><td><?= datetime_range($b) ?></td><td><a href="../../vehicle/view.php?id=<?= $b['id'] ?>#assign"><?= e($b['destination']) ?></a></td><td><?= vehicle_badge($b['status']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php page_foot();
