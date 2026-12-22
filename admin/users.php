<?php
require __DIR__ . '/../includes/bootstrap.php';
$admin = require_admin();
const USER_STATUS = ['pending' => 'รอเปิดใช้', 'active' => 'ใช้งานได้', 'disabled' => 'ปิดใช้งาน'];
const USER_ROLE = ['staff' => 'บุคลากร', 'admin' => 'ผู้ดูแล'];
$id = (int) query_param('id');
$u = ['username' => '', 'full_name' => '', 'department' => '', 'phone' => '', 'role' => 'staff', 'status' => 'active'];
if ($id && !($u = q('SELECT * FROM users WHERE id = ?', [$id])->fetch())) {
    abort(404, 'ไม่พบผู้ใช้นี้');
}
$permissions = $id ? user_permissions($id) : [];
$isSelf = $id === (int) $admin['id'];
$error = null;
if (is_post()) {
    csrf_check();
    if (input('action') === 'activate') {
        if (q("UPDATE users SET status='active' WHERE id = ? AND status='pending'", [(int) input('user_id')])->rowCount()) {
            audit('user_activate', (string) q('SELECT username FROM users WHERE id = ?', [(int) input('user_id')])->fetchColumn());
        }
        flash('เปิดใช้งานบัญชีแล้ว');
        redirect('admin/users.php');
    }
    $old = $u;
    $u = ['username' => input('username'), 'full_name' => input('full_name', 150), 'department' => input('department', 150), 'phone' => input('phone', 30),
          'role' => input('role'), 'status' => input('status')];
    if ($isSelf) { // กันผู้ดูแลตัดสิทธิ์ตัวเองจนไม่มีใครเข้าหลังบ้านได้
        $u['role'] = $old['role'];
        $u['status'] = $old['status'];
    }
    $wanted = array_values(array_intersect(array_keys(VEHICLE_PERMISSIONS), (array) ($_POST['permissions'] ?? [])));
    $password = input_password('password');
    $error = username_error($u['username']) ?? ($u['full_name'] === '' ? 'กรุณากรอกชื่อ–สกุล' : null)
        ?? (isset(USER_ROLE[$u['role']], USER_STATUS[$u['status']]) ? null : 'ข้อมูลสิทธิ์ไม่ถูกต้อง')
        ?? ($password !== '' || !$id ? password_error($password) : null);
    if (!$error) {
        try {
            if ($id) {
                q('UPDATE users SET username=?, full_name=?, department=?, phone=?, role=?, status=? WHERE id=?', [...array_values($u), $id]);
                if ($password !== '') {
                    q('UPDATE users SET password_hash=?, failed_logins=0, locked_until=NULL WHERE id=?', [password_hash($password, PASSWORD_DEFAULT), $id]);
                }
            } else {
                q('INSERT INTO users (username, full_name, department, phone, role, status, password_hash) VALUES (?,?,?,?,?,?,?)', [...array_values($u), password_hash($password, PASSWORD_DEFAULT)]);
            }
            audit($id ? 'user_update' : 'user_create', $u['username'] . ($id ? ' (' . audit_changes(['username' => 'ชื่อผู้ใช้', 'full_name' => 'ชื่อ', 'department' => 'แผนก', 'phone' => 'เบอร์โทร', 'role' => 'สิทธิ์', 'status' => 'สถานะ'], $old, $u)
                . ($password !== '' ? ', ตั้งรหัสผ่านใหม่' : '') . ')' : ' สิทธิ์: ' . USER_ROLE[$u['role']]));
            $userId = $id ?: (int) q('SELECT id FROM users WHERE username = ?', [$u['username']])->fetchColumn();
            $add = array_diff($wanted, $permissions);
            $remove = array_diff($permissions, $wanted);
            foreach ($add as $p) {
                q('INSERT IGNORE INTO user_permissions (user_id, permission, granted_by) VALUES (?, ?, ?)', [$userId, $p, $admin['id']]);
            }
            foreach ($remove as $p) {
                q('DELETE FROM user_permissions WHERE user_id = ? AND permission = ?', [$userId, $p]);
            }
            if ($add || $remove) {
                $names = fn(array $list) => implode(', ', array_map(fn($p) => VEHICLE_PERMISSIONS[$p], $list));
                audit('permission_update', $u['username'] . ($add ? ' เพิ่ม: ' . $names($add) : '') . ($remove ? ' ถอน: ' . $names($remove) : ''));
            }
            flash('บันทึกผู้ใช้แล้ว');
            redirect('admin/users.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $error = 'ชื่อผู้ใช้นี้มีคนใช้แล้ว';
        }
    }
    $permissions = $wanted;
}
$byUser = q('SELECT user_id, permission FROM user_permissions ORDER BY permission')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
$rows = q("SELECT * FROM users ORDER BY FIELD(status,'pending','active','disabled'), full_name")->fetchAll();
$select = function (string $name, array $options, string $value) use ($isSelf): void {
    echo '<select class="form-select" id="' . $name . '" name="' . $name . '"' . ($isSelf ? ' disabled' : '') . '>';
    foreach ($options as $k => $label) {
        echo '<option value="' . $k . '"' . ($k === $value ? ' selected' : '') . '>' . $label . '</option>';
    }
    echo '</select>';
};
page_head('ผู้ใช้', 'users', true);
?>
<div class="head"><h1>ผู้ใช้</h1></div>
<div class="panel flush"><table class="table align-middle"><thead><tr><th>ชื่อ–สกุล</th><th>ชื่อผู้ใช้</th><th>เบอร์โทร</th><th>สิทธิ์</th><th>สถานะ</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['full_name']) ?><div class="sub"><?= e($r['department']) ?></div></td><td><?= e($r['username']) ?></td><td><?= e($r['phone']) ?></td><td><?= USER_ROLE[$r['role']] ?><?php foreach ($byUser[$r['id']] ?? [] as $p): ?><div class="sub"><?= e(VEHICLE_PERMISSIONS[$p]) ?></div><?php endforeach ?></td>
  <td><span class="status status-<?= ['pending' => 'pending', 'active' => 'approved', 'disabled' => 'cancelled'][$r['status']] ?>"><?= USER_STATUS[$r['status']] ?></span></td>
  <td class="text-nowrap text-end"><?php if ($r['status'] === 'pending'): ?><form method="post" action="users.php" class="d-inline"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-success" name="action" value="activate">เปิดใช้งาน</button></form> <?php endif ?><a class="btn btn-sm btn-outline-secondary" href="?id=<?= $r['id'] ?>#form">แก้ไข</a></td></tr><?php endforeach ?>
