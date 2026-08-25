<?php
// Constants only. Session/bootstrap lives in init.php.

const APP_NAME     = 'RentAMoto';
const APP_BASE_URL = '/RentAMoto';
const APP_TIMEZONE = 'Asia/Manila';   // D-003 #7 — all DATETIMEs are Manila local
const APP_DEBUG    = true;            // set false for the defense demo

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'rentamoto';
const DB_USER = 'root';
const DB_PASS = '';

const CURRENCY_SYMBOL = '₱';

// Uploads
const UPLOAD_DIR       = __DIR__ . '/../uploads';
const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;
const UPLOAD_ALLOWED_MIME = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'application/pdf' => 'pdf',
];

// Booking rules (D-003 #1, #5)
const BOOKING_BLOCKING_STATUSES = [
    'PENDING', 'OWNER_APPROVED', 'PAYMENT_PENDING', 'PAID', 'CONFIRMED',
    'PICKUP_PENDING', 'ACTIVE', 'RETURN_PENDING', 'INSPECTION', 'DISPUTED',
];
const BOOKING_PENDING_EXPIRY_HOURS  = 24;
const BOOKING_PAYMENT_EXPIRY_HOURS  = 1;
