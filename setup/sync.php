<?php
/**
 * Incremental Dataset Sync Page
 * Downloads new data, shows changes, waits for approval
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('implicit_flush', '1');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/extraction.php';

/**
 * Get the latest dataset URL from opensanctions.org
 */
function getRemoteDatasetUrl(): string {
    $context = stream_context_create([
        'http' => [
            'timeout' => 30,
            'follow_location' => 1
        ]
    ]);

    $html = file_get_contents(OPENSANCTIONS_BASE_URL, false, $context);
    if (!$html) {
        throw new Exception("Cannot fetch dataset index from " . OPENSANCTIONS_BASE_URL);
    }

    // Look for targets.nested.json URL pattern
    if (preg_match('#data\.opensanctions\.org/datasets/(\d+)/sanctions/targets\.nested\.json#', $html, $matches)) {
        $date = $matches[1];
        return sprintf(OPENSANCTIONS_DATASET_PATTERN, $date);
    }

    throw new Exception("Could not find targets.nested.json URL in index page");
}

$message = '';
$changes = [];
$stats = ['new' => 0, 'updated' => 0, 'unchanged' => 0];
$latestUrl = '';
$isComparing = false;
$compareStatus = '';

try {
    $latestUrl = getRemoteDatasetUrl();
} catch (Exception $e) {
    $latestUrl = '';
}

// Check for ongoing comparison (with stale check - no heartbeat in 60s = stale)
if (file_exists(COMPARE_PROGRESS_FILE)) {
    $progress = json_decode(file_get_contents(COMPARE_PROGRESS_FILE), true);

    // Check if heartbeat (last update) was more than 60 seconds ago
    $lastHeartbeat = $progress['lastUpdate'] ?? $progress['startTime'] ?? 0;
    $isStale = (time() - $lastHeartbeat) > 60;

    if ($isStale) {
        // Stale progress file - clean it up
        @unlink(COMPARE_PROGRESS_FILE);
        @unlink(COMPARE_RESULT_FILE);
        $isComparing = false;
        $compareStatus = '';
    } elseif ($progress && $progress['status'] === 'running') {
        $isComparing = true;
        $compareStatus = $progress;
    }
}

// Handle GET requests
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'getUrl') {
    header('Content-Type: application/json');
    try {
        $url = getRemoteDatasetUrl();
        echo json_encode(['url' => $url]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'download':
                $message = downloadNewDataset();
                break;
            case 'compare':
                // Create progress file and redirect to progress page
                $startTime = time();
                file_put_contents(COMPARE_PROGRESS_FILE, json_encode([
                    'status' => 'running',
                    'checked' => 0,
                    'new' => 0,
                    'updated' => 0,
                    'unchanged' => 0,
                    'startTime' => $startTime
                ]));

                // Redirect to progress page
                header('Location: progress_status.php');
                exit;
            case 'apply':
                $result = applyChanges($changes);
                $message = $result['message'];
                $stats = $result['stats'];
                break;
            case 'clear':
                if (file_exists(LOCAL_NEW_FILE)) unlink(LOCAL_NEW_FILE);
                $message = 'Downloaded file cleared';
                break;
        }
    }
}

// Load comparison result if exists
if (file_exists(COMPARE_PROGRESS_FILE)) {
    $progress = json_decode(file_get_contents(COMPARE_PROGRESS_FILE), true);
    if ($progress && $progress['status'] === 'done') {
        $result = json_decode(file_get_contents(COMPARE_RESULT_FILE), true);
        if ($result && isset($result['stats'])) {
            $changes = $result['changes'] ?? [];
            $stats = $result['stats'];
            // Clean up
            @unlink(COMPARE_RESULT_FILE);
            @unlink(COMPARE_PROGRESS_FILE);
            $isComparing = false;
        }
    }
}

/**
 * Download new dataset from remote
 */
