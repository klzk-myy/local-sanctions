<?php
/**
 * Main Search Page
 * Single page with search bar and paginated results
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/lib/search.php';

$searchParams = [
    'name' => $_GET['name'] ?? '',
    'dob' => $_GET['dob'] ?? '',
    'id_number' => $_GET['id_number'] ?? '',
    'country' => $_GET['country'] ?? ''
];

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;

$results = ['matches' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 0];

// Only search if at least one field is filled
if (!empty(array_filter($searchParams))) {
    $results = searchMatches($searchParams, $page, $perPage);
}

$selectedEntity = null;
if (isset($_GET['detail']) && is_numeric($_GET['detail'])) {
    $selectedEntity = getEntityFullJson((int)$_GET['detail']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sanctions List Search</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="container">
    <h1>Sanctions List Search</h1>

    <!-- Search Form -->
    <form method="get" class="search-form">
        <div class="form-row">
            <div class="form-group">
                <label for="name">Name</label>
                <input type="text" id="name" name="name" value="<?= htmlspecialchars($searchParams['name']) ?>" placeholder="Enter name to search">
            </div>
            <div class="form-group">
                <label for="dob">Date of Birth</label>
                <input type="date" id="dob" name="dob" value="<?= htmlspecialchars($searchParams['dob']) ?>">
            </div>
            <div class="form-group">
                <label for="id_number">ID Number</label>
                <input type="text" id="id_number" name="id_number" value="<?= htmlspecialchars($searchParams['id_number']) ?>" placeholder="Tax/Registration ID">
            </div>
            <div class="form-group">
                <label for="country">Country</label>
                <input type="text" id="country" name="country" value="<?= htmlspecialchars($searchParams['country']) ?>" placeholder="e.g., US, RU" maxlength="2">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Search</button>
        <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-secondary">Clear</a>
    </form>

    <!-- Results Section -->
    <div class="results-section">
        <?php if (!empty(array_filter($searchParams))): ?>
            <div class="results-header">
                <span class="results-count"><?= number_format($results['total']) ?> result(s) found</span>
            </div>

            <?php if (empty($results['matches'])): ?>
                <p class="no-results">No matches found. Try different search criteria.</p>
            <?php else: ?>
                <table class="results-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>DOB / ID</th>
                            <th>Country</th>
                            <th>Schema</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results['matches'] as $row): ?>
                        <tr class="clickable-row" data-href="?<?= http_build_query(array_merge($_GET, ['detail' => $row['id'], 'page' => $page])) ?>">
                            <td><?= htmlspecialchars($row['caption']) ?></td>
                            <td>
                                <?php if (!empty($row['dob'])): ?>
                                    DOB: <?= htmlspecialchars($row['dob']) ?>
                                <?php endif; ?>
                                <?php if (!empty($row['id_number'])): ?>
                                    <br><small>ID: <?= htmlspecialchars($row['id_number']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($row['country'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($row['schema_type']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($results['total_pages'] > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-link">&laquo; Previous</a>
                    <?php endif; ?>

                    <?php for ($p = max(1, $page - 2); $p <= min($results['total_pages'], $page + 2); $p++): ?>
                        <?php if ($p == $page): ?>
                            <span class="page-link active"><?= $p ?></span>
                        <?php else: ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>" class="page-link"><?= $p ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $results['total_pages']): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-link">Next &raquo;</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Detail Modal/Panel -->
    <?php if ($selectedEntity): ?>
    <div class="modal-overlay" onclick="window.location.href='?<?= http_build_query(array_diff_key($_GET, ['detail' => ''])) ?>'">
        <div class="modal-content" onclick="event.stopPropagation()">
            <div class="modal-header">
                <h2><?= htmlspecialchars($selectedEntity['caption'] ?? 'Entity Details') ?></h2>
                <a href="?<?= http_build_query(array_diff_key($_GET, ['detail' => ''])) ?>" class="modal-close">&times;</a>
            </div>
            <div class="modal-body">
                <pre><?= json_encode($selectedEntity, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?></pre>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.clickable-row').forEach(function(row) {
        row.style.cursor = 'pointer';
        row.addEventListener('click', function() {
            window.location.href = row.dataset.href;
        });
    });
});
</script>
</body>
</html>