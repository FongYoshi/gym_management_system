<?php
/**
 * Manager reports helpers: the tab bar shared by reports.php and report_summary.php,
 * and summary_stats() - every headline number for one date range (used by the monthly / yearly Summary).
 */
declare(strict_types=1);

/** Tab bar: Members & Classes | Equipment | Summary. */
function report_tabs(string $active, string $period = 'month'): string
{
    $tabs = [
        'members'   => ['bi-people', 'Members & Classes', 'reports.php?tab=members&period=' . $period],
        'equipment' => ['bi-tools', 'Equipment', 'reports.php?tab=equipment&period=' . $period],
        'summary'   => ['bi-file-earmark-text', 'Monthly / Yearly Summary', 'report_summary.php'],
    ];
    $html = '<nav class="nav nav-underline report-tabs mb-4 no-print" aria-label="Report">';
    foreach ($tabs as $key => [$icon, $label, $href]) {
        $on    = $key === $active;
        $html .= '<a class="nav-link' . ($on ? ' active" aria-current="page' : '') . '" href="' . e(url($href)) . '">'
               . '<i class="bi ' . $icon . ' me-1"></i>' . e($label) . '</a>';
    }
    return $html . '</nav>';
}

/**
 * Headline numbers for [$start, $end) (Y-m-d, end exclusive). Only things that happened in the range,
 * so any two ranges can be compared. "Classes held" counts sessions up to today only.
 */
function summary_stats(string $start, string $end): array
{
    $pdo = db();
    $one = function (string $sql, array $params) use ($pdo) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    };
    $range = [$start, $end];

    $s = $one("SELECT COALESCE(SUM(price), 0) AS sales, COUNT(*) AS plans_sold,
                      COUNT(CASE WHEN action = 'renew' THEN 1 END) AS renewals,
                      COUNT(DISTINCT member_id) AS buyers
                 FROM membership_history WHERE created_at >= ? AND created_at < ?", $range);

    // Buyers in the range who had already bought before (= returning).
    $s['returning'] = (int) $one(
        'SELECT COUNT(DISTINCT h.member_id) AS n FROM membership_history h
          WHERE h.created_at >= ? AND h.created_at < ?
            AND EXISTS (SELECT 1 FROM membership_history p WHERE p.member_id = h.member_id AND p.created_at < h.created_at)',
        $range)['n'];

    $s['new_members'] = (int) $one('SELECT COUNT(*) AS n FROM members WHERE created_at >= ? AND created_at < ?', $range)['n'];

    $today = date('Y-m-d');
    $c = $one("SELECT COUNT(CASE WHEN s.status = 'scheduled' AND s.schedule_date <= ? THEN 1 END) AS held,
                      COUNT(CASE WHEN s.status = 'cancelled' THEN 1 END) AS cancelled_classes
                 FROM class_schedules s WHERE s.schedule_date >= ? AND s.schedule_date < ?", [$today, $start, $end]);
    $b = $one("SELECT COUNT(CASE WHEN b.status <> 'cancelled' THEN 1 END) AS bookings,
                      COUNT(CASE WHEN b.status = 'attended' THEN 1 END) AS attended,
                      COUNT(CASE WHEN b.status = 'no_show' THEN 1 END) AS no_shows,
                      COUNT(CASE WHEN b.status = 'cancelled' THEN 1 END) AS cancellations
                 FROM bookings b JOIN class_schedules s ON s.id = b.schedule_id
                WHERE s.schedule_date >= ? AND s.schedule_date < ?", $range);
    $m = $one('SELECT COUNT(*) AS repairs, COALESCE(SUM(cost), 0) AS maintenance_cost
                 FROM maintenance_logs WHERE maintenance_date >= ? AND maintenance_date < ?', $range);

    $s = array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, $s + $c + $b + $m);
    $marked = $s['attended'] + $s['no_shows'];
    $s['attendance_rate'] = $marked ? (int) round($s['attended'] / $marked * 100) : null;   // null = attendance not recorded
    $s['returning_rate']  = $s['buyers'] ? (int) round($s['returning'] / $s['buyers'] * 100) : null;
    $s['net']             = $s['sales'] - $s['maintenance_cost'];

    // Winners of the range ([name, count] or null)
    $top = function (string $sql) use ($pdo, $range): ?array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($range);
        $row = $stmt->fetch(PDO::FETCH_NUM);
        return $row ?: null;
    };
    $s['top_plan']    = $top('SELECT plan_name, COUNT(*) AS n FROM membership_history WHERE created_at >= ? AND created_at < ?
                              GROUP BY plan_name ORDER BY n DESC, SUM(price) DESC LIMIT 1');
    $s['top_class']   = $top("SELECT c.class_name, COUNT(*) AS n FROM bookings b JOIN class_schedules s ON s.id = b.schedule_id
                              JOIN fitness_classes c ON c.id = s.class_id
                              WHERE b.status <> 'cancelled' AND s.schedule_date >= ? AND s.schedule_date < ?
                              GROUP BY c.id ORDER BY n DESC LIMIT 1");
    $s['top_trainer'] = $top("SELECT t.full_name, COUNT(*) AS n FROM bookings b JOIN class_schedules s ON s.id = b.schedule_id
                              JOIN trainers t ON t.id = s.trainer_id
                              WHERE b.status <> 'cancelled' AND s.schedule_date >= ? AND s.schedule_date < ?
                              GROUP BY t.id ORDER BY n DESC LIMIT 1");
    $s['top_repair']  = $top('SELECT e.equipment_name, COUNT(*) AS n FROM maintenance_logs l JOIN equipment e ON e.id = l.equipment_id
                              WHERE l.maintenance_date >= ? AND l.maintenance_date < ?
                              GROUP BY e.id ORDER BY n DESC, SUM(l.cost) DESC LIMIT 1');
    return $s;
}

/** Change vs the previous range as [text, css class], e.g. ['▲ 12%', 'text-success']. $goodWhenUp = false for costs. */
function change_badge(int|float $now, int|float $before, bool $goodWhenUp = true, bool $percent = true): array
{
    if ($now == $before) {
        return ['= same', 'text-muted'];
    }
    $up   = $now > $before;
    $text = $percent
        ? ($before == 0 ? 'new' : round(abs($now - $before) / $before * 100) . '%')
        : (string) abs($now - $before);
    return [($up ? '▲ ' : '▼ ') . $text, $up === $goodWhenUp ? 'text-success' : 'text-danger'];
}
