<?php
/**
 * Extraction Library
 * Shared functions for extracting fields from OpenSanctions NDJSON records
 */

require_once __DIR__ . '/db.php';

/**
 * Extract date of birth from properties
 * Priority: birthDate > birthdate > dob > birthDay > birth_date
 */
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

/**
 * Extract ID/tax number from properties
 * Priority: taxNumber > registrationNumber > passportNumber > idNumber > inn > taxId > registration_number
 */
function extractID(array $props): ?string {
    $keys = ['taxNumber', 'registrationNumber', 'passportNumber', 'idNumber', 'inn', 'taxId', 'registration_number'];
    foreach ($keys as $key) {
        if (!empty($props[$key][0])) {
            return $props[$key][0];
        }
    }
    return null;
}

/**
 * Extract country code from properties
 */
function extractCountry(array $props): ?string {
    return $props['country'][0] ?? null;
}

/**
 * Get schema type with fallback
 */
function getSchemaType(string $schema): string {
    $valid = ['Person', 'Company', 'LegalEntity', 'Vessel', 'Organization'];
    return in_array($schema, $valid) ? $schema : 'Person';
}
