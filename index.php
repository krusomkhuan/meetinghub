<?php
require __DIR__ . '/includes/bootstrap.php';
$user = cfg('public_calendar') ? current_user() : require_login();
$today = new DateTimeImmutable('today');
$date = parse_date(query_param('date')) ?? $today;
$isDay = query_param('view') === 'day';
$from = $isDay ? $date : $date->modify('monday this week');
$to = $from->modify($isDay ? '+1 day' : '+7 days');
$rooms = q('SELECT * FROM rooms WHERE is_active = 1 ORDER BY name')->fetchAll();
$grid = [];
foreach (bookings_between($from, $to) as $b) {
    $grid[$b['room_id']][substr($b['start_at'], 0, 10)][] = $b;
}
$link = fn(DateTimeImmutable $d, bool $day) => '?view=' . ($day ? 'day' : 'week') . '&amp;date=' . $d->format('Y-m-d');
$step = $isDay ? '1 day' : '7 days';
// ผู้ที่ไม่ได้ล็อกอินเห็นแค่ว่าห้องไม่ว่าง
$chip = function (array $b, string $style = '') use ($user): string {
    $title = $user ? $b['title'] : 'ไม่ว่าง';
    $tip = time_range($b) . ' ' . $title . ($user ? ' — ' . $b['full_name'] : '') . ' (' . BOOKING_STATUS[$b['status']] . ')';
    $body = '<b>' . time_range($b) . '</b>' . e($title);
    $attrs = ' class="chip chip-' . $b['status'] . '" title="' . e($tip) . '"' . ($style ? ' style="' . $style . '"' : '');
    return $user ? '<a href="booking.php?id=' . $b['id'] . '"' . $attrs . '>' . $body . '</a>' : '<span' . $attrs . '>' . $body . '</span>';
};
page_head('ปฏิทินห้องประชุม', 'index');
?>
<div class="head">
  <div><h1>ปฏิทินห้องประชุม</h1><p><?= $isDay ? thai_date($from, true) : thai_date($from) . ' – ' . thai_date($to->modify('-1 day')) ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <div class="btn-group">
      <a class="btn btn-outline-secondary" href="<?= $link($date->modify('-' . $step), $isDay) ?>" aria-label="ก่อนหน้า"><i class="bi bi-chevron-left"></i></a>
      <a class="btn btn-outline-secondary" href="<?= $link($today, $isDay) ?>">วันนี้</a>
      <a class="btn btn-outline-secondary" href="<?= $link($date->modify('+' . $step), $isDay) ?>" aria-label="ถัดไป"><i class="bi bi-chevron-right"></i></a>
    </div>
    <div class="btn-group">
      <a class="btn btn-outline-secondary<?= $isDay ? '' : ' active' ?>" href="<?= $link($date, false) ?>">สัปดาห์</a>
      <a class="btn btn-outline-secondary<?= $isDay ? ' active' : '' ?>" href="<?= $link($date, true) ?>">วัน</a>
    </div>
    <?php if ($user): ?><a class="btn btn-primary" href="book.php<?= $date >= $today ? '?date=' . $date->format('Y-m-d') : '' ?>">จองห้อง</a><?php endif ?>
  </div>
</div>
<div class="panel flush">
<?php if (!$rooms): ?>
  <div class="empty"><i class="bi bi-door-closed"></i><p>ยังไม่มีห้องประชุมที่เปิดให้จอง</p></div>
<?php elseif ($isDay):
    $minutes = fn(string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
    $open = $minutes(cfg('open_time'));
    $span = $minutes(cfg('close_time')) - $open;
    $pct = fn(float $m) => round($m / $span * 100, 3) . '%'; ?>
  <div class="day" style="--hour:<?= $pct(60) ?>">
    <div class="day-row"><span></span><div class="track hours"><?php for ($m = 0; $m < $span; $m += 60): ?><span style="left:<?= $pct($m) ?>"><?= sprintf('%02d:%02d', intdiv($open + $m, 60), ($open + $m) % 60) ?></span><?php endfor ?></div></div>
    <?php foreach ($rooms as $r): ?>
    <div class="day-row"><strong><?= e($r['name']) ?><span class="sub d-block"><?= $r['capacity'] ?> คน</span></strong>
      <div class="track"><?php foreach ($grid[$r['id']][$from->format('Y-m-d')] ?? [] as $b) {
          $s = max(0, $minutes(substr($b['start_at'], 11, 5)) - $open);
          $f = min($span, $minutes(substr($b['end_at'], 11, 5)) - $open);
          if ($f > $s) { echo $chip($b, 'left:' . $pct($s) . ';width:' . $pct($f - $s)); }
      } ?></div></div>
    <?php endforeach ?>
  </div>
<?php else: ?>
  <table class="table week">
    <thead><tr><th>ห้อง</th><?php for ($d = $from; $d < $to; $d = $d->modify('+1 day')): ?><th class="<?= $d == $today ? 'today' : '' ?>"><?= thai_day($d) ?><br><?= $d->format('j') ?></th><?php endfor ?></tr></thead>
    <tbody><?php foreach ($rooms as $r): ?>
      <tr><th scope="row"><?= e($r['name']) ?><span class="sub d-block"><?= $r['capacity'] ?> คน</span></th>
      <?php for ($d = $from; $d < $to; $d = $d->modify('+1 day')): $day = $d->format('Y-m-d'); ?>
        <td class="<?= $d == $today ? 'today' : '' ?>"><?php foreach ($grid[$r['id']][$day] ?? [] as $b) { echo $chip($b); } ?>
        <?php if ($user && $d >= $today): ?><a class="add" href="book.php?room=<?= $r['id'] ?>&amp;date=<?= $day ?>" aria-label="จอง <?= e($r['name']) ?> <?= thai_date($d) ?>">+</a><?php endif ?></td>
      <?php endfor ?></tr>
    <?php endforeach ?></tbody>
  </table>
<?php endif ?>
</div>
<div class="legend"><span><i class="chip chip-approved"></i>อนุมัติแล้ว</span><span><i class="chip chip-pending"></i>รออนุมัติ</span></div>
<?php page_foot();
