<?php
declare(strict_types=1);

function page_head(string $title, string $active = '', bool $admin = false): void
{
    $user = current_user();
    $unread = $user ? (int) q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$user['id']])->fetchColumn() : 0;
    $module = app_module();
    $front = $user && $module === 'room' ? ['index' => ['', 'ปฏิทินห้อง'], 'book' => ['book.php', 'จองห้อง'], 'my' => ['my.php', 'การจองของฉัน']] : [];
    $canAdmin = $user && $module === 'room' && $user['role'] === 'admin';
    if ($user && $module === 'vehicle') {
        $front = ['index' => ['vehicle/', 'ปฏิทินรถ'], 'request' => ['vehicle/request.php', 'ขอใช้รถ'], 'my' => ['vehicle/my.php', 'คำขอของฉัน']];
        $canAdmin = can_view_vehicle_admin($user);
    }
    $adminPath = $module === 'vehicle' ? 'admin/vehicle/' : 'admin/';
    $adminHome = $admin ? $adminPath : app('home');
    $link = fn(string $key, string $path, string $label, string $icon = '') =>
        '<a class="nav-link' . ($active === $key ? ' active" aria-current="page' : '') . '" href="' . e(url($path)) . '">' . $icon . e($label) . '</a>';
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | <?= e(app('app_name')) ?></title>
<?php if ($module !== 'vehicle'): ?><link rel="icon" href="<?= e(url('assets/favicon.ico')) ?>" sizes="32x32">
<?php endif ?><link rel="icon" href="<?= e(url(app('icon'))) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(url('assets/apple-touch-icon.png')) ?>">
<meta name="theme-color" content="<?= e(app('color')) ?>">
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= e(url('assets/style.css')) ?>?v=<?= filemtime(__DIR__ . '/../assets/style.css') ?>" rel="stylesheet">
</head>
<body class="app-<?= $module ?><?= $admin ? ' is-admin' : '' ?>">
<nav class="navbar navbar-expand-xl navbar-dark topbar">
  <div class="container-xl">
    <a class="navbar-brand" href="<?= e(url($adminHome)) ?>">
      <img src="<?= e(url(app('icon'))) ?>" alt="" width="40" height="40">
      <span><strong><?= e(app('app_name')) ?></strong>
      <small><?= $admin ? 'หลังบ้านสำหรับผู้ดูแล' : e(cfg('org_name')) ?></small></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-label="เปิดเมนู"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <div class="navbar-nav me-auto">
        <?php if (!$admin) { foreach ($front as $k => [$path, $label]) { echo $link($k, $path, $label); } } ?>
      </div>
      <div class="navbar-nav align-items-xl-center">
      <?php if ($user): ?>
        <?php if ($module !== 'portal'): ?><a class="nav-link" href="<?= e(url('portal.php')) ?>"><i class="bi bi-grid-3x3-gap"></i> ทุกระบบ</a><?php endif ?>
        <?php if ($canAdmin): ?>
          <a class="nav-link" href="<?= e(url($admin ? app('home') : $adminPath)) ?>"><i class="bi bi-arrow-left-right"></i> <?= $admin ? 'ไปหน้าบ้าน' : 'ไปหลังบ้าน' ?></a>
        <?php endif ?>
        <a class="nav-link<?= $active === 'notifications' ? ' active' : '' ?>" href="<?= e(url('notifications.php')) ?>"><i class="bi bi-bell"></i> แจ้งเตือน<?= $unread ? ' <span class="badge text-bg-warning">' . $unread . '</span>' : '' ?></a>
        <a class="nav-link<?= $active === 'profile' ? ' active' : '' ?>" href="<?= e(url('profile.php')) ?>"><i class="bi bi-person"></i> <span class="user-name"><?= e($user['full_name']) ?></span></a>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button class="nav-link">ออกจากระบบ</button></form>
      <?php elseif ($module !== 'portal'): ?>
        <a class="nav-link" href="<?= e(url('portal.php')) ?>"><i class="bi bi-grid-3x3-gap"></i> ทุกระบบ</a>
        <a class="nav-link" href="<?= e(url('login.php')) ?>">เข้าสู่ระบบ</a>
      <?php endif ?>
      </div>
    </div>
  </div>
