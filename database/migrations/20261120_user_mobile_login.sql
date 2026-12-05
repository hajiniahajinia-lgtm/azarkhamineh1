-- Enable mobile-number registration and login.
-- Safe to run more than once. Existing email values are preserved.

SET @email_column_type = (
    SELECT COLUMN_TYPE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'email'
    LIMIT 1
);
SET @email_charset = (
    SELECT CHARACTER_SET_NAME
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'email'
    LIMIT 1
);
SET @email_collation = (
    SELECT COLLATION_NAME
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'email'
    LIMIT 1
);
SET @email_nullable_sql = IF(
    @email_column_type IS NULL,
    'SELECT ''users.email column was not found''',
    CONCAT(
        'ALTER TABLE `users` MODIFY COLUMN `email` ',
        @email_column_type,
        IF(@email_charset IS NULL, '', CONCAT(' CHARACTER SET ', @email_charset)),
        IF(@email_collation IS NULL, '', CONCAT(' COLLATE ', @email_collation)),
        ' NULL'
    )
);
PREPARE mobile_stmt FROM @email_nullable_sql;
EXECUTE mobile_stmt;
DEALLOCATE PREPARE mobile_stmt;

SET @phone_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'phone'
);
SET @phone_column_sql = IF(
    @phone_column_exists = 0,
    'ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(20) NULL AFTER `email`',
    'SELECT 1'
);
PREPARE mobile_stmt FROM @phone_column_sql;
EXECUTE mobile_stmt;
DEALLOCATE PREPARE mobile_stmt;

SET @phone_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND INDEX_NAME = 'uq_users_phone'
);
SET @phone_index_sql = IF(
    @phone_index_exists = 0,
    'ALTER TABLE `users` ADD UNIQUE KEY `uq_users_phone` (`phone`)',
    'SELECT 1'
);
PREPARE mobile_stmt FROM @phone_index_sql;
EXECUTE mobile_stmt;
DEALLOCATE PREPARE mobile_stmt;
