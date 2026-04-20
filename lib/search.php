<?php
/**
 * Search Library
 * Handles search queries with MySQLi prepared statements
 */

require_once __DIR__ . '/db.php';

/**
 * Search matches with pagination
 */
function searchMatches(array $params, int $page = 1, int $perPage = 10): array {
    $db = getDB();

    // Build WHERE clause dynamically
    $conditions = [];
    $types = '';
    $values = [];

    if (!empty($params['name'])) {
        $conditions[] = "name LIKE ?";
        $types .= 's';
        // Escape LIKE wildcards manually - prepared statement handles the rest
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $params['name']);
        $values[] = '%' . $escaped . '%';
    }

    if (!empty($params['dob'])) {
        $conditions[] = "dob = ?";
        $types .= 's';
        $values[] = $params['dob'];
    }

    if (!empty($params['id_number'])) {
        $conditions[] = "id_number = ?";
        $types .= 's';
        $values[] = $params['id_number'];
    }

    if (!empty($params['country'])) {
        $conditions[] = "country = ?";
        $types .= 's';
        $values[] = $params['country'];
    }

    // Default: no conditions returns empty
    $whereClause = '';
    if (!empty($conditions)) {
        $whereClause = 'WHERE ' . implode(' AND ', $conditions);
    }

    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM matches $whereClause";
    $countStmt = $db->prepare($countSql);
    if (!empty($types)) {
        $countStmt->bind_param($types, ...$values);
    }
    $countStmt->execute();
    $total = $countStmt->get_result()->fetch_assoc()['total'];

    // Get results with pagination
    $offset = ($page - 1) * $perPage;
    $limit = (int)$perPage;

    $sql = "SELECT m.*, e.schema_type, e.caption, e.dataset, e.is_target
            FROM matches m
            JOIN entities e ON e.match_id = m.id
            $whereClause
            ORDER BY m.name ASC
            LIMIT ? OFFSET ?";

    $types2 = $types . 'ii';
    $values2 = $values;
    $values2[] = $limit;
    $values2[] = $offset;

    $stmt = $db->prepare($sql);
    $stmt->bind_param($types2, ...$values2);
    $stmt->execute();
    $results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    return [
        'matches' => $results,
        'total' => (int)$total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => ceil($total / $perPage)
    ];
}

/**
 * Get full JSON for entity
 */
function getEntityFullJson(int $entityId): ?array {
    $db = getDB();
    $stmt = $db->prepare("SELECT full_json FROM entities WHERE id = ?");
    $stmt->bind_param('i', $entityId);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    if ($result) {
        return json_decode($result['full_json'], true);
    }
    return null;
}