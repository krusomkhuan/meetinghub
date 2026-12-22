<?php
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_vehicle_admin();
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
$period = thai_date($from) . ' – ' . thai_date($to);
$vehicles = array_map(fn($v) => $v['name'] . ' ' . $v['plate'], q('SELECT id, name, plate FROM vehicles ORDER BY name, plate')->fetchAll(PDO::FETCH_UNIQUE));
$vehicleId = isset($vehicles[(int) query_param('vehicle')]) ? (int) query_param('vehicle') : 0;

// นับตามวันที่ออกเดินทาง ใช้เวลาออกจริงถ้าบันทึกแล้ว รายการข้ามวันหรือข้ามเดือนจึงนับครั้งเดียว
$rows = q(str_replace('SELECT b.*,', 'SELECT b.*, t.odometer_out, t.odometer_in, t.left_at, t.returned_at, t.note AS trip_note, TIMESTAMPDIFF(MINUTE, t.left_at, t.returned_at) AS minutes,', VEHICLE_BOOKING_SELECT)
    . 'LEFT JOIN vehicle_trips t ON t.booking_id = b.id WHERE COALESCE(t.left_at, b.start_at) >= ? AND COALESCE(t.left_at, b.start_at) < ?' . ($vehicleId ? ' AND b.vehicle_id = ?' : '')
    . ' ORDER BY COALESCE(t.left_at, b.start_at), b.id', [$from->format('Y-m-d'), $to->modify('+1 day')->format('Y-m-d'), ...($vehicleId ? [$vehicleId] : [])])->fetchAll();
$km = fn(array $b) => $b['odometer_in'] === null ? null : $b['odometer_in'] - $b['odometer_out'];

if (query_param('export') === 'csv') {
    audit('vehicle_export', $period . ($vehicleId ? ' ' . $vehicles[$vehicleId] : ''));
    // กันข้อความที่ผู้ใช้กรอกถูก Excel ตีความเป็นสูตร
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="vehicle-report_' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // ให้ Excel อ่านภาษาไทยถูก
    $line = fn(array $cells) => fputcsv($out, array_map($safe, $cells), ',', '"', '');
    $when = fn(?string $t) => $t ? thai_date($t) . ' ' . substr($t, 11, 5) : '';
    $line(['เลขที่คำขอ', 'ขอออก', 'ขอกลับ', 'ออกจริง', 'กลับจริง', 'รถ', 'ทะเบียน', 'พนักงานขับ', 'สถานที่', 'ภารกิจ', 'ผู้ขอ', 'แผนกหรืองาน', 'ผู้เดินทาง', 'เลขที่คำสั่ง', 'เลขไมล์ออก', 'เลขไมล์กลับ', 'ระยะทาง (กม.)', 'สถานะ', 'หมายเหตุ']);
    foreach ($rows as $b) {
        $line([$b['id'], $when($b['start_at']), $when($b['end_at']), $when($b['left_at']), $when($b['returned_at']), $b['vehicle_name'], $b['plate'], $b['driver_name'], $b['destination'], $b['mission'], $b['full_name'],
            $b['department'], $b['passengers'], $b['order_no'], $b['odometer_out'], $b['odometer_in'], $km($b), VEHICLE_BOOKING_STATUS[$b['status']], $b['trip_note']]);
    }
    exit;
}

$done = array_filter($rows, fn($b) => $b['status'] === 'completed');
$byStatus = array_count_values(array_column($rows, 'status'));
$group = function (callable $key) use ($done, $km): array {
    $out = [];
    foreach ($done as $b) {
        $k = $key($b);
        $out[$k] ??= ['count' => 0, 'people' => 0, 'minutes' => 0, 'km' => 0];
        $out[$k]['count']++;
        $out[$k]['people'] += $b['passengers'];
        $out[$k]['minutes'] += $b['minutes'];
        $out[$k]['km'] += $km($b);
    }
    return $out;
};
$hours = fn(int|float $minutes) => rtrim(rtrim(number_format($minutes / 60, 1), '0'), '.');
$table = function (string $label, array $data) use ($hours): void {
    if ($label !== 'เดือน') {
        uasort($data, fn($a, $b) => $b['km'] <=> $a['km']);
    }
    $max = max(1, ...array_column($data, 'km'));
    echo '<h2>แยกตาม' . $label . '</h2><div class="panel flush"><table class="table align-middle report-table"><thead><tr><th>' . $label
        . '</th><th class="text-end">เที่ยว</th><th class="text-end">ผู้เดินทาง</th><th class="text-end">ชั่วโมง</th><th class="text-end">กม.</th><th class="bar-col" aria-hidden="true"></th></tr></thead><tbody>';
    foreach ($data as $name => $d) {
        echo '<tr title="' . e($name . ': ' . number_format($d['km']) . ' กม. จาก ' . $d['count'] . ' เที่ยว') . '"><td>' . e($name) . '</td><td class="text-end">' . number_format($d['count']) . '</td><td class="text-end">' . number_format($d['people'])
            . '</td><td class="text-end">' . $hours($d['minutes']) . '</td><td class="text-end">' . number_format($d['km']) . '</td><td class="bar-col" aria-hidden="true"><span class="bar" style="width:' . round($d['km'] / $max * 100, 1) . '%"></span></td></tr>';
    }
    echo '</tbody></table></div>';
};
$query = fn(DateTimeImmutable $a, DateTimeImmutable $b, array $extra = []) => '?' . e(http_build_query(['from' => $a->format('Y-m-d'), 'to' => $b->format('Y-m-d')] + ($vehicleId ? ['vehicle' => $vehicleId] : []) + $extra));
page_head('รายงานการใช้รถ', 'reports', true);
?>
<div class="head">
  <div><div class="print-only"><?= e(cfg('org_name')) ?></div><h1>รายงานการใช้รถ</h1><p><?= $period ?><?= $vehicleId ? ' เฉพาะ ' . e($vehicles[$vehicleId]) : '' ?></p></div>
  <div class="d-flex flex-wrap gap-2 no-print">
    <a class="btn btn-outline-secondary" href="<?= $query($from, $to, ['export' => 'csv']) ?>"><i class="bi bi-file-earmark-spreadsheet"></i> ส่งออก Excel (CSV)</a>
    <button class="btn btn-primary" type="button" onclick="print()"><i class="bi bi-printer"></i> พิมพ์หรือบันทึก PDF</button>
  </div>
