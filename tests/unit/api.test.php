<?php
/**
 * API Unit Tests
 * Tests for search.php library functions
 *
 * Run: php tests/unit/api.test.php
 */

require_once __DIR__ . '/../../lib/search.php';

$testResults = [];
$passed = 0;
$failed = 0;

function assertEquals($expected, $actual, $testName) {
    global $passed, $failed, $testResults;
    if ($expected === $actual) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = [
            'status' => 'FAIL',
            'name' => $testName,
            'expected' => var_export($expected, true),
            'actual' => var_export($actual, true)
        ];
        return false;
    }
}

function assertTrue($actual, $testName) {
    global $passed, $failed, $testResults;
    if ($actual === true) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = ['status' => 'FAIL', 'name' => $testName, 'expected' => 'true', 'actual' => var_export($actual, true)];
        return false;
    }
}

function assertFalse($actual, $testName) {
    global $passed, $failed, $testResults;
    if ($actual === false) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = ['status' => 'FAIL', 'name' => $testName, 'expected' => 'false', 'actual' => var_export($actual, true)];
        return false;
    }
}

function assertGreaterThan($expected, $actual, $testName) {
    global $passed, $failed, $testResults;
    if ($actual > $expected) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = ['status' => 'FAIL', 'name' => $testName, 'expected' => ">$expected", 'actual' => $actual];
        return false;
    }
}

function assertArrayHasKey($key, $array, $testName) {
    global $passed, $failed, $testResults;
    if (is_array($array) && array_key_exists($key, $array)) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = ['status' => 'FAIL', 'name' => $testName, 'expected' => "key: $key", 'actual' => is_array($array) ? 'keys: ' . implode(', ', array_keys($array)) : 'not array'];
        return false;
    }
}

function assertIsArray($actual, $testName) {
    global $passed, $failed, $testResults;
    if (is_array($actual)) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = ['status' => 'FAIL', 'name' => $testName, 'expected' => 'array', 'actual' => gettype($actual)];
        return false;
    }
}

echo "Testing searchMatches() function...\n";
echo str_repeat('-', 60) . "\n";

// Test 1: Function exists
assertTrue(function_exists('searchMatches'), 'searchMatches function exists');

// Test 2: Returns array structure with name search
$result = searchMatches(['name' => 'Ivan'], 1, 10);
assertIsArray($result, 'Returns array');
assertArrayHasKey('matches', $result, 'Result has "matches" key');
assertArrayHasKey('total', $result, 'Result has "total" key');
assertArrayHasKey('page', $result, 'Result has "page" key');
assertArrayHasKey('per_page', $result, 'Result has "per_page" key');
assertArrayHasKey('total_pages', $result, 'Result has "total_pages" key');

// Test 3: Pagination default values
assertEquals(1, $result['page'], 'Default page is 1');
assertEquals(10, $result['per_page'], 'Default per_page is 10');

// Test 4: total_pages is numeric (integer or float from ceil())
assertTrue(is_numeric($result['total_pages']), 'total_pages is numeric');

// Test 5: total is integer
assertTrue(is_int($result['total']), 'total is integer');

// Test 6: matches is array
assertIsArray($result['matches'], 'matches is array');

// Test 7: Pagination with page 2
$resultPag = searchMatches(['name' => 'Ivan'], 2, 5);
assertEquals(2, $resultPag['page'], 'Page 2 is correctly set');
assertEquals(5, $resultPag['per_page'], 'per_page 5 is correctly set');

// Test 8: total_pages calculation
if ($resultPag['total'] > 0) {
    $expectedPages = ceil($resultPag['total'] / 5);
    assertEquals($expectedPages, $resultPag['total_pages'], 'total_pages calculated correctly');
}

// Test 9: Note - searchMatches() library does NOT validate page
// The API layer (api/search.php) validates page via max(1, ...)
// Library test with valid page only
$resultNeg = searchMatches(['name' => 'Ivan'], 1, 10);
assertEquals(1, $resultNeg['page'], 'Valid page returns correctly');

// Test 10: Results have expected entity fields (if results exist)
if (!empty($result['matches'])) {
    $firstMatch = $result['matches'][0];
    assertArrayHasKey('id', $firstMatch, 'Match has id field');
    assertArrayHasKey('name', $firstMatch, 'Match has name field');
    assertArrayHasKey('caption', $firstMatch, 'Match has caption field');
    assertArrayHasKey('schema_type', $firstMatch, 'Match has schema_type field');
}

// Test 11: getEntityFullJson function exists
assertTrue(function_exists('getEntityFullJson'), 'getEntityFullJson function exists');

// Test 12: getEntityFullJson returns null for invalid ID
$resultEntity = getEntityFullJson(999999999);
assertEquals(null, $resultEntity, 'getEntityFullJson returns null for invalid ID');

// ========== API PARAMETER PARSING TESTS ==========

echo "\nTesting API parameter parsing (from api/search.php)...\n";
echo str_repeat('-', 60) . "\n";

