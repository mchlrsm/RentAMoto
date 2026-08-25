-- RentAMoto — complete schema (Blueprint §7 + DECISIONS D-003).
-- Re-runnable: drops and rebuilds the whole database.
-- Money is DECIMAL(10,2) everywhere. DATETIME columns hold Asia/Manila local time (D-003 #7).
--
-- ON DELETE policy (D-008): rows that are a *record of what happened* — bookings,
-- payments, deposits, damage reports, disputes, ratings — are ON DELETE RESTRICT, so a
-- user or listing can never be deleted out from under its own history. Retire an account
-- with users.status and a listing with motorcycles.status instead. Only rows that are
-- genuinely part of their parent (photos, documents, status history, evidence) CASCADE.

DROP DATABASE IF EXISTS rentamoto;
CREATE DATABASE rentamoto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rentamoto;

-- ---------------------------------------------------------------- users

CREATE TABLE users (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    name              VARCHAR(100)  NOT NULL,
    email             VARCHAR(150)  NOT NULL UNIQUE,
    phone             VARCHAR(20)   NULL,
    password          VARCHAR(255)  NOT NULL,
    role              ENUM('RENTER','OWNER','ADMIN') NOT NULL DEFAULT 'RENTER',
    status            ENUM('PENDING','ACTIVE','SUSPENDED','BANNED','DEACTIVATED') NOT NULL DEFAULT 'PENDING',
    email_verified_at DATETIME NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB;

CREATE TABLE user_profiles (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL UNIQUE,
    avatar_path   VARCHAR(255) NULL,
    bio           TEXT NULL,
    address_line  VARCHAR(255) NULL,
    city          VARCHAR(100) NULL,
    province      VARCHAR(100) NULL,
    postal_code   VARCHAR(20)  NULL,
    birthdate     DATE NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- D-003 #9: IDENTITY for everyone, DRIVERS_LICENSE additionally for renting.
CREATE TABLE user_verifications (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    user_id           INT NOT NULL,
    verification_type ENUM('IDENTITY','DRIVERS_LICENSE') NOT NULL,
    document_type     VARCHAR(50) NULL,
    document_number   VARCHAR(100) NULL,
    document_front    VARCHAR(255) NULL,
    document_back     VARCHAR(255) NULL,
    selfie            VARCHAR(255) NULL,
    status            ENUM('PENDING','UNDER_REVIEW','VERIFIED','REJECTED','EXPIRED') NOT NULL DEFAULT 'PENDING',
    reviewed_by       INT NULL,
    reviewed_at       DATETIME NULL,
    rejection_reason  VARCHAR(255) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_verification_user_type (user_id, verification_type),
    INDEX idx_verifications_status (status),
    CONSTRAINT fk_verifications_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_verifications_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- motorcycles

CREATE TABLE motorcycles (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    owner_id            INT NOT NULL,
    brand               VARCHAR(60)  NOT NULL,
    model               VARCHAR(60)  NOT NULL,
    year                SMALLINT     NOT NULL,
    motorcycle_type     ENUM('SCOOTER','UNDERBONE','SPORT','NAKED','TOURING','DUAL_SPORT','CRUISER','OTHER') NOT NULL DEFAULT 'SCOOTER',
    engine_cc           SMALLINT     NOT NULL,
    transmission        ENUM('AUTOMATIC','MANUAL','SEMI_AUTOMATIC') NOT NULL DEFAULT 'AUTOMATIC',
    fuel_type           ENUM('GASOLINE','DIESEL','ELECTRIC') NOT NULL DEFAULT 'GASOLINE',
    color               VARCHAR(40)  NULL,
    plate_number        VARCHAR(20)  NOT NULL UNIQUE,
    description         TEXT NULL,
    rental_rules        TEXT NULL,
    hourly_rate         DECIMAL(10,2) NULL,
    daily_rate          DECIMAL(10,2) NOT NULL,
    security_deposit    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    location            VARCHAR(150) NOT NULL,
    latitude            DECIMAL(10,7) NULL,
    longitude           DECIMAL(10,7) NULL,
    status              ENUM('DRAFT','PENDING_APPROVAL','ACTIVE','INACTIVE','RENTED','SUSPENDED','REJECTED') NOT NULL DEFAULT 'DRAFT',
    verification_status ENUM('PENDING','UNDER_REVIEW','VERIFIED','REJECTED') NOT NULL DEFAULT 'PENDING',
    rejection_reason    VARCHAR(255) NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_motorcycles_owner (owner_id),
    INDEX idx_motorcycles_bookable (status, verification_status),
    INDEX idx_motorcycles_browse (location, daily_rate),
    CONSTRAINT fk_motorcycles_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE motorcycle_photos (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    motorcycle_id INT NOT NULL,
    photo_path    VARCHAR(255) NOT NULL,
    photo_type    ENUM('FRONT','BACK','LEFT','RIGHT','DASHBOARD','ENGINE','OTHER') NOT NULL DEFAULT 'OTHER',
    sort_order    SMALLINT NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_photos_motorcycle (motorcycle_id, sort_order),
    CONSTRAINT fk_photos_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE motorcycle_documents (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    motorcycle_id   INT NOT NULL,
    document_type   ENUM('OR','CR','INSURANCE','OTHER') NOT NULL,
    document_number VARCHAR(100) NULL,
    file_path       VARCHAR(255) NOT NULL,
    expiration_date DATE NULL,
    status          ENUM('PENDING','UNDER_REVIEW','VERIFIED','REJECTED','EXPIRED') NOT NULL DEFAULT 'PENDING',
    rejection_reason VARCHAR(255) NULL,
    verified_by     INT NULL,
    verified_at     DATETIME NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_documents_motorcycle (motorcycle_id, document_type),
    CONSTRAINT fk_documents_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE CASCADE,
    CONSTRAINT fk_documents_verifier   FOREIGN KEY (verified_by)   REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- D-003 #2: owner-declared blackout windows ONLY. Bookings are never written here.
CREATE TABLE motorcycle_availability (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    motorcycle_id  INT NOT NULL,
    start_datetime DATETIME NOT NULL,
    end_datetime   DATETIME NOT NULL,
    status         ENUM('BLOCKED','MAINTENANCE') NOT NULL DEFAULT 'BLOCKED',
    reason         VARCHAR(255) NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_availability_window (motorcycle_id, start_datetime, end_datetime),
    CONSTRAINT fk_availability_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- bookings

-- D-003 #5: rate_type/rate_snapshot freeze pricing at creation time.
CREATE TABLE bookings (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    reference        VARCHAR(20) NOT NULL UNIQUE,
    renter_id        INT NOT NULL,
    owner_id         INT NOT NULL,
    motorcycle_id    INT NOT NULL,
    start_datetime   DATETIME NOT NULL,
    end_datetime     DATETIME NOT NULL,
    rental_hours     INT NOT NULL,
    rate_type        ENUM('HOURLY','DAILY') NOT NULL,
    rate_snapshot    DECIMAL(10,2) NOT NULL,
    rental_fee       DECIMAL(10,2) NOT NULL,
    security_deposit DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    additional_fees  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount     DECIMAL(10,2) NOT NULL,
    status           ENUM('PENDING','OWNER_APPROVED','PAYMENT_PENDING','PAID','CONFIRMED',
                          'PICKUP_PENDING','ACTIVE','RETURN_PENDING','INSPECTION','COMPLETED',
                          'REJECTED','CANCELLED','EXPIRED','DISPUTED') NOT NULL DEFAULT 'PENDING',
    payment_status   ENUM('UNPAID','PARTIAL','PAID','REFUNDED') NOT NULL DEFAULT 'UNPAID',
    pickup_status    ENUM('NOT_STARTED','RENTER_CONFIRMED','OWNER_CONFIRMED','COMPLETED') NOT NULL DEFAULT 'NOT_STARTED',
    return_status    ENUM('NOT_STARTED','RENTER_REQUESTED','OWNER_CONFIRMED','COMPLETED') NOT NULL DEFAULT 'NOT_STARTED',
    cancellation_reason VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- the index the overlap check rides on (D-003 #1)
    INDEX idx_bookings_conflict (motorcycle_id, status, start_datetime, end_datetime),
    INDEX idx_bookings_renter (renter_id, status),
    INDEX idx_bookings_owner  (owner_id, status),
    CONSTRAINT fk_bookings_renter     FOREIGN KEY (renter_id)     REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_bookings_owner      FOREIGN KEY (owner_id)      REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_bookings_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE RESTRICT,
    CONSTRAINT chk_bookings_window CHECK (end_datetime > start_datetime)
) ENGINE=InnoDB;

-- D-003 #4: every status change writes exactly one row here.
CREATE TABLE booking_status_history (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    booking_id  INT NOT NULL,
    from_status VARCHAR(30) NULL,
    to_status   VARCHAR(30) NOT NULL,
    actor_id    INT NULL,
    reason      VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_history_booking (booking_id, created_at),
    CONSTRAINT fk_history_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_history_actor   FOREIGN KEY (actor_id)   REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- money

-- Append-only ledger. A reversal is a new REFUND row, never an UPDATE (D-003 #3).
CREATE TABLE payments (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    booking_id            INT NOT NULL,
    user_id               INT NOT NULL,
    amount                DECIMAL(10,2) NOT NULL,
    payment_type          ENUM('RENTAL','SECURITY_DEPOSIT','ADDITIONAL_FEE','PENALTY','REFUND') NOT NULL,
    payment_method        ENUM('CASH','GCASH','MAYA','BANK_TRANSFER','CARD','SIMULATED') NOT NULL DEFAULT 'SIMULATED',
    transaction_reference VARCHAR(50) NOT NULL UNIQUE,
    status                ENUM('PENDING','PAID','FAILED','REFUNDED','CANCELLED') NOT NULL DEFAULT 'PENDING',
    paid_at               DATETIME NULL,
    notes                 VARCHAR(255) NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_payments_booking (booking_id, payment_type),
    INDEX idx_payments_user (user_id, status),
    CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_user    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- D-003 #3: deduction_amount is a stored snapshot written once at resolution.
CREATE TABLE security_deposits (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    booking_id       INT NOT NULL UNIQUE,
    amount           DECIMAL(10,2) NOT NULL,
    status           ENUM('HELD','PARTIALLY_REFUNDED','REFUNDED','FORFEITED','DISPUTED') NOT NULL DEFAULT 'HELD',
    deduction_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    refund_amount    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    reason           VARCHAR(255) NULL,
    processed_by     INT NULL,
    processed_at     DATETIME NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_deposits_booking FOREIGN KEY (booking_id)   REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_deposits_admin   FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payouts (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    owner_id       INT NOT NULL,
    booking_id     INT NULL,
    amount         DECIMAL(10,2) NOT NULL,
    platform_fee   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    net_amount     DECIMAL(10,2) NOT NULL,
    status         ENUM('PENDING','PROCESSING','PAID','FAILED','CANCELLED') NOT NULL DEFAULT 'PENDING',
    reference      VARCHAR(50) NULL,
    processed_at   DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_payouts_owner (owner_id, status),
    CONSTRAINT fk_payouts_owner   FOREIGN KEY (owner_id)   REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payouts_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- rental execution

CREATE TABLE rental_inspections (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    booking_id         INT NOT NULL,
    inspection_type    ENUM('PICKUP','RETURN') NOT NULL,
    inspected_by       INT NOT NULL,
    mileage            INT NULL,
    fuel_level         TINYINT NULL,
    condition_front    ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    condition_back     ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    condition_left     ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    condition_right    ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    condition_tires    ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    condition_lights   ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    condition_mirrors  ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    condition_brakes   ENUM('GOOD','MINOR_DAMAGE','MAJOR_DAMAGE') NOT NULL DEFAULT 'GOOD',
    accessories        VARCHAR(255) NULL,
    notes              TEXT NULL,
    renter_confirmed_at DATETIME NULL,
    owner_confirmed_at  DATETIME NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inspection_booking_type (booking_id, inspection_type),
    CONSTRAINT fk_inspections_booking   FOREIGN KEY (booking_id)   REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_inspections_inspector FOREIGN KEY (inspected_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE inspection_photos (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    inspection_id INT NOT NULL,
    photo_path    VARCHAR(255) NOT NULL,
    area          ENUM('FRONT','BACK','LEFT','RIGHT','DASHBOARD','ENGINE','TIRES','OTHER') NOT NULL DEFAULT 'OTHER',
    caption       VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inspection_photos (inspection_id, area),
    CONSTRAINT fk_inspection_photos FOREIGN KEY (inspection_id) REFERENCES rental_inspections(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- D-003 #3: estimated_cost = reporter's claim, final_cost = agreed figure.
CREATE TABLE damage_reports (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    booking_id     INT NOT NULL,
    reported_by    INT NOT NULL,
    damage_type    ENUM('SCRATCH','DENT','MECHANICAL','MISSING_PART','TOTAL_LOSS','OTHER') NOT NULL DEFAULT 'OTHER',
    description    TEXT NOT NULL,
    estimated_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    final_cost     DECIMAL(10,2) NULL,
    status         ENUM('REPORTED','UNDER_REVIEW','ACCEPTED','REJECTED','RESOLVED','DISPUTED') NOT NULL DEFAULT 'REPORTED',
    resolution     TEXT NULL,
    resolved_by    INT NULL,
    resolved_at    DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_damages_booking (booking_id, status),
    CONSTRAINT fk_damages_booking  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_damages_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_damages_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- D-003 #8: a real table, not a JSON column — photos are dispute evidence.
CREATE TABLE damage_report_photos (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    damage_report_id INT NOT NULL,
    photo_path       VARCHAR(255) NOT NULL,
    caption          VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_damage_photos (damage_report_id),
    CONSTRAINT fk_damage_photos FOREIGN KEY (damage_report_id) REFERENCES damage_reports(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- trust

CREATE TABLE ratings (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    booking_id            INT NOT NULL,
    rater_id              INT NOT NULL,
    ratee_id              INT NULL,
    motorcycle_id         INT NULL,
    rating_type           ENUM('MOTORCYCLE','OWNER','RENTER') NOT NULL,
    overall_rating        TINYINT NOT NULL,
    condition_rating      TINYINT NULL,
    communication_rating  TINYINT NULL,
    pickup_rating         TINYINT NULL,
    accuracy_rating       TINYINT NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rating_once (booking_id, rater_id, rating_type),
    INDEX idx_ratings_motorcycle (motorcycle_id),
    INDEX idx_ratings_ratee (ratee_id),
    CONSTRAINT fk_ratings_booking    FOREIGN KEY (booking_id)    REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ratings_rater      FOREIGN KEY (rater_id)      REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ratings_ratee      FOREIGN KEY (ratee_id)      REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ratings_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE RESTRICT,
    CONSTRAINT chk_rating_range CHECK (overall_rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE reviews (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    rating_id  INT NOT NULL UNIQUE,
    title      VARCHAR(150) NULL,
    body       TEXT NOT NULL,
    status     ENUM('PUBLISHED','HIDDEN','FLAGGED','REMOVED') NOT NULL DEFAULT 'PUBLISHED',
    moderated_by INT NULL,
    moderated_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_reviews_rating    FOREIGN KEY (rating_id)    REFERENCES ratings(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_moderator FOREIGN KEY (moderated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- disputes

CREATE TABLE disputes (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    booking_id    INT NOT NULL,
    raised_by     INT NOT NULL,
    against_id    INT NOT NULL,
    dispute_type  ENUM('DAMAGE','DEPOSIT','PAYMENT','CANCELLATION','LATE_RETURN','MISREPRESENTATION','MISCONDUCT','OTHER') NOT NULL,
    subject       VARCHAR(150) NOT NULL,
    description   TEXT NOT NULL,
    response      TEXT NULL,
    responded_at  DATETIME NULL,
    status        ENUM('OPEN','UNDER_REVIEW','AWAITING_RESPONSE','RESOLVED','REJECTED','CLOSED') NOT NULL DEFAULT 'OPEN',
    resolution    TEXT NULL,
    resolved_by   INT NULL,
    resolved_at   DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_disputes_booking (booking_id, status),
    CONSTRAINT fk_disputes_booking  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_disputes_raiser   FOREIGN KEY (raised_by)   REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_disputes_against  FOREIGN KEY (against_id)  REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_disputes_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE dispute_evidence (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    dispute_id   INT NOT NULL,
    uploaded_by  INT NOT NULL,
    file_path    VARCHAR(255) NOT NULL,
    file_type    ENUM('IMAGE','PDF','OTHER') NOT NULL DEFAULT 'IMAGE',
    description  VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_evidence_dispute (dispute_id),
    CONSTRAINT fk_evidence_dispute  FOREIGN KEY (dispute_id)  REFERENCES disputes(id) ON DELETE CASCADE,
    CONSTRAINT fk_evidence_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- platform

CREATE TABLE notifications (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    type       VARCHAR(50) NOT NULL,
    title      VARCHAR(150) NOT NULL,
    body       VARCHAR(500) NULL,
    link       VARCHAR(255) NULL,
    read_at    DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notifications_unread (user_id, read_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE admin_actions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    admin_id    INT NOT NULL,
    action      VARCHAR(80) NOT NULL,
    target_type VARCHAR(50) NOT NULL,
    target_id   INT NULL,
    reason      VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_admin_actions (admin_id, created_at),
    INDEX idx_admin_actions_target (target_type, target_id),
    CONSTRAINT fk_admin_actions_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NULL,
    action      VARCHAR(80) NOT NULL,
    target_type VARCHAR(50) NULL,
    target_id   INT NULL,
    description VARCHAR(500) NULL,
    ip_address  VARCHAR(45) NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_user (user_id, created_at),
    INDEX idx_audit_action (action, created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- demo account
-- Full demo data lives in seed.php. This one row keeps a fresh schema loginable.
-- Password: admin123
INSERT INTO users (name, email, phone, password, role, status, email_verified_at)
VALUES ('Admin User', 'admin@rentamoto.com', '+639170000000',
        '$2y$12$iO6xfWa4Hy0PIkoNVAXuK.BbNFVFUxBz9IcokIy11jpEUgIEV0Gw.',
        'ADMIN', 'ACTIVE', NOW());
