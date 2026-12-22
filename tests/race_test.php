<?php
// หลายคนกดพร้อมกันจริง คนละโปรเซส
require __DIR__ . '/lib.php';
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/schema.php';
schema_update();
require __DIR__ . '/vehicle_fixture.php';

/* ทำพร้อมกันจริงหลายโปรเซส */
$race = function (array $jobs): array {
    $at = sprintf('%.4F', microtime(true) + 0.6);
    $ps = array_map(function ($j) use ($at) { $p = proc_open([PHP_BINARY, __DIR__ . '/race_child.php', $at, ...array_map('strval', $j)], [1 => ['pipe', 'w']], $pipe); return [$p, $pipe[1]]; }, $jobs);
    return array_map(function ($p) { $o = stream_get_contents($p[1]); proc_close($p[0]); return $o; }, $ps);
};
$wins = fn(array $r) => count(array_filter($r, fn($o) => str_starts_with($o, 'OK')));
for ($round = 1; $round <= 5; $round++) {
    $d = 40 + $round * 5;
    $ids = array_map(fn() => $ask(1, $d, '08:00', $d + 1, '18:00')[0], range(1, 4));
    $r = $race(array_map(fn($i) => ['assign', $i % 2 ? 3 : 4, $i, 1, 1 + $i % 2], $ids));
    check("รอบ $round: 4 คำขอแย่งรถคันเดียว ได้คำขอเดียว", $wins($r) === 1, implode(' | ', $r));
    $ids = array_map(fn() => $ask(1, $d + 2, '08:00', $d + 3, '18:00')[0], range(1, 2));
    $r = $race([['assign', 3, $ids[0], 1, 1], ['assign', 4, $ids[1], 2, 1]]);
    check("รอบ $round: คนละคันแย่งคนขับคนเดียว ได้คำขอเดียว", $wins($r) === 1, implode(' | ', $r));
    $id = $status($ids[0]) === 'pending_deputy' ? $ids[0] : $ids[1];
    $r = $race([['approve', 5, $id, 0, 0], ['approve', 5, $id, 0, 0]]);
    check("รอบ $round: กดอนุมัติพร้อมกัน นับครั้งเดียว", $wins($r) === 1 && (int) q("SELECT COUNT(*) FROM vehicle_approvals WHERE booking_id = ? AND step = 'deputy'", [$id])->fetchColumn() === 1, implode(' | ', $r));
}
$overlap = q('SELECT COUNT(*) FROM vehicle_bookings a JOIN vehicle_bookings b ON a.id < b.id AND (a.vehicle_id = b.vehicle_id OR a.driver_id = b.driver_id) AND a.start_at < b.end_at AND a.end_at > b.start_at
    WHERE a.status IN ' . VEHICLE_HOLD_SQL . ' AND b.status IN ' . VEHICLE_HOLD_SQL)->fetchColumn();
check('ไม่มีรายการซ้อนเหลือในฐานข้อมูล', (int) $overlap === 0, (string) $overlap);

finish();
