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
        return false;
    }
}

(async () => {
    console.log('='.repeat(60));
    console.log('E2E TEST SUITE: Import Flow');
    console.log('='.repeat(60));

    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();

    try {
        // Test 1: Import page loads
        console.log('\n[Test 1] Import page loads');
        await page.goto(BASE_URL + '/setup/import.php', { waitUntil: 'domcontentloaded' });
        const title = await page.title();
        await assertEquals('Data Import Tool', title, 'Page title is "Data Import Tool"');

        // Test 2: Control buttons present
        console.log('\n[Test 2] Control buttons present');
        const startBtn = await page.$('button[value="start_import"]');
        await assertTrue(!!startBtn, 'Start Import button exists');
        const verifyBtn = await page.$('button[value="verify"]');
        await assertTrue(!!verifyBtn, 'Verify button exists');
        const clearBtn = await page.$('button[value="clear_log"]');
        await assertTrue(!!clearBtn, 'Clear Log button exists');

        // Test 3: Log section present
        console.log('\n[Test 3] Log section present');
        const bodyText = await page.textContent('body');
        await assertContains(bodyText, 'Log', 'Log section exists');

        // Test 4: Page structure present
        console.log('\n[Test 4] Page structure present');
        const cards = await page.$$('.card');
        await assertTrue(cards.length >= 2, 'Page has multiple cards (import controls and log)');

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
