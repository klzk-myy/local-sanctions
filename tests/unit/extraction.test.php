<?php
/**
 * Unit Tests for ETL Extraction Functions
 * Tests extractDOB, extractID, extractCountry, getSchemaType
 */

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

function assertNull($actual, $testName) {
    global $passed, $failed, $testResults;

    if ($actual === null) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = [
            'status' => 'FAIL',
            'name' => $testName,
            'expected' => 'null',
            'actual' => var_export($actual, true)
        ];
        return false;
    }
}

function assertNotNull($actual, $testName) {
    global $passed, $failed, $testResults;

    if ($actual !== null) {
        $passed++;
        $testResults[] = ['status' => 'PASS', 'name' => $testName];
        return true;
    } else {
        $failed++;
        $testResults[] = [
            'status' => 'FAIL',
            'name' => $testName,
            'expected' => 'not null',
            'actual' => 'null'
        ];
        return false;
    }
}

// ========== extractDOB() Tests ==========

function extractDOB(array $props): ?string {
    foreach (['birthDate', 'birthdate', 'dob', 'birthDay', 'birth_date'] as $key) {
        if (!empty($props[$key][0])) {
            $date = date_create($props[$key][0]);
            if ($date) {
                return $date->format('Y-m-d');
            }
        }
    }
    return null;
}

echo "Testing extractDOB()...\n";
echo str_repeat('-', 50) . "\n";

// ISO format
assertEquals('1990-05-15', extractDOB(['birthDate' => ['1990-05-15']]), 'ISO format birthDate');

// US format
assertEquals('1990-05-15', extractDOB(['birthdate' => ['05/15/1990']]), 'US format birthdate');

// European format
assertEquals('1990-05-15', extractDOB(['dob' => ['15.05.1990']]), 'European format dob');

// birthDay (typo variant)
assertEquals('1990-05-15', extractDOB(['birthDay' => ['1990-05-15']]), 'birthDay typo');

// birth_date (underscore variant)
assertEquals('1990-05-15', extractDOB(['birth_date' => ['1990-05-15']]), 'birth_date underscore');

// Empty array
assertNull(extractDOB([]), 'Empty array returns null');

// Missing key
assertNull(extractDOB(['otherField' => ['1990-05-15']]), 'Missing key returns null');

// Empty value
assertNull(extractDOB(['birthDate' => ['']]), 'Empty value returns null');

// Invalid date
assertNull(extractDOB(['birthDate' => ['not-a-date']]), 'Invalid date returns null');

// Multiple values - uses first
assertEquals('1990-05-15', extractDOB(['birthDate' => ['1990-05-15', '1991-06-16']]), 'Multiple values uses first');

// Priority order: birthDate > birthdate > dob > birthDay > birth_date
assertEquals('1990-01-01', extractDOB(['birthDate' => ['1990-01-01'], 'birthdate' => ['1990-02-02'], 'dob' => ['1990-03-03'], 'birthDay' => ['1990-04-04'], 'birth_date' => ['1990-05-05']]), 'Priority order birthDate first');

// ========== extractID() Tests ==========

function extractID(array $props): ?string {
    $keys = ['taxNumber', 'registrationNumber', 'passportNumber', 'idNumber', 'inn', 'taxId', 'registration_number'];
    foreach ($keys as $key) {
        if (!empty($props[$key][0])) {
            return $props[$key][0];
        }
    }
    return null;
}

echo "\nTesting extractID()...\n";
echo str_repeat('-', 50) . "\n";

// taxNumber
assertEquals('123456789', extractID(['taxNumber' => ['123456789']]), 'taxNumber');

// registrationNumber
assertEquals('REG123', extractID(['registrationNumber' => ['REG123']]), 'registrationNumber');

// passportNumber
assertEquals('AB123456', extractID(['passportNumber' => ['AB123456']]), 'passportNumber');

// idNumber
assertEquals('ID999', extractID(['idNumber' => ['ID999']]), 'idNumber');

// inn
assertEquals('7707083896', extractID(['inn' => ['7707083896']]), 'inn Russian INN');

// taxId
assertEquals('12345', extractID(['taxId' => ['12345']]), 'taxId');

// registration_number (underscore variant)
assertEquals('REG456', extractID(['registration_number' => ['REG456']]), 'registration_number underscore');

// Priority: taxNumber > registrationNumber > passportNumber > idNumber > inn > taxId > registration_number
assertEquals('taxNumber', extractID(['taxNumber' => ['taxNumber'], 'registrationNumber' => ['registrationNumber'], 'passportNumber' => ['passportNumber'], 'idNumber' => ['idNumber'], 'inn' => ['inn'], 'taxId' => ['taxId'], 'registration_number' => ['registration_number']]), 'Priority order - taxNumber first');

// Empty array
assertNull(extractID([]), 'Empty array returns null');

// Empty value
assertNull(extractID(['taxNumber' => ['']]), 'Empty value returns null');

// ========== extractCountry() Tests ==========

function extractCountry(array $props): ?string {
    if (!empty($props['country'][0])) {
        return $props['country'][0];
    }
    return null;
}

echo "\nTesting extractCountry()...\n";
echo str_repeat('-', 50) . "\n";

// Valid country
assertEquals('RU', extractCountry(['country' => ['RU']]), 'Valid country RU');

// Valid country US
assertEquals('US', extractCountry(['country' => ['US']]), 'Valid country US');

// Empty array
assertNull(extractCountry([]), 'Empty array returns null');

// Empty value
assertNull(extractCountry(['country' => ['']]), 'Empty value returns null');

// Multiple countries - uses first
assertEquals('RU', extractCountry(['country' => ['RU', 'US', 'DE']]), 'Multiple countries uses first');

// ========== getSchemaType() Tests ==========

function getSchemaType(string $schema): string {
    $valid = ['Person', 'Company', 'LegalEntity', 'Vessel', 'Organization'];
    return in_array($schema, $valid) ? $schema : 'Person';
}

echo "\nTesting getSchemaType()...\n";
echo str_repeat('-', 50) . "\n";

// Valid schemas
assertEquals('Person', getSchemaType('Person'), 'Person valid');
assertEquals('Company', getSchemaType('Company'), 'Company valid');
assertEquals('LegalEntity', getSchemaType('LegalEntity'), 'LegalEntity valid');
assertEquals('Vessel', getSchemaType('Vessel'), 'Vessel valid');
assertEquals('Organization', getSchemaType('Organization'), 'Organization valid');

// Invalid - falls back to Person
assertEquals('Person', getSchemaType('UnknownSchema'), 'Unknown falls back to Person');
assertEquals('Person', getSchemaType(''), 'Empty string falls back to Person');
assertEquals('Person', getSchemaType('person'), 'Lowercase falls back to Person');
assertEquals('Person', getSchemaType('PERSON'), 'Uppercase falls back to Person');

// ========== SUMMARY ==========

echo "\n";
echo str_repeat('=', 50) . "\n";
echo "TEST SUMMARY\n";
echo str_repeat('=', 50) . "\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total:  " . ($passed + $failed) . "\n";

if ($failed > 0) {
    echo "\nFAILED TESTS:\n";
    echo str_repeat('-', 50) . "\n";
    foreach ($testResults as $result) {
        if ($result['status'] === 'FAIL') {
            echo "FAIL: {$result['name']}\n";
            echo "  Expected: {$result['expected']}\n";
            echo "  Actual:   {$result['actual']}\n";
        }
    }
}

exit($failed > 0 ? 1 : 0);
