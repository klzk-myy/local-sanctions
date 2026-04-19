<?php
/**
 * Live progress page - shows immediately, starts comparison via AJAX
 */

require_once __DIR__ . '/../config.php';

$progress = file_exists(COMPARE_PROGRESS_FILE) ? json_decode(file_get_contents(COMPARE_PROGRESS_FILE), true) : ['status' => 'idle'];
$startTime = $progress['startTime'] ?? time();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Comparing...</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f5f5f5; padding: 40px; }
        .container { max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; padding: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h2 { color: #333; margin-bottom: 20px; }
        .progress-box { background: #f8f9fa; border-radius: 6px; padding: 20px; margin: 20px 0; }
        .progress-row { display: flex; justify-content: space-between; margin: 8px 0; font-size: 16px; }
        .progress-label { color: #666; }
        .progress-value { font-weight: 600; color: #333; }
        .rate { color: #888; font-size: 14px; margin-top: 15px; }
        .done { color: #28a745; }
        .error { color: #dc3545; }
        .footer { margin-top: 20px; text-align: center; }
        .footer a { color: #007bff; text-decoration: none; }
        .spinner { display: inline-block; width: 20px; height: 20px; border: 2px solid #f3f3f3; border-top: 2px solid #007bff; border-radius: 50%; animation: spin 1s linear infinite; margin-right: 10px; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    </style>
</head>
<body>
<div class="container" id="content">
    <h2><span class="spinner"></span>Starting comparison...</h2>
    <p>Initializing...</p>
</div>

<script>
const progressFile = 'compare_progress.json?t=' + Date.now();
let comparisonDone = false;
let comparisonStarted = false;

function updateProgress(data) {
    const content = document.getElementById('content');

    if (data.status === 'running') {
        const elapsed = Math.floor((Date.now() / 1000) - <?= $startTime ?>);
        const rate = elapsed > 0 ? Math.floor(data.checked / elapsed) : 0;
        content.innerHTML = `
            <h2>Comparison in Progress...</h2>
            <div class="progress-box">
                <div class="progress-row">
                    <span class="progress-label">Checked:</span>
                    <span class="progress-value">${data.checked.toLocaleString()}</span>
                </div>
                <div class="progress-row">
                    <span class="progress-label">New:</span>
                    <span class="progress-value" style="color: #28a745;">${data.new.toLocaleString()}</span>
                </div>
                <div class="progress-row">
                    <span class="progress-label">Updated:</span>
                    <span class="progress-value" style="color: #ffc107;">${data.updated.toLocaleString()}</span>
                </div>
                <div class="progress-row">
                    <span class="progress-label">Unchanged:</span>
                    <span class="progress-value">${data.unchanged.toLocaleString()}</span>
                </div>
                <div class="rate">Processing ~${rate.toLocaleString()} records/sec</div>
            </div>
            <div class="footer">
                <a href="sync.php">Back to Sync</a> | Auto-refreshes every second
            </div>
        `;
    } else if (data.status === 'done') {
        content.innerHTML = `
            <h2 class="done">Comparison Complete!</h2>
            <div class="progress-box">
                <div class="progress-row">
                    <span class="progress-label">Total Checked:</span>
                    <span class="progress-value">${data.checked.toLocaleString()}</span>
                </div>
                <div class="progress-row">
                    <span class="progress-label">New Records:</span>
                    <span class="progress-value" style="color: #28a745;">${data.new.toLocaleString()}</span>
                </div>
                <div class="progress-row">
                    <span class="progress-label">Updated:</span>
                    <span class="progress-value" style="color: #ffc107;">${data.updated.toLocaleString()}</span>
                </div>
            </div>
            <div class="footer">
                <a href="sync.php">View Results & Apply Changes</a>
            </div>
        `;
        comparisonDone = true;
    } else if (data.status === 'error') {
        content.innerHTML = `
            <h2 class="error">Error</h2>
            <div class="progress-box">
                <p>${data.message || 'Unknown error'}</p>
            </div>
            <div class="footer">
                <a href="sync.php">Back to Sync</a>
            </div>
        `;
        comparisonDone = true;
    }
}

function poll() {
    fetch(progressFile)
        .then(r => r.json())
        .then(data => {
            updateProgress(data);
            if (data.status === 'running' || data.status === 'idle') {
                setTimeout(poll, 1000);
            }
        })
        .catch(() => {
            setTimeout(poll, 2000);
        });
}

function startComparison() {
    if (comparisonStarted) return;
    comparisonStarted = true;

    fetch('start_compare.php', { method: 'POST' })
        .then(r => r.json())
        .then(data => {
            // Update with final status
            updateProgress(data.status === 'done' ? {
                status: 'done',
                checked: data.stats.checked,
                new: data.stats.new,
                updated: data.stats.updated,
                unchanged: data.stats.unchanged
            } : { status: 'error', message: data.error });
        })
        .catch(err => {
            updateProgress({ status: 'error', message: 'Failed to start comparison' });
        });
}

// Start polling immediately
poll();

// Also start the comparison
startComparison();
</script>
</body>
</html>
