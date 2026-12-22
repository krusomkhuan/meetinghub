<?php
require __DIR__ . '/includes/bootstrap.php';
$systems = [
    ['', 'room', 'assets/icon.svg', cfg('app_name'), cfg('app_title'), 'ดูห้องว่างและจองห้องประชุม'],
    ['vehicle/', 'vehicle', cfg('modules')['vehicle']['icon'], cfg('modules')['vehicle']['app_name'], cfg('modules')['vehicle']['app_title'], 'ดูคิวรถและขอใช้รถไปราชการ'],
];
page_head('เลือกระบบ');
?>
<div class="portal-head"><h1><?= e(cfg('org_name')) ?></h1><p>เลือกระบบที่ต้องการใช้งาน เข้าสู่ระบบครั้งเดียวใช้ได้ทุกระบบ</p></div>
<div class="portal"><?php foreach ($systems as [$path, $key, $icon, $name, $title, $text]): ?>
  <a class="portal-card portal-<?= $key ?>" href="<?= e(url($path)) ?>"><img src="<?= e(url($icon)) ?>" alt="" width="84" height="84"><strong><?= e($name) ?></strong><span><?= e($title) ?></span><small><?= e($text) ?></small></a>
<?php endforeach ?></div>
<?php if ((current_user()['role'] ?? '') === 'admin'): ?><p class="text-center mt-4"><a class="btn btn-outline-secondary" href="<?= e(url('admin/backups.php')) ?>"><i class="bi bi-database-down"></i> สำรองข้อมูลทั้ง 2 ระบบ</a></p><?php endif ?>
<?php page_foot();
