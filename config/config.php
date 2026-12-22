<?php
// ค่าตั้งต้นของระบบ ถ้าต้องการค่าต่างไปในแต่ละเครื่อง ให้สร้าง config.local.php ที่ return array ทับค่าเหล่านี้
$config = [
    'app_name'    => 'PT Meeting Hub',
    'app_title'   => 'ระบบจองห้องประชุมออนไลน์',
    'org_name'    => 'วิทยาลัยการอาชีพโพนทอง',
    'base_url'    => '/meetinghub',   // ถ้าติดตั้งที่รากโดเมนให้ใส่ ''

    'db_host'     => '127.0.0.1',
    'db_name'     => 'meetinghub',
    'db_user'     => 'root',
    'db_pass'     => '',

    'open_time'   => '07:00',         // ช่วงเวลาที่จองได้
    'close_time'  => '20:00',
    'slot_minutes' => 30,

    'backup_keep' => 30,              // จำนวนไฟล์สำรองอัตโนมัติที่เก็บไว้ ไฟล์เก่ากว่านี้ลบเอง

    // true = ดูห้องว่างได้โดยไม่ต้องล็อกอิน (ไม่แสดงหัวข้อและชื่อผู้จอง)
    'public_calendar' => false,
];
$local = __DIR__ . '/config.local.php';
return is_file($local) ? array_merge($config, require $local) : $config;
