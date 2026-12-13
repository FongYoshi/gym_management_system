<?php
/**
 * Trainer photo helpers shared by trainers.php, trainer_form.php and trainer_view.php.
 * Photos live in uploads/trainers/ under random names; the database stores only the file name.
 */
declare(strict_types=1);

const TRAINER_PHOTO_DIR       = __DIR__ . '/../uploads/trainers/';
const TRAINER_PHOTO_MAX_BYTES = 2 * 1024 * 1024;
const TRAINER_PHOTO_TYPES     = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

/** The submitted photo upload, or null when no file was chosen. */
function uploaded_photo(): ?array
{
    $file = $_FILES['photo'] ?? null;
    if (!is_array($file) || !is_int($file['error'] ?? null)) {
        return null;                                    // missing or tampered (e.g. photo[]) - treat as no file
    }
    return $file['error'] === UPLOAD_ERR_NO_FILE ? null : $file;
}

/** Error message for a bad upload, or null when it is a real JPG / PNG / WebP of 2 MB or less. */
function trainer_photo_error(array $file): ?string
{
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || ($file['error'] === UPLOAD_ERR_OK && $file['size'] > TRAINER_PHOTO_MAX_BYTES)) {
        return 'Photo must be 2 MB or smaller.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'The photo could not be uploaded. Please try again.';
    }
    // Read the file's contents - never trust the file name or the browser's type.
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset(TRAINER_PHOTO_TYPES[$info['mime']])) {
        return 'Photo must be a JPG, PNG or WebP image.';
    }
    return null;
}

/** Save a checked upload under a new random name and return that name. */
function store_trainer_photo(array $file): string
{
    $name = bin2hex(random_bytes(16)) . '.' . TRAINER_PHOTO_TYPES[getimagesize($file['tmp_name'])['mime']];
    if (!move_uploaded_file($file['tmp_name'], TRAINER_PHOTO_DIR . $name)) {
        throw new RuntimeException('Could not save the trainer photo. Is uploads/trainers/ writable?');
    }
    return $name;
}

function delete_trainer_photo(?string $name): void
{
    $path = TRAINER_PHOTO_DIR . basename((string) $name);   // basename: never leave the folder
    if ($name && is_file($path)) {
        unlink($path);
    }
}

/** Round photo, or the trainer's initials when there is no photo. */
function trainer_avatar(array $trainer, int $size = 40): string
{
    $style = "width: {$size}px; height: {$size}px";
    if (!empty($trainer['photo'])) {
        return '<img src="' . e(url('uploads/trainers/' . $trainer['photo'])) . '" alt="Photo of ' . e($trainer['full_name']) . '"'
             . ' class="rounded-circle object-fit-cover flex-shrink-0" style="' . $style . '">';
    }
    $initials = '';
    foreach (array_slice(preg_split('/\s+/', trim($trainer['full_name'])), 0, 2) as $word) {
        $initials .= mb_strtoupper(mb_substr($word, 0, 1));
    }
    return '<span class="rounded-circle bg-primary-subtle text-primary-emphasis fw-semibold d-inline-flex align-items-center'
         . ' justify-content-center flex-shrink-0" style="' . $style . '; font-size: ' . round($size * 0.4) . 'px"'
         . ' aria-hidden="true">' . e($initials) . '</span>';
}
