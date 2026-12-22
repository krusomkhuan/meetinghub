CREATE TABLE IF NOT EXISTS user_permissions (
  user_id INT UNSIGNED NOT NULL,
  permission ENUM('vehicle_head','vehicle_supply','vehicle_deputy','vehicle_director','vehicle_driver') NOT NULL,
  granted_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, permission),
  KEY idx_permission (permission),
  CONSTRAINT fk_permission_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_permission_granter FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  plate VARCHAR(50) NOT NULL UNIQUE,
  type VARCHAR(50) NOT NULL DEFAULT '',
  seats SMALLINT UNSIGNED NOT NULL,
  odometer INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('available','repair','retired') NOT NULL DEFAULT 'available',
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS drivers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  license_no VARCHAR(50) NOT NULL DEFAULT '',
  license_expires DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_driver_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  destination VARCHAR(200) NOT NULL,
  mission VARCHAR(500) NOT NULL,
  passengers SMALLINT UNSIGNED NOT NULL,
  order_no VARCHAR(100) NOT NULL DEFAULT '',
  start_at DATETIME NOT NULL,
  end_at DATETIME NOT NULL,
  note VARCHAR(1000) NOT NULL DEFAULT '',
  preferred_vehicle_id INT UNSIGNED NULL,
  vehicle_id INT UNSIGNED NULL,
  driver_id INT UNSIGNED NULL,
  status ENUM('pending_assign','pending_deputy','pending_director','approved','in_use','completed','rejected','cancelled') NOT NULL DEFAULT 'pending_assign',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_vehicle_time (vehicle_id, start_at, end_at),
  KEY idx_driver_time (driver_id, start_at, end_at),
  KEY idx_user (user_id, start_at),
  KEY idx_status (status, start_at),
  CONSTRAINT fk_vb_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_vb_preferred FOREIGN KEY (preferred_vehicle_id) REFERENCES vehicles(id),
  CONSTRAINT fk_vb_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  CONSTRAINT fk_vb_driver FOREIGN KEY (driver_id) REFERENCES drivers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_approvals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  step ENUM('assign','deputy','director','change') NOT NULL,
  decision ENUM('approved','rejected','returned','changed') NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  vehicle_id INT UNSIGNED NULL,
  driver_id INT UNSIGNED NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_booking (booking_id, id),
  CONSTRAINT fk_va_booking FOREIGN KEY (booking_id) REFERENCES vehicle_bookings(id),
  CONSTRAINT fk_va_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_va_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  CONSTRAINT fk_va_driver FOREIGN KEY (driver_id) REFERENCES drivers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_trips (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL UNIQUE,
  odometer_out INT UNSIGNED NOT NULL,
  left_at DATETIME NOT NULL,
  odometer_in INT UNSIGNED NULL,
  returned_at DATETIME NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  out_by INT UNSIGNED NOT NULL,
  in_by INT UNSIGNED NULL,
  CONSTRAINT fk_vt_booking FOREIGN KEY (booking_id) REFERENCES vehicle_bookings(id),
  CONSTRAINT fk_vt_out FOREIGN KEY (out_by) REFERENCES users(id),
  CONSTRAINT fk_vt_in FOREIGN KEY (in_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
