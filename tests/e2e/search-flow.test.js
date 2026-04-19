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

async function assertFalse(actual, testName) {
    return assertEquals(false, actual, testName);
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
    console.log('E2E TEST SUITE: Search Flow');
    console.log('='.repeat(60));

    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();

    try {
        // Test 1: Search page loads
        console.log('\n[Test 1] Search page loads');
        await page.goto(BASE_URL + '/index.php', { waitUntil: 'domcontentloaded' });
        const title = await page.title();
        await assertEquals('Sanctions List Search', title, 'Page title is "Sanctions List Search"');

        // Test 2: Search form elements present
        console.log('\n[Test 2] Search form elements present');
        const nameInput = await page.$('input[name="name"]');
        await assertTrue(!!nameInput, 'Name input field exists');
        const dobInput = await page.$('input[name="dob"]');
        await assertTrue(!!dobInput, 'DOB input field exists');
        const idInput = await page.$('input[name="id_number"]');
        await assertTrue(!!idInput, 'ID number input field exists');
        const countryInput = await page.$('input[name="country"]');
        await assertTrue(!!countryInput, 'Country input field exists');
        const searchBtn = await page.$('button[type="submit"]');
        await assertTrue(!!searchBtn, 'Search button exists');

        // Test 3: Empty search hides results section (by design - requires at least one param)
        console.log('\n[Test 3] Empty search behavior');
        await page.click('button[type="submit"]');
        await page.waitForTimeout(1000);
        const bodyText = await page.textContent('body');
        // Results section only shows when search params are provided
        const noResultsSection = !bodyText.includes('result(s) found');
        await assertTrue(noResultsSection, 'Empty search hides results section (by design)');

        // Test 4: Search by name returns results
        console.log('\n[Test 4] Search by name returns results');
        await page.goto(BASE_URL + '/index.php', { waitUntil: 'domcontentloaded' });
        await page.fill('input[name="name"]', 'Ivan');
        await page.click('button[type="submit"]');
        await page.waitForTimeout(2000);
        const nameResults = await page.textContent('body');
        await assertContains(nameResults, 'Ivan', 'Results contain "Ivan" or show no results');

        // Test 5: API endpoint works
        console.log('\n[Test 5] API endpoint responds');
        const apiResponse = await page.goto(BASE_URL + '/api/search.php?q=Ivan');
        await assertEquals(200, apiResponse.status(), 'API returns 200 status');
        const apiBody = await page.textContent('body');
        let apiJson;
        try {
            apiJson = JSON.parse(apiBody);
            await assertTrue(apiJson.hasOwnProperty('success') || apiJson.hasOwnProperty('matches'), 'API response is valid JSON with expected keys');
        } catch (e) {
            await assertTrue(false, 'API response is valid JSON');
        }

        // Test 6: API pagination works
        console.log('\n[Test 6] API pagination');
        const page1Response = await page.goto(BASE_URL + '/api/search.php?q=Ivan&page=1&per_page=5');
        const page1Body = await page.textContent('body');
        const page1Json = JSON.parse(page1Body);

        const page2Response = await page.goto(BASE_URL + '/api/search.php?q=Ivan&page=2&per_page=5');
        const page2Body = await page.textContent('body');
        const page2Json = JSON.parse(page2Body);

        // If both have results, they should be different
        if (page1Json.matches && page2Json.matches && page1Json.matches.length > 0 && page2Json.matches.length > 0) {
            const page1Ids = page1Json.matches.map(m => m.id);
            const page2Ids = page2Json.matches.map(m => m.id);
            const noOverlap = !page1Ids.some(id => page2Ids.includes(id));
            await assertTrue(noOverlap, 'Page 1 and Page 2 have different results');
        } else {
            console.log('  SKIP: Not enough results to test pagination');
        }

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
