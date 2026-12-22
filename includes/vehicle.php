<?php
declare(strict_types=1);

// กฎการจองรถส่วนกลางทั้งหมด
// ลำดับ: งานพัสดุหรือหัวหน้ายานพาหนะจัดรถ → รองผู้อำนวยการ → ผู้อำนวยการ → ออกเดินทาง → ปิดงาน

const VEHICLE_BOOKING_STATUS = [
    'pending_assign'   => 'รอจัดรถ',
    'pending_deputy'   => 'รอรองผู้อำนวยการ',
    'pending_director' => 'รอผู้อำนวยการ',
    'approved'         => 'อนุมัติแล้ว',
    'in_use'           => 'กำลังเดินทาง',
    'completed'        => 'ปิดงานแล้ว',
    'rejected'         => 'ไม่อนุมัติ',
    'cancelled'        => 'ยกเลิกแล้ว',
];
const VEHICLE_STATUS = ['available' => 'พร้อมใช้', 'repair' => 'ส่งซ่อม', 'retired' => 'เลิกใช้'];
const VEHICLE_PERMISSIONS = [
    'vehicle_head'     => 'หัวหน้ายานพาหนะ',
    'vehicle_supply'   => 'เจ้าหน้าที่งานพัสดุ',
    'vehicle_deputy'   => 'รองผู้อำนวยการ (เห็นชอบ)',
    'vehicle_director' => 'ผู้อำนวยการ (อนุมัติ)',
    'vehicle_driver'   => 'พนักงานขับรถ',
];
const VEHICLE_STAFF = ['vehicle_head', 'vehicle_supply'];                                   // จัดรถและดูแลรถได้
const VEHICLE_BACKOFFICE = [...VEHICLE_STAFF, 'vehicle_deputy', 'vehicle_director'];        // เข้าหลังบ้านรถได้
const VEHICLE_STEPS = [ // สถานะ => [ขั้น, สิทธิ์, สถานะถัดไป]
    'pending_deputy'   => ['deputy', 'vehicle_deputy', 'pending_director'],
    'pending_director' => ['director', 'vehicle_director', 'approved'],
];
const VEHICLE_STEP_LABEL = ['assign' => 'จัดรถ', 'deputy' => 'รองผู้อำนวยการ', 'director' => 'ผู้อำนวยการ', 'change' => 'เปลี่ยนรถหรือคนขับ'];
const VEHICLE_DECISION_LABEL = ['approved' => 'ผ่าน', 'rejected' => 'ไม่อนุมัติ', 'returned' => 'ส่งกลับไปจัดรถใหม่', 'changed' => 'เปลี่ยนแล้ว'];
const VEHICLE_HOLD_SQL = "('pending_deputy','pending_director','approved','in_use')";       // สถานะที่กันเวลารถและคนขับ

/** ข้อผิดพลาดที่แสดงให้ผู้ใช้เห็นได้ */
class VehicleRuleError extends RuntimeException
{
}

/* ---------- สิทธิ์ ---------- */

function user_permissions(int $userId): array
{
    static $cache = [];
    return $cache[$userId] ??= q('SELECT permission FROM user_permissions WHERE user_id = ?', [$userId])->fetchAll(PDO::FETCH_COLUMN);
}

function has_permission(array $user, string ...$any): bool
{
    return (bool) array_intersect($any, user_permissions((int) $user['id']));
}

function require_permission(string ...$any): array
{
    $user = require_login();
    if (!has_permission($user, ...$any)) {
        abort(403, 'คุณยังไม่ได้รับสิทธิ์ใช้หน้านี้ ผู้ดูแลระบบกำหนดสิทธิ์ได้ที่เมนูผู้ใช้');
    }
    return $user;
}

function notify_permission(array $permissions, string $message, string $link, int $exceptId = 0): void
{
    $in = implode(',', array_fill(0, count($permissions), '?'));
    $ids = q("SELECT DISTINCT p.user_id FROM user_permissions p JOIN users u ON u.id = p.user_id
              WHERE u.status = 'active' AND p.permission IN ($in) AND p.user_id <> ?", [...$permissions, $exceptId])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        notify((int) $id, $message, $link, 'vehicle');
    }
}