function downloadNewDataset(): string {
    $message = "Fetching latest dataset URL...\n";

    try {
        $remoteUrl = getRemoteDatasetUrl();
        $message .= "Latest URL: $remoteUrl\n";
    } catch (Exception $e) {
        return "Error: " . $e->getMessage() . "\n";
    }

    $message .= "Downloading new dataset...\n";

    if (file_exists(LOCAL_NEW_FILE)) {
        unlink(LOCAL_NEW_FILE);
    }

    $context = stream_context_create([
        'http' => [
            'timeout' => 600,
            'follow_location' => 1,
            'max_redirects' => 5
        ]
    ]);

    $startTime = time();
    $bytesTotal = 0;

    $remote = fopen($remoteUrl, 'r', false, $context);
    if (!$remote) {
        return "Error: Cannot open remote URL\n";
    }

    $local = fopen(LOCAL_NEW_FILE, 'w');
    if (!$local) {
        fclose($remote);
        return "Error: Cannot create local file\n";
    }

    while (!feof($remote)) {
        $chunk = fread($remote, 8192);
        if ($chunk === false) break;
        fwrite($local, $chunk);
        $bytesTotal += strlen($chunk);

        // Progress update every 5 seconds
        if (time() - $startTime > 5) {
            $elapsed = time() - $startTime;
            $rate = round($bytesTotal / $elapsed / 1024);
            echo ".";
            flush();
        }
    }

    fclose($remote);
    fclose($local);

    $sizeMB = round($bytesTotal / 1024 / 1024, 2);
    return "Download complete: $sizeMB MB saved to targets.nested.new.json\n";
}

/**
 * Apply approved changes to database
 */
function applyChanges(array $changes): array {
    $db = getDB();
    $applied = ['new' => 0, 'updated' => 0, 'deleted' => 0];
    $errors = [];

    $db->begin_transaction();

    try {
        $matchStmt = $db->prepare("INSERT INTO matches (name, dob, id_number, country) VALUES (?, ?, ?, ?)");
        $entityStmt = $db->prepare("INSERT INTO entities (match_id, schema_type, caption, full_json, dataset, is_target) VALUES (?, ?, ?, ?, ?, ?)");
        $updateEntity = $db->prepare("UPDATE entities SET full_json = ? WHERE id = ?");
        $updateMatch = $db->prepare("UPDATE matches SET name = ?, dob = ?, id_number = ?, country = ? WHERE id = ?");
        $deleteEntity = $db->prepare("DELETE FROM entities WHERE id = ?");
        $deleteMatch = $db->prepare("DELETE FROM matches WHERE id = ?");

        foreach ($changes as $change) {
            if ($change['type'] === 'new') {
                // Extract fields
                $props = $change['properties'] ?? [];
                $name = $change['caption'];
                $dob = extractDOB($props);
                $idNumber = extractID($props);
                $country = extractCountry($props);

                // Insert match
                $matchStmt->bind_param('ssss', $name, $dob, $idNumber, $country);
                $matchStmt->execute();
                $matchId = $db->insert_id;

                // Insert entity
                $dataset = $change['datasets'][0] ?? null;
                $schema = $change['schema'] ?? 'Person';
                $isTarget = $change['target'] ?? true;

                $entityStmt->bind_param('isssss', $matchId, $schema, $name, $change['new_json'], $dataset, $isTarget);
                $entityStmt->execute();
                $applied['new']++;

            } elseif ($change['type'] === 'updated') {
                // Re-extract fields from new JSON
                $props = $change['properties'] ?? [];
                $newName = $change['caption'];
                $newDob = extractDOB($props);
                $newIdNumber = extractID($props);
                $newCountry = extractCountry($props);

                // Update matches table
                $updateMatch->bind_param('ssssi', $newName, $newDob, $newIdNumber, $newCountry, $change['match_id']);
                $updateMatch->execute();

                // Update entities table
                $updateEntity->bind_param('si', $change['new_json'], $change['entity_id']);
                $updateEntity->execute();
                $applied['updated']++;
            } elseif ($change['type'] === 'deleted') {
                // Delete entity first (FK constraint)
                $deleteEntity->bind_param('i', $change['entity_id']);
                $deleteEntity->execute();

                // Delete match
                $deleteMatch->bind_param('i', $change['match_id']);
                $deleteMatch->execute();

                $applied['deleted'] = ($applied['deleted'] ?? 0) + 1;
            }
        }

        $db->commit();

        // Clear downloaded file after successful import
        if (file_exists(LOCAL_NEW_FILE)) {
            unlink(LOCAL_NEW_FILE);
        }

        return [
            'message' => "Import complete: {$applied['new']} new, {$applied['updated']} updated, {$applied['deleted']} deleted",
            'stats' => $applied
        ];

    } catch (Exception $e) {
        $db->rollback();
        return [
            'message' => "Error: " . $e->getMessage(),
            'stats' => ['error' => true]
        ];
    }
}

