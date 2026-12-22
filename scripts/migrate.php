<?php
// อัปเกรดฐานข้อมูลที่มีข้อมูลอยู่แล้ว: php scripts/migrate.php --yes
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/schema.php';
echo 'ฐานข้อมูล: ' . cfg('db_name') . "\n";
if (!in_array('--yes', $argv, true)) {
    echo "สำรองข้อมูลก่อน แล้วรันอีกครั้งพร้อม --yes เพื่อยืนยัน\n";
    exit(1);
}
echo implode("\n", schema_update() ?: ['เป็นรุ่นล่าสุดอยู่แล้ว']) . "\n";
