<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$error = null;
if (is_post()) {
    csrf_check();
    if (input('action') === 'password') {
        $new = input_password('password');
        $error = !password_verify(input_password('current'), $user['password_hash']) ? 'รหัสผ่านปัจจุบันไม่ถูกต้อง'
            : (password_error($new) ?? ($new !== input_password('password2') ? 'รหัสผ่านใหม่สองช่องไม่ตรงกัน' : null));
        if (!$error) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            audit('password_change');
        }
    } elseif (input('full_name', 150) === '') {
        $error = 'กรุณากรอกชื่อ–สกุล';
    } else {
        q('UPDATE users SET full_name = ?, department = ?, phone = ? WHERE id = ?', [input('full_name', 150), input('department', 150), input('phone', 30), $user['id']]);
        audit('profile_update', audit_changes(['full_name' => 'ชื่อ', 'department' => 'แผนก', 'phone' => 'เบอร์โทร'], $user,
            ['full_name' => input('full_name', 150), 'department' => input('department', 150), 'phone' => input('phone', 30)]));
    }
    if (!$error) {
        flash('บันทึกแล้ว');
        redirect('profile.php');
    }
}
page_head('ข้อมูลของฉัน', 'profile');
?>
<div class="narrow"><div class="head"><h1>ข้อมูลของฉัน</h1></div>
<?php error_box($error) ?>
<form class="panel" method="post"><?= csrf_field() ?>
  <label class="form-label" for="full_name">ชื่อ–สกุล</label><input class="form-control mb-3" id="full_name" name="full_name" value="<?= e($user['full_name']) ?>" required>
  <label class="form-label" for="department">แผนกหรืองาน</label><input class="form-control mb-3" id="department" name="department" value="<?= e($user['department']) ?>">
  <label class="form-label" for="phone">เบอร์โทร</label><input class="form-control mb-3" type="tel" id="phone" name="phone" value="<?= e($user['phone']) ?>">
  <button class="btn btn-primary" name="action" value="info">บันทึกข้อมูล</button>
</form>
<form class="panel" method="post"><?= csrf_field() ?><h2>เปลี่ยนรหัสผ่าน</h2>
  <label class="form-label" for="current">รหัสผ่านปัจจุบัน</label><input class="form-control mb-3" type="password" id="current" name="current" autocomplete="current-password" required>
  <label class="form-label" for="password">รหัสผ่านใหม่ (อย่างน้อย 8 ตัวอักษร)</label><input class="form-control mb-3" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
  <label class="form-label" for="password2">ยืนยันรหัสผ่านใหม่</label><input class="form-control mb-3" type="password" id="password2" name="password2" autocomplete="new-password" required>
  <button class="btn btn-primary" name="action" value="password">เปลี่ยนรหัสผ่าน</button>
</form></div>
<?php page_foot();
