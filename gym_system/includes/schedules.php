<?php
/**
 * Class schedule helpers shared by schedule.php, schedule_form.php and classes.php.
 */
declare(strict_types=1);

/**
 * SQL for "spots used" in a session: booked, attended and no-show all held a place; cancelled did not.
 * Same rule as bookings.php and class_roster.php. Use inside a query that joins bookings as b.
 */
const SPOTS_TAKEN_SQL = "COUNT(CASE WHEN b.status IN ('booked','attended','no_show') THEN 1 END)";

/** Valid "HH:MM" 24-hour time? (what <input type="time"> sends) */
function is_valid_time(string $value): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
}

/** Has this session (row with schedule_date + start_time) already started? Started sessions are read-only. */
function session_started(array $session): bool
{
    return $session['schedule_date'] . ' ' . $session['start_time'] <= date('Y-m-d H:i:s');
}

/**
 * FR_5.3: another non-cancelled session of this trainer on the same date that overlaps start-end.
 * Back-to-back is fine (9:00-10:00 and 10:00-11:00 don't overlap). $exceptId = the session being edited.
 * Returns the clashing session (class_name, start_time, end_time) or null.
 */
function trainer_clash(int $trainerId, string $date, string $start, string $end, ?int $exceptId = null): ?array
{
    $stmt = db()->prepare(
        "SELECT c.class_name, s.start_time, s.end_time
           FROM class_schedules s
           JOIN fitness_classes c ON c.id = s.class_id
          WHERE s.trainer_id = ? AND s.schedule_date = ? AND s.status <> 'cancelled'
            AND s.start_time < ? AND s.end_time > ? AND s.id <> ?
          ORDER BY s.start_time
          LIMIT 1"
    );
    $stmt->execute([$trainerId, $date, $end . ':00', $start . ':00', $exceptId ?? 0]);
    return $stmt->fetch() ?: null;
}

/**
 * Book a member into a session (FR_4.1, FR_4.2). Used by members (member_schedule.php) and staff (class_roster.php).
 * Checked while the session row is locked, so the last spot can't be taken twice:
 * session scheduled and not started · membership valid on the class date · a free spot
 * · not already booked · no other booked class at an overlapping time.
 * Returns null on success or the reason it can't be booked (worded for the member; $who changes "You" for staff).
 */
function book_session(int $memberId, ?string $membershipEnd, int $sessionId, string $who = 'You'): ?string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT s.*, c.class_name FROM class_schedules s JOIN fitness_classes c ON c.id = s.class_id
              WHERE s.id = ? FOR UPDATE'
        );
        $stmt->execute([$sessionId]);
        $s = $stmt->fetch();
        $your = $who === 'You' ? 'Your' : 'Their';

        if (!$s || $s['status'] !== 'scheduled') {
            return 'This class is no longer available.';
        }
        if (session_started($s)) {
            return 'This class has already started.';
        }
        if (!$membershipEnd || $membershipEnd < $s['schedule_date']) {
            return $membershipEnd && $membershipEnd >= date('Y-m-d')
                ? "$your membership ends on " . date('j M Y', strtotime($membershipEnd)) . ', before this class. Renew it to book.'
                : "$who need" . ($who === 'You' ? '' : 's') . ' an active membership to book classes.';
        }

        $own = $pdo->prepare('SELECT id, status FROM bookings WHERE schedule_id = ? AND member_id = ?');
        $own->execute([$sessionId, $memberId]);
        $own = $own->fetch();
        if ($own && $own['status'] !== 'cancelled') {
            return "$who " . ($who === 'You' ? 'have' : 'has') . ' already booked this class.';
        }

        $taken = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE schedule_id = ? AND status IN ('booked','attended','no_show')");
        $taken->execute([$sessionId]);
        if ((int) $taken->fetchColumn() >= (int) $s['capacity']) {
            return 'Sorry, this class is full.';
        }

        $clash = $pdo->prepare(
            "SELECT c.class_name, s.start_time, s.end_time
               FROM bookings b
               JOIN class_schedules s ON s.id = b.schedule_id
               JOIN fitness_classes c ON c.id = s.class_id
              WHERE b.member_id = ? AND b.status = 'booked' AND s.status = 'scheduled' AND s.id <> ?
                AND s.schedule_date = ? AND s.start_time < ? AND s.end_time > ?
              LIMIT 1"
        );
        $clash->execute([$memberId, $sessionId, $s['schedule_date'], $s['end_time'], $s['start_time']]);
        if ($c = $clash->fetch()) {
            return ($who === 'You' ? "You're" : "$who is") . " already booked into {$c['class_name']} from "
                 . hm($c['start_time']) . ' to ' . hm($c['end_time']) . ' that day.';
        }

        if ($own) {          // re-booking after a cancel reuses the same row (one row per member per session)
            $pdo->prepare("UPDATE bookings SET status = 'booked', booked_at = NOW() WHERE id = ?")->execute([$own['id']]);
        } else {
            $pdo->prepare('INSERT INTO bookings (schedule_id, member_id) VALUES (?, ?)')->execute([$sessionId, $memberId]);
        }
        $pdo->commit();
        return null;
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

