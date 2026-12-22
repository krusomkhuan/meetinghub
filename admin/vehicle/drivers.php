<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_permission(...VEHICLE_STAFF);
$id = (int) query_param('id');
$d = ['user_id' => 0, 'license_no' => '', 'license_expires' => '', 'is_active' => 1];
if ($id && !($d = q('SELECT d.*, u.full_name FROM drivers d JOIN users u ON u.id = d.user_id WHERE d.id = ?', [$id])->fetch())) {
    abort(404, 'ไม่พบพนักงานขับคนนี้');
}
$name = $d['full_name'] ?? '';
// เลือกได้เฉพาะผู้ที่ผู้ดูแลระบบให้สิทธิ์พนักงานขับแล้ว และยังไม่อยู่ในรายชื่อ
$people = q("SELECT u.id, u.full_name FROM users u JOIN user_permissions p ON p.user_id = u.id AND p.permission = 'vehicle_driver'
             WHERE u.status = 'active' AND NOT EXISTS (SELECT 1 FROM drivers d WHERE d.user_id = u.id) ORDER BY u.full_name")->fetchAll(PDO::FETCH_KEY_PAIR);
$error = null;
if (is_post()) {
    csrf_check();
    $old = $d;
    $userId = $id ? (int) $old['user_id'] : (int) input('user_id');
    $d = ['user_id' => $userId, 'license_no' => input('license_no', 50), 'license_expires' => input('license_expires'), 'is_active' => input('is_active') === '1' ? 1 : 0];
    $expires = $d['license_expires'] === '' ? null : parse_date($d['license_expires'])?->format('Y-m-d');
    if (!$id && !isset($people[$userId])) {
        $error = 'กรุณาเลือกผู้ใช้';
    } elseif ($d['license_expires'] !== '' && !$expires) {
        $error = 'วันหมดอายุใบขับขี่ไม่ถูกต้อง';
    } else {
        $name = $id ? $name : $people[$userId];
        try {
            $id ? q('UPDATE drivers SET license_no=?, license_expires=?, is_active=? WHERE id=?', [$d['license_no'], $expires, $d['is_active'], $id])
                : q('INSERT INTO drivers (user_id, license_no, license_expires, is_active) VALUES (?,?,?,?)', [$userId, $d['license_no'], $expires, $d['is_active']]);
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? 0) !== 1062) {
                throw $ex;
            }
            flash('คนนี้อยู่ในรายชื่อแล้ว', 'warning');
            redirect('admin/vehicle/drivers.php');
        }
        // ไม่เก็บเลขใบขับขี่ลงบันทึกการใช้งาน
        audit($id ? 'driver_update' : 'driver_create', $name . ($id ? ' (' . audit_changes(['license_expires' => 'ใบขับขี่หมดอายุ', 'is_active' => 'พร้อมปฏิบัติงาน'], $old, $d) . ')' : ''));
        flash('บันทึกพนักงานขับแล้ว');
        redirect('admin/vehicle/drivers.php');
    }
}
$rows = q("SELECT d.*, u.full_name, u.phone, (" . DRIVER_READY_SQL . ") AS ready, (SELECT COUNT(*) FROM vehicle_bookings b WHERE b.driver_id = d.id AND b.end_at > NOW() AND b.status IN " . VEHICLE_HOLD_SQL . ') AS upcoming
           FROM drivers d JOIN users u ON u.id = d.user_id ORDER BY d.is_active DESC, u.full_name')->fetchAll();
page_head('พนักงานขับ', 'drivers', true);
?>
<div class="head"><h1>พนักงานขับ</h1></div>
<div class="panel flush"><?php if (!$rows): ?><div class="empty"><i class="bi bi-person-badge"></i><p>ยังไม่มีพนักงานขับ</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>ชื่อ</th><th>เบอร์โทร</th><th>ใบขับขี่หมดอายุ</th><th class="text-end">งานที่จะถึง</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $expired = $r['license_expires'] !== null && $r['license_expires'] < date('Y-m-d'); ?><tr><td><?= e($r['full_name']) ?></td><td><?= e($r['phone']) ?></td>
  <td class="<?= $expired ? 'text-danger' : '' ?>"><?= $r['license_expires'] ? thai_date($r['license_expires']) . ($expired ? ' (หมดอายุ)' : '') : 'ไม่ได้ระบุ' ?></td><td class="text-end"><?= $r['upcoming'] ?></td>
  <td><span class="status status-<?= $r['ready'] ? 'approved' : 'cancelled' ?>"><?= $r['ready'] ? 'พร้อมปฏิบัติงาน' : ($r['is_active'] ? 'ไม่มีสิทธิ์หรือบัญชีปิด' : 'พักงานขับ') ?></span></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="?id=<?= $r['id'] ?>#form">แก้ไข</a></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<?php if (!$id && !$people): error_box($error) ?>
<div class="panel"><h2>เพิ่มพนักงานขับ</h2><p class="mb-0">ไม่มีผู้ใช้ที่เพิ่มได้ ให้ผู้ดูแลระบบกำหนดสิทธิ์ “พนักงานขับรถ” ให้บัญชีของคนขับก่อน (หลังบ้านระบบห้อง เมนูผู้ใช้)</p></div>
<?php else: ?>
<form class="panel" id="form" method="post"><?= csrf_field() ?><h2><?= $id ? 'แก้ไข ' . e($name) : 'เพิ่มพนักงานขับ' ?></h2><?php error_box($error) ?>
<div class="row g-3">
  <?php if (!$id): ?><div class="col-md-4"><label class="form-label" for="user_id">ผู้ใช้</label><select class="form-select" id="user_id" name="user_id" required><option value="">เลือกผู้ใช้</option><?php foreach ($people as $uid => $label): ?><option value="<?= $uid ?>"<?= $uid === (int) $d['user_id'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></div><?php endif ?>
  <div class="col-md-4"><label class="form-label" for="license_no">เลขที่ใบขับขี่ (ไม่บังคับ)</label><input class="form-control" id="license_no" name="license_no" maxlength="50" value="<?= e($d['license_no']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="license_expires">วันหมดอายุใบขับขี่</label><input class="form-control" type="date" id="license_expires" name="license_expires" value="<?= e($d['license_expires']) ?>"></div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"<?= $d['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="is_active">พร้อมปฏิบัติงาน</label></div></div>
  <div class="col-12"><button class="btn btn-primary">บันทึกพนักงานขับ</button><?php if ($id): ?> <a class="btn btn-link" href="drivers.php">ยกเลิกการแก้ไข</a><?php endif ?></div>
</div></form>
<?php endif; page_foot();
