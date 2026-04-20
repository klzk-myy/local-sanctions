<?php
/**
 * Web-based Import Admin Page
 * Monitor and control ETL import process
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/db.php';

$db = getDB();

$message = '';
$verification = [];

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'start_import':
                // Run ETL in background
                if (file_exists(LOCAL_ETL_FILE)) {
                    $cmd = sprintf(
                        'php %s/setup/etl.php >> %s 2>&1 &',
                        escapeshellarg(PROJECT_ROOT),
                        escapeshellarg(ETL_LOG_FILE)
                    );
                    exec($cmd);
                    $message = 'Import started. Progress will update below.';
                } else {
                    $message = 'Error: ' . LOCAL_ETL_FILE . ' not found';
                }
                break;

            case 'verify':
                $verification = runVerification($db);
                break;

            case 'clear_log':
                file_put_contents(ETL_LOG_FILE, '');
                $message = 'Log cleared';
                break;
        }
    }
}

// Get import status
function getImportStatus($db): array {
    $result = $db->query("SELECT * FROM import_log ORDER BY id DESC LIMIT 1");
    return $result ? $result->fetch_assoc() : null;
}

// Run verification queries
function runVerification($db): array {
    $checks = [];

    // Count by schema
    $result = $db->query("SELECT schema_type, COUNT(*) as cnt FROM entities GROUP BY schema_type");
    $checks['by_schema'] = [];
    while ($row = $result->fetch_assoc()) {
        $checks['by_schema'][] = $row;
    }

    // Count by country
    $result = $db->query("SELECT country, COUNT(*) as cnt FROM matches WHERE country IS NOT NULL GROUP BY country ORDER BY cnt DESC LIMIT 10");
    $checks['by_country'] = [];
    while ($row = $result->fetch_assoc()) {
        $checks['by_country'][] = $row;
    }

    // Total counts
    $result = $db->query("SELECT 'matches' as tbl, COUNT(*) as cnt FROM matches UNION SELECT 'entities', COUNT(*) FROM entities");
    while ($row = $result->fetch_assoc()) {
        $checks['totals'][$row['tbl']] = $row['cnt'];
    }

    // JSON integrity
    $result = $db->query("SELECT COUNT(*) as cnt FROM entities WHERE full_json IS NULL OR JSON_VALID(full_json) = 0");
    $row = $result->fetch_assoc();
    $checks['json_invalid'] = $row['cnt'];

    // Sample record
    $result = $db->query("SELECT m.id, m.name, m.dob, m.id_number, m.country, e.schema_type, e.caption FROM matches m JOIN entities e ON e.match_id = m.id LIMIT 3");
    $checks['sample'] = [];
    while ($row = $result->fetch_assoc()) {
        $checks['sample'][] = $row;
    }

    return $checks;
}

// Read progress log
function getProgress(): string {
    if (file_exists(ETL_LOG_FILE)) {
        $lines = file(ETL_LOG_FILE);
        return implode('', array_slice($lines, -20));
    }
    return '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Import Tool</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 900px; margin: 0 auto; }
        .card { background: white; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); padding: 20px; margin-bottom: 20px; }
        h1 { color: #333; margin-bottom: 20px; }
        .btn { padding: 10px 20px; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; margin-right: 10px; }
        .btn-primary { background: #007bff; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-success { background: #28a745; color: white; }
        .status { padding: 15px; border-radius: 6px; margin: 15px 0; }
        .status.running { background: #fff3cd; }
        .status.completed { background: #d4edda; }
        .status.failed { background: #f8d7da; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; font-weight: 600; }
        .log { background: #1e1e1e; color: #0f0; padding: 15px; border-radius: 6px; font-family: monospace; font-size: 12px; max-height: 300px; overflow-y: auto; white-space: pre-wrap; }
        .check-item { display: flex; align-items: center; margin: 8px 0; }
        .check-icon { width: 24px; height: 24px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-right: 10px; font-size: 14px; }
        .check-icon.ok { background: #28a745; color: white; }
        .check-icon.warn { background: #ffc107; color: black; }
        .check-icon.error { background: #dc3545; color: white; }
    </style>
</head>
<body>
<div class="container">
    <h1>Data Import Tool</h1>

    <?php if ($message): ?>
    <div class="card"><p style="color: blue;"><?= htmlspecialchars($message) ?></p></div>
    <?php endif; ?>

    <!-- Controls -->
    <div class="card">
        <h3>Import Controls</h3>
        <form method="post">
            <button type="submit" name="action" value="start_import" class="btn btn-primary">Start Import</button>
            <button type="submit" name="action" value="verify" class="btn btn-success">Verify Data</button>
            <button type="submit" name="action" value="clear_log" class="btn btn-danger">Clear Log</button>
        </form>
    </div>

    <!-- Import Status -->
    <div class="card">
        <h3>Import Status</h3>
        <?php
        $status = getImportStatus($db);
        if ($status): ?>
            <div class="status <?= $status['status'] ?>">
                <p><strong>Status:</strong> <?= ucfirst($status['status']) ?></p>
                <p><strong>Started:</strong> <?= $status['started_at'] ?></p>
                <?php if ($status['completed_at']): ?>
                    <p><strong>Completed:</strong> <?= $status['completed_at'] ?></p>
                <?php endif; ?>
                <p><strong>Records Processed:</strong> <?= number_format($status['records_processed']) ?></p>
                <p><strong>Records Inserted:</strong> <?= number_format($status['records_inserted']) ?></p>
                <?php if ($status['error_message']): ?>
                    <p style="color: red;"><strong>Error:</strong> <?= htmlspecialchars($status['error_message']) ?></p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p>No import started yet.</p>
        <?php endif; ?>
    </div>

    <!-- Progress Log -->
    <div class="card">
        <h3>Progress Log</h3>
        <div class="log"><?= htmlspecialchars(getProgress()) ?: 'No log entries yet' ?></div>
    </div>

    <!-- Verification Results -->
    <?php if (!empty($verification)): ?>
    <div class="card">
        <h3>Data Verification</h3>

        <?php if (isset($verification['totals'])): ?>
        <h4>Record Counts</h4>
        <div class="check-item">
            <span class="check-icon ok">✓</span>
            <span>Matches table: <?= number_format($verification['totals']['matches'] ?? 0) ?> records</span>
        </div>
        <div class="check-item">
            <span class="check-icon ok">✓</span>
            <span>Entities table: <?= number_format($verification['totals']['entities'] ?? 0) ?> records</span>
        </div>
        <?php endif; ?>

        <?php if (isset($verification['by_schema'])): ?>
        <h4>By Schema</h4>
        <table>
            <tr><th>Schema</th><th>Count</th></tr>
            <?php foreach ($verification['by_schema'] as $row): ?>
            <tr><td><?= htmlspecialchars($row['schema_type']) ?></td><td><?= number_format($row['cnt']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>

        <?php if (isset($verification['by_country'])): ?>
        <h4>Top Countries</h4>
        <table>
            <tr><th>Country</th><th>Count</th></tr>
            <?php foreach ($verification['by_country'] as $row): ?>
            <tr><td><?= htmlspecialchars($row['country'] ?? 'N/A') ?></td><td><?= number_format($row['cnt']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>

        <?php if (isset($verification['json_invalid'])): ?>
        <div class="check-item">
            <?php if ($verification['json_invalid'] == 0): ?>
            <span class="check-icon ok">✓</span>
            <span>JSON integrity: Valid (<?= number_format($verification['totals']['entities'] ?? 0) ?> records)</span>
            <?php else: ?>
            <span class="check-icon error">✗</span>
            <span>JSON integrity: <?= number_format($verification['json_invalid']) ?> invalid records</span>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (isset($verification['sample']) && !empty($verification['sample'])): ?>
        <h4>Sample Record</h4>
        <table>
            <tr><th>Name</th><th>DOB</th><th>ID Number</th><th>Country</th><th>Schema</th></tr>
            <?php foreach ($verification['sample'] as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['name']) ?></td>
                <td><?= $row['dob'] ?: '-' ?></td>
                <td><?= $row['id_number'] ?: '-' ?></td>
                <td><?= $row['country'] ?: '-' ?></td>
                <td><?= htmlspecialchars($row['schema_type']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
</body>
</html>