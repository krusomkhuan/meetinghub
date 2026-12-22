<?php
require __DIR__ . '/../includes/bootstrap.php';
$vehicle = app_module() === 'vehicle';
$user = $vehicle ? require_login() : require_admin();
$isAdmin = $user['role'] === 'admin';
if (!$isAdmin) {
    require_permission(...VEHICLE_STAFF);
}
$actions = $vehicle ? vehicle_audit_actions() : AUDIT_ACTIONS;
$action = isset($actions[query_param('action')]) ? query_param('action') : '';
$search = mb_substr(trim(query_param('q')), 0, 100);
$from = parse_date(query_param('from'));
$to = parse_date(query_param('to'));
$page = max(1, min(100000, (int) query_param('page')));
$where = [];
$params = [];
if ($vehicle) {
    $where[] = 'action IN (' . implode(',', array_fill(0, count($actions), '?')) . ')';
    $params = array_keys($actions);
}
if ($action) { $where[] = 'action = ?'; $params[] = $action; }
if ($from) { $where[] = 'created_at >= ?'; $params[] = $from->format('Y-m-d'); }
if ($to) { $where[] = 'created_at < ?'; $params[] = $to->modify('+1 day')->format('Y-m-d'); }
if ($search !== '') {
    $where[] = '(actor LIKE ? OR detail LIKE ?' . ($isAdmin ? ' OR ip LIKE ?' : '') . ')';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    array_push($params, $like, $like, ...($isAdmin ? [$like] : []));
}
$rows = q('SELECT * FROM audit_logs' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 51 OFFSET ' . (($page - 1) * 50), $params)->fetchAll();
$hasMore = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
$fromText = $from ? $from->format('Y-m-d') : '';
$toText = $to ? $to->format('Y-m-d') : '';
$pageUrl = fn(int $p) => '?' . e(http_build_query(array_filter(['action' => $action, 'q' => $search, 'from' => $fromText, 'to' => $toText]) + ['page' => $p]));
page_head('บันทึกการใช้งาน', 'logs', true);
?>
<div class="head"><div><h1>บันทึกการใช้งาน</h1><p>ใครทำอะไรในระบบ<?= $vehicle ? 'จองรถ' : '' ?>เมื่อไร แก้ไขหรือลบจากหน้าเว็บไม่ได้</p></div></div>
<form class="panel" method="get"><div class="row g-3 align-items-end">
  <div class="col-sm-6 col-xl-3"><label class="form-label" for="q">ค้นหาชื่อหรือรายละเอียด</label><input class="form-control" id="q" name="q" value="<?= e($search) ?>"></div>
  <div class="col-sm-6 col-xl-3"><label class="form-label" for="action">เหตุการณ์</label><select class="form-select" id="action" name="action"><option value="">ทั้งหมด</option>
    <?php foreach ($actions as $k => $label): ?><option value="<?= $k ?>"<?= $k === $action ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></div>
  <div class="col-sm-6 col-xl-2"><label class="form-label" for="from">ตั้งแต่วันที่</label><input class="form-control" type="date" id="from" name="from" value="<?= $fromText ?>"></div>
  <div class="col-sm-6 col-xl-2"><label class="form-label" for="to">ถึงวันที่</label><input class="form-control" type="date" id="to" name="to" value="<?= $toText ?>"></div>
  <div class="col-xl-2"><button class="btn btn-primary w-100">ค้นหา</button></div>
</div></form>
<div class="panel flush"><?php if (!$rows): ?><div class="empty"><i class="bi bi-clock-history"></i><p>ไม่พบบันทึก</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>วันและเวลา</th><th>ผู้ใช้</th><th>เหตุการณ์</th><th>รายละเอียด</th><?= $isAdmin ? '<th>IP</th>' : '' ?></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="text-nowrap"><?= thai_date($r['created_at']) ?><div class="sub"><?= substr($r['created_at'], 11) ?> น.</div></td><td><?= $r['actor'] !== '' ? e($r['actor']) : '<span class="sub">ไม่ได้เข้าสู่ระบบ</span>' ?></td>
  <td class="text-nowrap"><?= e(AUDIT_ACTIONS[$r['action']] ?? $r['action']) ?></td><td class="text-break"><?= e($r['detail']) ?></td><?= $isAdmin ? '<td class="sub">' . e($r['ip']) . '</td>' : '' ?></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="<?= $pageUrl($page - 1) ?>">ใหม่กว่า</a><?php endif ?>
<?php if ($hasMore): ?><a class="btn btn-outline-secondary" href="<?= $pageUrl($page + 1) ?>">เก่ากว่า</a><?php endif ?>
<?php page_foot();
