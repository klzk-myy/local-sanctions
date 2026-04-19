const { chromium } = require('playwright');

const BASE_URL = 'http://ztp.schnellnetz.com';

let passed = 0;
let failed = 0;
const failures = [];

async function assertEquals(expected, actual, testName) {
    if (expected === actual) {
        passed++;
        console.log(`  PASS: ${testName}`);
        return true;
    } else {
        failed++;
        failures.push({ name: testName, expected, actual });
        console.log(`  FAIL: ${testName}`);
        console.log(`    Expected: ${expected}`);
        console.log(`    Actual:   ${actual}`);
        return false;
    }
}

async function assertTrue(actual, testName) {
    return assertEquals(true, actual, testName);
}

async function assertContains(haystack, needle, testName) {
    const found = haystack.includes(needle);
    if (found) {
        passed++;
        console.log(`  PASS: ${testName}`);
        return true;
    } else {
        failed++;
        failures.push({ name: testName, expected: `contains: ${needle}`, actual: haystack.substring(0, 100) });
        console.log(`  FAIL: ${testName}`);
        console.log(`    Expected to contain: ${needle}`);
        console.log(`    Actual: ${haystack.substring(0, 100)}...`);
        return false;
    }
}

(async () => {
    console.log('='.repeat(60));
    console.log('E2E TEST SUITE: Sync Flow');
    console.log('='.repeat(60));

    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();

    try {
        // Test 1: Sync page loads
        console.log('\n[Test 1] Sync page loads');
        await page.goto(BASE_URL + '/setup/sync.php', { waitUntil: 'domcontentloaded' });
        const title = await page.title();
        await assertEquals('Dataset Sync - Incremental Update', title, 'Page title is "Dataset Sync - Incremental Update"');

        // Test 2: Stats section present
        console.log('\n[Test 2] Stats section present');
        const bodyText = await page.textContent('body');
        await assertContains(bodyText, 'Matches', 'Stats show Matches count');
        await assertContains(bodyText, 'Entities', 'Stats show Entities count');

        // Test 3: Control buttons present
        console.log('\n[Test 3] Control buttons present');
        const downloadBtn = await page.$('#btn-download');
        await assertTrue(!!downloadBtn, 'Download button exists');
        const compareBtn = await page.$('button[value="compare"]');
        await assertTrue(!!compareBtn, 'Compare button exists');

        // Test 4: Back to search link
        console.log('\n[Test 4] Navigation link present');
        const backLink = await page.$('a[href="../index.php"], a[href="index.php"]');
        await assertTrue(!!backLink, 'Back to search link exists');

        // Test 5: Progress status page loads
        console.log('\n[Test 5] Progress status page loads');
        await page.goto(BASE_URL + '/setup/progress_status.php', { waitUntil: 'domcontentloaded' });
        const progressBody = await page.textContent('body');
        await assertContains(progressBody, 'Comparison', 'Progress page shows comparison info');

    } catch (e) {
        console.log(`\n  ERROR: ${e.message}`);
        failed++;
        failures.push({ name: 'Exception', expected: 'none', actual: e.message });
    }

    await browser.close();

    // Summary
    console.log('\n' + '='.repeat(60));
    console.log('TEST SUMMARY');
    console.log('='.repeat(60));
    console.log(`Passed: ${passed}`);
    console.log(`Failed: ${failed}`);
    console.log(`Total:  ${passed + failed}`);

    if (failures.length > 0) {
        console.log('\nFAILURES:');
        failures.forEach(f => {
            console.log(`  - ${f.name}`);
        });
    }

    process.exit(failed > 0 ? 1 : 0);
})();
