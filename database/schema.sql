-- Syntax Pay database schema (MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4)
-- Amounts are integer paisa (BIGINT). Never float.

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'admin',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gateway_accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  method VARCHAR(30) NOT NULL,
  account_number VARCHAR(30) NOT NULL,
  account_name VARCHAR(120) NULL,
  account_type VARCHAR(30) NOT NULL DEFAULT 'personal',
  instructions VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_gateway_method_number (method, account_number),
  KEY idx_gateway_method_active (method, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhooks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  url VARCHAR(500) NOT NULL,
  secret_enc TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_keys (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  key_prefix VARCHAR(20) NOT NULL,
  key_hash CHAR(64) NOT NULL,
  default_webhook_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_api_keys_hash (key_hash),
  KEY idx_api_keys_prefix (key_prefix),
  CONSTRAINT fk_api_keys_webhook FOREIGN KEY (default_webhook_id)
    REFERENCES webhooks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(32) NOT NULL,
  api_key_id BIGINT UNSIGNED NULL,
  order_id VARCHAR(120) NULL,
  amount_paisa BIGINT NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'BDT',
  method VARCHAR(30) NULL,
  gateway_account_id BIGINT UNSIGNED NULL,
  trx_id VARCHAR(40) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  review_reason VARCHAR(120) NULL,
  customer_name VARCHAR(120) NULL,
  customer_phone VARCHAR(30) NULL,
  customer_email VARCHAR(190) NULL,
  description VARCHAR(255) NULL,
  success_url VARCHAR(500) NULL,
  cancel_url VARCHAR(500) NULL,
  webhook_id BIGINT UNSIGNED NULL,
  webhook_url VARCHAR(500) NULL,
  webhook_secret_enc TEXT NULL,
  matched_sms_id BIGINT UNSIGNED NULL,
  verified_at DATETIME NULL,
  verified_by VARCHAR(40) NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_payments_public_id (public_id),
  UNIQUE KEY uq_payments_method_trx (method, trx_id),
  UNIQUE KEY uq_payments_api_order (api_key_id, order_id),
  KEY idx_payments_status (status, created_at),
  KEY idx_payments_method_trx (method, trx_id),
  KEY idx_payments_expires (status, expires_at),
  CONSTRAINT fk_payments_api_key FOREIGN KEY (api_key_id)
    REFERENCES api_keys(id) ON DELETE SET NULL,
  CONSTRAINT fk_payments_account FOREIGN KEY (gateway_account_id)
    REFERENCES gateway_accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_payments_webhook FOREIGN KEY (webhook_id)
    REFERENCES webhooks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS devices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(40) NOT NULL,
  name VARCHAR(120) NOT NULL,
  secret_enc TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  revoked_at DATETIME NULL,
  last_seen_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_devices_public_id (public_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_accounts (
  device_id BIGINT UNSIGNED NOT NULL,
  gateway_account_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (device_id, gateway_account_id),
  CONSTRAINT fk_device_accounts_device FOREIGN KEY (device_id)
    REFERENCES devices(id) ON DELETE CASCADE,
  CONSTRAINT fk_device_accounts_account FOREIGN KEY (gateway_account_id)
    REFERENCES gateway_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_pairing_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_pairing_code_hash (code_hash),
  KEY idx_pairing_expires (expires_at, used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_nonces (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_id BIGINT UNSIGNED NOT NULL,
  nonce VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_device_nonce (device_id, nonce),
  KEY idx_device_nonce_created (created_at),
  CONSTRAINT fk_device_nonces_device FOREIGN KEY (device_id)
    REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_id BIGINT UNSIGNED NULL,
  sender VARCHAR(40) NOT NULL,
  body TEXT NOT NULL,
  sms_hash CHAR(64) NOT NULL,
  method VARCHAR(30) NULL,
  parsed_type VARCHAR(20) NOT NULL DEFAULT 'unparsed',
  trx_id VARCHAR(40) NULL,
  amount_paisa BIGINT NULL,
  sender_number VARCHAR(30) NULL,
  merchant_number VARCHAR(30) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'unmatched',
  payment_id BIGINT UNSIGNED NULL,
  review_reason VARCHAR(120) NULL,
  received_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_sms_device_hash (device_id, sms_hash),
  UNIQUE KEY uq_sms_method_trx (method, trx_id),
  KEY idx_sms_status (status, created_at),
  KEY idx_sms_method_trx (method, trx_id),
  CONSTRAINT fk_sms_device FOREIGN KEY (device_id)
    REFERENCES devices(id) ON DELETE SET NULL,
  CONSTRAINT fk_sms_payment FOREIGN KEY (payment_id)
    REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id VARCHAR(60) NOT NULL,
  payment_id BIGINT UNSIGNED NULL,
  webhook_id BIGINT UNSIGNED NULL,
  url VARCHAR(500) NOT NULL,
  payload TEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  attempts INT NOT NULL DEFAULT 0,
  next_retry_at DATETIME NULL,
  last_http_code INT NULL,
  last_error VARCHAR(255) NULL,
  delivered_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_webhook_event (event_id),
  KEY idx_webhook_due (status, next_retry_at),
  CONSTRAINT fk_webhook_logs_payment FOREIGN KEY (payment_id)
    REFERENCES payments(id) ON DELETE SET NULL,
  CONSTRAINT fk_webhook_logs_webhook FOREIGN KEY (webhook_id)
    REFERENCES webhooks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_type VARCHAR(20) NOT NULL DEFAULT 'system',
  actor_id VARCHAR(60) NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(40) NULL,
  entity_id VARCHAR(60) NULL,
  details TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_audit_created (created_at),
  KEY idx_audit_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket_key VARCHAR(190) NOT NULL,
  window_start DATETIME NOT NULL,
  hit_count INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_rate_bucket_window (bucket_key, window_start),
  KEY idx_rate_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
