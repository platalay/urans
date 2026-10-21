const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');

const base = process.argv[2];
const output = process.argv[3];
assert(base && /^http:\/\/127\.0\.0\.1:\d+$/.test(base), 'Use the owned isolated Local test server, not the application database.');
assert(output && fs.statSync(output).isDirectory(), 'An existing evidence directory is required.');
const root = path.dirname(__dirname);
const report = { checks: [], errors: [], responses: [], limitations: 'Synthetic header-authenticated sessions; actual DCM page, JS, assets, HTTP endpoints and private storage in an isolated schema. Not main Apache/Login UAT.' };
const pdf = Buffer.from('%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n');

(async () => {
    const browser = await chromium.launch({
        executablePath: process.env.CHROMIUM_EXECUTABLE_PATH,
        headless: true
    });
    const contexts = [];
    try {
        async function openContext(role, language, mobile) {
            const context = await browser.newContext({
                viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 1100 },
                extraHTTPHeaders: { 'X-Test-Role': role, 'X-Test-Lang': language }
            });
            contexts.push(context);
            await context.route('**/assets/**', async route => {
                const relative = new URL(route.request().url()).pathname.slice('/assets/'.length).split('/');
                const file = path.join(root, 'public', 'assets', ...relative);
                assert(file.startsWith(path.join(root, 'public', 'assets') + path.sep));
                const types = { '.js': 'application/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ttf': 'font/ttf' };
                await route.fulfill({ path: file, contentType: types[path.extname(file)] || 'application/octet-stream' });
            });
            await context.addInitScript(() => {
                const create = URL.createObjectURL.bind(URL);
                const revoke = URL.revokeObjectURL.bind(URL);
                window.pendingThumbnailURLs = new Set();
                URL.createObjectURL = file => {
                    const url = create(file);
                    window.pendingThumbnailURLs.add(url);
                    return url;
                };
                URL.revokeObjectURL = url => {
                    window.pendingThumbnailURLs.delete(url);
                    revoke(url);
                };
            });
            const page = await context.newPage();
            page.on('pageerror', error => report.errors.push(error.message));
            await page.goto(base + '/data_correction_message/index.php');
            return { page, context };
        }
        async function settledModal(page, id) {
            await page.locator(id + '.show').waitFor();
            await page.waitForFunction(selector => getComputedStyle(document.querySelector(selector)).opacity === '1', id);
        }
        async function fixtures(page, prefix) {
            const data = await page.evaluate(() => {
                const canvas = document.createElement('canvas');
                canvas.width = 100;
                canvas.height = 60;
                const drawing = canvas.getContext('2d');
                drawing.fillStyle = '#117799';
                drawing.fillRect(0, 0, 100, 60);
                return { png: canvas.toDataURL('image/png').split(',')[1], jpg: canvas.toDataURL('image/jpeg').split(',')[1] };
            });
            return [
                { name: prefix + '-first.png', mimeType: 'image/png', buffer: Buffer.from(data.png, 'base64') },
                { name: prefix + '-removed.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(data.jpg, 'base64') },
                { name: prefix + '-kept.jpeg', mimeType: 'image/jpeg', buffer: Buffer.from(data.jpg, 'base64') },
                { name: prefix + '-document.pdf', mimeType: 'application/pdf', buffer: pdf }
            ];
        }
        async function verifyThumbnails(page, list, expectedNames) {
            assert.deepEqual(await page.locator(list + ' li > div.small').allTextContents(), expectedNames);
            await page.waitForFunction(selector => [...document.querySelectorAll(selector + ' img')]
                .every(image => image.complete && image.naturalWidth > 0), list);
            assert.equal(await page.locator(list + ' button[type="button"]').count(), expectedNames.length);
        }
        async function exerciseSelection(page, input, list, errorBox, files, language) {
            await page.locator(input).setInputFiles(files.slice(0, 2));
            await verifyThumbnails(page, list, files.slice(0, 2).map(file => file.name));
            assert.equal(await page.locator(list + ' img').count(), 2);
            await page.locator(input).setInputFiles(files.slice(2));
            await verifyThumbnails(page, list, files.map(file => file.name));
            await page.locator(input).setInputFiles([]);
            await verifyThumbnails(page, list, files.map(file => file.name));
            assert.equal(await page.locator(list + ' img').count(), 3);
            assert.equal(await page.locator(list + ' .fa-file-pdf').count(), 1);
            const removeLabel = language === 'th' ? 'ลบไฟล์ที่เลือก' : 'Remove selected file';
            assert((await page.locator(list + ' button').first().getAttribute('aria-label')).startsWith(removeLabel));
            await page.locator(list + ' li').nth(1).locator('button').click();
            await verifyThumbnails(page, list, [files[0].name, files[2].name, files[3].name]);
            await page.locator(list + ' li').first().locator('button').click();
            await verifyThumbnails(page, list, [files[2].name, files[3].name]);
            await page.locator(list + ' li').last().locator('button').click();
            await verifyThumbnails(page, list, [files[2].name]);
            await page.locator(input).setInputFiles(files[0]);
            await page.locator(input).setInputFiles(files[3]);
            const kept = [files[2], files[0], files[3]];
            await verifyThumbnails(page, list, kept.map(file => file.name));
            for (const invalid of [
                { name: 'invalid.gif', mimeType: 'image/gif', buffer: Buffer.from('bad') },
                { name: 'empty.png', mimeType: 'image/png', buffer: Buffer.alloc(0) },
                { name: 'over.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(10 * 1024 * 1024 + 1, 32) }
            ]) {
                await page.locator(input).setInputFiles(invalid);
                await page.locator(errorBox + ':not(.d-none)').waitFor();
                await verifyThumbnails(page, list, kept.map(file => file.name));
            }
            await page.locator(input).setInputFiles(Array.from({ length: 21 }, (_, i) => ({ ...files[0], name: 'over-count-' + i + '.png' })));
            await verifyThumbnails(page, list, kept.map(file => file.name));
            assert.equal(await page.evaluate(() => window.pendingThumbnailURLs.size), 2);
            report.checks.push('PASS ' + input + ': immediate JPG/JPEG/PNG thumbnails, PDF icon/name, additive selections, remove middle/first/last, re-add removed image, unchanged size/type/count guards and retained earlier selection');
            return kept;
        }
        async function submit(page, button, action, expectedCount) {
            const responseWait = page.waitForResponse(response => response.url().endsWith('/process.php')
                && response.request().postData()?.includes(action));
            await page.locator(button).click();
            const response = await responseWait;
            const payload = response.request().postDataBuffer().toString('utf8');
            const names = [...payload.matchAll(/filename="([^"]*)"/g)].map(match => match[1]);
            const countField = action === 'create' ? 'evidence_file_count' : 'reply_file_count';
            assert(payload.includes('name="' + countField + '"\r\n\r\n' + expectedCount + '\r\n'));
            const body = await response.json();
            report.responses.push({ action, status: response.status(), files: names, countField, count: expectedCount });
            return { status: response.status(), names, body };
        }
        async function verifyStored(context, id, field, expected) {
            const response = await context.request.post(base + '/data_correction_message/process.php', {
                form: { action: 'fetch', id: String(id), test_token: 'valid-test-token' }
            });
            assert.equal(response.status(), 200);
            const detail = (await response.json()).data;
            assert.deepEqual(detail[field].map(file => file.original_file_name), expected.map(file => file.name));
            for (let i = 0; i < expected.length; i++) {
                const download = await context.request.get(new URL(detail[field][i].download_url, base).href);
                assert.equal(download.status(), 200);
                assert.deepEqual(await download.body(), expected[i].buffer);
            }
        }
        const sender = await openContext('liaison', 'th', false);
        const page = sender.page;
        await page.locator('#btnOpenCreateMessageModal').click();
        await settledModal(page, '#dcmCreateModal');
        const createFiles = await fixtures(page, 'create');
        await page.locator('#evidenceFiles').setInputFiles(createFiles[0]);
        await page.locator('#dcmCreateModal [data-dismiss="modal"]').last().click();
        await page.locator('#dcmCreateModal.show').waitFor({ state: 'hidden' });
        await page.waitForFunction(() => window.pendingThumbnailURLs.size === 0);
        await page.locator('#btnOpenCreateMessageModal').click();
        await settledModal(page, '#dcmCreateModal');
        assert.equal(await page.locator('#evidenceFileSelection li').count(), 0);
        report.checks.push('PASS Create cancel/reopen clears selection and revokes thumbnail URLs');
        const keptCreate = await exerciseSelection(page, '#evidenceFiles', '#evidenceFileSelection', '#dcmCreateErrorBox', createFiles, 'th');
        const subject = 'Synthetic selection ' + Date.now();
        await page.locator('#subject').fill('   ');
        await page.locator('#categoryCode').selectOption('06');
        await page.locator('#recipientRole').selectOption('inspector');
        await page.locator('#dataType').fill('Synthetic selection test');
        await page.locator('#currentDataDetail').fill('Synthetic image selection');
        const failed = await submit(page, '#dcmCreateSaveBtn', 'create', 3);
        assert.equal(failed.status, 422);
        await verifyThumbnails(page, '#evidenceFileSelection', keptCreate.map(file => file.name));
        report.checks.push('PASS failed Create HTTP422 retains pending thumbnails/files for retry');
        await page.locator('#subject').fill(subject);
        await page.locator('#evidenceFileSelection').scrollIntoViewIfNeeded();
        await page.screenshot({ path: path.join(output, 'selection-create-desktop-th.png'), fullPage: true });
        const created = await submit(page, '#dcmCreateSaveBtn', 'create', 3);
        assert.equal(created.status, 200);
        assert.deepEqual(created.names, keptCreate.map(file => file.name));
        const id = Number(created.body.id);
        await page.waitForFunction(() => window.pendingThumbnailURLs.size === 0);
        await verifyStored(sender.context, id, 'attachments', keptCreate);
        report.checks.push('PASS Create multipart and stored/downloaded bytes contain exactly remaining files, removed JPG absent');

        const recipient = await openContext('inspector', 'en', true);
        const review = recipient.page;
        async function openDetail() {
            await review.locator('#filterKeyword').fill(subject);
            await review.locator('#btnFilter').click();
            await review.locator('.js-view-dcm[data-id="' + id + '"]').click();
            await settledModal(review, '#dcmDetailModal');
        }
        await openDetail();
        const replyFiles = await fixtures(review, 'reply');
        await review.locator('#replyFiles').setInputFiles(replyFiles[0]);
        await review.locator('#dcmDetailModal [data-dismiss="modal"]').last().click();
        await review.locator('#dcmDetailModal.show').waitFor({ state: 'hidden' });
        await review.waitForFunction(() => window.pendingThumbnailURLs.size === 0);
        await openDetail();
        assert.equal(await review.locator('#replyFileSelection li').count(), 0);
        report.checks.push('PASS Reply cancel/reopen resets independently and revokes thumbnail URLs');
        const keptReply = await exerciseSelection(review, '#replyFiles', '#replyFileSelection', '#dcmManageErrorBox', replyFiles, 'en');
        await review.locator('#replyFileSelection').scrollIntoViewIfNeeded();
        await review.screenshot({ path: path.join(output, 'selection-reply-mobile-en.png'), fullPage: true });
        await review.locator('#adminReply').fill('Reply with remaining selection only.');
        await review.locator('#manageStatus').evaluate(select => {
            select.add(new Option('Invalid synthetic status', 'INVALID'));
            select.value = 'INVALID';
        });
        const failedReply = await submit(review, '#dcmManageSaveBtn', 'admin_update', 3);
        assert.equal(failedReply.status, 422);
        await verifyThumbnails(review, '#replyFileSelection', keptReply.map(file => file.name));
        await review.locator('#manageStatus').selectOption('NEW');
        report.checks.push('PASS failed Reply HTTP422 retains selected files/thumbnails for retry');
        const reply = await submit(review, '#dcmManageSaveBtn', 'admin_update', 3);
        assert.equal(reply.status, 200);
        assert.deepEqual(reply.names, keptReply.map(file => file.name));
        await review.waitForFunction(() => window.pendingThumbnailURLs.size === 0);
        await verifyStored(recipient.context, id, 'reply_attachments', keptReply);
        await verifyStored(sender.context, id, 'attachments', keptCreate);
        report.checks.push('PASS Reply multipart/stored/downloaded bytes contain only remaining files, original sender evidence unchanged');
        await openDetail();
        await review.locator('#replyFiles').setInputFiles(replyFiles.slice(0, 2));
        await review.locator('#replyFileSelection button').first().click();
        await review.locator('#replyFileSelection button').first().click();
        assert.equal(await review.evaluate(() => window.pendingThumbnailURLs.size), 0);
        const empty = await submit(review, '#dcmManageSaveBtn', 'admin_update', 0);
        assert.equal(empty.status, 200);
        assert.deepEqual(empty.names, []);
        await verifyStored(recipient.context, id, 'reply_attachments', keptReply);
        report.checks.push('PASS Reply remove-all submits count0 with no files; previously saved files retained');
        await page.locator('#btnOpenCreateMessageModal').click();
        await settledModal(page, '#dcmCreateModal');
        await page.locator('#evidenceFiles').setInputFiles(createFiles.slice(0, 2));
        await page.locator('#evidenceFileSelection button').first().click();
        await page.locator('#evidenceFileSelection button').first().click();
        await page.locator('#subject').fill('Synthetic no files ' + Date.now());
        await page.locator('#categoryCode').selectOption('07');
        await page.locator('#recipientRole').selectOption('inspector');
        await page.locator('#dataType').fill('Synthetic no files');
        await page.locator('#currentDataDetail').fill('No files remain');
        const emptyCreate = await submit(page, '#dcmCreateSaveBtn', 'create', 0);
        assert.equal(emptyCreate.status, 200);
        assert.deepEqual(emptyCreate.names, []);
        await verifyStored(sender.context, Number(emptyCreate.body.id), 'attachments', []);
        report.checks.push('PASS Create remove-all submits count0 and stores no attachments');
        assert.deepEqual(report.errors, []);
        report.passed = true;
    } catch (error) {
        report.passed = false;
        report.failure = error.stack;
        throw error;
    } finally {
        for (const context of contexts) {
            await context.close();
        }
        await browser.close();
        fs.writeFileSync(path.join(output, 'attachment-selection-browser-results.json'), JSON.stringify(report, null, 2));
        console.log(JSON.stringify(report, null, 2));
    }
})().catch(() => { process.exitCode = 1; });
