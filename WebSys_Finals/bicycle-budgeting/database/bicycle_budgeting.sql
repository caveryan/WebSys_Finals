
CREATE DATABASE IF NOT EXISTS bicycle_budgeting CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bicycle_budgeting;

CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    first_name VARCHAR(75) NULL,
    last_name VARCHAR(75) NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    phone_number VARCHAR(30) NULL,
    birthday DATE NULL,
    gender ENUM('Male','Female') NULL,
    password_hash VARCHAR(255) NOT NULL,
    profile_picture VARCHAR(255) NULL DEFAULT NULL,
    role ENUM('admin','user') NOT NULL DEFAULT 'user',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bicycles (
    bicycle_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    bicycle_name VARCHAR(150) NOT NULL,
    bicycle_type VARCHAR(80) NOT NULL,
    brand VARCHAR(120) NULL,
    model VARCHAR(120) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bicycles_user (user_id),
    CONSTRAINT fk_bicycles_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projects (
    project_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    bicycle_id INT NULL,
    project_name VARCHAR(150) NOT NULL,
    budget_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    start_date DATE NULL,
    end_date DATE NULL,
    status ENUM('Planning','Ongoing','Completed','Cancelled') NOT NULL DEFAULT 'Planning',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_projects_user (user_id),
    KEY idx_projects_bicycle (bicycle_id),
    CONSTRAINT fk_projects_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_projects_bicycle FOREIGN KEY (bicycle_id) REFERENCES bicycles(bicycle_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS builder_plans (
    project_id INT PRIMARY KEY,
    bicycle_type VARCHAR(80) NOT NULL,
    bicycle_brand VARCHAR(120) NULL,
    bicycle_model VARCHAR(120) NULL,
    build_name VARCHAR(150) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_builder_plans_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS marketplace_saved_items (
    saved_item_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NULL,
    item_type ENUM('wishlist','favorite') NOT NULL,
    product_key CHAR(64) NOT NULL,
    product_title TEXT NOT NULL,
    brand VARCHAR(150) NULL,
    seller_name VARCHAR(255) NULL,
    price DECIMAL(12,2) NULL,
    image_url TEXT NULL,
    product_url TEXT NULL,
    source VARCHAR(40) NOT NULL DEFAULT 'lazada',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_marketplace_saved_lookup (user_id, project_id, item_type, product_key),
    KEY idx_marketplace_saved_user_created (user_id, created_at),
    KEY idx_marketplace_saved_project (project_id),
    CONSTRAINT fk_marketplace_saved_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_marketplace_saved_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_build_parts (
    build_part_id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    component_key VARCHAR(60) NOT NULL,
    component_label VARCHAR(100) NOT NULL,
    product_title VARCHAR(255) NOT NULL,
    brand VARCHAR(120) NULL,
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    image_url TEXT NULL,
    product_url TEXT NULL,
    source VARCHAR(50) NOT NULL DEFAULT 'Lazada',
    provider_item_id VARCHAR(100) NULL,
    provider_sku_id VARCHAR(100) NULL,
    compatibility_json LONGTEXT NULL,
    compatibility_status ENUM('compatible','needs_review','incompatible') NOT NULL DEFAULT 'needs_review',
    forced_incompatible TINYINT(1) NOT NULL DEFAULT 0,
    is_paid TINYINT(1) NOT NULL DEFAULT 0,
    paid_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_project_build_component (project_id, component_key),
    KEY idx_build_parts_project (project_id),
    CONSTRAINT fk_project_build_parts_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_build_parts' AND COLUMN_NAME = 'is_paid'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE project_build_parts ADD COLUMN is_paid TINYINT(1) NOT NULL DEFAULT 0 AFTER forced_incompatible', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_build_parts' AND COLUMN_NAME = 'paid_at'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE project_build_parts ADD COLUMN paid_at DATETIME NULL AFTER is_paid', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS project_build_purchase_history (
    history_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NOT NULL,
    event_type ENUM('paid','planned','completed','reopened') NOT NULL,
    component_label VARCHAR(100) NULL,
    product_title VARCHAR(255) NULL,
    brand VARCHAR(120) NULL,
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_build_purchase_history_project (project_id, history_id),
    KEY idx_build_purchase_history_user (user_id, history_id),
    CONSTRAINT fk_build_purchase_history_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_build_purchase_history_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bicycle_budgeting_migrations (
    migration_key VARCHAR(100) PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parts_catalog (
    catalog_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    component_key VARCHAR(60) NOT NULL,
    product_title VARCHAR(255) NOT NULL,
    brand VARCHAR(120) NULL,
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    image_url TEXT NULL,
    product_url TEXT NULL,
    source VARCHAR(50) NOT NULL DEFAULT 'Manual',
    provider_item_id VARCHAR(100) NULL,
    provider_sku_id VARCHAR(100) NULL,
    compatibility_json LONGTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_catalog_user (user_id),
    KEY idx_catalog_component (component_key),
    CONSTRAINT fk_catalog_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS actual_expenses (
    expense_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NULL,
    category VARCHAR(100) NOT NULL,
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    expense_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_expenses_user (user_id),
    KEY idx_expenses_project (project_id),
    KEY idx_expenses_date (expense_date),
    CONSTRAINT fk_expenses_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_expenses_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS savings_records (
    saving_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    saving_date DATE NOT NULL,
    notes VARCHAR(255) NULL,
    budget_applied TINYINT(1) NOT NULL DEFAULT 0,
    history_logged TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_savings_user (user_id),
    KEY idx_savings_project (project_id),
    CONSTRAINT fk_savings_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_savings_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'savings_records' AND COLUMN_NAME = 'budget_applied'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE savings_records ADD COLUMN budget_applied TINYINT(1) NOT NULL DEFAULT 0 AFTER notes', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'savings_records' AND COLUMN_NAME = 'history_logged'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE savings_records ADD COLUMN history_logged TINYINT(1) NOT NULL DEFAULT 0 AFTER budget_applied', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS build_plan_history (
    history_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NULL,
    source_record_id INT NULL,
    event_type ENUM('created','edited','budget_increased','budget_decreased','deleted') NOT NULL,
    plan_name VARCHAR(150) NOT NULL,
    description VARCHAR(500) NULL,
    amount DECIMAL(12,2) NULL,
    previous_budget DECIMAL(12,2) NULL,
    new_budget DECIMAL(12,2) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_build_plan_history_source (source_record_id),
    KEY idx_build_plan_history_user (user_id, history_id),
    KEY idx_build_plan_history_project (project_id, history_id),
    CONSTRAINT fk_build_plan_history_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_build_plan_history_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parts (
    part_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    part_name VARCHAR(255) NOT NULL,
    category VARCHAR(100) NOT NULL DEFAULT 'Other',
    brand VARCHAR(120) NULL,
    description TEXT NULL,
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    image_url TEXT NULL,
    product_url TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_parts_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_parts (
    project_part_id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    part_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    planned_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status VARCHAR(30) NOT NULL DEFAULT 'Planned',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_project_parts_project (project_id),
    KEY idx_project_parts_part (part_id),
    CONSTRAINT fk_legacy_project_parts_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_legacy_project_parts_part FOREIGN KEY (part_id) REFERENCES parts(part_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'first_name'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE users ADD COLUMN first_name VARCHAR(75) NULL AFTER full_name', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'last_name'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE users ADD COLUMN last_name VARCHAR(75) NULL AFTER first_name', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'phone_number'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE users ADD COLUMN phone_number VARCHAR(30) NULL AFTER email', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'birthday'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE users ADD COLUMN birthday DATE NULL AFTER phone_number', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'gender'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE users ADD COLUMN gender ENUM(''Male'',''Female'') NULL AFTER birthday', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'profile_picture'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL DEFAULT NULL AFTER password_hash', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'is_active'
);
SET @sql = IF(@column_exists = 0, 'ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