/** เงื่อนไข SQL ของคำขอที่รอผู้ใช้คนนี้ดำเนินการ */
function vehicle_todo_sql(array $user): string
{
    $status = array_filter([
        has_permission($user, ...VEHICLE_STAFF) ? "'pending_assign'" : '',
        has_permission($user, 'vehicle_deputy') ? "'pending_deputy'" : '',
        has_permission($user, 'vehicle_director') ? "'pending_director'" : '',
    ]);
    return $status ? 'b.status IN (' . implode(',', $status) . ') AND b.start_at > NOW()' : '0';
}

function vehicle_todo_count(array $user): int
{
    return (int) q('SELECT COUNT(*) FROM vehicle_bookings b WHERE ' . vehicle_todo_sql($user))->fetchColumn();
}

/* ---------- อ่านข้อมูลและแสดงผล ---------- */

function vehicle_badge(string $status): string
{
    $style = ['pending_assign' => 'pending', 'pending_deputy' => 'pending', 'pending_director' => 'pending', 'approved' => 'approved',
              'in_use' => 'active', 'completed' => 'cancelled', 'rejected' => 'rejected', 'cancelled' => 'cancelled'][$status];
    return '<span class="status status-' . $style . '">' . VEHICLE_BOOKING_STATUS[$status] . '</span>';
}

/** ช่วงวันเวลา รองรับการเดินทางข้ามวัน */
function datetime_range(array $b): string
{
    $sameDay = substr($b['start_at'], 0, 10) === substr($b['end_at'], 0, 10);
    return thai_date($b['start_at']) . ' ' . substr($b['start_at'], 11, 5) . ' – ' . ($sameDay ? '' : thai_date($b['end_at']) . ' ') . substr($b['end_at'], 11, 5) . ' น.';
}

function vehicle_label(array $b): string
{
    return '#' . $b['id'] . ' ' . $b['destination'] . ' (' . datetime_range($b) . ')';
}

const VEHICLE_BOOKING_SELECT = 'SELECT b.*, u.full_name, u.department, u.phone, v.name AS vehicle_name, v.plate, p.name AS preferred_name, p.plate AS preferred_plate,
    du.full_name AS driver_name, du.phone AS driver_phone, d.user_id AS driver_user_id
    FROM vehicle_bookings b JOIN users u ON u.id = b.user_id LEFT JOIN vehicles v ON v.id = b.vehicle_id LEFT JOIN vehicles p ON p.id = b.preferred_vehicle_id
    LEFT JOIN drivers d ON d.id = b.driver_id LEFT JOIN users du ON du.id = d.user_id ';

function find_vehicle_booking(int $id): ?array
{
    return q(VEHICLE_BOOKING_SELECT . 'WHERE b.id = ?', [$id])->fetch() ?: null;
}

/** พนักงานขับที่ใช้งานได้: เปิดใช้อยู่ บัญชีใช้งานได้ และยังมีสิทธิ์พนักงานขับ */
const DRIVER_READY_SQL = "d.is_active = 1 AND u.status = 'active' AND EXISTS (SELECT 1 FROM user_permissions x WHERE x.user_id = d.user_id AND x.permission = 'vehicle_driver')";

function parse_datetime(string $date, string $time): ?string
{
    return parse_date($date) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) ? "$date $time:00" : null;
}

/* ---------- กฎการจอง ---------- */

/**
 * ทำงานใน transaction และแปลงข้อผิดพลาดตามกฎเป็นข้อความ ลองใหม่เมื่อฐานข้อมูลแจ้ง deadlock
 * @return array{0: mixed, 1: ?string}
 */
function vehicle_transaction(callable $work): array
{
    for ($try = 1; ; $try++) {
        db()->beginTransaction();
        try {
            $result = $work();
            db()->commit();
            return [$result, null];
        } catch (Throwable $ex) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            if ($ex instanceof VehicleRuleError) {
                return [null, $ex->getMessage()];
            }
            if (!($ex instanceof PDOException && in_array($ex->errorInfo[1] ?? 0, [1205, 1213], true) && $try < 4)) {
                throw $ex;
            }
            usleep(random_int(20000, 80000));
        }
    }
}

