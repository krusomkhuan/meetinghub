<?php
// สำรองข้อมูลอัตโนมัติ เรียกจาก Task Scheduler: php scripts/backup.php
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/backup.php';

// ถ้าเพิ่งเปิดเครื่อง MySQL อาจยังไม่พร้อม รอได้ไม่เกิน 10 นาที
for ($try = 1; ; $try++) {
    try {
        pdo_connect();
        break;
    } catch (PDOException $ex) {
        if ($try >= 20) {
            fwrite(STDERR, 'Database unavailable: ' . $ex->getMessage() . "\n");
            exit(1);
        }
        sleep(30);
    }
}
$system = ['id' => null, 'full_name' => 'ระบบอัตโนมัติ'];
try {
    $name = backup_create(true);
    audit('backup_create', $name, $system);
    foreach (backup_prune() as $old) {
        audit('backup_delete', $old . ' (เกินจำนวนที่เก็บ)', $system);
    }
    echo $name, "\n";
} catch (Throwable $ex) {
    audit('backup_failed', $ex->getMessage(), $system);
    fwrite(STDERR, $ex->getMessage() . "\n");
    exit(1);
}
