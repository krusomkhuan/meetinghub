<?php
require __DIR__ . '/includes/bootstrap.php';
$module = app_module();
if (current_user()) {
    redirect(app('home'));
}
$error = null;
if (is_post()) {
    csrf_check();
    $u = q('SELECT *, (locked_until > NOW()) AS locked FROM users WHERE username = ?', [input('username', 100)])->fetch();
    if ($u && $u['locked']) {
        $error = 'กรอกรหัสผ่านผิดหลายครั้ง กรุณารอ 5 นาทีแล้วลองใหม่';
    } elseif (!$u || !password_verify(input_password('password'), $u['password_hash'])) {
        $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        // ไม่เก็บชื่อที่ไม่มีในระบบ เพราะบางคนเผลอพิมพ์รหัสผ่านในช่องชื่อผู้ใช้
        audit('login_failed', $u ? 'รหัสผ่านไม่ถูกต้อง: ' . $u['username'] : 'ไม่พบชื่อผู้ใช้ที่กรอก', []);
        if ($u) {
            q('UPDATE users SET locked_until = IF(failed_logins >= 4, NOW() + INTERVAL 5 MINUTE, NULL),
               failed_logins = IF(failed_logins >= 4, 0, failed_logins + 1) WHERE id = ?', [$u['id']]);
        }
    } elseif ($u['status'] !== 'active') {
        $error = $u['status'] === 'pending' ? 'บัญชีนี้รอผู้ดูแลเปิดใช้งาน' : 'บัญชีนี้ถูกปิดใช้งาน กรุณาติดต่อผู้ดูแล';
    } else {
        q('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$u['id']]);
        $next = $_SESSION['next'] ?? url($module === 'room' && $u['role'] === 'admin' ? 'admin/' : app('home'));
        unset($_SESSION['next'], $_SESSION['csrf']);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $u['id'];
        audit('login', '', $u);
        header('Location: ' . $next);
        exit;
    }
}
page_head('เข้าสู่ระบบ');
?>
<div class="login-grid">
<?php if ($banners = app('banners')): ?>
<section id="banner" class="carousel slide banner" data-bs-ride="carousel" data-bs-interval="6000" aria-label="แนะนำระบบ">
  <div class="carousel-inner">
    <?php foreach ($banners as $i => [$file, $title, $text]): ?><div class="carousel-item<?= $i ? '' : ' active' ?>">
      <img src="<?= e(url('assets/banners/' . $file)) ?>" alt="">
      <div class="banner-text"><h2><?= e($title) ?></h2><p><?= e($text) ?></p></div>
    </div><?php endforeach ?>
  </div>
  <?php if (count($banners) > 1): ?>
  <div class="carousel-indicators"><?php foreach ($banners as $i => $_): ?><button type="button" data-bs-target="#banner" data-bs-slide-to="<?= $i ?>"<?= $i ? '' : ' class="active" aria-current="true"' ?> aria-label="ภาพที่ <?= $i + 1 ?>"></button><?php endforeach ?></div>
  <button class="carousel-control-prev" type="button" data-bs-target="#banner" data-bs-slide="prev" aria-label="ภาพก่อนหน้า"><i class="bi bi-chevron-left"></i></button>
  <button class="carousel-control-next" type="button" data-bs-target="#banner" data-bs-slide="next" aria-label="ภาพถัดไป"><i class="bi bi-chevron-right"></i></button>
  <?php endif ?>
</section>
<?php endif ?>
<div class="panel auth">
  <h1 class="mb-1"><?= e(app('app_name')) ?></h1>
  <p class="sub"><?= e(app('app_title')) ?></p>
  <?php error_box($error) ?>
  <form method="post"><?= csrf_field() ?>
    <label class="form-label" for="username">ชื่อผู้ใช้หรืออีเมล</label><input class="form-control mb-3" id="username" name="username" value="<?= e(input('username')) ?>" autocomplete="username" required autofocus>
    <label class="form-label" for="password">รหัสผ่าน</label><input class="form-control mb-3" type="password" id="password" name="password" autocomplete="current-password" required>
    <button class="btn btn-primary w-100">เข้าสู่ระบบ</button>
  </form>
  <p class="mt-3 mb-0 text-center">ยังไม่มีบัญชี <a href="register.php">สมัครใช้งาน</a></p>
</div>
</div>
<?php page_foot();
