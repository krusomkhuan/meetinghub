<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$today = new DateTimeImmutable('today');
$date = parse_date(query_param('date')) ?? $today;
$from = $date->modify('monday this week');
$to = $from->modify('+7 days');
$rows = q(VEHICLE_BOOKING_SELECT . "WHERE b.status NOT IN ('rejected','cancelled') AND b.start_at < ? AND b.end_at > ? ORDER BY b.start_at",
    [$to->format('Y-m-d'), $from->format('Y-m-d')])->fetchAll();
$grid = [];
foreach ($rows as $b) {
    $grid[$b['vehicle_id'] ?? 0][] = $b;
}
// รถที่เลิกใช้แล้วยังแสดงในสัปดาห์ที่มีรายการของรถคันนั้น
$vehicles = array_filter(q('SELECT * FROM vehicles ORDER BY name, plate')->fetchAll(), fn($v) => $v['status'] !== 'retired' || isset($grid[$v['id']]));
/** รายการของรถหนึ่งคันในวันเดียว รายการข้ามวันจะแสดงทุกวันที่ใช้รถ */
$cell = function (array $list, DateTimeImmutable $d): void {
    $dayStart = $d->format('Y-m-d 00:00:00');
    $dayEnd = $d->modify('+1 day')->format('Y-m-d 00:00:00');
    foreach ($list as $b) {
        if ($b['start_at'] >= $dayEnd || $b['end_at'] <= $dayStart) {
            continue;
        }
        $starts = $b['start_at'] >= $dayStart;
        $ends = $b['end_at'] <= $dayEnd;
        if ($starts && $ends) {
            $time = time_range($b);
        } elseif ($starts) {
            $time = 'ออก ' . substr($b['start_at'], 11, 5) . ' →';
        } else {
            $time = $ends ? '→ กลับ ' . substr($b['end_at'], 11, 5) : '→ ทั้งวัน →';
        }
        echo '<a href="view.php?id=' . $b['id'] . '" class="chip chip-' . $b['status'] . '" title="' . e(datetime_range($b) . ' ' . $b['destination'] . ' — ' . $b['full_name'] . ' (' . VEHICLE_BOOKING_STATUS[$b['status']] . ')')
            . '"><b>' . $time . '</b>' . e($b['destination']) . '</a>';
    }
};
page_head('ปฏิทินรถ', 'index');
?>
<div class="head">
  <div><h1>ปฏิทินรถ</h1><p><?= thai_date($from) ?> – <?= thai_date($to->modify('-1 day')) ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <div class="btn-group">
      <a class="btn btn-outline-secondary" href="?date=<?= $date->modify('-7 days')->format('Y-m-d') ?>" aria-label="สัปดาห์ก่อน"><i class="bi bi-chevron-left"></i></a>
      <a class="btn btn-outline-secondary" href="./">สัปดาห์นี้</a>
      <a class="btn btn-outline-secondary" href="?date=<?= $date->modify('+7 days')->format('Y-m-d') ?>" aria-label="สัปดาห์ถัดไป"><i class="bi bi-chevron-right"></i></a>
    </div>
    <a class="btn btn-primary" href="request.php">ขอใช้รถ</a>
  </div>
</div>
<div class="panel flush">
<?php if (!$vehicles && !$rows): ?>
  <div class="empty"><i class="bi bi-car-front"></i><p>ยังไม่มีรถในระบบ</p></div>
<?php else: ?>
  <table class="table week">
    <thead><tr><th>รถ</th><?php for ($d = $from; $d < $to; $d = $d->modify('+1 day')): ?><th class="<?= $d == $today ? 'today' : '' ?>"><?= thai_day($d) ?><br><?= $d->format('j') ?></th><?php endfor ?></tr></thead>
    <tbody><?php foreach ($vehicles as $v): ?>
      <tr><th scope="row"><?= e($v['name']) ?><span class="sub d-block"><?= e($v['plate']) ?></span><span class="sub d-block"><?= $v['seats'] ?> ที่นั่ง</span><?php if ($v['status'] !== 'available'): ?><span class="status status-rejected"><?= VEHICLE_STATUS[$v['status']] ?></span><?php endif ?></th>
      <?php for ($d = $from; $d < $to; $d = $d->modify('+1 day')): $day = $d->format('Y-m-d'); ?>
        <td class="<?= $d == $today ? 'today' : '' ?>"><?php $cell($grid[$v['id']] ?? [], $d) ?>
        <?php if ($d >= $today && $v['status'] === 'available'): ?><a class="add" href="request.php?vehicle=<?= $v['id'] ?>&amp;date=<?= $day ?>" aria-label="ขอใช้ <?= e($v['name'] . ' ' . $v['plate']) ?> <?= thai_date($d) ?>">+</a><?php endif ?></td>
      <?php endfor ?></tr>
    <?php endforeach; if (isset($grid[0])): ?>
      <tr><th scope="row">รอจัดรถ<span class="sub d-block">ยังไม่ได้กันรถไว้</span></th>
      <?php for ($d = $from; $d < $to; $d = $d->modify('+1 day')): ?><td class="<?= $d == $today ? 'today' : '' ?>"><?php $cell($grid[0], $d) ?></td><?php endfor ?></tr>
    <?php endif ?></tbody>
  </table>
<?php endif ?>
</div>
<div class="legend flex-wrap"><span><i class="chip chip-approved"></i>อนุมัติแล้ว</span><span><i class="chip chip-pending_deputy"></i>รอดำเนินการ</span><span><i class="chip chip-in_use"></i>กำลังเดินทาง</span><span><i class="chip chip-completed"></i>ปิดงานแล้ว</span></div>
<?php page_foot();
