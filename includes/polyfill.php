<?php
declare(strict_types=1);

// ฟังก์ชันของ PHP 8 สำหรับเซิร์ฟเวอร์ที่ใช้ PHP 7.4 (ชื่อและผลลัพธ์เหมือนของจริง)
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
