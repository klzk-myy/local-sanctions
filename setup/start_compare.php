<?php
/**
 * Start comparison synchronously (called via AJAX)
 * Updates progress file during execution
 */

ini_set('max_execution_time', 600);
ini_set('implicit_flush', '1');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/db.php';

$startTime = time();
file_put_contents(COMPARE_PROGRESS_FILE, json_encode([
    'status' => 'running',
    'checked' => 0,
    'new' => 0,
    'updated' => 0,
    'unchanged' => 0,
    'startTime' => $startTime,
    'lastUpdate' => time()
]));

if (!file_exists(LOCAL_NEW_FILE)) {
    file_put_contents(COMPARE_PROGRESS_FILE, json_encode([
        'status' => 'error',
        'message' => 'No downloaded file found',
        'lastUpdate' => time()
    ]));
    echo json_encode(['error' => 'No downloaded file found']);
    exit;
}

$db = getDB();
$changes = [];
$stats = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'checked' => 0, 'deleted' => 0];
$allSeenExternalIds = [];
$changeCount = 0;

$fp = fopen(LOCAL_NEW_FILE, 'r');
if (!$fp) {
    file_put_contents(COMPARE_PROGRESS_FILE, json_encode([
        'status' => 'error',
        'message' => 'Cannot open downloaded file',
        'lastUpdate' => time()
    ]));
    echo json_encode(['error' => 'Cannot open downloaded file']);
    exit;
}

$batch = [];
$lastProgressUpdate = 0;

while (!feof($fp)) {
    $line = fgets($fp);
    if (trim($line) === '') continue;

    $record = json_decode($line, true);
    if (!$record || !isset($record['caption'])) continue;

    $batch[] = $record;
    $stats['checked']++;

    if (isset($record['id'])) {
        $allSeenExternalIds[$record['id']] = true;
    }

    if (count($batch) >= COMPARE_BATCH_SIZE) {
        $result = processBatch($db, $batch);
        $stats['new'] += $result['new'];
        $stats['updated'] += $result['updated'];
        $stats['unchanged'] += $result['unchanged'];

        if ($changeCount < MAX_CHANGES_TO_STORE) {
            foreach ($result['changes'] as $c) {
                if ($changeCount >= MAX_CHANGES_TO_STORE) break;
                $changes[] = $c;
                $changeCount++;
            }
        }
        $batch = [];

        // Update progress file every 500 records
        if ($stats['checked'] - $lastProgressUpdate >= 500) {
            $lastProgressUpdate = $stats['checked'];
            file_put_contents(COMPARE_PROGRESS_FILE, json_encode([
                'status' => 'running',
                'checked' => $stats['checked'],
                'new' => $stats['new'],
                'updated' => $stats['updated'],
                'unchanged' => $stats['unchanged'],
                'deleted' => $stats['deleted'],
                'startTime' => $startTime,
                'lastUpdate' => time()
            ]));
            flush();
        }
    }
}

// Process remaining
if (!empty($batch)) {
    $result = processBatch($db, $batch);
    $stats['new'] += $result['new'];
    $stats['updated'] += $result['updated'];
    $stats['unchanged'] += $result['unchanged'];

    if ($changeCount < MAX_CHANGES_TO_STORE) {
        foreach ($result['changes'] as $c) {
            if ($changeCount >= MAX_CHANGES_TO_STORE) break;
            $changes[] = $c;
            $changeCount++;
        }
    }
}

fclose($fp);

// Detect deleted records - entities in DB that weren't in the downloaded file
if (!empty($allSeenExternalIds)) {
    $placeholders = implode(',', array_fill(0, count($allSeenExternalIds), '?'));
    $sql = "SELECT id, match_id, external_id FROM entities WHERE external_id IS NOT NULL AND external_id NOT IN ($placeholders)";
    $stmt = $db->prepare($sql);
    $stmt->bind_param(str_repeat('s', count($allSeenExternalIds)), ...array_keys($allSeenExternalIds));
    $stmt->execute();
    $deleted = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($deleted as $del) {
        $changes[] = [
            'type' => 'deleted',
            'entity_id' => $del['id'],
            'match_id' => $del['match_id'],
            'external_id' => $del['external_id']
        ];
        $stats['deleted']++;
    }
}

// Save result
file_put_contents(COMPARE_RESULT_FILE, json_encode(['changes' => $changes, 'stats' => $stats]));

// Mark complete
file_put_contents(COMPARE_PROGRESS_FILE, json_encode([
    'status' => 'done',
    'checked' => $stats['checked'],
    'new' => $stats['new'],
    'updated' => $stats['updated'],
    'unchanged' => $stats['unchanged'],
    'deleted' => $stats['deleted'],
    'startTime' => $startTime,
    'lastUpdate' => time()
]));

echo json_encode(['status' => 'done', 'stats' => $stats]);

function processBatch($db, array $batch): array {
    $result = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'changes' => []];

    $externalIds = array_column($batch, 'id');
    $placeholders = implode(',', array_fill(0, count($externalIds), '?'));

    $sql = "SELECT id, match_id, external_id, caption, md5(full_json) as hash FROM entities WHERE external_id IN ($placeholders)";
    $stmt = $db->prepare($sql);
    $stmt->bind_param(str_repeat('s', count($externalIds)), ...$externalIds);
    $stmt->execute();
    $dbResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $existing = [];
    foreach ($dbResults as $row) {
        $existing[$row['external_id']] = $row;
    }

    foreach ($batch as $record) {
        $caption = $record['caption'];
        $externalId = $record['id'];
        $fullJson = json_encode($record, JSON_UNESCAPED_UNICODE);
        $newHash = md5($fullJson);

        if (!isset($existing[$externalId])) {
            $result['new']++;
            $result['changes'][] = [
                'type' => 'new',
                'caption' => $caption,
                'external_id' => $record['id'],
                'new_json' => $fullJson,
                'schema' => $record['schema'] ?? 'Person',
                'datasets' => $record['datasets'] ?? [],
                'target' => $record['target'] ?? true,
                'properties' => $record['properties'] ?? []
            ];
        } elseif ($existing[$externalId]['hash'] !== $newHash) {
            $result['updated']++;
            $result['changes'][] = [
                'type' => 'updated',
                'caption' => $caption,
                'external_id' => $record['id'],
                'new_json' => $fullJson,
                'properties' => $record['properties'] ?? [],
                'match_id' => $existing[$externalId]['match_id'],
                'entity_id' => $existing[$externalId]['id']
            ];
        } else {
            $result['unchanged']++;
        }
    }

    return $result;
}
