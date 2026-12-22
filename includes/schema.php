<?php
declare(strict_types=1);

/**
 * สร้างตารางที่ยังไม่มีและเพิ่มคอลัมน์ที่ขาด รันซ้ำได้ ไม่ลบหรือแก้ข้อมูลเดิม
 * ใช้ทั้งตอนติดตั้งใหม่ (install.php) และอัปเกรด (scripts/migrate.php)
 * @return string[] สิ่งที่เปลี่ยน
 */
function schema_update(): array
{
    $tables = fn() => q('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
    $before = $tables();
    foreach (['schema.sql', 'vehicle.sql'] as $file) {
        foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/../database/' . $file)))) as $sql) {
            db()->exec($sql);
        }
    }
    $changes = array_map(fn($t) => "สร้างตาราง $t", array_values(array_diff($tables(), $before)));
    if (!q("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'notifications' AND column_name = 'module'")->fetch()) {
        db()->exec("ALTER TABLE notifications ADD COLUMN module ENUM('room','vehicle') NOT NULL DEFAULT 'room' AFTER user_id");
        $changes[] = 'เพิ่มคอลัมน์ notifications.module';
    }
    return $changes;
}
