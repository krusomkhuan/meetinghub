<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
$count = fn(string $sql) => (int) q($sql)->fetchColumn();
$stats = [
    ['bookings.php', $count("SELECT COUNT(*) FROM bookings WHERE status='pending' AND start_at > NOW()"), 'คำขอรออนุมัติ'],
    ['bookings.php?status=approved', $count("SELECT COUNT(*) FROM bookings WHERE status='approved' AND start_at >= CURDATE() AND start_at < CURDATE() + INTERVAL 1 DAY"), 'ประชุมวันนี้'],
    ['rooms.php', $count('SELECT COUNT(*) FROM rooms WHERE is_active=1'), 'ห้องที่เปิดให้จอง'],
    ['users.php', $count("SELECT COUNT(*) FROM users WHERE status='pending'"), 'ผู้สมัครรอเปิดใช้'],
];
$today = q("SELECT b.*, r.name AS room_name, u.full_name FROM bookings b JOIN rooms r ON r.id=b.room_id JOIN users u ON u.id=b.user_id
            WHERE b.status='approved' AND b.start_at >= CURDATE() AND b.start_at < CURDATE() + INTERVAL 1 DAY ORDER BY b.start_at")->fetchAll();
page_head('ภาพรวม', 'dashboard', true);
?>
<div class="head"><div><h1>ภาพรวม</h1><p><?= thai_date('today', true) ?></p></div></div>
<div class="stats"><?php foreach ($stats as [$href, $n, $label]): ?><a href="<?= $href ?>"><b><?= $n ?></b><?= $label ?></a><?php endforeach ?></div>
<h2>การประชุมวันนี้</h2>
<div class="panel flush"><?php if (!$today): ?><div class="empty"><p class="mb-0">วันนี้ไม่มีการประชุมที่อนุมัติแล้ว</p></div><?php else: ?>
<table class="table"><thead><tr><th>เวลา</th><th>หัวข้อ</th><th>ห้อง</th><th>ผู้จอง</th></tr></thead><tbody>
<?php foreach ($today as $b): ?><tr><td><?= time_range($b) ?></td><td><a href="../booking.php?id=<?= $b['id'] ?>"><?= e($b['title']) ?></a></td><td><?= e($b['room_name']) ?></td><td><?= e($b['full_name']) ?></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<?php page_foot();
