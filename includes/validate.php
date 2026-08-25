<?php
// Reusable field validators. Each returns an error string, or null when the value is fine.

function v_required($value, string $label = 'This field'): ?string
{
    return (is_string($value) ? trim($value) : $value) === '' || $value === null
        ? "$label is required."
        : null;
}

function v_email(string $value): ?string
{
    return filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Please enter a valid email address.';
}

function v_phone(string $value): ?string
{
    if ($value === '') {
        return null;
    }

    return preg_match('/^\+?[0-9 \-()]{7,20}$/', $value)
        ? null
        : 'Please enter a valid phone number.';
}

/** Same rules the register form enforces client-side. */
function v_password(string $value): ?string
{
    if (strlen($value) < 8
        || !preg_match('/[A-Z]/', $value)
        || !preg_match('/[a-z]/', $value)
        || !preg_match('/[0-9]/', $value)
        || !preg_match('/[^a-zA-Z0-9]/', $value)) {
        return 'Password must be at least 8 characters and include an uppercase letter, '
             . 'a lowercase letter, a number, and a special character.';
    }

    return null;
}

function v_length(string $value, int $min, int $max, string $label = 'This field'): ?string
{
    $len = mb_strlen(trim($value));

    if ($len < $min) return "$label must be at least $min characters.";
    if ($len > $max) return "$label must be at most $max characters.";

    return null;
}

function v_in($value, array $allowed, string $label = 'This field'): ?string
{
    return in_array($value, $allowed, true) ? null : "$label is not a valid choice.";
}

function v_money($value, string $label = 'Amount'): ?string
{
    if (!is_numeric($value))          return "$label must be a number.";
    if ((float) $value < 0)           return "$label cannot be negative.";
    if ((float) $value > 99999999.99) return "$label is too large.";

    return null;
}

function v_int($value, ?int $min = null, ?int $max = null, string $label = 'This field'): ?string
{
    if (filter_var($value, FILTER_VALIDATE_INT) === false) return "$label must be a whole number.";
    if ($min !== null && (int) $value < $min)              return "$label must be at least $min.";
    if ($max !== null && (int) $value > $max)              return "$label must be at most $max.";

    return null;
}

/** 'Y-m-d H:i' / 'Y-m-d\TH:i' style datetime-local input → normalised 'Y-m-d H:i:s', or null. */
function v_datetime(string $value): ?string
{
    $value = str_replace('T', ' ', trim($value));

    foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt && $dt->format($format) === $value) {
            return null;
        }
    }

    return 'Please enter a valid date and time.';
}

/** Collect non-null validator results: array_filter over [field => error|null]. */
function collect_errors(array $results): array
{
    return array_filter($results, static fn ($e) => $e !== null);
}
