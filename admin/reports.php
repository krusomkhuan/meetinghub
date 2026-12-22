<?php
require __DIR__ . '/../includes/bootstrap.php';
$admin = require_admin();

$today = new DateTimeImmutable('today');
$fiscal = (int) $today->format('Y') - ((int) $today->format('n') < 10 ? 1 : 0); // ปีงบประมาณเริ่ม 1 ต.ค.
$presets = [
    'เดือนนี้' => [$today->modify('first day of this month'), $today->modify('last day of this month')],
    'เดือนก่อน' => [$today->modify('first day of last month'), $today->modify('last day of last month')],
    'ปีงบประมาณ ' . ($fiscal + 544) => [new DateTimeImmutable("$fiscal-10-01"), new DateTimeImmutable(($fiscal + 1) . '-09-30')],
];
[$from, $to] = $presets['เดือนนี้'];
$from = parse_date(query_param('from')) ?? $from;
$to = parse_date(query_param('to')) ?? $to;
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$rooms = q('SELECT id, name FROM rooms ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$roomId = isset($rooms[(int) query_param('room')]) ? (int) query_param('room') : 0;

// นับตามวันที่ประชุม
$where = 'b.start_at >= ? AND b.start_at < ?' . ($roomId ? ' AND b.room_id = ?' : '');
$params = [$from->format('Y-m-d'), $to->modify('+1 day')->format('Y-m-d'), ...($roomId ? [$roomId] : [])];
$rows = q("SELECT b.*, r.name AS room_name, u.full_name, u.department, TIMESTAMPDIFF(MINUTE, b.start_at, b.end_at) AS minutes
           FROM bookings b JOIN rooms r ON r.id = b.room_id JOIN users u ON u.id = b.user_id
           WHERE $where ORDER BY b.start_at, r.name", $params)->fetchAll();

if (query_param('export') === 'csv') {
    audit('report_export', thai_date($from) . ' – ' . thai_date($to) . ($roomId ? ' ' . $rooms[$roomId] : ''));
    // กันข้อความที่ผู้ใช้กรอกถูก Excel ตีความเป็นสูตร
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="meeting-report_' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // ให้ Excel อ่านภาษาไทยถูก
    $line = fn(array $cells) => fputcsv($out, array_map($safe, $cells), ',', '"', '');
    $line(['วันที่', 'เวลาเริ่ม', 'เวลาสิ้นสุด', 'ชั่วโมง', 'ห้อง', 'หัวข้อ', 'ผู้จอง', 'แผนกหรืองาน', 'ผู้เข้าประชุม', 'สถานะ', 'หมายเหตุ']);
    foreach ($rows as $b) {
        $line([thai_date($b['start_at']), substr($b['start_at'], 11, 5), substr($b['end_at'], 11, 5), round($b['minutes'] / 60, 2), $b['room_name'], $b['title'],
            $b['full_name'], $b['department'], $b['attendees'], BOOKING_STATUS[$b['status']], $b['decision_note']]);
    }
    exit;
}

$approved = array_filter($rows, fn($b) => $b['status'] === 'approved');
$byStatus = array_count_values(array_column($rows, 'status'));
$group = function (callable $key) use ($approved): array {
    $out = [];
    foreach ($approved as $b) {
        $k = $key($b);
        $out[$k] ??= ['count' => 0, 'minutes' => 0, 'people' => 0];
        $out[$k]['count']++;
        $out[$k]['minutes'] += $b['minutes'];
        $out[$k]['people'] += $b['attendees'];
    }
    return $out;
};
$mostUsed = fn($a, $b) => $b['minutes'] <=> $a['minutes'];
$byRoom = $group(fn($b) => $b['room_name']);
$byDepartment = $group(fn($b) => $b['department'] !== '' ? $b['department'] : 'ไม่ระบุแผนก');
uasort($byRoom, $mostUsed);
uasort($byDepartment, $mostUsed);
$byMonth = $group(fn($b) => preg_replace('/^\d+ /', '', thai_date($b['start_at'])));

$hours = fn(int|float $minutes) => rtrim(rtrim(number_format($minutes / 60, 1), '0'), '.');
$totalMinutes = array_sum(array_column($approved, 'minutes'));
$table = function (string $title, string $label, array $data) use ($hours): void {
    $max = max(array_column($data, 'minutes'));
    echo '<h2>' . $title . '</h2><div class="panel flush"><table class="table align-middle report-table"><thead><tr><th>' . $label
        . '</th><th class="text-end">ครั้ง</th><th class="text-end">ผู้เข้าประชุม</th><th class="text-end">ชั่วโมง</th><th class="bar-col" aria-hidden="true"></th></tr></thead><tbody>';
    foreach ($data as $name => $d) {
        echo '<tr title="' . e($name . ': ' . $hours($d['minutes']) . ' ชั่วโมง จาก ' . $d['count'] . ' ครั้ง') . '"><td>' . e($name) . '</td><td class="text-end">' . number_format($d['count'])
            . '</td><td class="text-end">' . number_format($d['people']) . '</td><td class="text-end">' . $hours($d['minutes'])
            . '</td><td class="bar-col" aria-hidden="true"><span class="bar" style="width:' . round($d['minutes'] / $max * 100, 1) . '%"></span></td></tr>';
    }
    echo '</tbody></table></div>';
};
$query = fn(DateTimeImmutable $a, DateTimeImmutable $b, array $extra = []) => '?' . e(http_build_query(
    ['from' => $a->format('Y-m-d'), 'to' => $b->format('Y-m-d')] + ($roomId ? ['room' => $roomId] : []) + $extra));

page_head('รายงานการใช้ห้องประชุม', 'reports', true);
?>
<div class="head">
  <div><div class="print-only"><?= e(cfg('org_name')) ?></div><h1>รายงานการใช้ห้องประชุม</h1>
    <p><?= thai_date($from) ?> – <?= thai_date($to) ?><?= $roomId ? ' เฉพาะ ' . e($rooms[$roomId]) : '' ?></p></div>
  <div class="d-flex gap-2 no-print">
    <a class="btn btn-outline-secondary" href="<?= $query($from, $to, ['export' => 'csv']) ?>"><i class="bi bi-file-earmark-spreadsheet"></i> ส่งออก Excel (CSV)</a>
    <button class="btn btn-primary" type="button" onclick="print()"><i class="bi bi-printer"></i> พิมพ์หรือบันทึก PDF</button>
  </div>
</div>
<form class="panel no-print" method="get">
  <div class="row g-3 align-items-end">
    <div class="col-sm-6 col-xl-3"><label class="form-label" for="from">ตั้งแต่วันที่</label><input class="form-control" type="date" id="from" name="from" value="<?= $from->format('Y-m-d') ?>"></div>
    <div class="col-sm-6 col-xl-3"><label class="form-label" for="to">ถึงวันที่</label><input class="form-control" type="date" id="to" name="to" value="<?= $to->format('Y-m-d') ?>"></div>
    <div class="col-sm-8 col-xl-4"><label class="form-label" for="room">ห้อง</label><select class="form-select" id="room" name="room"><option value="">ทุกห้อง</option>
      <?php foreach ($rooms as $id => $name): ?><option value="<?= $id ?>"<?= $id === $roomId ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select></div>
    <div class="col-sm-4 col-xl-2"><button class="btn btn-primary w-100">แสดงรายงาน</button></div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-3"><?php foreach ($presets as $label => [$a, $b]): ?><a class="btn btn-sm btn-outline-secondary<?= $a == $from && $b == $to ? ' active' : '' ?>" href="<?= $query($a, $b) ?>"><?= $label ?></a><?php endforeach ?></div>
</form>
<?php if (!$rows): ?>
<div class="panel empty"><i class="bi bi-bar-chart"></i><p>ไม่มีการจองในช่วงเวลานี้</p></div>
<?php else: ?>
<div class="stats">
  <div><b><?= number_format(count($approved)) ?></b>การประชุมที่อนุมัติ</div>
  <div><b><?= $hours($totalMinutes) ?></b>ชั่วโมงใช้ห้อง</div>
  <div><b><?= number_format(array_sum(array_column($approved, 'attendees'))) ?></b>ผู้เข้าประชุมรวม</div>
  <div><b><?= number_format(count($rows)) ?></b>คำขอทั้งหมด
    <span class="sub d-block">รอ <?= $byStatus['pending'] ?? 0 ?>, ไม่อนุมัติ <?= $byStatus['rejected'] ?? 0 ?>, ยกเลิก <?= $byStatus['cancelled'] ?? 0 ?></span></div>
</div>
<?php if ($approved) {
    if (count($byMonth) > 1) { $table('แยกตามเดือน', 'เดือน', $byMonth); }
    if (!$roomId) { $table('แยกตามห้อง', 'ห้อง', $byRoom); }
    $table('แยกตามแผนกหรืองาน', 'แผนกหรืองาน', $byDepartment);
    echo '<p class="sub">ตารางสรุปนับเฉพาะรายการที่อนุมัติแล้ว ตามวันที่ประชุม แถบสีแสดงจำนวนชั่วโมงเทียบกับแถวที่มากที่สุด</p>';
} ?>
<h2>รายการจองทั้งหมด</h2>
<div class="panel flush"><table class="table align-middle"><thead><tr><th>วันและเวลา</th><th>หัวข้อ</th><th>ห้อง</th><th>ผู้จอง</th><th class="text-end">คน</th><th>สถานะ</th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr><td class="text-nowrap"><?= thai_date($b['start_at']) ?><div class="sub"><?= time_range($b) ?> น.</div></td><td><a href="../booking.php?id=<?= $b['id'] ?>"><?= e($b['title']) ?></a></td>
  <td><?= e($b['room_name']) ?></td><td><?= e($b['full_name']) ?><div class="sub"><?= e($b['department']) ?></div></td><td class="text-end"><?= $b['attendees'] ?></td><td><?= status_badge($b['status']) ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<p class="print-only">พิมพ์โดย <?= e($admin['full_name']) ?> วันที่ <?= thai_date($today) ?></p>
<?php page_foot();
