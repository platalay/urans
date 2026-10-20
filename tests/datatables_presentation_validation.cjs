const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright-core');

async function main() {
    const browser = await chromium.launch({
        headless: true,
        ...(process.env.CHROMIUM_EXECUTABLE_PATH ? { executablePath: process.env.CHROMIUM_EXECUTABLE_PATH } : {})
    });
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('dialog', async dialog => { errors.push(dialog.message()); await dialog.dismiss(); });
        await page.setContent('<!doctype html><html><body></body></html>');
        const assets = path.join(__dirname, '..', 'public', 'assets');
        for (const script of ['jquery/jquery.min.js', 'datatables/jquery.dataTables.min.js', 'js/urans-datatables.js']) {
            await page.addScriptTag({ path: path.join(assets, ...script.split('/')) });
        }
        const result = await page.evaluate(() => {
            const results = [];
            function check(condition, title) {
                if (!condition) throw new Error(title);
                results.push(title);
            }
            function fixture(id, attributes, empty = false) {
                const table = document.createElement('table');
                table.id = id;
                for (const [key, value] of Object.entries(attributes)) table.setAttribute(key, value);
                table.innerHTML = '<thead><tr><th>ID</th><th>Name</th><th>Code</th><th>Actions</th></tr></thead><tbody>' +
                    (empty ? '' : Array.from({ length: 35 }, (_, i) => '<tr><td>' + (i + 1) +
                        '</td><td>Name ' + String(35 - i).padStart(2, '0') + '</td><td>SHIP-' + (i + 1) +
                        '</td><td><button data-id="' + (i + 1) + '">View</button></td></tr>').join('')) + '</tbody>';
                document.body.appendChild(table);
                return table;
            }
            const options = {
                pageLength: 10, lengthMenu: [10, 25, 50, 100], order: [[0, 'desc']],
                columnDefs: [{ targets: -1, orderable: false, searchable: false }, { targets: [1, 2], className: 'mapped' }]
            };
            const table = fixture('client', { 'data-actions-column': '3', 'data-internal-id-column': '0' });
            let api = UransDataTables.create(table, options);
            const header = () => [...table.tHead.rows[0].cells].map(cell => cell.textContent).join(',');
            check(header() === 'Actions,Name,Code', 'Actions first, generic ID hidden, other columns unchanged');
            check(api.column(1).data().toArray().includes('1') && !api.column(1).visible(), 'Internal ID data retained');
            check(api.order()[0][0] === 1 && api.row({ order: 'applied' }).data()[1] === '35', 'Default sort semantics retained');
            check(!api.settings()[0].aoColumns[0].bSortable && table.tHead.rows[0].cells[1].classList.contains('mapped'), 'Negative and array columnDefs remapped');
            check(api.page.info().length === 10 && table.tBodies[0].rows.length === 10, 'Default ten rows');
            api.page.len(25).draw();
            check(table.tBodies[0].rows.length === 25, 'Page length selection retained');
            api.search('SHIP-35').draw();
            check(api.rows({ search: 'applied' }).count() === 1, 'Global search retained');
            api.search('').page.len(10).draw();
            api.page('next').draw('page');
            check(api.page.info().page === 1, 'Pagination retained');
            const button = table.querySelector('tbody button');
            check(button.dataset.id === button.closest('tr').cells[2].textContent.replace('SHIP-', ''), 'Actions still linked to original row IDs');
            api.destroy();
            api = UransDataTables.create(table, options);
            check(header() === 'Actions,Name,Code' && !api.column(1).visible(), 'Client destroy and immediate reinit preserve mapping');
            api.destroy();
            const requests = [];
            const serverTable = fixture('server', { 'data-actions-column': '3', 'data-internal-id-column': '0' }, true);
            const serverOptions = {
                ...options, serverSide: true,
                columns: [{ data: 'id' }, { data: 'name' }, { data: 'code' }, { data: 'actions' }],
                ajax: (request, callback) => {
                    requests.push(JSON.parse(JSON.stringify(request)));
                    callback({ draw: request.draw, recordsTotal: 1, recordsFiltered: 1,
                        data: [{ id: 77, name: 'Synthetic', code: 'SHIP-77', actions: '<button data-id="77">View</button>' }] });
                }
            };
            let server = UransDataTables.create(serverTable, serverOptions);
            check(requests[0].columns.map(column => column.data).join(',') === 'id,name,code,actions' &&
                requests[0].order[0].column === 0 && !requests[0].columns[3].orderable, 'Server default order and columns use original backend contract');
            server.column(2).search('Synthetic');
            server.order([[3, 'asc']]).draw();
            const request = requests[requests.length - 1];
            check(request.order[0].column === 2 && request.columns[1].search.value === 'Synthetic', 'Server ordering and column searching use original indexes');
            check(serverTable.tBodies[0].rows[0].cells[0].querySelector('button').dataset.id === '77', 'Server action stays linked to record');
            server.destroy();
            server = UransDataTables.create(serverTable, serverOptions);
            check(serverTable.tHead.rows[0].cells[0].textContent === 'Actions' &&
                requests[requests.length - 1].columns.map(column => column.data).join(',') === 'id,name,code,actions', 'Server destroy and immediate reinit do not double-remap requests');
            server.destroy();
            const empty = fixture('empty', { 'data-actions-column': '3', 'data-internal-id-column': '0' }, true);
            const emptyApi = UransDataTables.create(empty, options);
            check(emptyApi.rows().count() === 0 && empty.tBodies[0].rows[0].cells[0].colSpan === 3, 'Empty-state colspan matches visible columns');
            emptyApi.destroy();
            const plain = fixture('plain', {});
            const plainApi = UransDataTables.create(plain, options);
            check(plain.tHead.rows[0].cells[0].textContent === 'ID' && plainApi.columns().visible().toArray().every(Boolean), 'No metadata does not hide reference IDs or create/move Actions');
            plainApi.destroy();
            const missing = UransDataTables.create('#missing-table', options);
            check(missing.settings().length === 0, 'Missing table preserves pages that render an empty-state message instead');
            return results;
        });
        assert.deepEqual(errors, []);
        for (const title of result) console.log('PASS: ' + title);
        let sidebarChecks = 0;
        for (const script of ['sb-admin-2.js', 'sb-admin-2.min.js']) {
            const sidebar = await browser.newPage({ viewport: { width: 390, height: 844 } });
            sidebar.on('pageerror', error => errors.push(error.message));
            await sidebar.setContent('<!doctype html><html><body><button id="sidebarToggleTop">Menu</button>' +
                '<ul class="sidebar"><li><div class="collapse show">Active submenu</div></li></ul></body></html>');
            for (const dependency of ['jquery/jquery.min.js', 'bootstrap/js/bootstrap.bundle.min.js', 'js/' + script]) {
                await sidebar.addScriptTag({ path: path.join(assets, ...dependency.split('/')) });
            }
            await sidebar.waitForFunction(() => !document.querySelector('.collapsing'));
            assert.equal(await sidebar.evaluate(() => document.body.classList.contains('sidebar-toggled') &&
                document.querySelector('.sidebar').classList.contains('toggled') && !document.querySelector('.collapse.show')), true);
            console.log('PASS: ' + script + ' initializes mobile sidebar and closes active submenu without resize');
            sidebarChecks++;
            await sidebar.locator('#sidebarToggleTop').click();
            assert.equal(await sidebar.evaluate(() => document.querySelector('.sidebar').classList.contains('toggled')), false);
            await sidebar.locator('#sidebarToggleTop').click();
            assert.equal(await sidebar.evaluate(() => document.querySelector('.sidebar').classList.contains('toggled')), true);
            console.log('PASS: ' + script + ' retains normal menu open/close controls');
            sidebarChecks++;
            await sidebar.close();
            const desktop = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
            await desktop.setContent('<!doctype html><html><body><ul class="sidebar"><li><div class="collapse show">Active submenu</div></li></ul></body></html>');
            for (const dependency of ['jquery/jquery.min.js', 'bootstrap/js/bootstrap.bundle.min.js', 'js/' + script]) {
                await desktop.addScriptTag({ path: path.join(assets, ...dependency.split('/')) });
            }
            assert.equal(await desktop.evaluate(() => !document.querySelector('.sidebar').classList.contains('toggled') &&
                document.querySelector('.collapse').classList.contains('show')), true);
            console.log('PASS: ' + script + ' preserves initial desktop sidebar and active submenu');
            sidebarChecks++;
            await desktop.setViewportSize({ width: 390, height: 844 });
            await desktop.waitForFunction(() => document.querySelector('.sidebar').classList.contains('toggled') && !document.querySelector('.collapsing'));
            assert.equal(await desktop.locator('.collapse.show').count(), 0);
            console.log('PASS: ' + script + ' retains desktop-to-mobile resize behavior');
            sidebarChecks++;
            await desktop.close();
        }
        assert.deepEqual(errors, []);
        console.log((result.length + sidebarChecks) + ' checks passed; no browser errors.');
    } finally {
        await browser.close();
    }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
