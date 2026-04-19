<?php
/**
 * Application Configuration
 * All hardcoded configuration values consolidated here
 */

// Database
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', 'Klzk@9199');
define('DB_NAME', 'sanctions_db');

// OpenSanctions API
define('OPENSANCTIONS_BASE_URL', 'https://www.opensanctions.org/datasets/sanctions/');
define('OPENSANCTIONS_DATASET_PATTERN', 'https://data.opensanctions.org/datasets/%s/sanctions/targets.nested.json');

// File paths (relative to this file's location)
define('SETUP_DIR', __DIR__ . '/setup');
define('PROJECT_ROOT', dirname(__DIR__));

define('LOCAL_NEW_FILE', SETUP_DIR . '/targets.nested.new.json');
define('LOCAL_ETL_FILE', PROJECT_ROOT . '/targets.nested.json.1');
define('ETL_LOG_FILE', SETUP_DIR . '/etl_progress.log');
define('COMPARE_PROGRESS_FILE', SETUP_DIR . '/compare_progress.json');
define('COMPARE_RESULT_FILE', SETUP_DIR . '/compare_result.json');

// Batch sizes
define('ETL_BATCH_SIZE', 1000);
define('COMPARE_BATCH_SIZE', 500);

// Limits
define('MAX_CHANGES_TO_STORE', 100);

// Runtime settings
ini_set('memory_limit', '512M');
ini_set('output_buffering', 'Off');
