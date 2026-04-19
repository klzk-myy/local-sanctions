<?php
/**
 * Unit Tests for Config Constants
 * Verifies all expected constants are defined in config.php
 */

$testResults = [];
$passed = 0;
$failed = 0;

function assertDefined($constant, $testName) {
    global $passed, $failed, $testResults;

    if (defined($constant)) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName, 'value' => constant($constant)];
        return true;
    } else {
        $failed++;
        $testResults[] = ['status' => 'FAIL', 'name' => $testName, 'expected' => "constant $constant defined"];
        return false;
    }
}

function assertEquals($expected, $actual, $testName) {
    global $passed, $failed, $testResults;

    if ($expected === $actual) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = [
            'status' => 'FAIL',
            'name' => $testName,
            'expected' => var_export($expected, true),
            'actual' => var_export($actual, true)
        ];
        return false;
    }
}

// Load config
require_once __DIR__ . '/../../config.php';

echo "Testing Config Constants...\n";
echo str_repeat('-', 50) . "\n";

// Database constants
echo "Database constants:\n";
assertDefined('DB_HOST', 'DB_HOST defined');
assertDefined('DB_USER', 'DB_USER defined');
assertDefined('DB_PASS', 'DB_PASS defined');
assertDefined('DB_NAME', 'DB_NAME defined');

// OpenSanctions constants
echo "\nOpenSanctions constants:\n";
assertDefined('OPENSANCTIONS_BASE_URL', 'OPENSANCTIONS_BASE_URL defined');
assertDefined('OPENSANCTIONS_DATASET_PATTERN', 'OPENSANCTIONS_DATASET_PATTERN defined');

// File path constants
echo "\nFile path constants:\n";
assertDefined('SETUP_DIR', 'SETUP_DIR defined');
assertDefined('PROJECT_ROOT', 'PROJECT_ROOT defined');
assertDefined('LOCAL_NEW_FILE', 'LOCAL_NEW_FILE defined');
assertDefined('LOCAL_ETL_FILE', 'LOCAL_ETL_FILE defined');
assertDefined('ETL_LOG_FILE', 'ETL_LOG_FILE defined');
assertDefined('COMPARE_PROGRESS_FILE', 'COMPARE_PROGRESS_FILE defined');
assertDefined('COMPARE_RESULT_FILE', 'COMPARE_RESULT_FILE defined');

// Batch size constants
echo "\nBatch size constants:\n";
assertDefined('ETL_BATCH_SIZE', 'ETL_BATCH_SIZE defined');
assertDefined('COMPARE_BATCH_SIZE', 'COMPARE_BATCH_SIZE defined');

// Limit constants
echo "\nLimit constants:\n";
assertDefined('MAX_CHANGES_TO_STORE', 'MAX_CHANGES_TO_STORE defined');

// Validate specific values
echo "\nValidating constant values:\n";
assertEquals('localhost', DB_HOST, 'DB_HOST is localhost');
assertEquals('root', DB_USER, 'DB_USER is root');
assertEquals('Klzk@9199', DB_PASS, 'DB_PASS is correct');
assertEquals('sanctions_db', DB_NAME, 'DB_NAME is sanctions_db');

assertEquals(1000, ETL_BATCH_SIZE, 'ETL_BATCH_SIZE is 1000');
assertEquals(500, COMPARE_BATCH_SIZE, 'COMPARE_BATCH_SIZE is 500');
assertEquals(100, MAX_CHANGES_TO_STORE, 'MAX_CHANGES_TO_STORE is 100');

// Validate URL patterns
assertEquals('https://www.opensanctions.org/datasets/sanctions/', OPENSANCTIONS_BASE_URL, 'OPENSANCTIONS_BASE_URL correct');
assertEquals('https://data.opensanctions.org/datasets/%s/sanctions/targets.nested.json', OPENSANCTIONS_DATASET_PATTERN, 'OPENSANCTIONS_DATASET_PATTERN correct');

// Validate file paths end with expected strings
assertEquals(true, strendsWith(LOCAL_NEW_FILE, 'targets.nested.new.json'), 'LOCAL_NEW_FILE ends with targets.nested.new.json');
assertEquals(true, strendsWith(LOCAL_ETL_FILE, 'targets.nested.json.1'), 'LOCAL_ETL_FILE ends with targets.nested.json.1');
assertEquals(true, strendsWith(ETL_LOG_FILE, 'etl_progress.log'), 'ETL_LOG_FILE ends with etl_progress.log');
assertEquals(true, strendsWith(COMPARE_PROGRESS_FILE, 'compare_progress.json'), 'COMPARE_PROGRESS_FILE ends with compare_progress.json');
assertEquals(true, strendsWith(COMPARE_RESULT_FILE, 'compare_result.json'), 'COMPARE_RESULT_FILE ends with compare_result.json');

// Validate SETUP_DIR is correct
assertEquals('/www/wwwroot/ztp.schnellnetz.com/setup', SETUP_DIR, 'SETUP_DIR is correct');

// ========== SUMMARY ==========

echo "\n";
echo str_repeat('=', 50) . "\n";
echo "CONFIG TEST SUMMARY\n";
echo str_repeat('=', 50) . "\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total:  " . ($passed + $failed) . "\n";

if ($failed > 0) {
    echo "\nFAILED TESTS:\n";
    echo str_repeat('-', 50) . "\n";
    foreach ($testResults as $result) {
        if ($result['status'] === 'FAIL') {
            echo "FAIL: {$result['name']}\n";
            if (isset($result['expected'])) {
                echo "  Expected: {$result['expected']}\n";
                echo "  Actual:   {$result['actual']}\n";
            }
        }
    }
}

exit($failed > 0 ? 1 : 0);

function strendsWith(string $haystack, string $needle): bool {
    return str_ends_with($haystack, $needle);
}
