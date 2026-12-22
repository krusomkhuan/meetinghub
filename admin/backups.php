<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/backup.php';
require_admin();
if (is_post()) {
    csrf_check();
    $name = input('file', 100);
    $path = backup_path($name);
    if (input('action') === 'direct') { // ไม่เก็บไฟล์บนเซิร์ฟเวอร์ ใช้ได้แม้เขียนโฟลเดอร์ backups ไม่ได้
        set_time_limit(300);
        try {
            $file = fopen('php://temp', 'w+b');
            backup_dump($file); // ต้องครบก่อนจึงเริ่มส่ง ผู้ใช้จะไม่ได้ไฟล์ที่ขาดกลางทาง
            $bytes = ftell($file);
            rewind($file);
            $name = backup_name();
            audit('backup_direct', $name);
            session_write_close();
            while (ob_get_level()) {
                ob_end_clean();
            }
            backup_headers($name, $bytes);
            fpassthru($file);
            exit;
        } catch (Throwable $ex) {
            error_log('PT Meeting Hub backup: ' . $ex->getMessage());
            flash('สำรองข้อมูลไม่สำเร็จ ดูสาเหตุใน Error Log ของเซิร์ฟเวอร์', 'danger');
        }
    } elseif (input('action') === 'create') {
        set_time_limit(300);
        try {
            $name = backup_create();
            audit('backup_create', $name);
            flash('สำรองข้อมูลแล้ว ดาวน์โหลดไปเก็บนอกเครื่องนี้ด้วย');
        } catch (Throwable $ex) {
            error_log('PT Meeting Hub backup: ' . $ex->getMessage());
            flash('เก็บไฟล์บนเซิร์ฟเวอร์ไม่สำเร็จ ตรวจพื้นที่ดิสก์และสิทธิ์เขียนโฟลเดอร์ backups หรือกด “สำรองและดาวน์โหลด” แทน', 'danger');
        }
    } elseif (!$path) {
        flash('ไม่พบไฟล์สำรองนี้', 'danger');
    } elseif (input('action') === 'download') {
        audit('backup_download', $name);
        session_write_close();
        while (ob_get_level()) {
            ob_end_clean();
        }
        backup_headers($name, filesize($path));
        readfile($path);
        exit;
    } elseif (input('action') === 'delete') {
        if (unlink($path)) {
            audit('backup_delete', $name);
            flash('ลบไฟล์สำรองแล้ว');
        } else {
            flash('ลบไฟล์ไม่สำเร็จ', 'danger');
        }
    }
    redirect('admin/backups.php');
}
$files = backup_list();
$autoFiles = array_values(array_filter($files, 'backup_is_auto'));
$lastAuto = $autoFiles ? backup_time($autoFiles[0]) : null;
$autoOk = $lastAuto && $lastAuto > new DateTimeImmutable('-48 hours');
$size = fn(int $bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : number_format(max(1, $bytes / 1024)) . ' KB';
page_head('สำรองข้อมูล', 'backups', true);
?>
<div class="head"><div><h1>สำรองข้อมูลทั้ง 2 ระบบ</h1><p>กดครั้งเดียวได้ไฟล์เดียวที่มีข้อมูลครบทั้ง <?= e(cfg('app_name')) ?> และ <?= e(cfg('modules')['vehicle']['app_name']) ?> รวมผู้ใช้ แจ้งเตือน และบันทึกการใช้งาน</p></div>
  <form method="post"><?= csrf_field() ?><button class="btn btn-primary" name="action" value="direct"><i class="bi bi-download"></i> สำรองและดาวน์โหลด</button>
    <button class="btn btn-outline-primary" name="action" value="create"><i class="bi bi-hdd"></i> เก็บไว้บนเซิร์ฟเวอร์</button></form></div>
<div class="alert alert-<?= $autoOk ? 'success' : 'danger' ?>"><?php if ($autoOk): ?>สำรองอัตโนมัติทำงานปกติ ครั้งล่าสุด <?= thai_date($lastAuto) ?> <?= $lastAuto->format('H:i') ?> น. เก็บไว้ <?= (int) cfg('backup_keep') ?> ไฟล์ล่าสุด<?php else: ?><strong>ไม่มีการสำรองอัตโนมัติใน 48 ชั่วโมงที่ผ่านมา</strong><?= $lastAuto ? ' ครั้งล่าสุด ' . thai_date($lastAuto) : '' ?> ตรวจงานตั้งเวลาบนเซิร์ฟเวอร์ (Task Scheduler บน Windows หรือ Cron Jobs บนโฮสต์)<?php endif ?></div>
<div class="alert alert-warning">ไฟล์สำรองมีข้อมูลส่วนบุคคลของผู้ใช้ ให้เก็บในที่ปลอดภัย และควรดาวน์โหลดไว้นอกเครื่องเซิร์ฟเวอร์ด้วย เผื่อเครื่องเสีย</div>
<div class="panel flush"><?php if (!$files): ?><div class="empty"><i class="bi bi-database"></i><p>ยังไม่มีไฟล์สำรองบนเซิร์ฟเวอร์</p></div><?php else: ?>
<table class="table align-middle"><thead><tr><th>วันและเวลาที่สำรอง</th><th>ประเภท</th><th>ไฟล์</th><th>ขนาด</th><th></th></tr></thead><tbody>
<?php foreach ($files as $name): $time = backup_time($name); ?><tr>
  <td class="text-nowrap"><?= thai_date($time) ?><div class="sub"><?= $time->format('H:i:s') ?> น.</div></td><td class="text-nowrap"><?= backup_is_auto($name) ? 'อัตโนมัติ' : 'กดเอง' ?></td><td class="text-break sub"><?= e($name) ?></td><td class="text-nowrap"><?= $size(filesize(BACKUP_DIR . $name)) ?></td>
  <td class="text-nowrap text-end"><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="file" value="<?= e($name) ?>"><button class="btn btn-sm btn-primary" name="action" value="download">ดาวน์โหลด</button>
    <button class="btn btn-sm btn-outline-danger" name="action" value="delete" data-confirm="ลบไฟล์สำรองนี้ถาวรใช่ไหม กู้คืนไม่ได้">ลบ</button></form></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<h2>วิธีกู้คืน</h2>
<div class="panel"><ol class="mb-0"><li>สำรองข้อมูลปัจจุบันก่อน</li><li>เปิด phpMyAdmin แล้วเลือกฐานข้อมูล <code><?= e(cfg('db_name')) ?></code></li><li>ไปที่แท็บ Import เลือกไฟล์ .sql แล้วกดเริ่ม ข้อมูลปัจจุบันของทั้ง 2 ระบบจะถูกแทนที่ด้วยข้อมูลในไฟล์</li></ol></div>
<?php page_foot();
