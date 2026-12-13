<?php
/**
 * Equipment helpers shared by equipment.php, equipment_form.php and equipment_view.php.
 */
declare(strict_types=1);

/** status => [label, bootstrap colour] */
const EQUIPMENT_STATUSES = [
    'operational'       => ['Operational', 'success'],
    'under_maintenance' => ['Under Maintenance', 'warning'],
    'out_of_order'      => ['Out of Order', 'danger'],
    'retired'           => ['Retired', 'secondary'],
];

/** category => equipment types staff can pick from (the saved name is "<type> <brand/model>"). Add new types here. */
const EQUIPMENT_TYPES = [
    'Cardio'       => ['Treadmill', 'Exercise Bike', 'Spin Bike', 'Air Bike', 'Rowing Machine', 'Elliptical Trainer',
                       'Stair Climber', 'Ski Erg'],
    'Strength'     => ['Chest Press Machine', 'Shoulder Press Machine', 'Leg Press Machine', 'Leg Extension Machine',
                       'Leg Curl Machine', 'Lat Pulldown Machine', 'Seated Row Machine', 'Pec Deck Machine',
                       'Cable Machine', 'Smith Machine', 'Hack Squat Machine'],
    'Free Weights' => ['Dumbbell Set', 'Dumbbell Rack', 'Barbell', 'EZ Curl Bar', 'Weight Plates', 'Kettlebell Set',
                       'Weight Bench', 'Adjustable Bench', 'Squat Rack', 'Power Rack'],
    'Functional'   => ['Plyo Box', 'Battle Ropes', 'Suspension Trainer', 'Sled', 'Medicine Ball', 'Slam Ball',
                       'Pull-up Bar', 'Agility Ladder'],
    'Stretching'   => ['Exercise Mat', 'Foam Roller', 'Stretching Machine', 'Yoga Blocks', 'Resistance Bands'],
    'Other'        => ['Stability Ball', 'Bosu Ball', 'Jump Rope', 'Mirror', 'Sound System', 'Fan', 'Locker'],
];

/** Split a saved name into [category, type, brand/model], or null if it doesn't start with a known type. */
function equipment_type_of(string $name): ?array
{
    foreach (EQUIPMENT_TYPES as $category => $types) {
        foreach ($types as $type) {
            if ($name === $type || str_starts_with($name, $type . ' ')) {
                return [$category, $type, trim(substr($name, strlen($type)))];
            }
        }
    }
    return null;
}

function equipment_status_badge(string $status): string
{
    [$label, $color] = EQUIPMENT_STATUSES[$status];
    return '<span class="badge text-bg-' . $color . '">' . e($label) . '</span>';
}

/**
 * Maintenance alert for the next service date: [key, label, colour] or null for retired items.
 * key is used by the list filter: overdue / due_soon / ok / not_scheduled.
 */
function service_alert(?string $nextDue, string $status): ?array
{
    if ($status === 'retired') {
        return null;
    }
    if (!$nextDue) {
        return ['not_scheduled', 'Not scheduled', 'secondary'];
    }
    $diff = (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($nextDue));
    if ($diff->invert) {
        return ['overdue', 'Overdue', 'danger'];
    }
    return $diff->days <= 7 ? ['due_soon', 'Due soon', 'warning'] : ['ok', 'OK', 'success'];
}

/** Valid Y-m-d date string? */
function is_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}
