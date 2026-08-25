<?php
/**
 * Safe file uploads — non-negotiable #5 and Blueprint §14.
 *
 * Validates the real MIME type (not the client's claim, not the extension), caps the
 * size, and generates its own filename. The original name is never used for storage;
 * it is only kept for display.
 */

class UploadError extends RuntimeException {}

/**
 * Store one uploaded file and return its path relative to the app root.
 *
 * @param array  $file      one entry from $_FILES
 * @param string $subdir    a folder under uploads/ — ids, licenses, photos, …
 * @param string $prefix    filename prefix, for humans reading the folder
 */
function store_upload(array $file, string $subdir, string $prefix = 'file'): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new UploadError(match ($file['error'] ?? UPLOAD_ERR_NO_FILE) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'That file is too large.',
            UPLOAD_ERR_NO_FILE                        => 'Please choose a file.',
            UPLOAD_ERR_PARTIAL                        => 'The upload was interrupted. Try again.',
            default                                   => 'The upload failed. Try again.',
        });
    }

    // Reject anything that did not actually come through PHP's upload handler.
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new UploadError('That file could not be read.');
    }

    if ($file['size'] > UPLOAD_MAX_BYTES) {
        throw new UploadError('Files must be ' . round(UPLOAD_MAX_BYTES / 1048576) . ' MB or smaller.');
    }

    if ($file['size'] === 0) {
        throw new UploadError('That file is empty.');
    }

    // Sniff the real type from the file's own bytes.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);

    if (!isset(UPLOAD_ALLOWED_MIME[$mime])) {
        throw new UploadError('Only JPG, PNG, and PDF files are accepted.');
    }

    $extension = UPLOAD_ALLOWED_MIME[$mime];
    $directory = rtrim(UPLOAD_DIR, '/') . '/' . trim($subdir, '/');

    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new UploadError('Storage is unavailable. Contact the administrator.');
    }

    // Our filename, never theirs.
    $name = sprintf('%s-%s-%s.%s', $prefix, date('Ymd-His'), bin2hex(random_bytes(6)), $extension);

    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $name)) {
        throw new UploadError('The file could not be saved. Try again.');
    }

    @chmod($directory . '/' . $name, 0644);

    return 'uploads/' . trim($subdir, '/') . '/' . $name;
}

/** True when the field holds a file the user actually chose. */
function has_upload(string $field): bool
{
    return isset($_FILES[$field]) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

/** Delete a stored upload, guarding against paths outside uploads/. */
function delete_upload(?string $relativePath): void
{
    if (!$relativePath || !str_starts_with($relativePath, 'uploads/')) {
        return;
    }

    $full = realpath(__DIR__ . '/../' . $relativePath);
    $root = realpath(UPLOAD_DIR);

    if ($full && $root && str_starts_with($full, $root) && is_file($full)) {
        unlink($full);
    }
}
