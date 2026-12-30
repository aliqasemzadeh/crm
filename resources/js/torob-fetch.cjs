const fs = require('fs');
const timeoutMs = Number.parseInt(process.argv.find((arg) => arg.startsWith('--timeout='))?.slice(10) || '20000', 10);
const targetUrl = process.argv.find((arg) => arg.startsWith('--url='))?.slice(6);

if (! targetUrl) {
    process.stdout.write(JSON.stringify({ success: false, status: 500, body: '', error: 'Missing --url' }));
    process.exit(1);
}

function loadPuppeteer() {
    try {
        const puppeteer = require('puppeteer-extra');
        const StealthPlugin = require('puppeteer-extra-plugin-stealth');
        puppeteer.use(StealthPlugin());

        return puppeteer;
    } catch (error) {
        return require('puppeteer');
    }
}

function resolveChromePath() {
    if (process.env.PUPPETEER_EXECUTABLE_PATH && fs.existsSync(process.env.PUPPETEER_EXECUTABLE_PATH)) {
        return process.env.PUPPETEER_EXECUTABLE_PATH;
    }

    const candidates = [
        'C:\\\\Program Files\\\\Google\\\\Chrome\\\\Application\\\\chrome.exe',
        'C:\\\\Program Files (x86)\\\\Google\\\\Chrome\\\\Application\\\\chrome.exe',
        process.env.LOCALAPPDATA + '\\\\Google\\\\Chrome\\\\Application\\\\chrome.exe',
        'C:\\\\Program Files\\\\Microsoft\\\\Edge\\\\Application\\\\msedge.exe',
        'C:\\\\Program Files (x86)\\\\Microsoft\\\\Edge\\\\Application\\\\msedge.exe',
    ];

    return candidates.find((path) => path && fs.existsSync(path));
}

(async () => {
    const puppeteer = loadPuppeteer();
    const executablePath = resolveChromePath();
    const browser = await puppeteer.launch({
        headless: true,
        executablePath,
        args: ['--no-sandbox', '--disable-setuid-sandbox'],
    });

    try {
        const page = await browser.newPage();
        await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        await page.setExtraHTTPHeaders({
            'Accept-Language': 'fa-IR,fa;q=0.9,en;q=0.8',
        });
        await page.goto('https://torob.com/', { waitUntil: 'domcontentloaded', timeout: timeoutMs });

        const result = await page.evaluate(async (url) => {
            const response = await fetch(url, {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Accept-Language': 'fa-IR,fa;q=0.9,en;q=0.8',
                },
            });

            return {
                status: response.status,
                body: await response.text(),
            };
        }, targetUrl);

        process.stdout.write(JSON.stringify({
            success: result.status >= 200 && result.status < 300,
            status: result.status,
            body: result.body,
            error: null,
        }));
    } catch (error) {
        process.stdout.write(JSON.stringify({
            success: false,
            status: 500,
            body: '',
            error: error instanceof Error ? error.message : String(error),
        }));
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
