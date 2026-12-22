<?php
declare(strict_types=1);

const BACKUP_DIR = __DIR__ . '/../backups/';

/** คืนพาธของไฟล์สำรอง หรือ null ถ้าชื่อไม่ใช่รูปแบบของระบบ (กันการอ้างไฟล์นอกโฟลเดอร์) */
function backup_path(string $name): ?string
{
    return preg_match('/^meetinghub_(auto_)?\d{8}-\d{6}_[0-9a-f]{8}\.sql$/D', $name) && is_file(BACKUP_DIR . $name) ? BACKUP_DIR . $name : null;
}

function backup_list(): array
{
    $files = array_filter(array_map('basename', glob(BACKUP_DIR . '*.sql') ?: []), 'backup_path');
    usort($files, fn($a, $b) => backup_time($b) <=> backup_time($a));
    return $files;
}

function backup_is_auto(string $name): bool
{
    return str_starts_with($name, 'meetinghub_auto_');
}

function backup_time(string $name): DateTimeImmutable
{
    preg_match('/\d{8}-\d{6}/', $name, $m);
    return DateTimeImmutable::createFromFormat('Ymd-His', $m[0]);
}

/** ลบไฟล์อัตโนมัติที่เก่ากว่าจำนวนที่เก็บ ไม่แตะไฟล์ที่ผู้ดูแลกดสำรองเอง */
function backup_prune(): array
{
    $old = array_slice(array_values(array_filter(backup_list(), 'backup_is_auto')), max(1, (int) cfg('backup_keep')));
    return array_filter($old, fn($name) => unlink(BACKUP_DIR . $name));
}

function backup_name(bool $auto = false): string
{
    return 'meetinghub_' . ($auto ? 'auto_' : '') . date('Ymd-His') . '_' . bin2hex(random_bytes(4)) . '.sql';
}

/** สร้างไฟล์สำรองทั้งฐานข้อมูลเก็บใน backups/ แล้วคืนชื่อไฟล์ */
function backup_create(bool $auto = false): string
{
    $name = backup_name($auto);
    $temp = BACKUP_DIR . $name . '.tmp';
    $file = @fopen($temp, 'xb');
    if (!$file) {
        throw new RuntimeException('Cannot write to backups/');
    }
    try {
        backup_dump($file);
        if (!fclose($file) || !rename($temp, BACKUP_DIR . $name)) {
            throw new RuntimeException('Backup could not be finalised');
        }
    } catch (Throwable $ex) {
        if (is_resource($file)) {
            fclose($file);
        }
        @unlink($temp);
        throw $ex;
    }
    return $name;
}

/**
 * เขียนข้อมูลทุกตารางลงไฟล์ที่เปิดไว้
 * @param resource $file
 */
function backup_dump($file): void
{
    $write = function (string $text) use ($file): void {
        if (fwrite($file, $text) !== strlen($text)) {
            throw new RuntimeException('Backup write failed');
        }
    };
    $pdo = pdo_connect(); // แยกการเชื่อมต่อ เพื่ออ่านทุกตารางจากช่วงเวลาเดียวกัน
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    $write('-- ' . cfg('app_name') . ' backup ' . date('Y-m-d H:i:s') . "\nSET NAMES utf8mb4;\nSET time_zone = '+07:00';\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS = 0;\n");
    // อ่านรายชื่อตารางจากฐานข้อมูลจริง เพื่อไม่ให้ตารางที่เพิ่มภายหลังตกหล่น
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
        $write("\nDROP TABLE IF EXISTS `$table`;\n$create;\n");
        foreach ($pdo->query("SELECT * FROM `$table`") as $row) {
            $values = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row);
            $write("INSERT INTO `$table` (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', $values) . ");\n");
        }
    }
    $write("\nSET FOREIGN_KEY_CHECKS = 1;\n-- end of backup\n");
    $pdo->exec('COMMIT');
}

function backup_headers(string $name, int $bytes): void
{
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . $bytes);
    header('Cache-Control: no-store');
}
