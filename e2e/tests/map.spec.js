import { readFile } from 'node:fs/promises';
import { clickMap, drawn, expect, expectParcelDrawn, filterByJicin, test } from './helpers.js';

/* Numbers come from tests/fixture/data.sql: 160 parcels of Jičín, 35 of them arable land. */
const FOREST = { id: 1762050604, center: [15.38263, 50.44578], view: '/#map=16/50.44578/15.38263' };
// Two neighbours, together 68 544 m². The forest above does not touch them.
const FIELDS = [{ id: 1762034604, center: [15.38569, 50.44723] }, { id: 1762040604, center: [15.38753, 50.44769] }];
const FIELDS_VIEW = '/#map=15.5/50.4468/15.3850';
const ARABLE = 2;
const ARABLE_COUNT = 35;

test('clicking a parcel shows its details', async ({ page }) => {
    await page.goto(FOREST.view);
    await expectParcelDrawn(page, FOREST.id);
    await clickMap(page, FOREST.center);

    const panel = page.locator('#panel');
    await expect(panel.getByRole('heading', { name: 'Parcela 1729/3' })).toBeVisible();
    await expect(panel).toContainText(/110\s131 m²/);
    await expect(panel).toContainText(/Výměra z hranic\s*110\s128 m²(?!,)/);
    await expect(panel).toContainText('lesní pozemek');
    await expect.poll(async () => (await drawn(page, 'selected-fill')).length).toBe(1);
    await expect(page).toHaveURL(/parcel=1762050604/);

    await page.keyboard.press('Escape');
    await expect(panel).toBeHidden();
    await expect.poll(async () => (await drawn(page, 'selected-fill')).length).toBe(0);
});

test('search finds a parcel without diacritics and moves the map to it', async ({ page }) => {
    await page.goto('/');
    await page.getByLabel('Katastrální území', { exact: true }).fill('jicin');
    await page.getByLabel('Číslo parcely').fill('1854');
    await page.getByRole('button', { name: 'Najít' }).click();
    // Every subdivision is in the list, each with what tells it apart from the others.
    const results = page.locator('#search-results');
    await expect(results).toContainText('Nalezeno parcel: 34');
    await expect(results.getByRole('button')).toHaveCount(34);
    await results.getByRole('button', { name: /^1854\/2 – k. ú. Jičín\s*\D+, [\d\s]+ m²$/ }).click();

    await expect(page.getByRole('heading', { name: 'Parcela 1854/2' })).toBeVisible();
    await expect.poll(async () => (await drawn(page, 'selected-fill')).length).toBe(1);
    await expect(page).toHaveURL(/map=1[678]/);
});

for (const [late, number, answer] of [
    ['list of parcels', '1854', null],
    ['single parcel', '1854/2', null],
    ['error', '1854', { status: 500, body: '' }],
]) {
    test(`a late ${late} of an earlier search does not replace the last one`, async ({ page }) => {
        let release;
        const released = new Promise((resolve) => { release = resolve; });
        await page.route(/api\/search\?.*cislo=1854/, async (route) => {
            await released;
            await (answer ? route.fulfill(answer) : route.continue());
        });
        await page.goto('/');
        await page.getByLabel('Katastrální území', { exact: true }).fill('jicin');
        const earlier = page.waitForRequest(/api\/search/);
        await page.getByLabel('Číslo parcely').fill(number);
        await page.getByRole('button', { name: 'Najít' }).click();
        await earlier;
        await page.getByLabel('Číslo parcely').fill('99999');
        await page.getByRole('button', { name: 'Najít' }).click();

        const results = page.locator('#search-results');
        await expect(results).toHaveText('Parcela nebyla nalezena.');
        release();
        await page.waitForTimeout(1000); // the earlier answer arrives now
        await expect(results).toBeVisible();
        await expect(results).toHaveText('Parcela nebyla nalezena.');
        await expect(page.locator('#panel')).toBeHidden();
        await expect(page).not.toHaveURL(/parcel=/);
    });
}

