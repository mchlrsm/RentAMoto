<?php
// Money is DECIMAL(10,2) in the database and a 2-decimal string in PHP. Never a float in storage.

function money_round($amount): string
{
    return number_format((float) $amount, 2, '.', '');
}

function money_format_display($amount): string
{
    return CURRENCY_SYMBOL . number_format((float) $amount, 2);
}

function money_add(...$amounts): string
{
    $total = 0.0;
    foreach ($amounts as $amount) {
        $total += (float) $amount;
    }

    return money_round($total);
}

function money_sub($from, $amount): string
{
    return money_round((float) $from - (float) $amount);
}

function money_mul($amount, $factor): string
{
    return money_round((float) $amount * (float) $factor);
}

/** Display form without trailing cents when the amount is whole: ₱700, ₱1,800.50. */
function money_short($amount): string
{
    $value = (float) $amount;

    return CURRENCY_SYMBOL . number_format($value, fmod($value, 1) === 0.0 ? 0 : 2);
}
