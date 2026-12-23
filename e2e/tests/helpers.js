import { test as base, expect } from '@playwright/test';

const EMPTY_PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
    'base64',
);

/** Every test runs without the internet: the base map gets an empty picture and the fonts have no letters. */
export const test = base.extend({
    context: async ({ context, baseURL }, use) => {
        await context.route((url) => url.origin !== new URL(baseURL).origin, (route) => (
            route.request().url().endsWith('.pbf')
                ? route.fulfill({ contentType: 'application/x-protobuf', body: '' })
                : route.fulfill({ contentType: 'image/png', body: EMPTY_PNG })
        ));
        await use(context);
    },
});

/**
 * What the map draws right now in one of its layers, without looking at pixels. The page and the test import
 * the same app.js, so both get the same map object and the app needs no code just for tests.
 */
export function drawn(page, layer = 'parcel-fill') {
    return page.evaluate(async (id) => {
        const { map } = await import('/assets/app.js');
        const features = map.queryRenderedFeatures({ layers: [id] });
        // A parcel on the edge of two tiles is there twice.
        return [...new Map(features.map((f) => [f.id, { id: f.id, druh: f.properties.druh }])).values()];
    }, layer);
}

export async function expectParcelDrawn(page, id) {
    await expect.poll(async () => (await drawn(page)).map((parcel) => parcel.id)).toContain(id);
}

/** Clicks the map at the given place, as a user would. */
export async function clickMap(page, [lon, lat]) {
    const position = await page.evaluate(async (lngLat) => {
        const { map } = await import('/assets/app.js');
        const { x, y } = map.project(lngLat);
        return { x, y };
    }, [lon, lat]);
    await page.locator('#map canvas').click({ position });
}

/** Opens the filter and picks the cadastral area Jičín, which shares its name with the municipality. */
export async function filterByJicin(page) {
    await page.locator('#filter-toggle').click();
    await page.getByLabel('Obec nebo katastrální území').fill('jicin');
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: 'Jičín (k. ú., obec Jičín)' }).click();
}

export { expect };
