<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) {
    redirect(app('home'));
}
$error = null;
if (is_post()) {
    csrf_check();
    $password = input_password('password');
    $error = input('full_name', 150) === '' ? 'กรุณากรอกชื่อ–สกุล' : (username_error(input('username')) ?? password_error($password)
        ?? ($password !== input_password('password2') ? 'รหัสผ่านสองช่องไม่ตรงกัน' : null));
    if (!$error) {
        try {
            q('INSERT INTO users (username, password_hash, full_name, department, phone) VALUES (?, ?, ?, ?, ?)',
                [input('username'), password_hash($password, PASSWORD_DEFAULT), input('full_name', 150), input('department', 150), input('phone', 30)]);
            audit('register', input('full_name', 150) . ' (' . input('username') . ')');
            notify_admins('มีผู้สมัครใช้งานใหม่: ' . input('full_name', 150), 'admin/users.php');
            flash('สมัครเรียบร้อย เข้าสู่ระบบได้เมื่อผู้ดูแลเปิดใช้งานบัญชี');
            redirect('login.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $error = 'ชื่อผู้ใช้นี้มีคนใช้แล้ว';
        }
    }
}
page_head('สมัครใช้งาน');
?>
<div class="panel auth">
  <h1 class="mb-3">สมัครใช้งาน</h1>
  <?php error_box($error) ?>
  <form method="post"><?= csrf_field() ?>
    <label class="form-label" for="full_name">ชื่อ–สกุล</label><input class="form-control mb-3" id="full_name" name="full_name" value="<?= e(input('full_name', 150)) ?>" required>
    <label class="form-label" for="department">แผนกหรืองาน</label><input class="form-control mb-3" id="department" name="department" value="<?= e(input('department', 150)) ?>">
    <label class="form-label" for="phone">เบอร์โทร</label><input class="form-control mb-3" type="tel" id="phone" name="phone" value="<?= e(input('phone', 30)) ?>">
    <label class="form-label" for="username">ชื่อผู้ใช้หรืออีเมล</label><input class="form-control mb-3" id="username" name="username" value="<?= e(input('username')) ?>" autocomplete="username" required>
    <label class="form-label" for="password">รหัสผ่าน (อย่างน้อย 8 ตัวอักษร)</label><input class="form-control mb-3" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
    <label class="form-label" for="password2">ยืนยันรหัสผ่าน</label><input class="form-control mb-3" type="password" id="password2" name="password2" autocomplete="new-password" required>
    <button class="btn btn-primary w-100">สมัครใช้งาน</button>
  </form>
  <p class="mt-3 mb-0 text-center"><a href="login.php">กลับไปเข้าสู่ระบบ</a></p>
</div>
<?php page_foot();
