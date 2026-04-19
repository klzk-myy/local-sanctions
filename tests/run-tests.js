#!/usr/bin/env node
/**
 * Test Runner - Runs all test suites
 */

const { execSync } = require('child_process');
const path = require('path');

const BASE_URL = 'http://ztp.schnellnetz.com';

console.log('='.repeat(60));
console.log('SANCTIONS SEARCH APPLICATION - TEST SUITE');
console.log('='.repeat(60));

let totalPassed = 0;
let totalFailed = 0;

// Run PHP unit tests
console.log('\n' + '='.repeat(60));
console.log('RUNNING: PHP Unit Tests');
console.log('='.repeat(60));

const unitTests = [
    'tests/unit/extraction.test.php',
    'tests/unit/config.test.php'
];

for (const test of unitTests) {
    const testPath = path.join(__dirname, '..', test);
    console.log(`\nRunning: ${test}`);
    try {
        const output = execSync(`php "${testPath}"`, { encoding: 'utf8' });
        console.log(output);
        // Extract pass/fail from output
        const match = output.match(/Passed: (\d+)\nFailed: (\d+)/);
        if (match) {
            totalPassed += parseInt(match[1]);
            totalFailed += parseInt(match[2]);
        }
    } catch (e) {
        console.log(e.stdout || e.message);
        totalFailed++;
    }
}

// Run E2E tests with Playwright
console.log('\n' + '='.repeat(60));
console.log('RUNNING: E2E Tests (Playwright)');
console.log('='.repeat(60));

const e2eTests = [
    'tests/e2e/search-flow.test.js',
    'tests/e2e/sync-flow.test.js'
];

for (const test of e2eTests) {
    const testPath = path.join(__dirname, '..', test);
    console.log(`\nRunning: ${test}`);
    try {
        const output = execSync(`node "${testPath}"`, { encoding: 'utf8', timeout: 60000 });
        console.log(output);
        // Extract pass/fail from output
        const match = output.match(/Passed: (\d+)\nFailed: (\d+)/);
        if (match) {
            totalPassed += parseInt(match[1]);
            totalFailed += parseInt(match[2]);
        }
    } catch (e) {
        console.log(e.stdout || e.message);
        totalFailed++;
    }
}

// Final Summary
console.log('\n' + '='.repeat(60));
console.log('GRAND TOTAL');
console.log('='.repeat(60));
console.log(`Passed: ${totalPassed}`);
console.log(`Failed: ${totalFailed}`);
console.log(`Total:  ${totalPassed + totalFailed}`);
console.log('='.repeat(60));

process.exit(totalFailed > 0 ? 1 : 0);
