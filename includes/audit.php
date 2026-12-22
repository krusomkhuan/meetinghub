<?php
declare(strict_types=1);

const AUDIT_ACTIONS = [
    'login' => 'เข้าสู่ระบบ', 'login_failed' => 'เข้าสู่ระบบไม่สำเร็จ', 'logout' => 'ออกจากระบบ', 'register' => 'สมัครใช้งาน',
    'profile_update' => 'แก้ไขข้อมูลส่วนตัว', 'password_change' => 'เปลี่ยนรหัสผ่าน',
    'booking_create' => 'จองห้อง', 'booking_update' => 'แก้ไขการจอง', 'booking_cancel' => 'ยกเลิกการจอง',
    'booking_approved' => 'อนุมัติการจอง', 'booking_rejected' => 'ไม่อนุมัติการจอง',
    'room_create' => 'เพิ่มห้อง', 'room_update' => 'แก้ไขห้อง',
    'user_create' => 'เพิ่มผู้ใช้', 'user_update' => 'แก้ไขผู้ใช้', 'user_activate' => 'เปิดใช้งานบัญชี',
    'permission_update' => 'กำหนดสิทธิ์รถ',
    'vehicle_request' => 'ขอใช้รถ', 'vehicle_update' => 'แก้ไขคำขอใช้รถ', 'vehicle_cancel' => 'ยกเลิกคำขอใช้รถ',
    'vehicle_assign' => 'จัดรถ', 'vehicle_change' => 'เปลี่ยนรถหรือคนขับ', 'vehicle_approved' => 'อนุมัติคำขอใช้รถ', 'vehicle_rejected' => 'ไม่อนุมัติคำขอใช้รถ',
    'vehicle_returned' => 'ส่งกลับไปจัดรถใหม่', 'vehicle_depart' => 'รถออกเดินทาง', 'vehicle_return' => 'รถกลับและปิดงาน',
    'car_create' => 'เพิ่มรถ', 'car_update' => 'แก้ไขรถ', 'driver_create' => 'เพิ่มพนักงานขับ', 'driver_update' => 'แก้ไขพนักงานขับ', 'vehicle_export' => 'ส่งออกรายงานรถ',
    'report_export' => 'ส่งออกรายงาน',
    'backup_create' => 'สำรองข้อมูล', 'backup_direct' => 'สำรองและดาวน์โหลดทันที', 'backup_download' => 'ดาวน์โหลดไฟล์สำรอง', 'backup_delete' => 'ลบไฟล์สำรอง', 'backup_failed' => 'สำรองข้อมูลไม่สำเร็จ',
];

/** เหตุการณ์ของระบบจองรถ */
function vehicle_audit_actions(): array
{
    return array_filter(AUDIT_ACTIONS, fn($k) => preg_match('/^((vehicle|car|driver)_|permission_update$)/', $k), ARRAY_FILTER_USE_KEY);
}

/** บันทึกเหตุการณ์ เก็บชื่อผู้ทำไว้ด้วยเพื่อให้อ่านได้แม้ชื่อถูกแก้ภายหลัง ห้ามใส่รหัสผ่านใน $detail */
function audit(string $action, string $detail = '', ?array $user = null): void
{
    $user ??= current_user();
    q('INSERT INTO audit_logs (user_id, actor, action, detail, ip) VALUES (?, ?, ?, ?, ?)',
        [$user['id'] ?? null, $user['full_name'] ?? '', $action, mb_substr($detail, 0, 500), $_SERVER['REMOTE_ADDR'] ?? '']);
}

/** สรุปค่าที่เปลี่ยน เช่น "ความจุ: 40 → 50" */
function audit_changes(array $labels, array $old, array $new): string
{
    $out = [];
    foreach ($labels as $key => $label) {
        if ((string) $old[$key] !== (string) $new[$key]) {
            $out[] = $label . ': ' . ($old[$key] === '' ? '-' : $old[$key]) . ' → ' . ($new[$key] === '' ? '-' : $new[$key]);
        }
    }
    return $out ? implode(', ', $out) : 'ไม่มีค่าที่เปลี่ยน';
}