</nav>
<div class="container-xl page<?= $admin ? ' admin-grid' : '' ?>">
<?php if ($admin && $module === 'vehicle'): $todo = vehicle_todo_count($user); $staff = has_permission($user, ...VEHICLE_STAFF); ?>
<aside class="side nav">
  <?= $link('dashboard', 'admin/vehicle/', 'ภาพรวม' . ($todo ? " ($todo)" : ''), '<i class="bi bi-grid"></i>') ?>
  <?= $link('requests', 'admin/vehicle/requests.php', 'คำขอใช้รถ', '<i class="bi bi-calendar-check"></i>') ?>
  <?php if ($staff): ?>
  <?= $link('trips', 'admin/vehicle/trips.php', 'บันทึกการเดินทาง', '<i class="bi bi-signpost-split"></i>') ?>
  <?= $link('vehicles', 'admin/vehicle/vehicles.php', 'รถ', '<i class="bi bi-car-front"></i>') ?>
  <?= $link('drivers', 'admin/vehicle/drivers.php', 'พนักงานขับ', '<i class="bi bi-person-badge"></i>') ?>
  <?php endif ?>
  <?= $link('reports', 'admin/vehicle/reports.php', 'รายงาน', '<i class="bi bi-bar-chart"></i>') ?>
  <?= $staff || $user['role'] === 'admin' ? $link('logs', 'admin/vehicle/logs.php', 'บันทึกการใช้งาน', '<i class="bi bi-clock-history"></i>') : '' ?>
  <?= $user['role'] === 'admin' ? $link('backups', 'admin/vehicle/backups.php', 'สำรองข้อมูล', '<i class="bi bi-database-down"></i>') : '' ?>
</aside>
<?php elseif ($admin): $pending = (int) q("SELECT COUNT(*) FROM bookings WHERE status = 'pending' AND start_at > NOW()")->fetchColumn(); ?>
<aside class="side nav">
  <?= $link('dashboard', 'admin/', 'ภาพรวม', '<i class="bi bi-grid"></i>') ?>
  <?= $link('bookings', 'admin/bookings.php', 'คำขอจอง' . ($pending ? " ($pending)" : ''), '<i class="bi bi-calendar-check"></i>') ?>
  <?= $link('reports', 'admin/reports.php', 'รายงาน', '<i class="bi bi-bar-chart"></i>') ?>
  <?= $link('rooms', 'admin/rooms.php', 'ห้องประชุม', '<i class="bi bi-door-open"></i>') ?>
  <?= $link('users', 'admin/users.php', 'ผู้ใช้', '<i class="bi bi-people"></i>') ?>
  <?= $link('logs', 'admin/logs.php', 'บันทึกการใช้งาน', '<i class="bi bi-clock-history"></i>') ?>
  <?= $link('backups', 'admin/backups.php', 'สำรองข้อมูล', '<i class="bi bi-database-down"></i>') ?>
</aside>
<?php endif ?>
<main>
<?php
    foreach ($_SESSION['flash'] ?? [] as [$type, $message]) {
        echo '<div class="alert alert-' . e($type) . '" role="status">' . e($message) . '</div>';
    }
    unset($_SESSION['flash']);
}

function page_foot(): void
{
    ?>
</main>
</div>
<footer class="container-xl foot">
  <span><?= e(app('app_title')) ?> <?= e(cfg('org_name')) ?></span>
  <span>ผู้พัฒนาระบบ: <?= e(cfg('developer')) ?> <span class="version">เวอร์ชัน <?= e(cfg('app_version')) ?></span></span>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/app.js')) ?>?v=<?= filemtime(__DIR__ . '/../assets/app.js') ?>"></script>
</body>
</html>
<?php
}

function error_box(?string $error): void
{
    if ($error) {
        echo '<div class="alert alert-danger" role="alert">' . e($error) . '</div>';
    }
}
