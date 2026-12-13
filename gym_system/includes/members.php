<?php
/**
 * Member helpers shared by register.php, profile.php and members.php.
 */
declare(strict_types=1);

/** "012-345 6789" -> "0123456789", so the same number can't be registered twice in different formats. */
function normalize_phone(string $phone): string
{
    return preg_replace('/[\s\-().]/', '', $phone);
}

/** Read the given member fields from the submitted form (trimmed, phones normalised). */
function member_input(array $fields): array
{
    $data = [];
    foreach ($fields as $field) {
        $data[$field] = post_string($field);
        if (str_ends_with($field, 'phone')) {
            $data[$field] = normalize_phone($data[$field]);
        }
    }
    return $data;
}

/**
 * Validate whichever member fields are present in $m.
 * $id = the member being edited (null when creating), so they don't clash with themselves.
 * $table = where duplicates are checked ('trainers' reuses this for trainer profiles; fixed values only).
 * Returns a list of error messages (empty = valid).
 */
function validate_member(array $m, ?int $id = null, string $table = 'members'): array
{
    $errors = [];
    $phoneOk = fn (string $p) => (bool) preg_match('/^\+?\d{7,15}$/', $p);

    if (isset($m['full_name']) && (mb_strlen($m['full_name']) < 2 || mb_strlen($m['full_name']) > 100)) {
        $errors[] = 'Full name must be 2 to 100 characters.';
    } elseif (isset($m['full_name']) && !preg_match("~^\p{L}[\p{L}\p{M} .'@/-]*$~u", $m['full_name'])) {
        // Letters (any language) plus the marks used in Malaysian names: "bin", "a/l", "Siti @ Aisyah", "O'Neil"
        $errors[] = 'Full name can only contain letters, spaces and . \' - / @';
    }
    if (isset($m['username']) && !preg_match('/^[A-Za-z0-9_.]{3,50}$/', $m['username'])) {
        $errors[] = 'Username must be 3 to 50 characters: letters, numbers, dot or underscore only.';
    }
    if (isset($m['email']) && (!filter_var($m['email'], FILTER_VALIDATE_EMAIL) || strlen($m['email']) > 100)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (isset($m['phone']) && !$phoneOk($m['phone'])) {
        $errors[] = 'Please enter a valid phone number (7 to 15 digits).';
    }
    if (isset($m['gender']) && !in_array($m['gender'], ['', 'male', 'female', 'other'], true)) {
        $errors[] = 'Please choose a valid gender.';
    }
    if (isset($m['date_of_birth']) && $m['date_of_birth'] !== '') {
        [$oldest, $youngest] = dob_limits();
        $dob = DateTimeImmutable::createFromFormat('!Y-m-d', $m['date_of_birth']);
        if (!$dob || $dob->format('Y-m-d') !== $m['date_of_birth']) {
            $errors[] = 'Please enter a valid date of birth.';
        } elseif ($m['date_of_birth'] > $youngest) {
            $errors[] = 'Members must be at least ' . MIN_MEMBER_AGE . ' years old.';
        } elseif ($m['date_of_birth'] < $oldest) {
            $errors[] = 'Members must be ' . MAX_MEMBER_AGE . ' years old or younger.';
        }
    }
    if (isset($m['address']) && mb_strlen($m['address']) > 255) {
        $errors[] = 'Address must be 255 characters or less.';
    }
    if (isset($m['emergency_contact_name']) && mb_strlen($m['emergency_contact_name']) > 100) {
        $errors[] = 'Emergency contact name must be 100 characters or less.';
    }
    if (isset($m['emergency_contact_phone']) && $m['emergency_contact_phone'] !== ''
        && !$phoneOk($m['emergency_contact_phone'])) {
        $errors[] = 'Please enter a valid emergency contact phone number.';
    }

    // Duplicates (the UNIQUE keys in the database are the final safety net).
    foreach (['username' => 'username', 'email' => 'email', 'phone' => 'phone number'] as $col => $label) {
        if (!empty($m[$col])) {
            $stmt = db()->prepare("SELECT 1 FROM $table WHERE $col = ? AND id <> ? LIMIT 1");
            $stmt->execute([$m[$col], $id ?? 0]);
            if ($stmt->fetchColumn()) {
                $errors[] = "That $label is already registered.";
            }
        }
    }
    return $errors;
}

/** Empty optional fields are stored as NULL. */
function member_db_values(array $m): array
{
    return array_map(fn ($v) => $v === '' ? null : $v, $m);
}

/**
 * Create a member and return the new id, or an error message string.
 * The member code (MBR-0001) is based on the auto-increment id.
 */
function create_member(array $m, string $password): int|string
{
    $pdo = db();
    $m = member_db_values($m);
    $m['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
    $m['member_code']   = 'TMP-' . bin2hex(random_bytes(6));   // replaced below once we know the id

    $cols = array_keys($m);   // field names come from our own code, never from the user
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO members (' . implode(', ', $cols) . ')
                       VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
            ->execute(array_values($m));
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE members SET member_code = ? WHERE id = ?')
            ->execute([sprintf('MBR-%04d', $id), $id]);
        $pdo->commit();
        return $id;
    } catch (PDOException $ex) {
        $pdo->rollBack();
        if ($ex->getCode() === '23000') {   // someone registered the same details a moment ago
            return 'That username, email or phone number is already registered.';
        }
        throw $ex;
    }
}

/** Update the given fields of a member. Returns null on success or an error message. */
function update_member(int $id, array $m): ?string
{
    $m = member_db_values($m);
    $set = implode(', ', array_map(fn ($col) => "$col = ?", array_keys($m)));
    try {
        db()->prepare("UPDATE members SET $set WHERE id = ?")->execute([...array_values($m), $id]);
        return null;
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            return 'That username, email or phone number is already registered.';
        }
        throw $ex;
    }
}

