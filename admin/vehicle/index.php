<?php
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_permission(...VEHICLE_BACKOFFICE);
$count = fn(string $sql) => (int) q($sql)->fetchColumn();
$todo = q(VEHICLE_BOOKING_SELECT . 'WHERE ' . vehicle_todo_sql($user) . ' ORDER BY b.start_at LIMIT 50')->fetchAll();
$today = q(VEHICLE_BOOKING_SELECT . "WHERE b.status = 'in_use' OR (b.status IN ('approved','completed') AND b.start_at < CURDATE() + INTERVAL 1 DAY AND b.end_at > CURDATE()) ORDER BY b.start_at")->fetchAll();
$stats = [
    ['requests.php', count($todo), 'รอคุณดำเนินการ'],
    ['requests.php?status=in_use', $count("SELECT COUNT(*) FROM vehicle_bookings WHERE status = 'in_use'"), 'กำลังเดินทาง'],
    ['requests.php?status=approved', $count("SELECT COUNT(*) FROM vehicle_bookings WHERE status = 'approved' AND start_at > NOW()"), 'อนุมัติแล้ว รอเดินทาง'],
    ['../../vehicle/', $count("SELECT COUNT(*) FROM vehicles WHERE status = 'available'"), 'รถพร้อมใช้'],
];
$table = function (array $rows, string $empty): void {
    if (!$rows) {
        echo '<div class="empty"><p class="mb-0">' . $empty . '</p></div>';
        return;
    }
    echo '<table class="table align-middle"><thead><tr><th>วันและเวลา</th><th>สถานที่</th><th>ผู้ขอ</th><th>รถ</th><th>สถานะ</th></tr></thead><tbody>';
    foreach ($rows as $b) {
        echo '<tr><td>' . datetime_range($b) . '</td><td><a href="../../vehicle/view.php?id=' . $b['id'] . '">' . e($b['destination']) . '</a></td><td>' . e($b['full_name'])
            . '</td><td>' . ($b['vehicle_id'] ? e($b['vehicle_name'] . ' ' . $b['plate']) . '<div class="sub">' . e($b['driver_name']) . '</div>' : '–') . '</td><td>' . vehicle_badge($b['status']) . '</td></tr>';
    }
    echo '</tbody></table>';
};
page_head('ภาพรวมรถ', 'dashboard', true);
?>
<div class="head"><div><h1>ภาพรวม</h1><p><?= thai_date('today', true) ?></p></div></div>
<div class="stats"><?php foreach ($stats as [$href, $n, $label]): ?><a href="<?= $href ?>"><b><?= $n ?></b><?= $label ?></a><?php endforeach ?></div>
<h2>รอคุณดำเนินการ</h2><div class="panel flush"><?php $table($todo, 'ไม่มีคำขอที่รอคุณดำเนินการ') ?></div>
<h2>การใช้รถวันนี้</h2><div class="panel flush"><?php $table($today, 'วันนี้ไม่มีการใช้รถ') ?></div>
<?php page_foot();
