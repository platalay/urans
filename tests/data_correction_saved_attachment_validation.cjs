const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');

const base = process.argv[2];
const output = process.argv[3];
assert(base && /^http:\/\/127\.0\.0\.1:\d+$/.test(base), 'Use an owned isolated test instance, not the application database.');
assert(output && fs.statSync(output).isDirectory(), 'An existing evidence directory is required.');
const root = path.dirname(__dirname);
const report = { checks: [], errors: [], httpErrors: [], limitations: 'Synthetic isolated test sessions and minimal shell; actual DCM UI/assets/endpoints. Not main Apache/Login UAT.' };

function pdfFixture() {
    const content = 'BT /F1 20 Tf 50 740 Td (URANS saved attachment PDF preview) Tj ET';
    const objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', `<< /Length ${Buffer.byteLength(content)} >>\nstream\n${content}\nendstream`];
    let value = '%PDF-1.4\n';
    const offsets = [0];
    objects.forEach((object, index) => {
        offsets.push(Buffer.byteLength(value));
        value += `${index + 1} 0 obj\n${object}\nendobj\n`;
    });
    const start = Buffer.byteLength(value);
    value += `xref\n0 6\n0000000000 65535 f \n${offsets.slice(1).map(n => `${String(n).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${start}\n%%EOF\n`;
    return Buffer.from(value);
}

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE_PATH, headless: true });
    const contexts = [];
    try {
        async function actor(role, lang, mobile = false) {
            const context = await browser.newContext({
                acceptDownloads: true,
                viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 1000 },
                extraHTTPHeaders: { 'X-Test-Role': role, 'X-Test-Lang': lang }
            });
            contexts.push(context);
            await context.route('**/assets/**', async route => {
                const file = path.join(root, 'public', ...new URL(route.request().url()).pathname.split('/').filter(Boolean));
                assert(file.startsWith(path.join(root, 'public', 'assets') + path.sep));
                const types = { '.js': 'application/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ttf': 'font/ttf' };
                await route.fulfill({ path: file, contentType: types[path.extname(file)] || 'application/octet-stream' });
            });
            context.on('page', page => page.on('pageerror', error => report.errors.push(error.message)));
            context.on('response', response => {
                if (response.status() >= 400) report.httpErrors.push({ url: response.url(), status: response.status() });
            });
            const page = await context.newPage();
            await page.goto(base + '/data_correction_message/index.php');
            return { context, page };
        }
        const sender = await actor('liaison', 'th');
        const images = await sender.page.evaluate(() => {
            const canvas = document.createElement('canvas');
            canvas.width = 240; canvas.height = 140;
            const draw = canvas.getContext('2d');
            draw.fillStyle = '#126c95'; draw.fillRect(0, 0, 240, 140);
            draw.fillStyle = '#fff'; draw.font = '22px sans-serif'; draw.fillText('URANS evidence', 25, 75);
            return { png: canvas.toDataURL('image/png').split(',')[1], jpg: canvas.toDataURL('image/jpeg').split(',')[1] };
        });
        const subject = 'Synthetic saved grid ' + Date.now();
        const files = [
            { name: 'saved-very-long-name-' + 'image-'.repeat(15) + '.png', mimeType: 'image/png', buffer: Buffer.from(images.png, 'base64') },
            { name: 'saved-photo.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(images.jpg, 'base64') },
            { name: 'saved-photo.jpeg', mimeType: 'image/jpeg', buffer: Buffer.from(images.jpg, 'base64') },
            { name: 'saved-document.pdf', mimeType: 'application/pdf', buffer: pdfFixture() }
        ];
        async function postFiles(context, fields, field) {
            const form = new FormData();
            for (const [name, value] of Object.entries(fields)) form.append(name, value);
            form.append('test_token', 'valid-test-token');
            for (const file of files) form.append(field + '[]', new File([file.buffer], file.name, { type: file.mimeType }));
            const response = await context.request.post(base + '/data_correction_message/process.php', { multipart: form });
            assert.equal(response.status(), 200, await response.text());
            return response.json();
        }
        const created = await postFiles(sender.context, { action: 'create', subject, category_code: '06', recipient_role: 'inspector',
            data_type: 'Synthetic grid', current_data_detail: 'Synthetic saved image/PDF evidence', evidence_file_count: '4' }, 'evidence_files');
        const id = Number(created.id);
        assert(id > 0);
        const recipient = await actor('inspector', 'en', true);
        await postFiles(recipient.context, { action: 'admin_update', id: String(id), status: 'IN_PROGRESS',
            admin_reply: 'Synthetic saved reply files', reply_file_count: '4' }, 'reply_files');

        async function detail(page, recordId, keyword) {
            await page.locator('#filterKeyword').fill(keyword);
            await page.locator('#btnFilter').click();
            await page.locator(`.js-view-dcm[data-id="${recordId}"]`).click();
            await page.locator('#dcmDetailModal.show').waitFor();
            await page.waitForFunction(() => getComputedStyle(document.querySelector('#dcmDetailModal')).opacity === '1');
        }
        async function checkGrid(page, selector, label) {
            const grid = page.locator(selector + ' > div');
            assert.equal(await grid.evaluate(element => getComputedStyle(element).display), 'grid');
            const cards = grid.locator(':scope > div');
            assert.equal(await cards.count(), 4);
            assert.deepEqual(await cards.locator('div.small').allTextContents(), files.map(file => file.name));
            assert.equal(await cards.locator('img').count(), 3);
            assert.equal(await cards.locator('.fa-file-pdf').count(), 1);
            await page.waitForFunction(sel => [...document.querySelectorAll(sel + ' img')].every(image => image.complete && image.naturalWidth === 240), selector);
            const layout = await grid.evaluate(element => {
                const bounds = element.getBoundingClientRect();
                return { width: bounds.width, scroll: element.scrollWidth, columns: getComputedStyle(element).gridTemplateColumns.split(' ').length,
                    fits: [...element.children].every(card => card.getBoundingClientRect().right <= bounds.right + 1) };
            });
            assert(layout.fits && layout.scroll <= layout.width + 1);
            assert(layout.columns >= 2);
            report.checks.push('PASS ' + label + ': 3 decoded JPG/JPEG/PNG thumbnails + PDF icon, long filename fits, responsive ' + layout.columns + '-column grid');
            return cards;
        }
        await detail(sender.page, id, subject);
        await detail(recipient.page, id, subject);
        for (const [actorName, page] of [['desktop-th-sender', sender.page], ['mobile-en-recipient', recipient.page]]) {
            for (const [group, selector] of [['request', '#viewEvidenceFiles'], ['reply', '#viewReplyFiles']]) {
                await checkGrid(page, selector, actorName + '/' + group);
                await page.locator(selector).scrollIntoViewIfNeeded();
                await page.screenshot({ path: path.join(output, 'saved-grid-' + actorName + '-' + group + '.png'), fullPage: true });
            }
        }
        for (const [group, selector] of [['request', '#viewEvidenceFiles'], ['reply', '#viewReplyFiles']]) {
            const cards = recipient.page.locator(selector + ' > div > div');
            for (let i = 0; i < files.length; i++) {
                const preview = cards.nth(i).locator('a[target="_blank"]');
                const href = await preview.getAttribute('href');
                assert(href.includes('/data_correction_message/attachment.php?') && href.includes('mode=preview'));
                const popupWait = recipient.page.waitForEvent('popup');
                await preview.click();
                const popup = await popupWait;
                await popup.waitForLoadState('load');
                if (i < 3) {
                    await popup.waitForFunction(() => document.querySelector('img')?.naturalWidth === 240);
                    const fullImage = await popup.locator('img').evaluate(image => ({ width: image.naturalWidth, height: image.naturalHeight }));
                    assert.deepEqual(fullImage, { width: 240, height: 140 });
                } else {
                    await popup.waitForTimeout(6000);
                    await popup.screenshot({ path: path.join(output, 'saved-grid-' + group + '-pdf-viewer.png'), fullPage: true });
                }
                await popup.close();
                const downloadWait = recipient.page.waitForEvent('download');
                await cards.nth(i).locator('a:not([target])').click();
                const download = await downloadWait;
                assert.equal(download.suggestedFilename(), files[i].name);
                assert.deepEqual(fs.readFileSync(await download.path()), files[i].buffer);
            }
            report.checks.push('PASS ' + group + ': all 4 thumbnail/icon clicks open original protected Preview; 3 full-size images decode and PDF Viewer screenshot captured');
            report.checks.push('PASS ' + group + ': native downloads for all 4 cards retain exact filenames/bytes');
        }
        await sender.page.locator('#dcmDetailModal [data-dismiss="modal"]').last().click();
        await sender.page.locator('#dcmDetailModal.show').waitFor({ state: 'hidden' });
        await detail(sender.page, 800001, 'Legacy request without category');
        assert.equal(await sender.page.locator('#viewEvidenceFiles').innerText(), '-');
        assert.equal(await sender.page.locator('#viewReplyFiles').innerText(), '-');
        assert.equal(await sender.page.locator('#viewEvidenceFiles img, #viewReplyFiles img').count(), 0);
        report.checks.push('PASS existing no-file request keeps both empty groups without broken thumbnail/preview/download');
        assert.deepEqual(report.errors, []);
        assert.deepEqual(report.httpErrors, []);
        report.passed = true;
        report.pdfViewerVisualReview = 'PENDING: inspect both native viewer screenshots';
    } catch (error) {
        report.passed = false;
        report.failure = error.stack;
        throw error;
    } finally {
        for (const context of contexts) await context.close();
        await browser.close();
        fs.writeFileSync(path.join(output, 'saved-grid-browser-results.json'), JSON.stringify(report, null, 2));
        console.log(JSON.stringify(report, null, 2));
    }
})().catch(() => { process.exitCode = 1; });