</div>
<form class="panel no-print" method="get"><div class="row g-3 align-items-end">
  <div class="col-sm-6 col-xl-3"><label class="form-label" for="from">ตั้งแต่วันที่</label><input class="form-control" type="date" id="from" name="from" value="<?= $from->format('Y-m-d') ?>"></div>
  <div class="col-sm-6 col-xl-3"><label class="form-label" for="to">ถึงวันที่</label><input class="form-control" type="date" id="to" name="to" value="<?= $to->format('Y-m-d') ?>"></div>
  <div class="col-sm-8 col-xl-4"><label class="form-label" for="vehicle">รถ</label><select class="form-select" id="vehicle" name="vehicle"><option value="">ทุกคัน</option><?php foreach ($vehicles as $vid => $label): ?><option value="<?= $vid ?>"<?= $vid === $vehicleId ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
  <div class="col-sm-4 col-xl-2"><button class="btn btn-primary w-100">แสดงรายงาน</button></div></div>
  <div class="d-flex flex-wrap gap-2 mt-3"><?php foreach ($presets as $label => [$a, $b]): ?><a class="btn btn-sm btn-outline-secondary<?= $a == $from && $b == $to ? ' active' : '' ?>" href="<?= $query($a, $b) ?>"><?= $label ?></a><?php endforeach ?></div>
</form>
<?php if (!$rows): ?>
<div class="panel empty"><i class="bi bi-bar-chart"></i><p>ไม่มีรายการใช้รถในช่วงเวลานี้</p></div>
<?php else: ?>
<div class="stats">
  <div><b><?= number_format(count($done)) ?></b>เที่ยวที่ปิดงานแล้ว</div>
  <div><b><?= number_format(array_sum(array_map($km, $done))) ?></b>กิโลเมตร</div>
  <div><b><?= number_format(array_sum(array_column($done, 'passengers'))) ?></b>ผู้เดินทางรวม</div>
  <div><b><?= number_format(count($rows)) ?></b>คำขอทั้งหมด<span class="sub d-block">ไม่อนุมัติ <?= $byStatus['rejected'] ?? 0 ?>, ยกเลิก <?= $byStatus['cancelled'] ?? 0 ?></span></div>
</div>
<?php if ($done) {
    $byMonth = $group(fn($b) => preg_replace('/^\d+ /', '', thai_date($b['left_at'])));
    if (count($byMonth) > 1) { $table('เดือน', $byMonth); }
    if (!$vehicleId) { $table('รถ', $group(fn($b) => $b['vehicle_name'] . ' ' . $b['plate'])); }
    $table('พนักงานขับ', $group(fn($b) => $b['driver_name']));
    $table('แผนกหรืองาน', $group(fn($b) => $b['department'] !== '' ? $b['department'] : 'ไม่ระบุแผนก'));
    echo '<p class="sub">ตารางสรุปนับเฉพาะเที่ยวที่ปิดงานแล้ว ตามวันที่ออกเดินทาง แถบสีแสดงระยะทางเทียบกับแถวที่มากที่สุด</p>';
} ?>
<h2>รายการทั้งหมด</h2>
<div class="panel flush"><table class="table align-middle"><thead><tr><th>วันและเวลา</th><th>สถานที่</th><th>ผู้ขอ</th><th>รถและคนขับ</th><th class="text-end">กม.</th><th>สถานะ</th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr><td><?= datetime_range($b['returned_at'] ? ['start_at' => $b['left_at'], 'end_at' => $b['returned_at']] : $b) ?></td><td><a href="../../vehicle/view.php?id=<?= $b['id'] ?>"><?= e($b['destination']) ?></a></td><td><?= e($b['full_name']) ?><div class="sub"><?= e($b['department']) ?></div></td>
  <td><?= $b['vehicle_id'] ? e($b['vehicle_name'] . ' ' . $b['plate']) . '<div class="sub">' . e($b['driver_name']) . '</div>' : '–' ?></td><td class="text-end"><?= $km($b) === null ? '–' : number_format($km($b)) ?></td><td><?= vehicle_badge($b['status']) ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<p class="print-only">พิมพ์โดย <?= e($user['full_name']) ?> วันที่ <?= thai_date('today') ?></p>
<?php page_foot();
