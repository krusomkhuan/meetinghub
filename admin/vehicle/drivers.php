<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_permission(...VEHICLE_STAFF);
$id = (int) query_param('id');
$d = ['name' => '', 'phone' => '', 'license_no' => '', 'license_expires' => '', 'is_active' => 1];
if ($id && !($d = q('SELECT * FROM drivers WHERE id = ?', [$id])->fetch())) {
    abort(404, 'ไม่พบพนักงานขับคนนี้');
}
$error = null;
if (is_post()) {
    csrf_check();
    $old = $d;
    $d = ['name' => input('name', 150), 'phone' => input('phone', 30), 'license_no' => input('license_no', 50), 'license_expires' => input('license_expires'), 'is_active' => input('is_active') === '1' ? 1 : 0];
    $expires = $d['license_expires'] === '' ? null : parse_date($d['license_expires'])?->format('Y-m-d');
    if ($d['name'] === '') {
        $error = 'กรุณากรอกชื่อพนักงานขับ';
    } elseif ($d['license_expires'] !== '' && !$expires) {
        $error = 'วันหมดอายุใบขับขี่ไม่ถูกต้อง';
    } else {
        try {
            $values = [$d['name'], $d['phone'], $d['license_no'], $expires, $d['is_active']];
            $id ? q('UPDATE drivers SET name=?, phone=?, license_no=?, license_expires=?, is_active=? WHERE id=?', [...$values, $id])
                : q('INSERT INTO drivers (name, phone, license_no, license_expires, is_active) VALUES (?,?,?,?,?)', $values);
            // ไม่เก็บเบอร์โทรและเลขใบขับขี่ลงบันทึกการใช้งาน
            audit($id ? 'driver_update' : 'driver_create', $d['name'] . ($id ? ' (' . audit_changes(['name' => 'ชื่อ', 'license_expires' => 'ใบขับขี่หมดอายุ', 'is_active' => 'พร้อมปฏิบัติงาน'], $old, $d) . ')' : ''));
            flash('บันทึกพนักงานขับแล้ว');
            $affected = $id && !$d['is_active'] ? (int) q('SELECT COUNT(*) FROM vehicle_bookings WHERE driver_id = ? AND end_at > NOW() AND status IN ' . VEHICLE_HOLD_SQL, [$id])->fetchColumn() : 0;
            if ($affected) {
                flash("พนักงานขับคนนี้มีงานที่จัดไว้แล้ว $affected รายการ กรุณาเปลี่ยนคนขับให้รายการเหล่านั้น", 'warning');
            }
            redirect('admin/vehicle/drivers.php' . ($affected ? '?id=' . $id : ''));
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? 0) !== 1062) {
                throw $ex;
            }
            $error = 'มีชื่อและเบอร์โทรนี้แล้วในทะเบียนพนักงานขับ';
        }
    }
}
$rows = q('SELECT d.*, (SELECT COUNT(*) FROM vehicle_bookings b WHERE b.driver_id = d.id AND b.end_at > NOW() AND b.status IN ' . VEHICLE_HOLD_SQL . ') AS upcoming FROM drivers d ORDER BY d.is_active DESC, d.name')->fetchAll();
$held = $id ? q(VEHICLE_BOOKING_SELECT . 'WHERE b.driver_id = ? AND b.end_at > NOW() AND b.status IN ' . VEHICLE_HOLD_SQL . ' ORDER BY b.start_at', [$id])->fetchAll() : [];
page_head('พนักงานขับ', 'drivers', true);
?>
<div class="head"><h1>พนักงานขับ</h1></div>
<div class="panel flush"><?php if (!$rows): ?><div class="empty"><i class="bi bi-person-badge"></i><p>ยังไม่มีพนักงานขับ เพิ่มคนแรกได้ที่แบบฟอร์มด้านล่าง</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>ชื่อ</th><th>เบอร์โทร</th><th>ใบขับขี่หมดอายุ</th><th class="text-end">งานที่จะถึง</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $expired = $r['license_expires'] !== null && $r['license_expires'] < date('Y-m-d'); ?><tr><td><?= e($r['name']) ?></td><td class="text-nowrap"><?= e($r['phone']) ?></td>
  <td class="<?= $expired ? 'text-danger' : '' ?>"><?= $r['license_expires'] ? thai_date($r['license_expires']) . ($expired ? ' (หมดอายุ)' : '') : 'ไม่ได้ระบุ' ?></td><td class="text-end"><?= $r['upcoming'] ?></td>
  <td><span class="status status-<?= $r['is_active'] ? 'approved' : 'cancelled' ?>"><?= $r['is_active'] ? 'พร้อมปฏิบัติงาน' : 'พักงานขับ' ?></span></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="?id=<?= $r['id'] ?>#form">แก้ไข</a></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<form class="panel" id="form" method="post"><?= csrf_field() ?><h2><?= $id ? 'แก้ไขพนักงานขับ' : 'เพิ่มพนักงานขับ' ?></h2><?php error_box($error) ?>
<div class="row g-3">
  <div class="col-md-7"><label class="form-label" for="name">ชื่อ-นามสกุล</label><input class="form-control" id="name" name="name" maxlength="150" value="<?= e($d['name']) ?>" required></div>
  <div class="col-md-5"><label class="form-label" for="phone">เบอร์โทร</label><input class="form-control" type="tel" id="phone" name="phone" maxlength="30" value="<?= e($d['phone']) ?>"></div>
  <div class="col-md-7"><label class="form-label" for="license_no">เลขที่ใบขับขี่ (ไม่บังคับ)</label><input class="form-control" id="license_no" name="license_no" maxlength="50" value="<?= e($d['license_no']) ?>"></div>
  <div class="col-md-5"><label class="form-label" for="license_expires">วันหมดอายุใบขับขี่ (ไม่บังคับ)</label><input class="form-control" type="date" id="license_expires" name="license_expires" value="<?= e($d['license_expires']) ?>"></div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"<?= $d['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="is_active">พร้อมปฏิบัติงาน</label></div>
    <div class="sub">พนักงานขับไม่ต้องมีบัญชีเข้าระบบ ถ้าลาออกหรือพักงาน ให้เอาเครื่องหมายออก ประวัติเดิมจะยังอยู่</div></div>
  <div class="col-12"><button class="btn btn-primary">บันทึกพนักงานขับ</button><?php if ($id): ?> <a class="btn btn-link" href="drivers.php">ยกเลิกการแก้ไข</a><?php endif ?></div>
</div></form>
<?php if ($held): ?><h2>งานที่จัดให้คนนี้ไว้</h2><div class="panel flush"><table class="table align-middle"><tbody><?php foreach ($held as $b): ?><tr><td><?= datetime_range($b) ?></td><td><a href="../../vehicle/view.php?id=<?= $b['id'] ?>#assign"><?= e($b['destination']) ?></a></td><td><?= vehicle_badge($b['status']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php page_foot();
