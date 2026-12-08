-- RentAMoto peer-to-peer motorcycle rental schema.

DROP DATABASE IF EXISTS rentamoto;
CREATE DATABASE rentamoto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rentamoto;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(30) NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('RENTER', 'OWNER', 'ADMIN') NOT NULL DEFAULT 'RENTER',
    status ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    wallet_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE motorcycles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    brand VARCHAR(60) NOT NULL,
    model VARCHAR(60) NOT NULL,
    year SMALLINT NOT NULL,
    daily_rate DECIMAL(10,2) NOT NULL,
    location VARCHAR(150) NOT NULL,
    image_path VARCHAR(255) NULL,
    -- ACTIVE = on the marketplace, INACTIVE = paused by owner/admin. Being out on rental is not a status:
    -- it is worked out from the dates of the bike's CONFIRMED rentals, and every other date stays bookable.
    status ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_motorcycles_owner (owner_id),
    INDEX idx_motorcycles_status (status),
    CONSTRAINT fk_motorcycles_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE rentals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    motorcycle_id INT NOT NULL,
    renter_id INT NOT NULL,
    owner_id INT NOT NULL,
    customer_name VARCHAR(100) NOT NULL,
    rental_date DATE NOT NULL,
    return_date DATE NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    status ENUM('PENDING', 'CONFIRMED', 'CANCELLED', 'COMPLETED') NOT NULL DEFAULT 'PENDING',
    payment_method VARCHAR(20) NOT NULL DEFAULT 'WALLET',
    -- A rental is COMPLETED only when both people confirm the return, on or after return_date.
    renter_returned_at DATETIME NULL,
    owner_received_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rentals_motorcycle (motorcycle_id),
    INDEX idx_rentals_renter (renter_id),
    INDEX idx_rentals_owner (owner_id),
    CONSTRAINT fk_rentals_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE RESTRICT,
    CONSTRAINT fk_rentals_renter FOREIGN KEY (renter_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_rentals_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_rentals_dates CHECK (return_date > rental_date)
) ENGINE=InnoDB;

CREATE TABLE wallet_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('TOPUP', 'BOOKING_PAYMENT', 'BOOKING_EARNING', 'REFUND') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    rental_id INT NULL,
    note VARCHAR(150) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wallet_user (user_id, id),
    CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    motorcycle_id INT NOT NULL,
    renter_id INT NOT NULL,
    owner_id INT NOT NULL,
    sender_id INT NOT NULL,
    body VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_messages_thread (motorcycle_id, renter_id, id),
    CONSTRAINT fk_messages_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE event_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    user_id INT NULL,
    payload TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_log_name (name, id)
) ENGINE=InnoDB;