// ทุกฟังก์ชันล็อกตามลำดับเดียวกัน: คำขอ → รถ → พนักงานขับ
function lock_vehicle_booking(int $id): array
{
    return q('SELECT * FROM vehicle_bookings WHERE id = ? FOR UPDATE', [$id])->fetch() ?: throw new VehicleRuleError('ไม่พบคำขอนี้');
}

/** ล็อกรถแล้วตรวจว่าใช้ได้ ที่นั่งพอ และไม่ซ้อนเวลา */
function lock_free_vehicle(int $vehicleId, array $b): array
{
    $v = q('SELECT * FROM vehicles WHERE id = ? FOR UPDATE', [$vehicleId])->fetch();
    if (!$v) {
        throw new VehicleRuleError('กรุณาเลือกรถ');
    }
    if ($v['status'] !== 'available') {
        throw new VehicleRuleError($v['name'] . ' ' . $v['plate'] . ' ' . VEHICLE_STATUS[$v['status']] . 'อยู่ จึงใช้ไม่ได้');
    }
    if ($b['passengers'] > $v['seats']) {
        throw new VehicleRuleError($v['name'] . ' นั่งได้ ' . $v['seats'] . ' คน (ไม่รวมคนขับ) กรุณาเลือกคันที่ใหญ่กว่า');
    }
    if ($clash = vehicle_clash('vehicle_id', $vehicleId, $b)) {
        throw new VehicleRuleError($v['name'] . ' ' . $v['plate'] . ' มีการใช้งานแล้วช่วง ' . datetime_range($clash));
    }
    return $v;
}

function lock_free_driver(int $driverId, array $b): array
{
    $d = q('SELECT d.*, u.full_name FROM drivers d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND ' . DRIVER_READY_SQL . ' FOR UPDATE', [$driverId])->fetch();
    if (!$d) {
        throw new VehicleRuleError('กรุณาเลือกพนักงานขับที่พร้อมปฏิบัติงาน');
    }
    if ($d['license_expires'] !== null && $d['license_expires'] < substr($b['end_at'], 0, 10)) {
        throw new VehicleRuleError('ใบขับขี่ของ ' . $d['full_name'] . ' หมดอายุก่อนสิ้นสุดการเดินทาง');
    }
    if ($clash = vehicle_clash('driver_id', $driverId, $b)) {
        throw new VehicleRuleError($d['full_name'] . ' มีงานขับแล้วช่วง ' . datetime_range($clash));
    }
    return $d;
}

