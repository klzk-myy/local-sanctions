<?php
/**
 * Search API Endpoint
 * GET /api/search?q={name}&dob={date}&id={number}&page={n}
 * Returns JSON response for programmatic access
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);

header('Content-Type: application/json');
header('Cache-Control: no-cache');

require_once __DIR__ . '/../lib/search.php';

try {
    $params = [
        'name' => $_GET['q'] ?? $_GET['name'] ?? '',
        'dob' => $_GET['dob'] ?? '',
        'id_number' => $_GET['id'] ?? $_GET['id_number'] ?? '',
        'country' => $_GET['country'] ?? ''
    ];

    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $perPage = isset($_GET['per_page']) ? min(100, max(1, (int)$_GET['per_page'])) : 10;

    $results = searchMatches($params, $page, $perPage);

    echo json_encode([
        'success' => true,
        'data' => $results
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error'
    ]);
}