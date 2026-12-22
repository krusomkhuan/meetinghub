<?php
require __DIR__ . '/includes/bootstrap.php';
// ติดตั้งได้จากเครื่องเซิร์ฟเวอร์เท่านั้น และใช้ไม่ได้อีกเมื่อมีผู้ดูแลแล้ว
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('เปิดหน้าติดตั้งได้จากเครื่องเซิร์ฟเวอร์เท่านั้น (http://localhost)');
}
try {
    $server = pdo_connect(false);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', cfg('db_name')) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/database/schema.sql')))) as $sql) {
        db()->exec($sql);
    }
} catch (PDOException $ex) {
    error_log('PT Meeting Hub install: ' . $ex->getMessage());
    exit('สร้างฐานข้อมูลไม่ได้ กรุณาเปิด MySQL และตรวจค่าใน config/config.php');
}
if (q("SELECT 1 FROM users WHERE role = 'admin'")->fetch()) {
    redirect('login.php');
}
$error = null;
if (is_post()) {
    csrf_check();
    $password = input_password('password');
    $error = input('full_name', 150) === '' ? 'กรุณากรอกชื่อ–สกุล' : (username_error(input('username')) ?? password_error($password)
        ?? ($password !== input_password('password2') ? 'รหัสผ่านสองช่องไม่ตรงกัน' : null));
    if (!$error) {
        q("INSERT INTO users (username, password_hash, full_name, role, status) VALUES (?, ?, ?, 'admin', 'active')",
            [input('username'), password_hash($password, PASSWORD_DEFAULT), input('full_name', 150)]);
        if (!q('SELECT 1 FROM rooms')->fetch()) {
            foreach ([['ห้องประชุมใหญ่ (ตัวอย่าง)', 'อาคารอำนวยการ', 100, 'โปรเจกเตอร์, เครื่องเสียง, ไมโครโฟน'],
                      ['ห้องประชุมกลาง (ตัวอย่าง)', 'อาคารอำนวยการ', 40, 'โปรเจกเตอร์, ไมโครโฟน'],
                      ['ห้องประชุมเล็ก (ตัวอย่าง)', 'อาคารเรียน', 12, 'จอทีวี, ไวต์บอร์ด']] as $room) {
                q('INSERT INTO rooms (name, location, capacity, equipment) VALUES (?, ?, ?, ?)', $room);
            }
        }
        flash('ติดตั้งเรียบร้อย เข้าสู่ระบบด้วยบัญชีผู้ดูแลที่เพิ่งสร้าง');
        redirect('login.php');
    }
}
page_head('ติดตั้งระบบ');
?>
<div class="panel auth">
  <h1 class="mb-1">สร้างบัญชีผู้ดูแล</h1>
  <p class="sub">ฐานข้อมูลพร้อมแล้ว เหลือสร้างผู้ดูแลคนแรก</p>
  <?php error_box($error) ?>
  <form method="post"><?= csrf_field() ?>
    <label class="form-label" for="full_name">ชื่อ–สกุล</label><input class="form-control mb-3" id="full_name" name="full_name" value="<?= e(input('full_name', 150)) ?>" required>
    <label class="form-label" for="username">ชื่อผู้ใช้หรืออีเมล</label><input class="form-control mb-3" id="username" name="username" value="<?= e(input('username')) ?>" autocomplete="username" required>
    <label class="form-label" for="password">รหัสผ่าน (อย่างน้อย 8 ตัวอักษร)</label><input class="form-control mb-3" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
    <label class="form-label" for="password2">ยืนยันรหัสผ่าน</label><input class="form-control mb-3" type="password" id="password2" name="password2" autocomplete="new-password" required>
    <button class="btn btn-primary w-100">สร้างบัญชีและเริ่มใช้งาน</button>
  </form>
</div>
<?php page_foot();