/** FR_4.3: cancel a member's booking if the class hasn't started. The spot is freed (cancelled bookings don't count). */
function cancel_booking(int $memberId, int $sessionId): bool
{
    $stmt = db()->prepare(
        "UPDATE bookings b JOIN class_schedules s ON s.id = b.schedule_id
            SET b.status = 'cancelled'
          WHERE b.schedule_id = ? AND b.member_id = ? AND b.status = 'booked'
            AND TIMESTAMP(s.schedule_date, s.start_time) > ?"
    );
    $stmt->execute([$sessionId, $memberId, date('Y-m-d H:i:s')]);
    return $stmt->rowCount() > 0;
}

/** Outcome of a booking for history lists: [label, bootstrap colour, icon]. */
function booking_result(array $row): array
{
    return match (true) {
        $row['session_status'] === 'cancelled' => ['Cancelled by the gym', 'warning', 'bi-exclamation-triangle'],
        $row['status'] === 'cancelled'         => ['Cancelled', 'secondary', 'bi-x-circle'],
        $row['status'] === 'attended'          => ['Attended', 'success', 'bi-check-circle'],
        $row['status'] === 'no_show'           => ['No-show', 'danger', 'bi-person-x'],
        default                                => ['Not marked yet', 'light', 'bi-hourglass'],
    };
}

/**
 * Weekly streak: how many weeks in a row (ISO weeks, Monday start) the member attended at least one class.
 * The current week doesn't break the streak until it's over, so it counts back from this week if it has
 * attendance, otherwise from last week. $attendedDates = Y-m-d dates of attended classes (any order).
 */
function weekly_streak(array $attendedDates, string $today): int
{
    $weeks = [];
    foreach ($attendedDates as $d) {
        $weeks[(new DateTimeImmutable($d))->format('o-W')] = true;
    }
    $week = new DateTimeImmutable($today);
    if (!isset($weeks[$week->format('o-W')])) {
        $week = $week->modify('-7 days');            // this week not done yet - start from last week
    }
    $streak = 0;
    while (isset($weeks[$week->format('o-W')])) {
        $streak++;
        $week = $week->modify('-7 days');
    }
    return $streak;
}

/** "Starts in 2h 15m" / "Starts tomorrow" / "Starts in 9 days" / "Happening now" for a session row. */
function starts_in(array $s): string
{
    $start = new DateTimeImmutable($s['schedule_date'] . ' ' . $s['start_time']);
    $now   = new DateTimeImmutable();
    if ($start <= $now) {
        return 'Happening now';
    }
    $days = (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($s['schedule_date']))->format('%a');
    if ($days === 0) {
        $diff = $now->diff($start);
        return 'Starts in ' . ($diff->h ? $diff->h . 'h ' : '') . $diff->i . 'm';
    }
    return $days === 1 ? 'Starts tomorrow' : "Starts in $days days";
}

/** "09:00:00" -> "09:00" */
function hm(string $time): string
{
    return substr($time, 0, 5);
}
