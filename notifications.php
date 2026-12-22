<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$rows = q('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$user['id']])->fetchAll();
if ($rows) {
    q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id <= ?', [$user['id'], $rows[0]['id']]);
}
page_head('แจ้งเตือน', 'notifications');
?>
<div class="narrow"><div class="head"><h1>แจ้งเตือน</h1></div>
<?php if (!$rows): ?><div class="panel empty"><i class="bi bi-bell"></i><p>ยังไม่มีการแจ้งเตือน</p></div><?php else: ?>
<div class="list-group"><?php foreach ($rows as $n): ?>
  <a class="list-group-item list-group-item-action<?= $n['is_read'] ? '' : ' fw-semibold' ?>" href="<?= e(url($n['link'])) ?>"><span class="module-tag module-<?= $n['module'] ?>"><?= $n['module'] === 'vehicle' ? 'รถ' : 'ห้อง' ?></span> <?= e($n['message']) ?><div class="sub fw-normal"><?= thai_date($n['created_at']) ?> <?= substr($n['created_at'], 11, 5) ?> น.</div></a>
<?php endforeach ?></div><?php endif ?></div>
<?php page_foot();
