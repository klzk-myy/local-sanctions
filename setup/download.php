<?php
/**
 * Download API Endpoint
 * Downloads file with progress tracking via JSON streaming
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');
header('Cache-Control: no-cache');

$progressFile = SETUP_DIR . '/download_progress.json';

// Handle POST to start download
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $remoteUrl = $_POST['url'] ?? '';

    if (empty($remoteUrl)) {
        echo json_encode(['status' => 'error', 'message' => 'No URL provided']);
        exit;
    }

    // Initialize progress
    $progress = [
        'status' => 'starting',
        'bytesDownloaded' => 0,
        'totalBytes' => 0,
        'percent' => 0,
        'rate' => 0,
        'startTime' => time()
    ];
    file_put_contents($progressFile, json_encode($progress));

    // Get file size first
    $context = stream_context_create(['http' => ['method' => 'HEAD', 'timeout' => 30]]);
    $headers = @get_headers($remoteUrl, true, $context);

    $totalBytes = 0;
    if ($headers && isset($headers['Content-Length'])) {
        $totalBytes = is_array($headers['Content-Length']) ? end($headers['Content-Length']) : $headers['Content-Length'];
    }

    // Start download
    $progress['status'] = 'downloading';
    $progress['totalBytes'] = $totalBytes;
    file_put_contents($progressFile, json_encode($progress));

    // Clear output buffer for streaming
    while (ob_get_level()) ob_end_clean();

    // Open remote file
    $context = stream_context_create([
        'http' => [
            'timeout' => 600,
            'follow_location' => 1,
            'max_redirects' => 5
        ]
    ]);

    $remote = @fopen($remoteUrl, 'r', false, $context);
    if (!$remote) {
        $progress['status'] = 'error';
        $progress['message'] = 'Cannot open remote URL';
        file_put_contents($progressFile, json_encode($progress));
        echo json_encode($progress);
        exit;
    }

    // Create local file
    $local = fopen(LOCAL_NEW_FILE, 'w');
    if (!$local) {
        $progress['status'] = 'error';
        $progress['message'] = 'Cannot create local file';
        file_put_contents($progressFile, json_encode($progress));
        echo json_encode($progress);
        exit;
    }

    $bytesDownloaded = 0;
    $lastUpdate = time();
    $lastBytes = 0;

    while (!feof($remote)) {
        $chunk = fread($remote, 65536); // 64KB chunks
        if ($chunk === false) break;

        fwrite($local, $chunk);
        $bytesDownloaded += strlen($chunk);

        // Update progress every 0.5 seconds
        if (time() - $lastUpdate >= 0.5) {
            $elapsed = time() - $progress['startTime'];
            $rate = $elapsed > 0 ? round($bytesDownloaded / $elapsed) : 0;
            $percent = $totalBytes > 0 ? round(($bytesDownloaded / $totalBytes) * 100) : 0;

            $progress['bytesDownloaded'] = $bytesDownloaded;
            $progress['percent'] = min(100, $percent);
            $progress['rate'] = $rate;
            $progress['status'] = 'downloading';

            file_put_contents($progressFile, json_encode($progress));

            // Stream progress update
            echo json_encode($progress) . "\n";
            flush();
            ob_flush();

            $lastUpdate = time();
        }
    }

    fclose($remote);
    fclose($local);

    // Final status
    $progress['status'] = 'done';
    $progress['bytesDownloaded'] = $bytesDownloaded;
    $progress['percent'] = 100;
    $progress['rate'] = $bytesDownloaded / max(1, time() - $progress['startTime']);
    file_put_contents($progressFile, json_encode($progress));

    echo json_encode($progress) . "\n";
    exit;
}

// Handle GET to check progress
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (file_exists($progressFile)) {
        $content = file_get_contents($progressFile);
        $progress = json_decode($content, true);
        if ($progress === null && $content !== '') {
            // JSON decode error, return default
            $progress = ['status' => 'error', 'message' => 'Invalid progress file'];
        }
        echo json_encode($progress);
    } else {
        echo json_encode(['status' => 'idle']);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
