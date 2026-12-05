-- مرحله سوم: زیرساخت درخواست ساخت اختصاصی و پیش‌فاکتور
-- این مهاجرت فقط جدول‌های جدید می‌سازد و به سفارش‌ها، محصولات و اطلاعات قبلی دست نمی‌زند.

CREATE TABLE IF NOT EXISTS custom_order_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_no VARCHAR(32) NOT NULL,
    user_id INT NOT NULL,
    product_type VARCHAR(120) NOT NULL,
    width_cm DECIMAL(8,2) DEFAULT NULL,
    height_cm DECIMAL(8,2) DEFAULT NULL,
    depth_cm DECIMAL(8,2) DEFAULT NULL,
    wood_type VARCHAR(120) DEFAULT NULL,
    finish_color VARCHAR(120) DEFAULT NULL,
    upholstery VARCHAR(160) DEFAULT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    customer_notes TEXT DEFAULT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'submitted',
    quoted_price DECIMAL(14,2) DEFAULT NULL,
    estimated_days INT UNSIGNED DEFAULT NULL,
    quote_terms TEXT DEFAULT NULL,
    quote_expires_at DATETIME DEFAULT NULL,
    customer_decision VARCHAR(20) DEFAULT NULL,
    customer_decision_at DATETIME DEFAULT NULL,
    converted_order_id INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_custom_order_request_no (request_no),
    KEY idx_custom_requests_user (user_id, created_at),
    KEY idx_custom_requests_status (status, created_at),
    KEY idx_custom_requests_converted_order (converted_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_order_request_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    stored_name VARCHAR(190) NOT NULL,
    original_name VARCHAR(190) NOT NULL,
    mime_type VARCHAR(80) NOT NULL,
    file_size INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_custom_request_files_request (request_id),
    CONSTRAINT fk_custom_request_files_request
      FOREIGN KEY (request_id) REFERENCES custom_order_requests(id)
      ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