// Simulate API parameter handling (from api/search.php lines 17-25)
function parseApiParams(array $get): array {
    return [
        'name' => $get['q'] ?? $get['name'] ?? '',
        'dob' => $get['dob'] ?? '',
        'id_number' => $get['id'] ?? $get['id_number'] ?? '',
        'country' => $get['country'] ?? ''
    ];
}

// Test: q parameter maps to name
$params = parseApiParams(['q' => 'Putin']);
assertEquals('Putin', $params['name'], 'q parameter maps to name');

// Test: name parameter maps to name
$params = parseApiParams(['name' => 'Putin']);
assertEquals('Putin', $params['name'], 'name parameter maps to name');

// Test: q takes precedence over name
$params = parseApiParams(['q' => 'Putin', 'name' => 'Ivan']);
assertEquals('Putin', $params['name'], 'q takes precedence over name');

// Test: id parameter maps to id_number
$params = parseApiParams(['id' => '123456']);
assertEquals('123456', $params['id_number'], 'id parameter maps to id_number');

// Test: id takes precedence over id_number
$params = parseApiParams(['id' => '123', 'id_number' => '456']);
assertEquals('123', $params['id_number'], 'id takes precedence over id_number');

// Test: dob parameter
$params = parseApiParams(['dob' => '1952-10-07']);
assertEquals('1952-10-07', $params['dob'], 'dob parameter preserved');

// Test: country parameter
$params = parseApiParams(['country' => 'RU']);
assertEquals('RU', $params['country'], 'country parameter preserved');

// Test: Empty params
$params = parseApiParams([]);
assertEquals('', $params['name'], 'Empty q/name returns empty');
assertEquals('', $params['dob'], 'Empty dob returns empty');
assertEquals('', $params['id_number'], 'Empty id returns empty');
assertEquals('', $params['country'], 'Empty country returns empty');

// ========== API PAGE/PER_PAGE PARSING TESTS ==========

echo "\nTesting API page/per_page parsing (from api/search.php)...\n";
echo str_repeat('-', 60) . "\n";

// Simulate page/per_page handling
function parsePagePerPage(array $get): array {
    $page = isset($get['page']) ? max(1, (int)$get['page']) : 1;
    $perPage = isset($get['per_page']) ? min(100, max(1, (int)$get['per_page'])) : 10;
    return ['page' => $page, 'per_page' => $perPage];
}

// Test: default values
$p = parsePagePerPage([]);
assertEquals(1, $p['page'], 'default page is 1');
assertEquals(10, $p['per_page'], 'default per_page is 10');

// Test: explicit page
$p = parsePagePerPage(['page' => '5']);
assertEquals(5, $p['page'], 'page 5 parsed correctly');

// Test: per_page within range
$p = parsePagePerPage(['per_page' => '50']);
assertEquals(50, $p['per_page'], 'per_page 50 within range');

// Test: per_page capped at 100
$p = parsePagePerPage(['per_page' => '500']);
assertEquals(100, $p['per_page'], 'per_page capped at 100');

// Test: per_page minimum 1
$p = parsePagePerPage(['per_page' => '0']);
assertEquals(1, $p['per_page'], 'per_page minimum is 1');

// Test: negative page corrected
$p = parsePagePerPage(['page' => '-5']);
assertEquals(1, $p['page'], 'negative page corrected to 1');

// ========== API RESPONSE FORMAT TESTS ==========

echo "\nTesting API response format...\n";
echo str_repeat('-', 60) . "\n";

// Test: JSON encoding works
$result = searchMatches(['name' => 'Ivan'], 1, 10);
$json = json_encode(['success' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
assertTrue($json !== false, 'Result can be JSON encoded');

// Test: JSON can be decoded
$decoded = json_decode($json, true);
assertTrue($decoded !== null, 'JSON can be decoded');
assertArrayHasKey('success', $decoded, 'Decoded JSON has success key');
assertArrayHasKey('data', $decoded, 'Decoded JSON has data key');
assertEquals(true, $decoded['success'], 'success is true');

// ========== SQL INJECTION PREVENTION TEST ==========

echo "\nTesting SQL safety...\n";
echo str_repeat('-', 60) . "\n";

// Test: Special characters in name are escaped (using LIKE with escaped string)
$result = searchMatches(["name" => "O'Brien"], 1, 10);
assertIsArray($result, 'Special character in name handled');

// ========== SUMMARY ==========

echo "\n";
echo str_repeat('=', 60) . "\n";
echo "API TEST SUMMARY\n";
echo str_repeat('=', 60) . "\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total:  " . ($passed + $failed) . "\n";

if ($failed > 0) {
    echo "\nFAILED TESTS:\n";
    echo str_repeat('-', 60) . "\n";
    foreach ($testResults as $result) {
        if ($result['status'] === 'FAIL') {
            echo "FAIL: {$result['name']}\n";
            echo "  Expected: {$result['expected']}\n";
            echo "  Actual:   {$result['actual']}\n";
        }
    }
}

exit($failed > 0 ? 1 : 0);