/** @param 'vehicle_id'|'driver_id' $column */
function vehicle_clash(string $column, int $value, array $b): ?array
{
    return q("SELECT id, start_at, end_at FROM vehicle_bookings WHERE $column = ? AND id <> ? AND status IN " . VEHICLE_HOLD_SQL . '
              AND start_at < ? AND end_at > ? ORDER BY start_at LIMIT 1 FOR UPDATE', [$value, $b['id'] ?? 0, $b['end_at'], $b['start_at']])->fetch() ?: null;
}

function log_vehicle_step(int $bookingId, string $step, string $decision, array $user, ?int $vehicleId, ?int $driverId, string $note): void
{
    q('INSERT INTO vehicle_approvals (booking_id, step, decision, user_id, vehicle_id, driver_id, note) VALUES (?,?,?,?,?,?,?)',
        [$bookingId, $step, $decision, $user['id'], $vehicleId, $driverId, $note]);
}

/** ยื่นคำขอใหม่ หรือแก้คำขอที่ยังรอจัดรถ การระบุคันเป็นเพียงความต้องการ ยังไม่กันเวลา */
function save_vehicle_request(array $user, array $f, int $id = 0): array
{
    return vehicle_transaction(function () use ($user, $f, $id) {
        if ($f['destination'] === '' || $f['mission'] === '') {
            throw new VehicleRuleError('กรุณากรอกสถานที่และภารกิจ');
        }
        $start = parse_datetime($f['start_date'], $f['start_time']);
        $end = parse_datetime($f['end_date'], $f['end_time']);
        if (!$start || !$end) {
            throw new VehicleRuleError('กรุณาเลือกวันและเวลาให้ถูกต้อง');
        }
        if ($start >= $end) {
            throw new VehicleRuleError('เวลากลับต้องอยู่หลังเวลาออกเดินทาง');
        }
        if ($start <= date('Y-m-d H:i:s')) {
            throw new VehicleRuleError('เลือกเวลาออกเดินทางที่ผ่านมาแล้วไม่ได้');
        }
        if (strtotime($end) - strtotime($start) > 31 * 86400) {
            throw new VehicleRuleError('ขอใช้รถต่อเนื่องได้ไม่เกิน 31 วัน');
        }
        if ($f['passengers'] < 1) {
            throw new VehicleRuleError('กรุณากรอกจำนวนผู้เดินทาง');
        }
        if ($id) {
            $old = lock_vehicle_booking($id);
            if ((int) $old['user_id'] !== (int) $user['id'] || $old['status'] !== 'pending_assign') {
                throw new VehicleRuleError('คำขอนี้แก้ไขไม่ได้แล้ว หากต้องการเปลี่ยน ให้ยกเลิกแล้วขอใหม่');
            }
        }
        $row = ['id' => $id, 'destination' => $f['destination'], 'passengers' => $f['passengers'], 'start_at' => $start, 'end_at' => $end];
        $preferred = $f['vehicle_id'] ?: null;
        if ($preferred) {
            lock_free_vehicle($preferred, $row);
        } elseif ($f['passengers'] > (int) q("SELECT COALESCE(MAX(seats), 0) FROM vehicles WHERE status = 'available'")->fetchColumn()) {
            throw new VehicleRuleError('ไม่มีรถที่พร้อมใช้และนั่งได้ ' . $f['passengers'] . ' คน กรุณาแยกเป็นหลายคำขอ');
        }
        $values = [$f['destination'], $f['mission'], $f['passengers'], $f['order_no'], $start, $end, $f['note'], $preferred];
        if ($id) {
            q('UPDATE vehicle_bookings SET destination=?, mission=?, passengers=?, order_no=?, start_at=?, end_at=?, note=?, preferred_vehicle_id=? WHERE id=?', [...$values, $id]);
        } else {
            q('INSERT INTO vehicle_bookings (destination, mission, passengers, order_no, start_at, end_at, note, preferred_vehicle_id, user_id) VALUES (?,?,?,?,?,?,?,?,?)', [...$values, $user['id']]);
            $row['id'] = (int) db()->lastInsertId();
            notify_permission(VEHICLE_STAFF, 'คำขอใช้รถใหม่ รอจัดรถ: ' . vehicle_label($row), 'vehicle/view.php?id=' . $row['id']);
        }
        audit($id ? 'vehicle_update' : 'vehicle_request', vehicle_label($row), $user);
        return $row['id'];
    });
}

/** จัดรถและคนขับครั้งแรก หรือเปลี่ยนภายหลังโดยไม่ต้องเริ่มอนุมัติใหม่ */
function assign_vehicle(array $user, int $id, int $vehicleId, int $driverId, string $note = ''): array
{
    return vehicle_transaction(function () use ($user, $id, $vehicleId, $driverId, $note) {
        if (!has_permission($user, ...VEHICLE_STAFF)) {
            throw new VehicleRuleError('เฉพาะหัวหน้ายานพาหนะหรือเจ้าหน้าที่งานพัสดุจัดรถได้');
        }
        $b = lock_vehicle_booking($id);
        $first = $b['status'] === 'pending_assign';
        if (!$first && !in_array($b['status'], ['pending_deputy', 'pending_director', 'approved'], true)) {
            throw new VehicleRuleError('คำขอนี้เปลี่ยนรถไม่ได้แล้ว');
        }
        if (($first ? $b['start_at'] : $b['end_at']) <= date('Y-m-d H:i:s')) {
            throw new VehicleRuleError('เลยเวลาเดินทางของคำขอนี้แล้ว');
        }
        if (!$first && (int) $b['vehicle_id'] === $vehicleId && (int) $b['driver_id'] === $driverId) {
            throw new VehicleRuleError('รถและคนขับเหมือนเดิม');
        }
        $v = lock_free_vehicle($vehicleId, $b);
        $d = lock_free_driver($driverId, $b);
        q('UPDATE vehicle_bookings SET vehicle_id = ?, driver_id = ?, status = ? WHERE id = ?', [$vehicleId, $driverId, $first ? 'pending_deputy' : $b['status'], $id]);
        log_vehicle_step($id, $first ? 'assign' : 'change', $first ? 'approved' : 'changed', $user, $vehicleId, $driverId, $note);
        $text = vehicle_label($b) . ' ' . $v['name'] . ' ' . $v['plate'] . ' คนขับ ' . $d['full_name'];
        $link = 'vehicle/view.php?id=' . $id;
        audit($first ? 'vehicle_assign' : 'vehicle_change', $text . ($note !== '' ? ' หมายเหตุ: ' . $note : ''), $user);
        if ($first) {
            notify_permission(['vehicle_deputy'], 'คำขอใช้รถรอเห็นชอบ: ' . $text, $link);
        } else {
            // แจ้งผู้ขอ ผู้ที่อนุมัติไปแล้ว และคนขับทั้งเดิมและใหม่
            $ids = q("SELECT user_id FROM vehicle_approvals WHERE booking_id = ? AND step IN ('deputy','director') AND decision = 'approved'
                      UNION SELECT user_id FROM drivers WHERE id IN (?, ?)", [$id, $b['driver_id'], $driverId])->fetchAll(PDO::FETCH_COLUMN);
            foreach (array_unique([(int) $b['user_id'], ...array_map('intval', $ids)]) as $uid) {
                notify($uid, 'เปลี่ยนรถหรือคนขับ: ' . $text, $link, 'vehicle');
            }
        }
        return $id;
    });
}

/**
 * ตัดสินคำขอตามขั้นปัจจุบัน ถ้ารถหรือคนขับใช้ไม่ได้แล้วตอนอนุมัติ จะส่งกลับไปจัดรถใหม่
 * @return array{0: ?string, 1: ?string} [สถานะใหม่, ข้อความผิดพลาด]
 */
function decide_vehicle(array $user, int $id, bool $approve, string $note = ''): array
{
    return vehicle_transaction(function () use ($user, $id, $approve, $note) {
        $b = lock_vehicle_booking($id);
        $link = 'vehicle/view.php?id=' . $id;
        if ($b['status'] === 'pending_assign') {
            [$step, $allowed, $next] = ['assign', VEHICLE_STAFF, ''];
            if ($approve) {
                throw new VehicleRuleError('ต้องจัดรถและคนขับก่อน');
            }
        } elseif (isset(VEHICLE_STEPS[$b['status']])) {
            [$step, $permission, $next] = VEHICLE_STEPS[$b['status']];
            $allowed = [$permission];
        } else {
            throw new VehicleRuleError('คำขอนี้มีการเปลี่ยนสถานะไปแล้ว');
        }
        if (!has_permission($user, ...$allowed)) {
            throw new VehicleRuleError('คุณไม่มีสิทธิ์พิจารณาขั้นนี้');
        }
        if ((int) $b['user_id'] === (int) $user['id']) {
            throw new VehicleRuleError('พิจารณาคำขอของตัวเองไม่ได้ ต้องให้ผู้มีสิทธิ์คนอื่นพิจารณา');
        }
        $label = vehicle_label($b);
        if (!$approve) {
            if ($note === '') {
                throw new VehicleRuleError('กรุณาระบุเหตุผลที่ไม่อนุมัติ');
            }
            q("UPDATE vehicle_bookings SET status = 'rejected' WHERE id = ?", [$id]);
            log_vehicle_step($id, $step, 'rejected', $user, $b['vehicle_id'], $b['driver_id'], $note);
            audit('vehicle_rejected', $label . ' หมายเหตุ: ' . $note, $user);
            notify((int) $b['user_id'], 'ไม่อนุมัติคำขอใช้รถ: ' . $label . ' — ' . $note, $link, 'vehicle');
            return 'rejected';
        }
        if ($b['start_at'] <= date('Y-m-d H:i:s')) {
            throw new VehicleRuleError('เลยเวลาออกเดินทางแล้ว อนุมัติไม่ได้');
        }
        try {
            lock_free_vehicle((int) $b['vehicle_id'], $b);
            $driver = lock_free_driver((int) $b['driver_id'], $b);
        } catch (VehicleRuleError $problem) {
            q("UPDATE vehicle_bookings SET status = 'pending_assign', vehicle_id = NULL, driver_id = NULL WHERE id = ?", [$id]);
            log_vehicle_step($id, $step, 'returned', $user, $b['vehicle_id'], $b['driver_id'], $problem->getMessage());
            audit('vehicle_returned', $label . ' ' . $problem->getMessage(), $user);
            notify_permission(VEHICLE_STAFF, 'ต้องจัดรถใหม่: ' . $label . ' — ' . $problem->getMessage(), $link);
            return 'pending_assign';
        }
        q('UPDATE vehicle_bookings SET status = ? WHERE id = ?', [$next, $id]);
        log_vehicle_step($id, $step, 'approved', $user, $b['vehicle_id'], $b['driver_id'], $note);
        audit('vehicle_approved', $label . ' ขั้น' . VEHICLE_STEP_LABEL[$step] . ($note !== '' ? ' หมายเหตุ: ' . $note : ''), $user);
        if ($next === 'approved') {
            notify((int) $b['user_id'], 'อนุมัติคำขอใช้รถแล้ว: ' . $label, $link, 'vehicle');
            if ((int) $driver['user_id'] !== (int) $b['user_id']) {
                notify((int) $driver['user_id'], 'งานขับรถใหม่: ' . $label, $link, 'vehicle');
            }
            notify_permission(VEHICLE_STAFF, 'อนุมัติแล้ว เตรียมรถ: ' . $label, $link, (int) $user['id']);
        } else {
            notify_permission(['vehicle_director'], 'คำขอใช้รถรออนุมัติ: ' . $label, $link);
        }
        return $next;
    });
}

function can_cancel_vehicle(array $b, array $user): bool
{
    $open = in_array($b['status'], ['pending_assign', 'pending_deputy', 'pending_director', 'approved'], true);
    // งานพัสดุยกเลิกรายการที่เลยเวลาแต่ไม่ได้ออกเดินทางได้ ผู้ขอยกเลิกได้ก่อนถึงเวลา
    return $open && (has_permission($user, ...VEHICLE_STAFF) || ((int) $b['user_id'] === (int) $user['id'] && $b['start_at'] > date('Y-m-d H:i:s')));
}

function cancel_vehicle_booking(array $user, int $id): array
{
    return vehicle_transaction(function () use ($user, $id) {
        $b = lock_vehicle_booking($id);
        if (!can_cancel_vehicle($b, $user)) {
            throw new VehicleRuleError('คำขอนี้ยกเลิกไม่ได้');
        }
        q("UPDATE vehicle_bookings SET status = 'cancelled' WHERE id = ?", [$id]);
        audit('vehicle_cancel', vehicle_label($b), $user);
        $text = 'ยกเลิกคำขอใช้รถ: ' . vehicle_label($b);
        $link = 'vehicle/view.php?id=' . $id;
        $driver = $b['driver_id'] ? (int) q('SELECT user_id FROM drivers WHERE id = ?', [$b['driver_id']])->fetchColumn() : 0;
        foreach (array_unique([(int) $b['user_id'], $driver]) as $uid) {
            if ($uid && $uid !== (int) $user['id'] && ($uid !== $driver || $uid === (int) $b['user_id'] || $b['status'] === 'approved')) {
                notify($uid, $text, $link, 'vehicle');
            }
        }
        if ((int) $b['user_id'] === (int) $user['id']) {
            notify_permission(VEHICLE_STAFF, $text, $link, (int) $user['id']);
        }
        return $id;
    });
}

/* ---------- บันทึกการเดินทาง ---------- */

function can_record_trip(array $b, array $user): bool
{
    return has_permission($user, ...VEHICLE_STAFF)
        || ($b['driver_id'] && has_permission($user, 'vehicle_driver') && (int) q('SELECT user_id FROM drivers WHERE id = ?', [$b['driver_id']])->fetchColumn() === (int) $user['id']);
}

function start_trip(array $user, int $id, int $odometer, ?string $leftAt): array
{
    return vehicle_transaction(function () use ($user, $id, $odometer, $leftAt) {
        $b = lock_vehicle_booking($id);
        if ($b['status'] !== 'approved' || !can_record_trip($b, $user)) {
            throw new VehicleRuleError('บันทึกออกเดินทางไม่ได้ คำขอต้องอนุมัติแล้ว และคุณต้องเป็นคนขับหรือผู้ดูแลรถ');
        }
        $v = q('SELECT * FROM vehicles WHERE id = ? FOR UPDATE', [$b['vehicle_id']])->fetch();
        q('SELECT id FROM drivers WHERE id = ? FOR UPDATE', [$b['driver_id']]);
        if ($v['status'] !== 'available') {
            throw new VehicleRuleError('รถคันนี้' . VEHICLE_STATUS[$v['status']] . 'อยู่ ให้เปลี่ยนรถก่อน');
        }
        if (q("SELECT 1 FROM vehicle_bookings WHERE status = 'in_use' AND (vehicle_id = ? OR driver_id = ?) LIMIT 1 FOR UPDATE", [$b['vehicle_id'], $b['driver_id']])->fetch()) {
            throw new VehicleRuleError('รถหรือคนขับยังไม่กลับจากงานก่อนหน้า ให้ปิดงานนั้นก่อน');
        }
        if (!$leftAt || $leftAt > date('Y-m-d H:i:s')) {
            throw new VehicleRuleError('เวลาออกต้องไม่เกินเวลาปัจจุบัน');
        }
        if ($leftAt < date('Y-m-d H:i:s', strtotime($b['start_at']) - 86400)) {
            throw new VehicleRuleError('เวลาออกเร็วกว่าที่ขอไว้เกิน 1 วัน กรุณาตรวจสอบ');
        }
        if ($odometer < $v['odometer']) {
            throw new VehicleRuleError('เลขไมล์น้อยกว่าครั้งล่าสุด (' . number_format($v['odometer']) . ')');
        }
        q('INSERT INTO vehicle_trips (booking_id, odometer_out, left_at, out_by) VALUES (?,?,?,?)', [$id, $odometer, $leftAt, $user['id']]);
        q("UPDATE vehicle_bookings SET status = 'in_use' WHERE id = ?", [$id]);
        audit('vehicle_depart', vehicle_label($b) . ' เลขไมล์ ' . number_format($odometer), $user);
        return $id;
    });
}

function finish_trip(array $user, int $id, int $odometer, ?string $returnedAt, string $note = ''): array
{
    return vehicle_transaction(function () use ($user, $id, $odometer, $returnedAt, $note) {
        $b = lock_vehicle_booking($id);
        if ($b['status'] !== 'in_use' || !can_record_trip($b, $user)) {
            throw new VehicleRuleError('ปิดงานไม่ได้ ต้องเป็นรายการที่กำลังเดินทาง และคุณต้องเป็นคนขับหรือผู้ดูแลรถ');
        }
        q('SELECT id FROM vehicles WHERE id = ? FOR UPDATE', [$b['vehicle_id']]);
        $t = q('SELECT * FROM vehicle_trips WHERE booking_id = ? FOR UPDATE', [$id])->fetch();
        if ($odometer < $t['odometer_out']) {
            throw new VehicleRuleError('เลขไมล์กลับต้องไม่น้อยกว่าตอนออก (' . number_format($t['odometer_out']) . ')');
        }
        if (!$returnedAt || $returnedAt < $t['left_at'] || $returnedAt > date('Y-m-d H:i:s')) {
            throw new VehicleRuleError('เวลากลับต้องอยู่หลังเวลาออก และไม่เกินเวลาปัจจุบัน');
        }
        q('UPDATE vehicle_trips SET odometer_in = ?, returned_at = ?, note = ?, in_by = ? WHERE booking_id = ?', [$odometer, $returnedAt, $note, $user['id'], $id]);
        q("UPDATE vehicle_bookings SET status = 'completed' WHERE id = ?", [$id]);
        q('UPDATE vehicles SET odometer = ? WHERE id = ?', [$odometer, $b['vehicle_id']]);
        audit('vehicle_return', vehicle_label($b) . ' ระยะทาง ' . number_format($odometer - $t['odometer_out']) . ' กม.', $user);
        return $id;
    });
}