test('filter by land type and area changes the map and the count', async ({ page }) => {
    await page.goto(FOREST.view);
    await expectParcelDrawn(page, FOREST.id);

    await filterByJicin(page);
    await page.getByLabel('Druh pozemku').selectOption('orná půda');

    const result = page.locator('#filter-result');
    await expect(result).toContainText(`Ve vybrané oblasti vyhovuje parcel: ${ARABLE_COUNT} `);
    await expect.poll(async () => (await drawn(page)).map((parcel) => parcel.druh))
        .toEqual(Array(ARABLE_COUNT).fill(ARABLE));

    // Another municipality: the map moves there and the parcels of Jičín do not count.
    await page.getByLabel('Obec nebo katastrální území').fill('Hořice');
    await page.keyboard.press('Enter');
    await expect(result).toContainText('Ve vybrané oblasti nevyhovuje žádná parcela.');
    await expect(page.getByRole('link', { name: 'Stáhnout CSV' })).toBeHidden();
    await expect(page).toHaveURL(/map=[\d.]+\/50\.3\d+\/15\.6\d+.*obec=572926/);

    await page.getByRole('button', { name: 'Zrušit filtr' }).click();
    await expect(page).not.toHaveURL(/obec=/);
});

test('filter reports an unknown area and keeps the last filter', async ({ page }) => {
    await page.goto('/');
    await filterByJicin(page);
    await page.getByLabel('Obec nebo katastrální území').fill('Praha');
    await page.keyboard.press('Enter');

    await expect(page.getByText('V okrese není obec ani katastrální území tohoto názvu.')).toBeVisible();
    await expect(page).toHaveURL(/ku=659541/);
});

test('an unsettled area hides the result and the CSV of the previous filter', async ({ page }) => {
    const area = page.getByLabel('Obec nebo katastrální území');
    const result = page.locator('#filter-result');
    const csv = page.getByRole('link', { name: 'Stáhnout CSV' });
    await page.goto('/#ku=659541&druh=2');
    await page.locator('#filter-toggle').click();
    await expect(result).toContainText(`parcel: ${ARABLE_COUNT} `);

    for (const name of ['Kopidlno', 'Praha']) { // two areas of that name, no area of that name
        await area.fill(name);
        await page.keyboard.press('Tab');
        await page.getByLabel('Druh pozemku').selectOption('lesní pozemek');
        await expect(result).toHaveText('Zadání není dokončené, mapa ukazuje předchozí výběr.');
        await expect(csv).toBeHidden();
    }

    // Back to the filter in use: nothing is loaded again, so the result has to come back by itself.
    await page.getByLabel('Druh pozemku').selectOption('orná půda');
    await area.fill('Jičín (k. ú., obec Jičín)');
    await page.keyboard.press('Tab');
    await expect(result).toContainText(`parcel: ${ARABLE_COUNT} `);
    await expect(csv).toBeVisible();
});

test('choosing an area by keyboard moves the focus to the next field', async ({ page }) => {
    await page.goto('/');
    await page.locator('#filter-toggle').click();
    await page.getByLabel('Obec nebo katastrální území').fill('jicin');
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: 'Jičín (obec)' }).focus();
    await page.keyboard.press('Enter');

    await expect(page.getByLabel('Obec nebo katastrální území')).toHaveValue('Jičín (obec)');
    await expect(page.getByLabel('Druh pozemku')).toBeFocused();
});

test('slow tiles of the previous filter do not replace the current ones', async ({ page, context }) => {
    // Tiles for the land type alone come later than those for the land type with the area.
    await context.route(/tiles\/filtered\/.*druh=10&v=/, async (route) => {
        await new Promise((resolve) => { setTimeout(resolve, 1000); });
        await route.continue();
    });
    await page.goto('/#map=13/50.44578/15.38263');
    await expectParcelDrawn(page, FOREST.id);

    await page.locator('#filter-toggle').click();
    const oldTile = page.waitForRequest(/druh=10&v=/);
    await page.getByLabel('Druh pozemku').selectOption('lesní pozemek');
    await oldTile;
    await page.getByLabel('Výměra od (ha)').fill('5');
    await page.keyboard.press('Enter');

    await expect(page.locator('#filter-result')).toContainText('V okrese vyhovuje parcel: 2 ');
    await page.waitForTimeout(1500); // the old tiles arrive now
    await expect.poll(async () => (await drawn(page)).length).toBe(2);
});

test('export downloads the filtered parcels', async ({ page }) => {
    await page.goto('/');
    await filterByJicin(page);
    await page.getByLabel('Druh pozemku').selectOption('orná půda');
    await expect(page.locator('#filter-result')).toContainText(`parcel: ${ARABLE_COUNT} `);

    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('link', { name: 'Stáhnout CSV' }).click(),
    ]);
    const [header, ...rows] = (await readFile(await download.path(), 'utf8')).trimEnd().split('\r\n');

    expect(download.suggestedFilename()).toBe('parcely.csv');
    expect(header).toContain('"ID parcely"');
    expect(rows).toHaveLength(ARABLE_COUNT);
    expect(rows.every((row) => row.includes('orná půda'))).toBe(true);
});

