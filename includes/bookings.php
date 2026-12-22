<?php
declare(strict_types=1);

const BOOKING_STATUS = [
    'pending'   => 'รออนุมัติ',
    'approved'  => 'อนุมัติแล้ว',
    'rejected'  => 'ไม่อนุมัติ',
    'cancelled' => 'ยกเลิกแล้ว',
];

function status_badge(string $status): string
{
    return '<span class="status status-' . $status . '">' . BOOKING_STATUS[$status] . '</span>';
}

function notify(int $userId, string $message, string $link, string $module = 'room'): void
{
    q('INSERT INTO notifications (user_id, module, message, link) VALUES (?, ?, ?, ?)', [$userId, $module, mb_substr($message, 0, 500), $link]);
}

function notify_admins(string $message, string $link, int $exceptId = 0): void
{
    foreach (q("SELECT id FROM users WHERE role = 'admin' AND status = 'active' AND id <> ?", [$exceptId])->fetchAll() as $a) {
        notify((int) $a['id'], $message, $link);
    }
}

function booking_label(array $b): string
{
    return '#' . $b['id'] . ' ' . $b['title'] . ' (' . $b['room_name'] . ' ' . thai_date($b['start_at']) . ' ' . time_range($b) . ' น.)';
}

function find_booking(int $id): ?array
{
    return q('SELECT b.*, r.name AS room_name, r.location, u.full_name, u.department, u.phone, d.full_name AS decider
              FROM bookings b JOIN rooms r ON r.id = b.room_id JOIN users u ON u.id = b.user_id
              LEFT JOIN users d ON d.id = b.decided_by WHERE b.id = ?', [$id])->fetch() ?: null;
}

/** รายการที่กันเวลาห้องไว้ (รออนุมัติและอนุมัติแล้ว) ในช่วงที่กำหนด */
function bookings_between(DateTimeImmutable $from, DateTimeImmutable $to): array
{
    return q("SELECT b.*, u.full_name FROM bookings b JOIN users u ON u.id = b.user_id
              WHERE b.status IN ('pending','approved') AND b.start_at < ? AND b.end_at > ? ORDER BY b.start_at",
        [$to->format('Y-m-d H:i:s'), $from->format('Y-m-d H:i:s')])->fetchAll();
}

/**
 * บันทึกการจองใหม่ หรือแก้ไขรายการที่ยังรออนุมัติ
 * ล็อกแถวของห้องไว้ก่อนตรวจเวลาซ้อน เพื่อกันสองคนจองพร้อมกัน
 * @return array{0: ?int, 1: ?string} [รหัสการจอง, ข้อความผิดพลาด]
 */
function save_booking(array $user, array $f, int $id = 0): array
{
    $date = parse_date($f['date']);
    $slots = time_slots();
    if ($f['title'] === '') {
        return [null, 'กรุณากรอกหัวข้อการประชุม'];
    }
    if (!$date || !in_array($f['start'], $slots, true) || !in_array($f['end'], $slots, true)) {
        return [null, 'กรุณาเลือกวันที่และเวลาให้ถูกต้อง'];
    }
    if ($f['start'] >= $f['end']) {
        return [null, 'เวลาสิ้นสุดต้องอยู่หลังเวลาเริ่ม'];
    }
    $start = $date->format('Y-m-d ') . $f['start'] . ':00';
    $end = $date->format('Y-m-d ') . $f['end'] . ':00';
    if ($start <= date('Y-m-d H:i:s')) {
        return [null, 'เลือกเวลาที่ผ่านมาแล้วไม่ได้'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $fail = function (string $message) use ($pdo): array {
            $pdo->rollBack();
            return [null, $message];
        };
        $room = q('SELECT * FROM rooms WHERE id = ? AND is_active = 1 FOR UPDATE', [$f['room_id']])->fetch();
        if (!$room) {
            return $fail('กรุณาเลือกห้องประชุม');
        }
        if ($f['attendees'] < 1) {
            return $fail('กรุณากรอกจำนวนผู้เข้าประชุม');
        }
        if ($f['attendees'] > $room['capacity']) {
            return $fail('ห้องนี้รองรับได้ ' . $room['capacity'] . ' คน กรุณาเลือกห้องที่ใหญ่กว่า');
        }
        $clash = q("SELECT start_at, end_at FROM bookings WHERE room_id = ? AND id <> ? AND status IN ('pending','approved')
                    AND start_at < ? AND end_at > ? ORDER BY start_at LIMIT 1 FOR UPDATE", [$room['id'], $id, $end, $start])->fetch();
        if ($clash) {
            return $fail('ห้องนี้มีการจองเวลา ' . time_range($clash) . ' น. แล้ว กรุณาเลือกเวลาหรือห้องอื่น');
        }
        $values = [$room['id'], $f['title'], $f['attendees'], $start, $end, $f['note']];
        $isAdmin = $user['role'] === 'admin';
        $event = $id ? 'booking_update' : 'booking_create';
        if ($id) {
            $st = q("UPDATE bookings SET room_id=?, title=?, attendees=?, start_at=?, end_at=?, note=?
                     WHERE id = ? AND user_id = ? AND status = 'pending'", [...$values, $id, $user['id']]);
            if (!$st->rowCount() && !q("SELECT 1 FROM bookings WHERE id = ? AND user_id = ? AND status = 'pending'", [$id, $user['id']])->fetch()) {
                return $fail('รายการนี้แก้ไขไม่ได้แล้ว');
            }
        } else {
            // การจองของผู้ดูแลอนุมัติทันที
            q('INSERT INTO bookings (room_id, title, attendees, start_at, end_at, note, user_id, status, decided_by, decided_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [...$values, $user['id'], $isAdmin ? 'approved' : 'pending', $isAdmin ? $user['id'] : null, $isAdmin ? date('Y-m-d H:i:s') : null]);
            $id = (int) $pdo->lastInsertId();
            if (!$isAdmin) {
                notify_admins('คำขอจองใหม่: ' . $f['title'] . ' (' . $room['name'] . ' ' . thai_date($date) . ')', 'booking.php?id=' . $id);
            }
        }
        audit($event, booking_label(['id' => $id, 'title' => $f['title'], 'room_name' => $room['name'], 'start_at' => $start, 'end_at' => $end]));
        $pdo->commit();
        return [$id, null];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function can_cancel(array $b, array $user): bool
{
    return in_array($b['status'], ['pending', 'approved'], true)
        && $b['start_at'] > date('Y-m-d H:i:s')
        && ((int) $b['user_id'] === (int) $user['id'] || $user['role'] === 'admin');
}

function can_edit(array $b, array $user): bool
{
    return $b['status'] === 'pending' && $b['start_at'] > date('Y-m-d H:i:s') && (int) $b['user_id'] === (int) $user['id'];
}

function cancel_booking(array $b, array $user): bool
{
    if (!can_cancel($b, $user)
        || !q("UPDATE bookings SET status = 'cancelled' WHERE id = ? AND status IN ('pending','approved')", [$b['id']])->rowCount()) {
        return false;
    }
    audit('booking_cancel', booking_label($b));
    $text = 'ยกเลิกการจอง: ' . $b['title'] . ' (' . $b['room_name'] . ' ' . thai_date($b['start_at']) . ')';
    if ((int) $b['user_id'] !== (int) $user['id']) {
        notify((int) $b['user_id'], 'ผู้ดูแล' . $text, 'booking.php?id=' . $b['id']);
    }
    notify_admins($text, 'booking.php?id=' . $b['id'], (int) $user['id']);
    return true;
}

function decide_booking(array $b, array $admin, string $status, string $note): bool
{
    // เงื่อนไข status = 'pending' กันการตัดสินซ้ำหรืออนุมัติรายการที่เพิ่งถูกยกเลิก
    $done = q("UPDATE bookings SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status = 'pending'",
        [$status, $admin['id'], $note, $b['id']])->rowCount();
    if ($done) {
        audit('booking_' . $status, booking_label($b) . ($note !== '' ? ' หมายเหตุ: ' . $note : ''));
        notify((int) $b['user_id'], BOOKING_STATUS[$status] . ': ' . $b['title'] . ' (' . $b['room_name'] . ' ' . thai_date($b['start_at']) . ')'
            . ($note !== '' ? ' — ' . $note : ''), 'booking.php?id=' . $b['id']);
    }
    return (bool) $done;
}
