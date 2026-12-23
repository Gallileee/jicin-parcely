import { readFile } from 'node:fs/promises';
import { clickMap, drawn, expect, expectParcelDrawn, filterByJicin, test } from './helpers.js';

/* Numbers come from tests/fixture/data.sql: 160 parcels of Jičín, 35 of them arable land. */
const FOREST = { id: 1762050604, center: [15.38263, 50.44578], view: '/#map=16/50.44578/15.38263' };
const ARABLE = 2;
const ARABLE_COUNT = 35;

test('clicking a parcel shows its details', async ({ page }) => {
    await page.goto(FOREST.view);
    await expectParcelDrawn(page, FOREST.id);
    await clickMap(page, FOREST.center);

    const panel = page.locator('#panel');
    await expect(panel.getByRole('heading', { name: 'Parcela 1729/3' })).toBeVisible();
    await expect(panel).toContainText(/110\s131 m²/);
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
    await page.getByRole('button', { name: '1854/2 – k. ú. Jičín', exact: true }).click();

    await expect(page.getByRole('heading', { name: 'Parcela 1854/2' })).toBeVisible();
    await expect.poll(async () => (await drawn(page, 'selected-fill')).length).toBe(1);
    await expect(page).toHaveURL(/map=1[678]/);
});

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

        await filterByJicin(page);
        await expect(page.locator('#filter-result')).toContainText('Ve vybrané oblasti vyhovuje');
        await expect(page.locator('#filter-form')).toBeInViewport({ ratio: 1 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375);
    });
});
