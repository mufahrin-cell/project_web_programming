CREATE DATABASE IF NOT EXISTS activefit
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE activefit;

-- Table 3.2.1: users
CREATE TABLE IF NOT EXISTS users (
  user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(20) NULL DEFAULT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('staff', 'member') NOT NULL DEFAULT 'member',
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.2.2: plans
CREATE TABLE IF NOT EXISTS plans (
  plan_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_name VARCHAR(100) NOT NULL,
  duration_months TINYINT UNSIGNED NOT NULL,
  price DECIMAL(8,2) NOT NULL,
  description TEXT NULL,
  status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (plan_id),
  UNIQUE KEY uq_plans_name (plan_name),
  CONSTRAINT chk_plans_duration CHECK (duration_months > 0),
  CONSTRAINT chk_plans_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.2.3: membership
CREATE TABLE IF NOT EXISTS membership (
  membership_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  start_date DATE NULL DEFAULT NULL,
  expiry_date DATE NULL DEFAULT NULL,
  membership_status ENUM('pending', 'active', 'expired', 'cancelled', 'rejected') NOT NULL DEFAULT 'pending',
  user_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (membership_id),
  KEY idx_membership_user_status (user_id, membership_status),
  KEY idx_membership_expiry (expiry_date),
  CONSTRAINT chk_membership_dates CHECK (
    start_date IS NULL OR expiry_date IS NULL OR expiry_date >= start_date
  ),
  CONSTRAINT fk_membership_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_membership_plan FOREIGN KEY (plan_id)
    REFERENCES plans (plan_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.2.4: payment
CREATE TABLE IF NOT EXISTS payment (
  payment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  amount DECIMAL(8,2) NOT NULL,
  payment_date DATE NOT NULL,
  payment_method VARCHAR(50) NOT NULL,
  verification_status ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
  membership_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (payment_id),
  KEY idx_payment_status (verification_status),
  CONSTRAINT chk_payment_amount CHECK (amount >= 0),
  CONSTRAINT fk_payment_membership FOREIGN KEY (membership_id)
    REFERENCES membership (membership_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.2.5: request
-- Parentheses around CURDATE() work in both MySQL 8.0.13+ and MariaDB 10.2+
CREATE TABLE IF NOT EXISTS request (
  request_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_type ENUM('renewal', 'cancellation') NOT NULL,
  request_date DATE NOT NULL DEFAULT (CURDATE()),
  reason TEXT NULL DEFAULT NULL,
  request_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  user_id INT UNSIGNED NOT NULL,
  requested_plan_id INT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (request_id),
  KEY idx_request_status (request_status),
  CONSTRAINT fk_request_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_request_plan FOREIGN KEY (requested_plan_id)
    REFERENCES plans (plan_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.2.6: workout
CREATE TABLE IF NOT EXISTS workout (
  workout_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  workout_date DATE NOT NULL,
  workout_type VARCHAR(50) NOT NULL,
  duration SMALLINT UNSIGNED NOT NULL,
  description TEXT NULL DEFAULT NULL,
  completion_status ENUM('planned', 'completed', 'missed') NOT NULL DEFAULT 'planned',
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (workout_id),
  KEY idx_workout_user_date (user_id, workout_date),
  CONSTRAINT chk_workout_duration CHECK (duration > 0),
  CONSTRAINT fk_workout_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.2.7: record
CREATE TABLE IF NOT EXISTS record (
  record_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_date DATE NOT NULL,
  body_weight DECIMAL(5,2) NOT NULL,
  notes TEXT NULL DEFAULT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (record_id),
  KEY idx_record_user_date (user_id, record_date),
  CONSTRAINT chk_record_weight CHECK (body_weight > 0),
  CONSTRAINT fk_record_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: bmi_record
CREATE TABLE IF NOT EXISTS bmi_record (
  bmi_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_date DATE NOT NULL,
  height_cm DECIMAL(5,1) NOT NULL,
  weight_kg DECIMAL(5,2) NOT NULL,
  bmi DECIMAL(6,2) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (bmi_id),
  KEY idx_bmi_user (user_id),
  CONSTRAINT fk_bmi_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci; 

-- Default membership plans
INSERT IGNORE INTO plans (plan_name, duration_months, price, status) VALUES
  ('Basic Monthly', 1, 59.00, 'active'),
  ('Standard 3-Month', 3, 159.00, 'active'),
  ('Premium 6-Month', 6, 288.00, 'active'),
  ('Annual Membership', 12, 540.00, 'active');