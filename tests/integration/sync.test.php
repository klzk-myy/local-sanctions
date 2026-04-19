<?php
/**
 * Integration tests for sync logic
 *
 * Note: These tests require a test database with the schema applied.
 * Run manually after setting up test database.
 */

require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/extraction.php';

class SyncIntegrationTest {
    private $db;

    public function setUp(): void {
        // Connect to test database
        $this->db = new mysqli('localhost', 'root', 'Klzk@9199', 'sanctions_db_test');
    }

    public function testExternalIdStoredOnNewRecord(): void {
        // Insert a new record via sync logic
        // Verify external_id is stored in entities table
    }

    public function testUpdatedRecordSyncsMatchesTable(): void {
        // Update an entity's JSON
        // Run applyChanges
        // Verify matches.name was updated
    }

    public function testDeletedRecordRemovesFromBothTables(): void {
        // Delete a record from entities
        // Verify matches row is also deleted
    }

    public function testWildcardSearchLiteralMatch(): void {
        // Search for "100%" should not match "100x"
        // Search for "John_Doe" should not match "JohnXDoe"
    }
}

// Run if executed directly
if (php_sapi_name() === 'cli') {
    $test = new SyncIntegrationTest();
    echo "Integration tests require manual database setup.\n";
    echo "See tests/integration/sync.test.php for test skeleton.\n";
}