// Get current stats
function getCurrentStats(): array {
    $db = getDB();
    $stats = [];
    $result = $db->query("SELECT COUNT(*) as cnt FROM matches");
    $stats['matches'] = $result->fetch_assoc()['cnt'];
    $result = $db->query("SELECT COUNT(*) as cnt FROM entities");
    $stats['entities'] = $result->fetch_assoc()['cnt'];
    return $stats;
}

// Preview change
function previewChange(array $change): string {
    if ($change['type'] === 'new') {
        $html = "<div class='change-item new'>";
        $html .= "<span class='badge new'>NEW</span>";
        $html .= "<strong>" . htmlspecialchars($change['caption']) . "</strong>";
        $html .= "<span class='schema'>" . htmlspecialchars($change['schema']) . "</span>";
        $html .= "<pre>" . htmlspecialchars(json_encode(json_decode($change['new_json']), JSON_PRETTY_PRINT)) . "</pre>";
        $html .= "</div>";
    } elseif ($change['type'] === 'deleted') {
        $html = "<div class='change-item deleted'>";
        $html .= "<span class='badge deleted'>DELETED</span>";
        $html .= "<strong>External ID: " . htmlspecialchars($change['external_id']) . "</strong>";
        $html .= "<div class='diff'><pre>Entity ID: " . htmlspecialchars($change['entity_id']) . "</pre></div>";
        $html .= "</div>";
    } else {
        $html = "<div class='change-item updated'>";
        $html .= "<span class='badge updated'>UPDATED</span>";
        $html .= "<strong>" . htmlspecialchars($change['caption']) . "</strong>";
        $html .= "<div class='diff'><pre>" . htmlspecialchars(json_encode(json_decode($change['new_json']), JSON_PRETTY_PRINT)) . "</pre></div>";
        $html .= "</div>";
    }
    return $html;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dataset Sync - Incremental Update</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 1200px; margin: 0 auto; }
        .card { background: white; border-radius: 8px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h1 { color: #333; margin-bottom: 20px; }
        h3 { margin: 15px 0 10px; color: #555; }
        .btn { padding: 10px 20px; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; margin: 5px; }
        .btn-primary { background: #007bff; color: white; }
        .btn-success { background: #28a745; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .stats { display: flex; gap: 20px; margin: 15px 0; }
        .stat-box { background: #f8f9fa; padding: 15px 25px; border-radius: 8px; text-align: center; }
        .stat-box .num { font-size: 28px; font-weight: 700; color: #333; }
        .stat-box .label { font-size: 12px; color: #666; text-transform: uppercase; }
        .stat-box.new .num { color: #28a745; }
        .stat-box.updated .num { color: #ffc107; }
        .stat-box.deleted .num { color: #dc3545; }
        .message { background: #d4edda; color: #155724; padding: 15px; border-radius: 6px; margin: 15px 0; white-space: pre-wrap; }
        .error { background: #f8d7da; color: #721c24; padding: 15px; border-radius: 6px; margin: 15px 0; }
        .change-item { border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin: 10px 0; background: #fafafa; }
        .change-item.new { border-left: 4px solid #28a745; }
        .change-item.updated { border-left: 4px solid #ffc107; }
        .change-item.deleted { border-left: 4px solid #dc3545; }
        .badge.deleted { background: #dc3545; color: white; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; margin-right: 10px; }
        .badge.new { background: #28a745; color: white; }
        .badge.updated { background: #ffc107; color: #333; }
        .schema { color: #888; font-size: 12px; margin-left: 10px; }
        pre { background: #1e1e1e; color: #d4d4d4; padding: 15px; border-radius: 6px; font-size: 12px; max-height: 200px; overflow: auto; margin-top: 10px; }
        .actions { margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee; }
        .file-info { color: #666; font-size: 13px; margin: 10px 0; }
    </style>
</head>
<body>
<div class="container">
    <h1>Dataset Sync - Incremental Update</h1>

    <!-- Current Stats -->
    <div class="card">
        <h3>Current Database</h3>
        <?php $currentStats = getCurrentStats(); ?>
        <div class="stats">
            <div class="stat-box">
                <div class="num"><?= number_format($currentStats['matches']) ?></div>
                <div class="label">Matches</div>
            </div>
            <div class="stat-box">
                <div class="num"><?= number_format($currentStats['entities']) ?></div>
                <div class="label">Entities</div>
            </div>
        </div>
        <div class="file-info">
            Current dataset: <a href="<?= htmlspecialchars($latestUrl) ?>" target="_blank"><?= htmlspecialchars($latestUrl) ?></a>
        </div>
        <?php if ($latestUrl): ?>
        <div class="file-info" style="color: green;">
            Latest available: <a href="<?= htmlspecialchars($latestUrl) ?>" target="_blank"><?= htmlspecialchars($latestUrl) ?></a>
        </div>
        <?php endif; ?>
    </div>

    <!-- Controls -->
    <div class="card">
        <h3>Sync Controls</h3>
        <form method="post" id="sync-form">
            <button type="button" id="btn-download" class="btn btn-primary">
                Download New Dataset
            </button>
            <?php if (file_exists(LOCAL_NEW_FILE)): ?>
                <button type="submit" name="action" value="compare" class="btn btn-secondary"
                        <?= $isComparing ? 'disabled' : '' ?>>Compare with Database</button>
                <button type="submit" name="action" value="clear" class="btn btn-danger"
                        <?= $isComparing ? 'disabled' : '' ?>>Clear Download</button>
            <?php endif; ?>
        </form>

        <!-- Download Progress -->
        <div id="download-progress" class="card" style="display: none; margin-top: 15px; background: #f8f9fa;">
            <h4 id="dl-status" style="margin: 0 0 10px 0;">Downloading...</h4>
            <div style="background: #e9ecef; border-radius: 4px; height: 24px; overflow: hidden;">
                <div id="dl-bar" style="height: 100%; background: #28a745; width: 0%; transition: width 0.3s;"></div>
            </div>
            <div style="font-size: 12px; color: #666; margin-top: 8px;">
                <span id="dl-percent">0%</span> |
                <span id="dl-downloaded">0 MB</span> / <span id="dl-total">~ MB</span> |
                <span id="dl-rate">0 KB/s</span>
            </div>
        </div>

        <?php if (file_exists(LOCAL_NEW_FILE)): ?>
            <div class="file-info" id="file-ready">Downloaded file ready: <?= filesize(LOCAL_NEW_FILE) / 1024 / 1024 ?> MB</div>
        <?php endif; ?>
    </div>

    <!-- Live Progress -->
    <?php if ($isComparing): ?>
    <div class="card" id="progress-card">
        <h3>Comparison in Progress...</h3>
        <div id="progress" style="padding: 15px; background: #f8f9fa; border-radius: 6px; margin: 15px 0;">
            <div style="font-size: 14px; color: #666; margin-bottom: 10px;">
                Checked: <span id="prog-checked"><?= number_format($compareStatus['checked'] ?? 0) ?></span> |
                New: <span id="prog-new"><?= number_format($compareStatus['new'] ?? 0) ?></span> |
                Updated: <span id="prog-updated"><?= number_format($compareStatus['updated'] ?? 0) ?></span> |
                Unchanged: <span id="prog-unchanged"><?= number_format($compareStatus['unchanged'] ?? 0) ?></span>
            </div>
            <div style="background: #e9ecef; border-radius: 4px; height: 24px; overflow: hidden;">
                <div id="progress-bar" style="height: 100%; background: #007bff; width: 0%; transition: width 0.3s;"></div>
            </div>
            <div id="progress-eta" style="font-size: 12px; color: #666; margin-top: 8px;"></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Message -->
    <?php if ($message): ?>
        <div class="card">
            <?php if (strpos($message, 'Error') !== false): ?>
                <div class="error"><?= htmlspecialchars($message) ?></div>
            <?php else: ?>
                <div class="message"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($stats) && (!isset($stats['error']) || $stats['checked'] > 0)): ?>
    <div class="card">
        <h3>Comparison Results</h3>
        <div id="progress" style="padding: 10px; background: #f8f9fa; border-radius: 6px; margin-bottom: 15px; font-family: monospace;">
            Checked: <?= number_format($stats['checked'] ?? 0) ?> | New: <?= number_format($stats['new'] ?? 0) ?> | Updated: <?= number_format($stats['updated'] ?? 0) ?> | Unchanged: <?= number_format($stats['unchanged'] ?? 0) ?> | Deleted: <?= number_format($stats['deleted'] ?? 0) ?>
        </div>
        <div class="stats">
            <div class="stat-box new">
                <div class="num"><?= number_format($stats['new'] ?? 0) ?></div>
                <div class="label">New</div>
            </div>
            <div class="stat-box updated">
                <div class="num"><?= number_format($stats['updated'] ?? 0) ?></div>
                <div class="label">Updated</div>
            </div>
            <div class="stat-box">
                <div class="num"><?= number_format($stats['unchanged'] ?? 0) ?></div>
                <div class="label">Unchanged</div>
            </div>
            <div class="stat-box deleted">
                <div class="num"><?= number_format($stats['deleted'] ?? 0) ?></div>
                <div class="label">Deleted</div>
            </div>
        </div>
        <div class="file-info">Checked: <?= number_format($stats['checked'] ?? 0) ?> records</div>
    </div>
    <?php endif; ?>

    <!-- Changes List -->
    <?php if (!empty($changes)): ?>
    <div class="card">
        <h3>Changes to Apply (<?= count($changes) ?>)</h3>
        <div style="max-height: 400px; overflow-y: auto;">
            <?php foreach (array_slice($changes, 0, 100) as $change): ?>
                <?= previewChange($change) ?>
            <?php endforeach; ?>
        </div>
        <?php if (count($changes) > 100): ?>
            <div class="file-info">Showing first 100 of <?= count($changes) ?> changes</div>
        <?php endif; ?>

        <div class="actions">
            <form method="post">
                <button type="submit" name="action" value="apply" class="btn btn-success"
                        onclick="return confirm('Apply <?= count($changes) ?> changes to database?')">
                    Approve & Apply Changes
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <a href="index.php" class="btn btn-secondary">Back to Search</a>
    </div>
</div>

<!-- Download Progress JavaScript -->
<script>
(function() {
    const downloadBtn = document.getElementById('btn-download');
    const downloadProgress = document.getElementById('download-progress');
    const dlBar = document.getElementById('dl-bar');
    const dlStatus = document.getElementById('dl-status');
    const dlPercent = document.getElementById('dl-percent');
    const dlDownloaded = document.getElementById('dl-downloaded');
    const dlTotal = document.getElementById('dl-total');
    const dlRate = document.getElementById('dl-rate');

    if (downloadBtn) {
        downloadBtn.addEventListener('click', function() {
            // Get latest URL
            fetch('sync.php?action=getUrl')
                .then(r => r.json())
                .then(data => {
                    startDownload(data.url);
                })
                .catch(err => {
                    alert('Error getting URL: ' + err);
                });
        });
    }

    function startDownload(url) {
        downloadBtn.disabled = true;
        downloadProgress.style.display = 'block';
        dlStatus.textContent = 'Starting download...';
        dlStatus.style.color = '#333';
        dlBar.style.width = '0%';
        dlBar.style.background = '#28a745';
        dlPercent.textContent = '0%';
        dlDownloaded.textContent = '0 MB';
        dlTotal.textContent = '~ MB';
        dlRate.textContent = '0 KB/s';

        // Use a background download approach - submit form to iframe
        const iframe = document.createElement('iframe');
        iframe.style.display = 'none';
        iframe.name = 'download-frame';
        document.body.appendChild(iframe);

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'download.php';
        form.target = 'download-frame';

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'url';
        input.value = url;
        form.appendChild(input);

        document.body.appendChild(form);
        form.submit();

        // Clean up
        setTimeout(() => {
            document.body.removeChild(form);
        }, 100);

        // Poll for progress
        pollFileProgress();
    }

    let downloadPollInterval = null;

    function pollFileProgress() {
        // Check download progress file
        fetch('download.php?t=' + Date.now())
            .then(r => r.json())
            .then(data => {
                if (data.status === 'downloading' || data.status === 'starting') {
                    const percent = data.percent || 0;
                    const downloaded = data.bytesDownloaded || 0;
                    const total = data.totalBytes || 0;
                    const rate = data.rate || 0;

                    // Show bar at 50% if total unknown, otherwise show actual percent
                    const displayPercent = total > 0 ? percent : 50;
                    dlBar.style.width = Math.min(displayPercent, 99) + '%';
                    dlPercent.textContent = total > 0 ? percent + '%' : '~%';
                    dlDownloaded.textContent = formatBytes(downloaded);
                    dlRate.textContent = formatBytes(rate) + '/s';

                    if (total > 0) {
                        dlTotal.textContent = formatBytes(total);
                    } else {
                        // Estimate ~400MB for OpenSanctions dataset
                        const estimated = 400 * 1024 * 1024;
                        const estPercent = Math.min(99, Math.round((downloaded / estimated) * 100));
                        dlBar.style.width = estPercent + '%';
                        dlPercent.textContent = '~' + estPercent + '%';
                    }

                    // Continue polling
                    downloadPollInterval = setTimeout(pollFileProgress, 500);
                } else if (data.status === 'done') {
                    dlBar.style.width = '100%';
                    dlPercent.textContent = '100%';
                    dlDownloaded.textContent = dlTotal.textContent;
                    dlStatus.textContent = 'Download Complete!';
                    dlStatus.style.color = '#28a745';

                    // Reload page after 1.5s
                    setTimeout(function() { location.reload(); }, 1500);
                } else if (data.status === 'error') {
                    dlStatus.textContent = 'Error: ' + (data.message || 'Unknown');
                    dlStatus.style.color = '#dc3545';
                    downloadBtn.disabled = false;
                } else {
                    // idle or unknown - check if file exists
                    downloadPollInterval = setTimeout(pollFileProgress, 500);
                }
            })
            .catch(function() {
                // On error, keep polling
                downloadPollInterval = setTimeout(pollFileProgress, 1000);
            });
    }

    function formatBytes(bytes) {
        if (bytes === 0) return '0 B';
        const k = 1024;
        const sizes = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
    }
})();
</script>

<?php if ($isComparing): ?>
<script>
(function() {
    const COMPARE_PROGRESS_FILE = 'compare_progress.json';
    const COMPARE_RESULT_FILE = 'compare_result.json';
    const startTime = <?= $compareStatus['startTime'] ?? time() ?>;

    function updateProgress(data) {
        if (data.status === 'done') {
            document.getElementById('progress-card').innerHTML =
                '<h3 style="color: #28a745;">Comparison Complete!</h3>' +
                '<div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">' +
                'Found ' + data.new + ' new, ' + data.updated + ' updated records. Reloading...' +
                '</div>';
            setTimeout(function() { location.reload(); }, 1500);
            return;
        }
        if (data.status === 'error') {
            document.getElementById('progress-card').innerHTML =
                '<h3 style="color: #dc3545;">Error</h3>' +
                '<div class="error">' + data.message + '</div>';
            return;
        }
        if (data.status === 'running') {
            document.getElementById('prog-checked').textContent = data.checked.toLocaleString();
            document.getElementById('prog-new').textContent = data.new.toLocaleString();
            document.getElementById('prog-updated').textContent = data.updated.toLocaleString();
            document.getElementById('prog-unchanged').textContent = data.unchanged.toLocaleString();

            // Estimate progress based on time elapsed
            const elapsed = Math.max(1, Math.floor((Date.now() / 1000) - startTime));
            const rate = data.checked / elapsed;
            if (rate > 100) {
                document.getElementById('progress-eta').textContent =
                    'Processing ~' + Math.floor(rate).toLocaleString() + ' records/sec';
            }
        }
    }

    function poll() {
        fetch(COMPARE_PROGRESS_FILE + '?t=' + Date.now())
            .then(r => r.json())
            .then(updateProgress)
            .catch(function() {});
    }

    // Poll every second
    setInterval(poll, 1000);
    poll();
})();
</script>
<?php endif; ?>
</body>
</html>