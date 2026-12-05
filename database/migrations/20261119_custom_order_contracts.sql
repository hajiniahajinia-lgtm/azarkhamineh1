-- قراردادهای سفارش اختصاصی آذر خمینه
-- این مهاجرت فقط جداول جدید می‌سازد و داده‌های قبلی را تغییر نمی‌دهد.

CREATE TABLE IF NOT EXISTS custom_order_contracts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_no VARCHAR(40) NOT NULL,
  custom_order_request_id INT DEFAULT NULL,
  order_id INT DEFAULT NULL,
  user_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  contract_body LONGTEXT NOT NULL,
  amount_toman DECIMAL(14,2) NOT NULL DEFAULT 0,
  customer_name VARCHAR(190) NOT NULL,
  customer_phone VARCHAR(40) NOT NULL,
  customer_address TEXT NOT NULL,
  status ENUM('draft','sent','accepted','rejected','void') NOT NULL DEFAULT 'draft',
  sent_at DATETIME DEFAULT NULL,
  accepted_at DATETIME DEFAULT NULL,
  rejected_at DATETIME DEFAULT NULL,
  accepted_ip VARCHAR(45) DEFAULT NULL,
  accepted_user_agent VARCHAR(255) DEFAULT NULL,
  created_by INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_custom_contract_no (contract_no),
  KEY idx_custom_contract_request (custom_order_request_id),
  KEY idx_custom_contract_order (order_id),
  KEY idx_custom_contract_user_status (user_id,status),
  KEY idx_custom_contract_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_order_contract_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_id BIGINT UNSIGNED NOT NULL,
  revision_no INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  contract_body LONGTEXT NOT NULL,
  amount_toman DECIMAL(14,2) NOT NULL DEFAULT 0,
  changed_by INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_contract_revision (contract_id,revision_no),
  KEY idx_contract_versions_created (contract_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