test('export to GeoJSON holds the same parcels with their boundaries', async ({ page }) => {
    await page.goto('/#ku=659541&druh=2');
    await page.locator('#filter-toggle').click();
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('link', { name: 'GeoJSON' }).click(),
    ]);
    const { features } = JSON.parse(await readFile(await download.path(), 'utf8'));

    expect(download.suggestedFilename()).toBe('parcely.geojson');
    expect(features).toHaveLength(ARABLE_COUNT);
    expect(features.every(({ geometry }) => geometry.type === 'MultiPolygon')).toBe(true);
});

test('choosing parcels adds up their area and says whether they lie together', async ({ page }) => {
    const selection = page.getByRole('region', { name: 'Vybrané parcely' });
    await page.goto(FIELDS_VIEW);
    await expectParcelDrawn(page, FIELDS[0].id);
    await page.getByRole('button', { name: 'Vybírat parcely' }).click();
    await expect(selection).toContainText('Klikněte do mapy');

    await clickMap(page, FIELDS[0].center);
    await clickMap(page, FIELDS[1].center);
    await expect(selection).toContainText(/68\s544 m² \(6,85 ha\)/);
    await expect(selection).toContainText('Tvoří jeden souvislý celek.');
    await expect.poll(async () => (await drawn(page, 'selection-fill')).length).toBe(2);
    await expect(page.locator('#panel')).toBeHidden();

    await clickMap(page, FOREST.center);
    await expect(selection).toContainText('samostatných částí: 2');
    await expect(selection.getByRole('listitem')).toHaveText([/^1722\/1,/, /^1722\/8,/, /^1729\/3,/]);

    // The second click on a parcel removes it, and so does the button in the list.
    await clickMap(page, FIELDS[0].center);
    await selection.getByRole('button', { name: 'Odebrat parcelu 1729/3' }).click();
    await expect(selection.getByRole('listitem')).toHaveText([/^1722\/8,/]);
    await expect(page).toHaveURL(/vyber=1762040604$/);

    await selection.getByRole('button', { name: 'Zrušit výběr' }).click();
    await expect(selection).toBeHidden();
    await expect.poll(async () => (await drawn(page, 'selection-fill')).length).toBe(0);
    await clickMap(page, FOREST.center); // back to opening the detail
    await expect(page.getByRole('heading', { name: 'Parcela 1729/3' })).toBeVisible();
});

test('an area that does not match the boundaries is pointed out in the detail and in the selection', async ({ page, context }) => {
    // In the test data every area matches, so the official one is made smaller on the way to the browser.
    const official = 100000;
    await context.route('**/api/parcels/*', async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, json: { ...await response.json(), area_m2: official } });
    });
    await context.route(/\/api\/filter\?/, async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, json: { ...await response.json(), area_m2: official } });
    });
    const difference = /110\s128 m², o 10\s128 m² víc než zapsaná/;

    await page.goto(`${FOREST.view}&parcel=${FOREST.id}&vyber=${FOREST.id}`);
    await expect(page.locator('#panel')).toContainText(difference);
    await expect(page.getByRole('region', { name: 'Vybrané parcely' })).toContainText(difference);
});

test('an area under 1 m² is not shown as zero', async ({ page, context }) => {
    // The test data has no parcel that small, so the area is changed on the way to the browser.
    await context.route('**/api/parcels/*', async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, json: { ...await response.json(), area_m2: 1, map_area_m2: 0.37 } });
    });
    await context.route(/\/api\/filter\.geojson\?/, async (route) => {
        const response = await route.fetch();
        const collection = await response.json();
        collection.features.forEach(({ properties }) => { properties.vymera_z_hranic_m2 = 0.37; });
        await route.fulfill({ response, json: collection });
    });
    const selection = page.getByRole('region', { name: 'Vybrané parcely' });
    const ids = FIELDS.map(({ id }) => id);

    await page.goto(`${FOREST.view}&parcel=${FOREST.id}&vyber=${ids}`);
    await expect(page.locator('#panel')).toContainText(/Výměra z hranic\s*< 1 m²(?!,)/);
    await expect(selection).toContainText(/Výměra z hranic: < 1 m², o 68\s543 m² méně než zapsaná/);
    // Three times 0.37 is more than 1 m²: the parts must not be rounded before they are added up.
    await page.getByRole('button', { name: 'Přidat do výběru' }).click();
    await expect(selection).toContainText(/Výměra z hranic: 1 m²/);
});

