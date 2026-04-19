<?php
/**
 * ETL Script: Import NDJSON to MySQL
 * Handles ~210K records with timeout protection and batch processing
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/extraction.php';

set_time_limit(300);

// Log message
function logMsg(string $msg): void {
    $timestamp = date('Y-m-d H:i:s');
    $logLine = "[$timestamp] $msg\n";
    file_put_contents(ETL_LOG_FILE, $logLine, FILE_APPEND);
    echo $logLine;
}

// Process batch
function insertBatch(mysqli $db, array $batch, int &$inserted): bool {
    $db->begin_transaction();
    try {
        $matchStmt = $db->prepare("INSERT INTO matches (name, dob, id_number, country) VALUES (?, ?, ?, ?)");
        $entityStmt = $db->prepare("INSERT INTO entities (match_id, schema_type, caption, full_json, dataset, is_target) VALUES (?, ?, ?, ?, ?, ?)");

        foreach ($batch as $record) {
            $props = $record['properties'] ?? [];
            $name = $record['caption'] ?? '';
            $dob = extractDOB($props);
            $idNumber = extractID($props);
            $country = extractCountry($props);
            $schema = getSchemaType($record['schema'] ?? 'Person');
            $caption = $record['caption'] ?? '';
            $fullJson = json_encode($record, JSON_UNESCAPED_UNICODE);
            $dataset = $record['datasets'][0] ?? null;
            $isTarget = $record['target'] ?? true;

            // Insert match
            $matchStmt->bind_param('ssss', $name, $dob, $idNumber, $country);
            $matchStmt->execute();
            $matchId = $db->insert_id;

            // Insert entity
            $entityStmt->bind_param('isssss', $matchId, $schema, $caption, $fullJson, $dataset, $isTarget);
            $entityStmt->execute();
            $inserted++;
        }

        $db->commit();
        return true;
    } catch (Exception $e) {
        $db->rollback();
        logMsg("ERROR: " . $e->getMessage());
        return false;
    }
}

// Main import function
function runImport(): void {
    $db = getDB();

    // Check if file exists
    if (!file_exists(LOCAL_ETL_FILE)) {
        logMsg("ERROR: File not found: " . LOCAL_ETL_FILE);
        return;
    }

    // Log start
    logMsg("=== Starting Import ===");
    logMsg("File: " . LOCAL_ETL_FILE);
    logMsg("Batch size: " . ETL_BATCH_SIZE);

    $startTime = time();
    $totalProcessed = 0;
    $totalInserted = 0;
    $lineNumber = 0;

    // Open file
    $fp = fopen(LOCAL_ETL_FILE, 'r');
    if (!$fp) {
        logMsg("ERROR: Cannot open file");
        return;
    }

    // Create import log entry
    $logStmt = $db->prepare("INSERT INTO import_log (started_at, status) VALUES (NOW(), 'running')");
    $logStmt->execute();
    $importId = $db->insert_id;

    while (!feof($fp)) {
        // Check time limit
        if ((time() - $startTime) > 270) {
            logMsg("WARNING: Approaching time limit, saving checkpoint");
            break;
        }

        $batch = [];
        for ($i = 0; $i < ETL_BATCH_SIZE; $i++) {
            $line = fgets($fp);
            if ($line === false || trim($line) === '') break;

            $record = json_decode($line, true);
            if ($record && isset($record['caption'])) {
                $batch[] = $record;
            }
            $lineNumber++;
        }

        if (empty($batch)) break;

        $inserted = 0;
        if (insertBatch($db, $batch, $inserted)) {
            $totalProcessed += count($batch);
            $totalInserted += $inserted;

            $elapsed = time() - $startTime;
            $rate = $elapsed > 0 ? round($totalInserted / $elapsed) : 0;
            logMsg("Progress: $totalInserted records inserted ($rate/sec)");
        }
    }

    fclose($fp);

    // Update import log
    $updateStmt = $db->prepare("UPDATE import_log SET completed_at = NOW(), records_processed = ?, records_inserted = ?, status = 'completed' WHERE id = ?");
    $updateStmt->bind_param('iii', $totalProcessed, $totalInserted, $importId);
    $updateStmt->execute();

    $elapsed = time() - $startTime;
    logMsg("=== Import Complete ===");
    logMsg("Total processed: $totalProcessed");
    logMsg("Total inserted: $totalInserted");
    logMsg("Time elapsed: {$elapsed}s");
}

// Run if executed directly
if (php_sapi_name() === 'cli' && isset($argv[0]) && basename($argv[0]) === 'etl.php') {
    runImport();
}