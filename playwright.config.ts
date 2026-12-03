import chromium from '@sparticuz/chromium';
import { defineConfig } from '@playwright/test';
const headlessShell = process.env.USE_EMBEDDED_CHROMIUM === '1';
export default defineConfig({
    testDir: './tests/Browser',
    timeout: 75_000,
    workers: 1,
    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:8080',
        viewport: { width: 1440, height: 930 },
        launchOptions: headlessShell ? { executablePath: await chromium.executablePath(), args: chromium.args } : {},
    },
});
