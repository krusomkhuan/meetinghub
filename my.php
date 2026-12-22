<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$rows = q('SELECT b.*, r.name AS room_name, b.end_at > NOW() AS upcoming FROM bookings b JOIN rooms r ON r.id = b.room_id
           WHERE b.user_id = ? ORDER BY b.start_at DESC LIMIT 200', [$user['id']])->fetchAll();
$groups = ['ที่กำลังจะถึง' => array_reverse(array_filter($rows, fn($b) => $b['upcoming'])), 'ที่ผ่านมา' => array_filter($rows, fn($b) => !$b['upcoming'])];
page_head('การจองของฉัน', 'my');
?>
<div class="head"><h1>การจองของฉัน</h1><a class="btn btn-primary" href="book.php">จองห้อง</a></div>
<?php if (!$rows): ?><div class="panel empty"><i class="bi bi-calendar"></i><p>คุณยังไม่มีรายการจอง</p></div><?php endif ?>
<?php foreach ($groups as $name => $list): if (!$list) { continue; } ?>
<h2><?= $name ?></h2>
<div class="panel flush"><table class="table align-middle">
  <thead><tr><th>วันและเวลา</th><th>หัวข้อ</th><th>ห้อง</th><th>สถานะ</th></tr></thead><tbody>
  <?php foreach ($list as $b): ?><tr><td><?= thai_date($b['start_at']) ?><div class="sub"><?= time_range($b) ?> น.</div></td>
    <td><a href="booking.php?id=<?= $b['id'] ?>"><?= e($b['title']) ?></a></td><td><?= e($b['room_name']) ?></td><td><?= status_badge($b['status']) ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endforeach; page_foot();