const MIN_MEMBER_AGE = 18;
const MAX_MEMBER_AGE = 80;

/** Allowed date-of-birth range as Y-m-d strings: [oldest allowed, youngest allowed (turned 18 today)]. */
function dob_limits(): array
{
    return [date('Y-m-d', strtotime('-' . MAX_MEMBER_AGE . ' years')), date('Y-m-d', strtotime('-' . MIN_MEMBER_AGE . ' years'))];
}

/** Membership expiry badge: [label, bootstrap colour]. */
function membership_badge(?string $end): array
{
    if (!$end) {
        return ['No plan', 'secondary'];
    }
    $diff = (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($end));
    if ($diff->invert) {
        return ['Expired', 'danger'];
    }
    return $diff->days <= 7 ? ['Expiring soon', 'warning'] : ['Active', 'success'];
}

function format_rm(string|float $amount): string
{
    return 'RM ' . number_format((float) $amount, 2);
}

/** 30 -> "1 month (30 days)", 365 -> "1 year (365 days)", 45 -> "45 days" */
function plan_duration_text(int $days): string
{
    if ($days % 365 === 0) {
        $n = $days / 365;
        return $n . ($n === 1 ? ' year' : ' years') . " ($days days)";
    }
    if ($days % 30 === 0) {
        $n = $days / 30;
        return $n . ($n === 1 ? ' month' : ' months') . " ($days days)";
    }
    return "$days days";
}

/**
 * Membership dates. The end date is the LAST valid day, so a 30-day plan
 * starting 1 March ends 30 March (30 days including the first day).
 */
function membership_end_date(string $start, int $days): string
{
    return (new DateTimeImmutable($start))->modify('+' . ($days - 1) . ' days')->format('Y-m-d');
}

/**
 * Renewal: still active -> extend from the current expiry (no days lost);
 * expired -> a new period starting today. Returns [start, end].
 */
function renewal_dates(?string $start, string $end, int $days, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    if ($end >= $today) {
        return [$start ?? $today, (new DateTimeImmutable($end))->modify("+$days days")->format('Y-m-d')];
    }
    return [$today, membership_end_date($today, $days)];
}

