import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: 'tests',
    timeout: 30_000,
    expect: { timeout: 10_000 },
    workers: 2,
    reporter: 'list',
    forbidOnly: Boolean(process.env.CI),
    use: {
        baseURL: process.env.E2E_URL ?? 'http://localhost:8081',
        channel: process.env.E2E_CHANNEL, // e.g. msedge, to use an installed browser instead of a downloaded one
        locale: 'cs-CZ',
        viewport: { width: 1280, height: 720 },
        contextOptions: { reducedMotion: 'reduce' }, // the map jumps instead of flying
        trace: 'retain-on-failure',
    },
});
