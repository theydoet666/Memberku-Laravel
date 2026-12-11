-- MEMBERKU baseline schema for MySQL 8+
-- Execute through reviewed Laravel migrations in the actual application.
-- All timestamps are UTC. Use InnoDB and utf8mb4.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(32) NULL,
  password VARCHAR(255) NOT NULL,
  email_verified_at DATETIME(6) NULL,
  status ENUM('active','blocked','pending') NOT NULL DEFAULT 'pending',
  remember_token VARCHAR(100) NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE customer_profiles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL UNIQUE,
  birth_date DATE NULL,
  gender VARCHAR(32) NULL,
  address TEXT NULL,
  avatar_path VARCHAR(500) NULL,
  marketing_consent_at DATETIME(6) NULL,
  privacy_accepted_at DATETIME(6) NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  CONSTRAINT fk_customer_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE businesses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  slug VARCHAR(190) NOT NULL UNIQUE,
  category VARCHAR(100) NOT NULL,
  description TEXT NULL,
  logo_path VARCHAR(500) NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(32) NULL,
  address TEXT NULL,
  timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Jakarta',
  currency CHAR(3) NOT NULL DEFAULT 'IDR',
  status ENUM('pending','active','suspended','archived') NOT NULL DEFAULT 'pending',
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  deleted_at DATETIME(6) NULL,
  INDEX idx_business_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE business_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('owner','manager','staff') NOT NULL,
  status ENUM('invited','active','inactive') NOT NULL DEFAULT 'invited',
  invited_by BIGINT UNSIGNED NULL,
  joined_at DATETIME(6) NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  UNIQUE KEY uq_business_user (business_id,user_id),
  INDEX idx_bu_user_status (user_id,status),
  CONSTRAINT fk_bu_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_bu_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_bu_inviter FOREIGN KEY (invited_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE business_settings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL UNIQUE,
  member_prefix VARCHAR(16) NOT NULL DEFAULT 'MEM',
  member_number_length TINYINT UNSIGNED NOT NULL DEFAULT 6,
  card_primary_color VARCHAR(16) NULL,
  card_secondary_color VARCHAR(16) NULL,
  allow_customer_join BOOLEAN NOT NULL DEFAULT TRUE,
  settings_json JSON NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  CONSTRAINT fk_settings_business FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE memberships (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  customer_profile_id BIGINT UNSIGNED NOT NULL,
  member_number VARCHAR(64) NOT NULL,
  status ENUM('pending','active','suspended','expired','cancelled') NOT NULL DEFAULT 'active',
  joined_at DATETIME(6) NOT NULL,
  expires_at DATETIME(6) NULL,
  source ENUM('self_signup','staff','import','admin') NOT NULL DEFAULT 'self_signup',
  created_by BIGINT UNSIGNED NULL,
  notes TEXT NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  UNIQUE KEY uq_membership_customer_business (business_id,customer_profile_id),
  UNIQUE KEY uq_membership_number (business_id,member_number),
  INDEX idx_membership_business_status (business_id,status),
  CONSTRAINT fk_membership_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_membership_customer FOREIGN KEY (customer_profile_id) REFERENCES customer_profiles(id),
  CONSTRAINT fk_membership_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE membership_status_histories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(24) NULL,
  to_status VARCHAR(24) NOT NULL,
  reason VARCHAR(500) NULL,
  changed_by BIGINT UNSIGNED NULL,
  created_at DATETIME(6) NOT NULL,
  INDEX idx_msh_membership (business_id,membership_id,created_at),
  CONSTRAINT fk_msh_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_msh_membership FOREIGN KEY (membership_id) REFERENCES memberships(id),
  CONSTRAINT fk_msh_actor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE membership_cards (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL UNIQUE,
  public_code_hash CHAR(64) NOT NULL,
  issued_at DATETIME(6) NOT NULL,
  revoked_at DATETIME(6) NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  UNIQUE KEY uq_card_business_hash (business_id,public_code_hash),
  CONSTRAINT fk_card_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_card_membership FOREIGN KEY (membership_id) REFERENCES memberships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE loyalty_programs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  description TEXT NULL,
  status ENUM('draft','active','paused','ended') NOT NULL DEFAULT 'draft',
  starts_at DATETIME(6) NULL,
  ends_at DATETIME(6) NULL,
  accumulation_mode ENUM('reset_on_reward','deduct_cost') NOT NULL DEFAULT 'deduct_cost',
  expiry_mode ENUM('never','days_after_earned','fixed_date') NOT NULL DEFAULT 'never',
  expiry_days INT UNSIGNED NULL,
  expiry_at DATETIME(6) NULL,
  stacking_mode ENUM('highest_only','sum','priority') NOT NULL DEFAULT 'highest_only',
  timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Jakarta',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  INDEX idx_program_business_status (business_id,status),
  CONSTRAINT fk_program_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_program_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE loyalty_stamp_rules (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  loyalty_program_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  rule_type ENUM('per_transaction','amount_threshold','item_based') NOT NULL,
  priority SMALLINT NOT NULL DEFAULT 100,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  minimum_amount DECIMAL(14,2) NULL,
  amount_step DECIMAL(14,2) NULL,
  stamps_per_step INT UNSIGNED NULL,
  stamps_per_transaction INT UNSIGNED NULL,
  max_stamps_per_transaction INT UNSIGNED NULL,
  item_rule_json JSON NULL,
  valid_from DATETIME(6) NULL,
  valid_until DATETIME(6) NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  INDEX idx_rule_program_active (business_id,loyalty_program_id,is_active,priority),
  CONSTRAINT fk_rule_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_rule_program FOREIGN KEY (loyalty_program_id) REFERENCES loyalty_programs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL,
  transaction_number VARCHAR(64) NOT NULL,
  idempotency_key VARCHAR(100) NULL,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_amount DECIMAL(14,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'IDR',
  status ENUM('draft','completed','voided','refunded','partially_refunded') NOT NULL DEFAULT 'draft',
  occurred_at DATETIME(6) NOT NULL,
  completed_at DATETIME(6) NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  rule_snapshot JSON NULL,
  notes TEXT NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  UNIQUE KEY uq_transaction_number (business_id,transaction_number),
  UNIQUE KEY uq_transaction_idempotency (business_id,idempotency_key),
  INDEX idx_transaction_business_date (business_id,occurred_at),
  INDEX idx_transaction_membership (business_id,membership_id,occurred_at),
  CONSTRAINT fk_tx_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_tx_membership FOREIGN KEY (membership_id) REFERENCES memberships(id),
  CONSTRAINT fk_tx_recorder FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE transaction_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  transaction_id BIGINT UNSIGNED NOT NULL,
  item_code VARCHAR(80) NULL,
  item_name VARCHAR(180) NOT NULL,
  item_type ENUM('product','service','other') NOT NULL DEFAULT 'other',
  quantity DECIMAL(12,3) NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  metadata JSON NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  INDEX idx_item_transaction (business_id,transaction_id),
  CONSTRAINT fk_item_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_item_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE loyalty_wallets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL,
  loyalty_program_id BIGINT UNSIGNED NOT NULL,
  cycle_number INT UNSIGNED NOT NULL DEFAULT 1,
  balance_stamps BIGINT NOT NULL DEFAULT 0,
  lifetime_earned BIGINT UNSIGNED NOT NULL DEFAULT 0,
  lifetime_redeemed BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','closed') NOT NULL DEFAULT 'active',
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  UNIQUE KEY uq_wallet_cycle (business_id,membership_id,loyalty_program_id,cycle_number),
  INDEX idx_wallet_membership (business_id,membership_id),
  CONSTRAINT fk_wallet_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_wallet_membership FOREIGN KEY (membership_id) REFERENCES memberships(id),
  CONSTRAINT fk_wallet_program FOREIGN KEY (loyalty_program_id) REFERENCES loyalty_programs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE stamp_ledgers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  loyalty_wallet_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL,
  loyalty_program_id BIGINT UNSIGNED NOT NULL,
  transaction_id BIGINT UNSIGNED NULL,
  redemption_id BIGINT UNSIGNED NULL,
  entry_type ENUM('earn','redeem','expire','adjustment','reversal','reset') NOT NULL,
  stamps_delta BIGINT NOT NULL,
  balance_after BIGINT NULL,
  source_type VARCHAR(64) NULL,
  source_id BIGINT UNSIGNED NULL,
  idempotency_key VARCHAR(100) NULL,
  rule_snapshot JSON NULL,
  reason VARCHAR(500) NULL,
  expires_at DATETIME(6) NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  posted_at DATETIME(6) NOT NULL,
  created_at DATETIME(6) NULL,
  UNIQUE KEY uq_ledger_idempotency (business_id,idempotency_key),
  INDEX idx_ledger_wallet_date (business_id,loyalty_wallet_id,posted_at),
  INDEX idx_ledger_membership_date (business_id,membership_id,posted_at),
  INDEX idx_ledger_expiry (business_id,expires_at,entry_type),
  CONSTRAINT fk_ledger_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_ledger_wallet FOREIGN KEY (loyalty_wallet_id) REFERENCES loyalty_wallets(id),
  CONSTRAINT fk_ledger_membership FOREIGN KEY (membership_id) REFERENCES memberships(id),
  CONSTRAINT fk_ledger_program FOREIGN KEY (loyalty_program_id) REFERENCES loyalty_programs(id),
  CONSTRAINT fk_ledger_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id),
  CONSTRAINT fk_ledger_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE loyalty_rewards (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  loyalty_program_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  description TEXT NULL,
  image_path VARCHAR(500) NULL,
  stamp_cost INT UNSIGNED NOT NULL,
  stock_quantity INT NULL,
  redeemed_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  max_per_member INT UNSIGNED NULL,
  active_from DATETIME(6) NULL,
  active_until DATETIME(6) NULL,
  redemption_mode ENUM('reset_on_reward','deduct_cost') NULL,
  status ENUM('draft','active','inactive','ended') NOT NULL DEFAULT 'draft',
  terms TEXT NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  INDEX idx_reward_program_status (business_id,loyalty_program_id,status),
  CONSTRAINT fk_reward_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_reward_program FOREIGN KEY (loyalty_program_id) REFERENCES loyalty_programs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE reward_redemptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL,
  loyalty_program_id BIGINT UNSIGNED NOT NULL,
  loyalty_reward_id BIGINT UNSIGNED NOT NULL,
  loyalty_wallet_id BIGINT UNSIGNED NOT NULL,
  redemption_number VARCHAR(64) NOT NULL,
  stamps_charged INT UNSIGNED NOT NULL,
  mode_applied ENUM('reset_on_reward','deduct_cost') NOT NULL,
  status ENUM('pending','confirmed','fulfilled','cancelled','expired') NOT NULL DEFAULT 'pending',
  requested_at DATETIME(6) NOT NULL,
  confirmed_at DATETIME(6) NULL,
  fulfilled_at DATETIME(6) NULL,
  cancelled_at DATETIME(6) NULL,
  requested_by_user_id BIGINT UNSIGNED NULL,
  confirmed_by_user_id BIGINT UNSIGNED NULL,
  fulfilled_by_user_id BIGINT UNSIGNED NULL,
  idempotency_key VARCHAR(100) NULL,
  notes TEXT NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  UNIQUE KEY uq_redemption_number (business_id,redemption_number),
  UNIQUE KEY uq_redemption_idempotency (business_id,idempotency_key),
  INDEX idx_redemption_business_status (business_id,status,requested_at),
  CONSTRAINT fk_redemption_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_redemption_membership FOREIGN KEY (membership_id) REFERENCES memberships(id),
  CONSTRAINT fk_redemption_program FOREIGN KEY (loyalty_program_id) REFERENCES loyalty_programs(id),
  CONSTRAINT fk_redemption_reward FOREIGN KEY (loyalty_reward_id) REFERENCES loyalty_rewards(id),
  CONSTRAINT fk_redemption_wallet FOREIGN KEY (loyalty_wallet_id) REFERENCES loyalty_wallets(id),
  CONSTRAINT fk_redemption_requester FOREIGN KEY (requested_by_user_id) REFERENCES users(id),
  CONSTRAINT fk_redemption_confirmer FOREIGN KEY (confirmed_by_user_id) REFERENCES users(id),
  CONSTRAINT fk_redemption_fulfiller FOREIGN KEY (fulfilled_by_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE stamp_ledgers
  ADD CONSTRAINT fk_ledger_redemption FOREIGN KEY (redemption_id) REFERENCES reward_redemptions(id);

CREATE TABLE redemption_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  reward_redemption_id BIGINT UNSIGNED NOT NULL UNIQUE,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  consumed_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_redemption_token_hash (token_hash),
  INDEX idx_redemption_token_expiry (business_id,expires_at,consumed_at),
  CONSTRAINT fk_token_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_token_redemption FOREIGN KEY (reward_redemption_id) REFERENCES reward_redemptions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NULL,
  type VARCHAR(120) NOT NULL,
  title VARCHAR(180) NOT NULL,
  body TEXT NULL,
  data JSON NULL,
  read_at DATETIME(6) NULL,
  created_at DATETIME(6) NULL,
  updated_at DATETIME(6) NULL,
  INDEX idx_notification_user (user_id,read_at,created_at),
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_notification_business FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  action VARCHAR(120) NOT NULL,
  subject_type VARCHAR(120) NULL,
  subject_id BIGINT UNSIGNED NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(500) NULL,
  metadata JSON NULL,
  created_at DATETIME(6) NOT NULL,
  INDEX idx_activity_business_date (business_id,created_at),
  INDEX idx_activity_actor_date (actor_user_id,created_at),
  CONSTRAINT fk_activity_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_activity_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE idempotency_keys (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  idempotency_key VARCHAR(100) NOT NULL,
  request_hash CHAR(64) NOT NULL,
  response_code SMALLINT UNSIGNED NULL,
  response_body JSON NULL,
  resource_type VARCHAR(80) NULL,
  resource_id BIGINT UNSIGNED NULL,
  expires_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_idempotency_business_key (business_id,idempotency_key),
  CONSTRAINT fk_idem_business FOREIGN KEY (business_id) REFERENCES businesses(id),
  CONSTRAINT fk_idem_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- NOTE:
-- 1. Add database-level immutability controls/triggers or enforce append-only
--    ledger through application permissions and tests. Never UPDATE/DELETE posted ledger.
-- 2. Validate tenant consistency across referenced rows in Laravel services:
--    MySQL foreign keys above ensure existence, but composite tenant-aware FKs
--    may be added in migrations if the schema is normalized for composite keys.
-- 3. `stamp_ledgers` needs a unique source-reference constraint strategy in the
--    application for earn/reversal events; idempotency key is mandatory.
-- 4. `reset_on_reward` should close the old wallet cycle and create a new cycle,
--    while `deduct_cost` reduces current balance. Persist the selected mode on redemption.