function gender_options(): array
{
    return ['' => '— Prefer not to say —', 'male' => 'Male', 'female' => 'Female', 'other' => 'Other'];
}

/** New password + confirm inputs. $required = false lets the user leave both blank. */
function password_fields(string $label = 'Password', bool $required = true): string
{
    $req = $required ? ' required' : '';
    return '<div class="row g-3">'
         . '<div class="col-md-6"><label for="password" class="form-label">' . e($label) . '</label>'
         . '<div class="input-group has-validation">'
         . '<input type="password" class="form-control" id="password" name="password" minlength="8" maxlength="72"'
         . ' autocomplete="new-password"' . $req . '>'
         . '<button class="btn btn-outline-secondary" type="button" data-toggle-password="#password, #password_confirm"'
         . ' aria-label="Show password"><i class="bi bi-eye"></i></button>'
         . '<div class="invalid-feedback">At least 8 characters.</div></div>'
         . '<div class="form-text">At least 8 characters, including a letter and a number.</div></div>'
         . '<div class="col-md-6"><label for="password_confirm" class="form-label">Confirm ' . e(strtolower($label))
         . '</label><input type="password" class="form-control" id="password_confirm" name="password_confirm"'
         . ' data-match="#password" maxlength="72" autocomplete="new-password"' . $req . '>'
         . '<div class="invalid-feedback">Passwords must match.</div></div>'
         . '</div>';
}

/** Render one member form field (Bootstrap markup) with its current value from $m. */
function member_field(string $name, array $m): string
{
    // name => [label, input type, extra attributes, required]
    $defs = [
        'full_name'               => ['Full name', 'text', 'maxlength="100" autocomplete="name"', true],
        'username'                => ['Username', 'text', 'pattern="[A-Za-z0-9_.]{3,50}" maxlength="50" autocomplete="username"', true],
        'email'                   => ['Email', 'email', 'maxlength="100" autocomplete="email"', true],
        'phone'                   => ['Phone', 'tel', 'maxlength="20" autocomplete="tel"', true],
        'gender'                  => ['Gender', 'select', '', false],
        'date_of_birth'           => ['Date of birth', 'date', 'min="' . dob_limits()[0] . '" max="' . dob_limits()[1] . '"', false],
        'address'                 => ['Address', 'text', 'maxlength="255" autocomplete="street-address"', false],
        'emergency_contact_name'  => ['Emergency contact name', 'text', 'maxlength="100"', false],
        'emergency_contact_phone' => ['Emergency contact phone', 'tel', 'maxlength="20"', false],
    ];
    [$label, $type, $attrs, $required] = $defs[$name];
    $value = (string) ($m[$name] ?? '');
    $req   = $required ? ' required' : '';
    $html  = '<label for="' . $name . '" class="form-label">' . e($label)
           . ($required ? '' : ' <span class="text-muted small">(optional)</span>') . '</label>';

    if ($type === 'select') {
        $html .= '<select class="form-select" id="' . $name . '" name="' . $name . '">';
        foreach (gender_options() as $key => $text) {
            $html .= '<option value="' . e($key) . '"' . ($key === $value ? ' selected' : '') . '>' . e($text) . '</option>';
        }
        $html .= '</select>';
    } else {
        $html .= '<input type="' . $type . '" class="form-control" id="' . $name . '" name="' . $name . '" value="'
               . e($value) . '" ' . $attrs . $req . '>';
    }
    if ($name === 'username') {
        $html .= '<div class="form-text">3-50 characters: letters, numbers, dot or underscore.</div>';
    }
    if ($name === 'date_of_birth') {
        $html .= '<div class="form-text">Members must be ' . MIN_MEMBER_AGE . '–' . MAX_MEMBER_AGE . ' years old.</div>';
    }
    return $html . '<div class="invalid-feedback">Please check this field.</div>';
}