test('shared URL opens the selection, also with parcels the filter hides', async ({ page }) => {
    const selection = page.getByRole('region', { name: 'Vybrané parcely' });
    await page.goto(`/#map=15.5/50.4468/15.3850&druh=10&vyber=${FIELDS[0].id},${FIELDS[1].id},1,abc`);

    await expect(selection).toContainText('Počet parcel: 2');
    await expect(selection).toContainText('Parcely, které v datech nejsou: 1.');
    await expect.poll(async () => (await drawn(page, 'selection-fill')).length).toBe(2);
    await page.locator('#filter-toggle').click();
    await page.getByLabel('Druh pozemku').selectOption('vodní plocha'); // replaces the tiles, not the selection
    await expect(page).toHaveURL(/druh=11/);
    await expect.poll(async () => (await drawn(page, 'selection-fill')).length).toBe(2);

    const [download] = await Promise.all([
        page.waitForEvent('download'),
        selection.getByRole('link', { name: 'CSV' }).click(),
    ]);
    expect((await readFile(await download.path(), 'utf8')).trimEnd().split('\r\n')).toHaveLength(3);
});

test('a parcel can be added from its detail', async ({ page }) => {
    await page.goto(`${FOREST.view}&parcel=${FOREST.id}`);
    await page.getByRole('button', { name: 'Přidat do výběru' }).press('Enter');
    await expect(page.getByRole('region', { name: 'Vybrané parcely' })).toContainText('Počet parcel: 1');
    await page.getByRole('button', { name: 'Odebrat z výběru' }).press('Enter');
    await expect(page.getByRole('region', { name: 'Vybrané parcely' })).toBeHidden();
});

test('a full selection leaves the detail readable and says why nothing more can be added', async ({ page }) => {
    const { features } = await (await page.request.get('/api/filter.geojson')).json();
    const hundred = features.map(({ id }) => id).filter((id) => id !== FOREST.id).slice(0, 100);
    await page.goto(`${FOREST.view}&parcel=${FOREST.id}&vyber=${hundred}`);
    await expect(page.locator('#selection')).toContainText('Počet parcel: 100');

    const full = page.getByRole('button', { name: 'Výběr je plný (100 parcel)' });
    await expect(full).toBeDisabled();
    await expect(full).toBeInViewport({ ratio: 1 });
    expect((await page.locator('#panel').boundingBox()).height).toBeGreaterThan(300);

    await page.locator('#selection').getByRole('listitem').first().getByRole('button', { name: 'Odebrat' }).click();
    await expect(page.getByRole('button', { name: 'Přidat do výběru' })).toBeEnabled();
});

test('a failed selection can be loaded again', async ({ page, context }) => {
    const selection = page.getByRole('region', { name: 'Vybrané parcely' });
    await context.route(/api\/filter\?id=/, (route) => route.fulfill({ status: 503, body: '{}' }));
    await page.goto(`${FIELDS_VIEW}&vyber=${FIELDS[0].id}`);
    await expect(selection).toContainText('Výběr se nepodařilo načíst.');
    await expect(selection.getByRole('link', { name: 'CSV' })).toBeHidden();

    await context.unroute(/api\/filter\?id=/);
    await selection.getByRole('button', { name: 'Zkusit znovu' }).click();
    await expect(selection).toContainText('Počet parcel: 1');
});

test('shared URL opens the same view, parcel and filter', async ({ page, context }) => {
    await page.goto(FOREST.view);
    await expectParcelDrawn(page, FOREST.id);
    await clickMap(page, FOREST.center);
    await expect(page).toHaveURL(/parcel=/);
    await filterByJicin(page);
    await page.getByLabel('Druh pozemku').selectOption('lesní pozemek');
    await page.getByLabel('Výměra od (ha)').fill('5');
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/min_vymera=50000/);
    await expect.poll(async () => (await drawn(page)).length).toBe(2);

    const other = await context.newPage();
    await other.goto(page.url());

    await expect(other.getByRole('heading', { name: 'Parcela 1729/3' })).toBeVisible();
    await expect.poll(async () => (await drawn(other)).length).toBe(2);
    await other.locator('#filter-toggle').click();
    await expect(other.getByLabel('Obec nebo katastrální území')).toHaveValue('Jičín (k. ú., obec Jičín)');
    await expect(other.getByLabel('Druh pozemku')).toHaveValue('10');
    await expect(other.getByLabel('Výměra od (ha)')).toHaveValue('5');
    expect(other.url()).toBe(page.url());
});

