import { expect, test } from '@playwright/test';

/* Apache compresses these files (docker/app/apache.conf). MapLibre alone is 1 MB without it. */
const FILES = ['/', '/vendor/maplibre-gl/maplibre-gl.js', '/vendor/maplibre-gl/maplibre-gl.css', '/assets/app.js'];

for (const file of FILES) {
    test(`${file} is sent compressed, and not again while it stays the same`, async ({ request }) => {
        const first = await request.get(file, { headers: { 'Accept-Encoding': 'gzip' } });
        expect(first.status()).toBe(200);
        expect(first.headers()['content-encoding']).toBe('gzip');

        const again = await request.get(file, {
            headers: { 'Accept-Encoding': 'gzip', 'If-None-Match': first.headers().etag },
        });
        expect(again.status()).toBe(304);
    });
}
