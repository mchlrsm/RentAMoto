<?php
// Constants only. Session/bootstrap lives in init.php.

const APP_NAME     = 'RentAMoto';
const APP_BASE_URL = '/RentAMoto';
const APP_TIMEZONE = 'Asia/Manila';
const APP_DEBUG    = true;

// XAMPP defaults. The RAM_DB_* environment variables exist so the automated tests
// (tests/e2e.php) can run against a throwaway database instead of your real one.
define('DB_HOST', getenv('RAM_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', (int) (getenv('RAM_DB_PORT') ?: 3306));
define('DB_NAME', getenv('RAM_DB_NAME') ?: 'rentamoto');
define('DB_USER', getenv('RAM_DB_USER') ?: 'root');
define('DB_PASS', getenv('RAM_DB_PASS') ?: '');

const CURRENCY_SYMBOL = '₱';

// Booking rules.
const MAX_RENTAL_DAYS = 30;