test('shared URL does not wait for the base map', async ({ page, context }) => {
    await context.route(/tile\.openstreetmap\.org/, () => {}); // never answers
    await page.goto(`${FOREST.view}&parcel=${FOREST.id}&druh=10`, { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('heading', { name: 'Parcela 1729/3' })).toBeVisible();
    await expect(page.locator('#filter-toggle')).toHaveClass(/active/);
    await expectParcelDrawn(page, FOREST.id);
});

test('a URL pasted into an open page replaces the view, parcel and filter', async ({ page }) => {
    const paste = (hash) => page.evaluate((value) => { location.hash = value; }, hash);
    await page.goto('/');
    await expect(page.locator('#search-ku-list option')).not.toHaveCount(0);

    await paste(`map=16/50.44578/15.38263&parcel=${FOREST.id}&druh=10&ku=659541`);
    await expect(page.getByRole('heading', { name: 'Parcela 1729/3' })).toBeVisible();
    await expectParcelDrawn(page, FOREST.id);
    await expect(page.locator('#filter-toggle')).toHaveClass(/active/);

    await paste('map=13/50.44/15.365');
    await expect(page.locator('#panel')).toBeHidden();
    await expect(page.locator('#filter-toggle')).not.toHaveClass(/active/);
    await expect(page).toHaveURL(/#map=13\.00\/50\.44000\/15\.36500$/);
});

test.describe('on a phone', () => {
    test.use({ viewport: { width: 375, height: 667 } });

    test('nothing sticks out of a 375 px wide screen', async ({ page }) => {
        await page.goto(FOREST.view);
        await expectParcelDrawn(page, FOREST.id);
        await clickMap(page, FOREST.center);
        await expect(page.getByRole('heading', { name: 'Parcela 1729/3' })).toBeVisible();
        await expect(page.locator('#panel')).toBeInViewport({ ratio: 1 });

        // The detail and the selection share the bottom of the screen.
        await page.getByRole('button', { name: 'Přidat do výběru' }).click();
        await expect(page.locator('#selection')).toContainText('Počet parcel: 1');
        await expect(page.locator('#panel')).toBeInViewport({ ratio: 1 });
        await expect(page.locator('#selection')).toBeInViewport({ ratio: 1 });
        expect(await page.locator('#selection').evaluate((box) => box.scrollHeight - box.clientHeight)).toBe(0);
        await page.locator('#panel-close').click();
        await expect(page.locator('#selection').getByRole('listitem')).toHaveCount(1);

        await filterByJicin(page);
        await expect(page.locator('#filter-result')).toContainText('Ve vybrané oblasti vyhovuje');
        await expect(page.locator('#filter-form')).toBeInViewport({ ratio: 1 });
        expect(await page.locator('#filter-form').evaluate((form) => form.scrollWidth - form.clientWidth)).toBe(0);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375);
    });

    test('the detail and the selection take turns next to each other', async ({ page }) => {
        const panel = page.locator('#panel');
        const selection = page.locator('#selection');
        const clear = selection.getByRole('button', { name: 'Zrušit výběr' });
        await page.goto(`${FOREST.view}&parcel=${FOREST.id}&vyber=${FIELDS[0].id},${FIELDS[1].id},${FOREST.id}`);

        // The selection is one row with the total, so the detail shows both areas without scrolling.
        await expect(selection.getByText('178 675 m²')).toBeInViewport({ ratio: 1 });
        await expect(panel.getByText('Výměra z hranic')).toBeInViewport({ ratio: 1 });
        await expect(clear).toBeHidden();

        const toggle = selection.getByRole('button', { name: 'Zobrazit výběr' });
        await toggle.click();
        await expect(selection.getByRole('listitem').first()).toBeInViewport({ ratio: 1 });
        await expect(clear).toBeInViewport({ ratio: 1 });
        await expect(panel.getByRole('heading', { name: 'Parcela 1729/3' })).toBeInViewport({ ratio: 1 });
        expect((await panel.boundingBox()).y).toBeGreaterThan(200); // the map and its buttons stay free

        // Opening a parcel from the list brings its detail back.
        await selection.getByRole('listitem').first().getByRole('button', { name: /^1722\/1,/ }).click();
        await expect(panel.getByRole('heading', { name: 'Parcela 1722/1' })).toBeVisible();
        await expect(panel.getByText('Výměra z hranic')).toBeInViewport({ ratio: 1 });
        await expect(clear).toBeHidden();

        // So does emptying the selection.
        await toggle.click();
        await clear.click();
        await expect(selection).toBeHidden();
        await expect(panel.getByText('Výměra z hranic')).toBeInViewport({ ratio: 1 });

        await panel.getByRole('button', { name: 'Přidat do výběru' }).click();
        await panel.getByRole('button', { name: 'Zavřít' }).click();
        await expect(clear).toBeInViewport({ ratio: 1 });
        await expect(toggle).toBeHidden();
    });
});
