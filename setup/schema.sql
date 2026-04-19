-- Sanctions Database Schema
-- Two-tier design: matches (search keys) → entities (full data)

CREATE DATABASE IF NOT EXISTS sanctions_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sanctions_db;

-- Table 1: matches - primary search surface
CREATE TABLE IF NOT EXISTS matches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(500) NOT NULL,
    dob DATE NULL,
    id_number VARCHAR(100) NULL,
    country CHAR(2) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_name (name),
    INDEX idx_dob (dob),
    INDEX idx_id_number (id_number),
    INDEX idx_country (country),
    FULLTEXT INDEX ft_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 2: entities - full data store
CREATE TABLE IF NOT EXISTS entities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    schema_type ENUM('Person', 'Company', 'LegalEntity', 'Vessel', 'Organization') NOT NULL,
    caption VARCHAR(500) NOT NULL,
    full_json JSON NOT NULL,
    dataset VARCHAR(100) NULL,
    is_target BOOLEAN DEFAULT TRUE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
    INDEX idx_match_id (match_id),
    INDEX idx_schema (schema_type),
    INDEX idx_dataset (dataset),
    external_id VARCHAR(100) UNIQUE COMMENT 'OpenSanctions stable ID',
    INDEX idx_external_id (external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Import tracking table
CREATE TABLE IF NOT EXISTS import_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    started_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    records_processed INT DEFAULT 0,
    records_inserted INT DEFAULT 0,
    status ENUM('running', 'completed', 'failed') DEFAULT 'running',
    error_message TEXT NULL,
    INDEX idx_status (status),
    INDEX idx_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;