</tbody></table></div>
<form class="panel" id="form" method="post"><?= csrf_field() ?><h2><?= $id ? 'แก้ไขผู้ใช้' : 'เพิ่มผู้ใช้' ?></h2><?php error_box($error) ?>
<div class="row g-3">
  <div class="col-md-6"><label class="form-label" for="full_name">ชื่อ–สกุล</label><input class="form-control" id="full_name" name="full_name" value="<?= e($u['full_name']) ?>" required></div>
  <div class="col-md-6"><label class="form-label" for="department">แผนกหรืองาน</label><input class="form-control" id="department" name="department" value="<?= e($u['department']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="username">ชื่อผู้ใช้หรืออีเมล</label><input class="form-control" id="username" name="username" value="<?= e($u['username']) ?>" autocomplete="off" required></div>
  <div class="col-md-4"><label class="form-label" for="password">รหัสผ่าน<?= $id ? ' (เว้นว่างถ้าไม่เปลี่ยน)' : '' ?></label><input class="form-control" type="password" id="password" name="password" minlength="8" autocomplete="new-password"<?= $id ? '' : ' required' ?>></div>
  <div class="col-md-4"><label class="form-label" for="phone">เบอร์โทร</label><input class="form-control" id="phone" name="phone" value="<?= e($u['phone']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="role">สิทธิ์</label><?php $select('role', USER_ROLE, $u['role']) ?></div>
  <div class="col-md-4"><label class="form-label" for="status">สถานะ</label><?php $select('status', USER_STATUS, $u['status']) ?></div>
  <fieldset class="col-12"><legend class="form-label fs-6">สิทธิ์ในระบบจองรถ (เลือกได้หลายข้อ)</legend>
    <?php foreach (VEHICLE_PERMISSIONS as $p => $label): ?><div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="p_<?= $p ?>" name="permissions[]" value="<?= $p ?>"<?= in_array($p, $permissions, true) ? ' checked' : '' ?>><label class="form-check-label" for="p_<?= $p ?>"><?= $label ?></label></div><?php endforeach ?>
    <div class="sub">ทุกคนขอใช้รถได้โดยไม่ต้องมีสิทธิ์เหล่านี้ ผู้ดูแลระบบก็ต้องได้รับสิทธิ์ก่อนจึงจัดรถหรืออนุมัติได้</div></fieldset>
  <div class="col-12"><button class="btn btn-primary">บันทึกผู้ใช้</button><?php if ($id): ?> <a class="btn btn-link" href="users.php">ยกเลิกการแก้ไข</a><?php endif ?></div>
</div></form>
<?php page_foot();
